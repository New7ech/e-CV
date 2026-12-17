<?php

namespace App\Paiement;

use App\Models\Paiement;
use Illuminate\Http\Request;

/**
 * Pilote de test : aucun argent ne circule. Le client est envoyé sur une
 * page de l'application où il choisit « paiement réussi » ou « paiement
 * échoué ». Il ne fonctionne jamais en production.
 *
 * Il accepte aussi un avis de paiement signé avec la clé de l'application,
 * pour essayer le même chemin qu'un vrai service :
 * POST /paiements/notification/test avec reference, statut et signature
 * = hash_hmac('sha256', reference|statut, APP_KEY).
 */
class PiloteTest implements PiloteDePaiement
{
    public function disponible(): bool
    {
        return ! app()->isProduction();
    }

    public function initier(Paiement $paiement): Initiation
    {
        return new Initiation(
            redirection: route('paiements.simulation', $paiement),
            referenceExterne: 'TEST-'.$paiement->reference,
        );
    }

    public function verifier(Paiement $paiement): Resultat
    {
        return new Resultat($paiement->statut, $paiement->reference);
    }

    public function lireNotification(Request $request): ?Resultat
    {
        $reference = (string) $request->input('reference');
        $statut = (string) $request->input('statut');

        if (! in_array($statut, [Paiement::STATUT_REUSSI, Paiement::STATUT_ECHOUE], true)
            || ! hash_equals(self::signature($reference, $statut), (string) $request->input('signature'))) {
            return null;
        }

        return new Resultat($statut, $reference, 'TEST-'.$reference, $request->filled('montant') ? $request->integer('montant') : null);
    }

    public static function signature(string $reference, string $statut): string
    {
        return hash_hmac('sha256', $reference.'|'.$statut, (string) config('app.key'));
    }
}
