<?php

namespace App\Paiement;

use App\Models\Paiement;

/**
 * Où en est un paiement selon le service : en attente, réussi ou échoué.
 */
final class Resultat
{
    public function __construct(
        public readonly string $statut,
        public readonly ?string $reference = null,
        public readonly ?string $referenceExterne = null,
        public readonly ?int $montant = null,
        public readonly ?string $motif = null,
        // Moyen réellement utilisé, quand le service le dit (Orange ou Moov).
        public readonly ?string $moyen = null,
    ) {}

    public static function reussi(?string $reference = null, ?string $referenceExterne = null, ?int $montant = null, ?string $moyen = null): self
    {
        return new self(Paiement::STATUT_REUSSI, $reference, $referenceExterne, $montant, moyen: $moyen);
    }

    public static function echoue(?string $motif = null, ?string $reference = null): self
    {
        return new self(Paiement::STATUT_ECHOUE, $reference, motif: $motif);
    }

    public static function enAttente(?string $reference = null): self
    {
        return new self(Paiement::STATUT_EN_ATTENTE, $reference);
    }
}
