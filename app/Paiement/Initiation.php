<?php

namespace App\Paiement;

/**
 * La réponse d'un service de paiement quand on commence un paiement.
 */
final class Initiation
{
    public function __construct(
        public readonly ?string $redirection = null,
        public readonly ?string $message = null,
        public readonly ?string $referenceExterne = null,
    ) {}
}
