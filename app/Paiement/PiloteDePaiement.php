<?php

namespace App\Paiement;

use App\Models\Paiement;
use Illuminate\Http\Request;

/**
 * Ce que doit savoir faire un service de paiement en ligne (Orange Money,
 * Moov Money, ou un agrégateur qui propose les deux).
 *
 * Le pilote utilisé est choisi dans config/paiement.php (PAIEMENT_PILOTE).
 * Pour brancher un vrai service, on écrit une classe qui respecte ce contrat
 * et on l'ajoute à la liste des pilotes : le reste de l'application ne change pas.
 */
interface PiloteDePaiement
{
    /**
     * Le pilote peut-il être utilisé ici ? (clés renseignées, environnement autorisé…)
     */
    public function disponible(): bool;

    /**
     * Demande au service de commencer le paiement. Le service renvoie soit
     * une adresse où envoyer le client, soit un message (par exemple :
     * « validez le paiement sur votre téléphone »).
     *
     * @throws PaiementException si le service refuse la demande
     */
    public function initier(Paiement $paiement): Initiation;

    /**
     * Demande au service où en est le paiement.
     */
    public function verifier(Paiement $paiement): Resultat;

    /**
     * Lit l'avis que le service envoie de lui-même quand le paiement aboutit
     * ou échoue. Renvoie null si l'avis n'est pas authentique.
     */
    public function lireNotification(Request $request): ?Resultat;
}
