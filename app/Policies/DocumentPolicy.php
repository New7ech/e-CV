<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Règles communes aux documents d'un client (CV, lettre).
 * - Secrétariat et administrateur : tous les documents, sans limite.
 * - Client : seulement les documents de sa propre fiche, au plus
 *   CLIENT_EDIT_LIMIT modifications par document, et plus aucune
 *   une fois la demande livrée.
 */
abstract class DocumentPolicy
{
    public function view(User $user, Model $document): bool
    {
        return $user->isStaff() || $this->ownsDocument($user, $document);
    }

    public function update(User $user, Model $document): bool
    {
        if ($user->isStaff()) {
            return true;
        }

        return $this->ownsDocument($user, $document)
            && $document->clientEditsRemaining() > 0
            && ! $document->isDelivered();
    }

    protected function ownsDocument(User $user, Model $document): bool
    {
        if (! $user->isClient() || $document->client_id === null) {
            return false;
        }

        return $user->client !== null && $user->client->id === $document->client_id;
    }
}
