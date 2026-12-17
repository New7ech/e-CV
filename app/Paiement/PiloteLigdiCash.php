<?php

namespace App\Paiement;

use App\Models\Paiement;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Pilote LigdiCash (Burkina Faso) : paiement par Orange Money ou Moov Money
 * sur la page de paiement de LigdiCash (« payin avec redirection »).
 *
 * Déroulé, d'après la documentation publique (developers.ligdicash.com) :
 * 1. On crée une facture (POST /pay/v01/redirect/checkout-invoice/create).
 *    LigdiCash renvoie l'adresse de sa page de paiement et un jeton.
 * 2. Le client paie sur cette page, puis revient sur e-CV (return_url).
 * 3. LigdiCash prévient e-CV (callback_url). On ne croit jamais cet avis
 *    tel quel : on redemande l'état à LigdiCash avec le jeton gardé
 *    (GET /pay/v01/redirect/checkout-invoice/confirm/?invoiceToken=…).
 *
 * Les clés (Apikey et API_TOKEN) se lisent dans .env. Sans elles, le pilote
 * est indisponible et le paiement se fait au comptoir.
 */
class PiloteLigdiCash implements PiloteDePaiement
{
    public function disponible(): bool
    {
        return filled($this->config('api_key')) && filled($this->config('api_token')) && filled($this->config('url'));
    }

    public function initier(Paiement $paiement): Initiation
    {
        $demande = $paiement->demande;
        $libelle = 'e-CV : '.$demande->typeLabel().' (demande n° '.$demande->id.')';

        $commande = [
            'commande' => [
                'invoice' => [
                    'items' => [[
                        'name' => $libelle,
                        'description' => 'Référence '.$paiement->reference,
                        'quantity' => 1,
                        'unit_price' => $paiement->montant,
                        'total_price' => $paiement->montant,
                    ]],
                    'total_amount' => $paiement->montant,
                    'devise' => 'XOF',
                    'description' => $libelle,
                    // Doit rester vide : un numéro ici limite les opérateurs proposés.
                    'customer' => '',
                    'external_id' => '',
                    'otp' => '',
                ],
                'store' => [
                    'name' => (string) $this->config('boutique'),
                    'website_url' => (string) config('app.url'),
                ],
                'actions' => [
                    'cancel_url' => route('paiements.retour', $paiement),
                    'return_url' => route('paiements.retour', $paiement),
                    'callback_url' => route('paiements.notification', 'ligdicash'),
                    'callback_url_method' => 'post_json',
                ],
                'custom_data' => ['transaction_id' => $paiement->reference],
            ],
        ];

        try {
            $reponse = $this->client()->post('/pay/v01/redirect/checkout-invoice/create', $commande);
        } catch (ConnectionException $e) {
            report($e);

            throw new PaiementException('Le service de paiement ne répond pas pour le moment. Réessayez dans un instant, ou payez au comptoir.');
        }

        $data = (array) $reponse->json();
        $adresse = (string) ($data['response_text'] ?? '');

        if (! $reponse->successful() || ($data['response_code'] ?? null) !== '00'
            || blank($data['token'] ?? null) || ! str_starts_with($adresse, 'https://')) {
            Log::warning('LigdiCash a refusé la création du paiement.', [
                'reference' => $paiement->reference,
                'http' => $reponse->status(),
                'response_code' => $data['response_code'] ?? null,
                'response_text' => $data['response_text'] ?? null,
            ]);

            throw new PaiementException('Le service de paiement a refusé la demande. Réessayez plus tard, ou payez au comptoir.');
        }

        return new Initiation(redirection: $adresse, jeton: (string) $data['token']);
    }

    public function verifier(Paiement $paiement): Resultat
    {
        if (blank($paiement->jeton)) {
            return Resultat::enAttente($paiement->reference);
        }

        try {
            $reponse = $this->client()->get('/pay/v01/redirect/checkout-invoice/confirm/', ['invoiceToken' => $paiement->jeton]);
        } catch (ConnectionException $e) {
            report($e);

            return Resultat::enAttente($paiement->reference);
        }

        $data = (array) $reponse->json();

        // « 01 » est une erreur technique, pas un refus du paiement : on attend.
        if (! $reponse->successful() || ($data['response_code'] ?? null) !== '00') {
            return Resultat::enAttente($paiement->reference);
        }

        $transaction = self::transactionId($data['custom_data'] ?? null);
        if ($transaction !== null && $transaction !== $paiement->reference) {
            Log::warning('LigdiCash : la réponse ne correspond pas au paiement.', ['reference' => $paiement->reference]);

            return Resultat::enAttente($paiement->reference);
        }

        $operation = collect([$data['operator_name'] ?? null, $data['request_id'] ?? null ?: ($data['oreference'] ?? null)])
            ->filter()->implode(' · ') ?: null;

        return match ($data['status'] ?? null) {
            'completed' => Resultat::reussi(
                $paiement->reference,
                $operation ? mb_substr($operation, 0, 255) : null,
                isset($data['amount']) ? (int) $data['amount'] : (isset($data['montant']) ? (int) $data['montant'] : null),
                self::moyenDe((string) ($data['operator_name'] ?? '')),
            ),
            'notcompleted' => Resultat::echoue('Paiement non abouti chez LigdiCash (annulé ou refusé).', $paiement->reference),
            default => Resultat::enAttente($paiement->reference),
        };
    }

    /**
     * L'avis de LigdiCash n'est pas signé : n'importe qui peut appeler cette
     * adresse. On n'en garde que la référence du paiement, puis on redemande
     * l'état à LigdiCash avec le jeton enregistré chez nous.
     */
    public function lireNotification(Request $request): ?Resultat
    {
        $reference = self::transactionId($request->input('custom_data'));
        if ($reference === null) {
            return null;
        }

        $paiement = Paiement::where('reference', $reference)->where('pilote', 'ligdicash')->first();
        if (! $paiement) {
            return null;
        }

        return $paiement->estEnAttente()
            ? $this->verifier($paiement)
            : new Resultat($paiement->statut, $paiement->reference);
    }

    /**
     * Retrouve notre référence dans custom_data, qui peut arriver sous forme
     * de liste [{keyof_customdata, valueof_customdata}], d'objet simple,
     * de liste vide ou de texte vide.
     */
    public static function transactionId(mixed $customData): ?string
    {
        if (is_string($customData)) {
            $customData = json_decode($customData, true);
        }
        if (! is_array($customData)) {
            return null;
        }

        if (isset($customData['transaction_id']) && is_scalar($customData['transaction_id'])) {
            return (string) $customData['transaction_id'];
        }

        foreach ($customData as $entree) {
            if (is_array($entree) && ($entree['keyof_customdata'] ?? null) === 'transaction_id' && is_scalar($entree['valueof_customdata'] ?? null)) {
                return (string) $entree['valueof_customdata'];
            }
        }

        return null;
    }

    /**
     * Le client choisit son opérateur sur la page LigdiCash : on garde celui
     * qu'il a vraiment utilisé, pour le reçu.
     */
    public static function moyenDe(string $operateur): ?string
    {
        $operateur = mb_strtolower($operateur);

        return match (true) {
            str_contains($operateur, 'orange') => Paiement::MOYEN_ORANGE,
            str_contains($operateur, 'moov') => Paiement::MOYEN_MOOV,
            default => null,
        };
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) $this->config('url'), '/'))
            ->withHeaders([
                'Apikey' => (string) $this->config('api_key'),
                'Authorization' => 'Bearer '.$this->config('api_token'),
            ])
            ->acceptJson()
            ->asJson()
            ->connectTimeout(10)
            ->timeout(30);
    }

    private function config(string $cle): mixed
    {
        return config('paiement.ligdicash.'.$cle);
    }
}
