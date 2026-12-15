<?php

namespace App\Models\Concerns;

use App\Models\Demande;

/**
 * Documents qu'un client peut modifier lui-même un nombre limité de fois
 * (colonne client_edits_count). Le secrétariat n'a pas de limite.
 */
trait HasClientEdits
{
    /**
     * Modifications encore possibles pour le client lui-même.
     */
    public function clientEditsRemaining(): int
    {
        return max(0, static::CLIENT_EDIT_LIMIT - (int) $this->client_edits_count);
    }

    /**
     * La demande à laquelle ce document est rattaché, s'il y en a une.
     */
    abstract public function demande();

    /**
     * Une fois la demande livrée, le client ne modifie plus le document.
     */
    public function isDelivered(): bool
    {
        return $this->demande?->statut === Demande::STATUT_LIVRE;
    }
}
