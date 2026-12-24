<?php

namespace App\Paiement;

use App\Models\Demande;
use App\Models\Historique;
use App\Models\Paiement;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Les paiements d'e-CV : choix du pilote, ouverture d'un paiement en ligne,
 * prise en compte de la réponse du service, encaissement au comptoir.
 */
class Paiements
{
    public function nomDuPilote(): string
    {
        return (string) config('paiement.pilote');
    }

    public function pilote(): ?PiloteDePaiement
    {
        $classe = config('paiement.pilotes.'.$this->nomDuPilote());

        return $classe ? app($classe) : null;
    }

    public function enLigneDisponible(): bool
    {
        return (bool) $this->pilote()?->disponible();
    }

    /**
     * Ouvre un paiement en ligne pour la demande et le confie au service.
     *
     * @throws PaiementException
     */
    public function payerEnLigne(Demande $demande, string $moyen, string $telephone, User $par): array
    {
        $pilote = $this->pilote();
        if (! $pilote?->disponible()) {
            throw new PaiementException('Le paiement en ligne n\'est pas encore ouvert. Vous pouvez payer au comptoir de Techné.');
        }

        $montant = $demande->tarif();
        if (! $montant) {
            throw new PaiementException('Le prix de ce document n\'est pas encore fixé. Vous pouvez payer au comptoir de Techné.');
        }

        $paiement = new Paiement([
            'moyen' => $moyen,
            'montant' => $montant,
            'telephone' => $telephone,
        ]);
        $paiement->statut = Paiement::STATUT_EN_ATTENTE;
        $paiement->pilote = $this->nomDuPilote();
        $paiement->cree_par = $par->id;
        $demande->paiements()->save($paiement);

        try {
            $initiation = $pilote->initier($paiement);
        } catch (PaiementException $e) {
            $paiement->statut = Paiement::STATUT_ECHOUE;
            $paiement->motif = $e->getMessage();
            $paiement->save();

            throw $e;
        }

        if ($initiation->referenceExterne || $initiation->jeton) {
            $paiement->reference_externe = $initiation->referenceExterne ?? $paiement->reference_externe;
            $paiement->jeton = $initiation->jeton;
            $paiement->save();
        }

        return [$paiement, $initiation];
    }

    /**
     * Demande au service où en est un paiement, et l'enregistre. Un paiement non
     * abouti est redemandé aussi : le client a pu payer ensuite sur la même page.
     */
    public function actualiser(Paiement $paiement): Paiement
    {
        if (! $paiement->peutAboutir() || $paiement->pilote !== $this->nomDuPilote()) {
            return $paiement;
        }

        return $this->appliquer($paiement, $this->pilote()->verifier($paiement));
    }

    /**
     * Interroge le service pour les paiements en ligne restés en attente (et
     * pendant deux heures pour ceux qui n'ont pas abouti) :
     * utile quand son avis n'a pas pu arriver (serveur pas encore en ligne,
     * coupure réseau…). Renvoie le nombre de paiements qui ont changé.
     */
    public function actualiserEnAttente(int $heures = 48): int
    {
        if (! $this->enLigneDisponible()) {
            return 0;
        }

        $changes = 0;
        Paiement::where('pilote', $this->nomDuPilote())
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('statut', Paiement::STATUT_EN_ATTENTE)->where('created_at', '>=', now()->subHours($heures)))
                ->orWhere(fn ($q) => $q->where('statut', Paiement::STATUT_ECHOUE)->whereNotNull('jeton')->where('created_at', '>=', now()->subHours(2))))
            ->get()
            ->each(function (Paiement $paiement) use (&$changes) {
                $avant = $paiement->statut;
                if ($this->actualiser($paiement)->statut !== $avant) {
                    $changes++;
                }
            });

        return $changes;
    }

    /**
     * Enregistre la réponse du service. Un paiement réussi ou annulé ne change plus,
     * et un montant différent de celui demandé fait échouer le paiement. Un paiement
     * non abouti peut encore réussir : l'argent reçu compte toujours.
     */
    public function appliquer(Paiement $paiement, Resultat $resultat): Paiement
    {
        // L'avis du service et le retour du client arrivent souvent en même temps :
        // chacun attend son tour et relit l'état avant d'écrire.
        return DB::transaction(function () use ($paiement, $resultat) {
            Paiement::whereKey($paiement->getKey())->lockForUpdate()->first();

            return $this->enregistrerResultat($paiement->refresh(), $resultat);
        });
    }

    private function enregistrerResultat(Paiement $paiement, Resultat $resultat): Paiement
    {
        if (! $paiement->peutAboutir() || $resultat->statut === Paiement::STATUT_EN_ATTENTE) {
            return $paiement;
        }

        if ($resultat->statut === Paiement::STATUT_REUSSI && $resultat->montant !== null && $resultat->montant !== $paiement->montant) {
            $resultat = Resultat::echoue('Montant reçu ('.$resultat->montant.') différent du montant demandé ('.$paiement->montant.').');
        }

        // Toujours non abouti : déjà noté, rien de nouveau.
        if (! $paiement->estEnAttente() && $resultat->statut !== Paiement::STATUT_REUSSI) {
            return $paiement;
        }

        $demande = $paiement->demande;

        if ($resultat->statut === Paiement::STATUT_REUSSI) {
            $paiement->motif = null;
            if (in_array($resultat->moyen, Paiement::MOYENS_EN_LIGNE, true)) {
                $paiement->moyen = $resultat->moyen;
            }
            $paiement->marquerReussi($resultat->referenceExterne);
            Historique::log(null, 'paiement.reussi',
                'Paiement reçu : '.$paiement->montantFormate().' par '.$paiement->moyenLabel().', reçu '.$paiement->numero_recu.'.',
                $demande->client, $demande);
        } else {
            $paiement->statut = Paiement::STATUT_ECHOUE;
            $paiement->motif = $resultat->motif;
            $paiement->save();
            Historique::log(null, 'paiement.echoue',
                'Paiement '.$paiement->moyenLabel().' non abouti'.($resultat->motif ? ' : '.$resultat->motif : '.'),
                $demande->client, $demande);
        }

        return $paiement;
    }

    /**
     * Le secrétariat encaisse le paiement au comptoir.
     */
    public function encaisserAuComptoir(Demande $demande, int $montant, ?string $reference, User $par): Paiement
    {
        $paiement = new Paiement([
            'moyen' => Paiement::MOYEN_COMPTOIR,
            'montant' => $montant,
            'reference_externe' => $reference,
        ]);
        $paiement->statut = Paiement::STATUT_EN_ATTENTE;
        $paiement->cree_par = $par->id;
        $paiement->encaisse_par = $par->id;
        $demande->paiements()->save($paiement);
        $paiement->marquerReussi();

        Historique::log($par, 'paiement.comptoir',
            'Paiement encaissé au comptoir : '.$paiement->montantFormate().', reçu '.$paiement->numero_recu.'.',
            $demande->client, $demande);

        return $paiement;
    }

    /**
     * L'administrateur annule un paiement enregistré par erreur.
     */
    public function annuler(Paiement $paiement, string $motif, User $par): void
    {
        $paiement->statut = Paiement::STATUT_ANNULE;
        $paiement->motif = $motif;
        $paiement->save();

        Historique::log($par, 'paiement.annule',
            'Paiement '.$paiement->numero_recu.' annulé : '.$motif,
            $paiement->demande->client, $paiement->demande);
    }

    /**
     * Met un numéro au format attendu : 226 suivi de 8 chiffres.
     */
    public static function normaliserTelephone(string $telephone): ?string
    {
        $chiffres = preg_replace('/\D+/', '', $telephone);
        $indicatif = (string) config('paiement.indicatif');

        if (strlen($chiffres) === 8) {
            return $indicatif.$chiffres;
        }
        if (str_starts_with($chiffres, '00'.$indicatif)) {
            $chiffres = substr($chiffres, 2);
        }

        return preg_match('/^'.$indicatif.'\d{8}$/', $chiffres) ? $chiffres : null;
    }
}
