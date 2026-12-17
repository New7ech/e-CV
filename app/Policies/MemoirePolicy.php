<?php

namespace App\Policies;

use App\Models\Memoire;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Qui peut voir et modifier un mémoire. Règles communes : voir DocumentPolicy.
 *
 * Pour la rédaction en ligne, le client ouvre une « modification » qui
 * compte une fois sur ses 3, puis il écrit autant qu'il veut tant qu'elle
 * est ouverte (les enregistrements automatiques ne comptent pas). Le
 * secrétariat rédige sans limite et seul il ajoute des commentaires.
 */
class MemoirePolicy extends DocumentPolicy
{
    public function update(User $user, Model $document): bool
    {
        if ($document instanceof Memoire && $this->ownsDocument($user, $document)
            && ! $document->isDelivered() && $document->sessionClientActive()) {
            return true;
        }

        return parent::update($user, $document);
    }

    /**
     * Écrire dans les parties, ajouter ou déplacer un chapitre, ajouter une image.
     */
    public function rediger(User $user, Memoire $memoire): bool
    {
        if ($user->isStaff()) {
            return true;
        }

        return $this->ownsDocument($user, $memoire)
            && ! $memoire->isDelivered()
            && $memoire->sessionClientActive();
    }

    /**
     * Le client ouvre une modification (ou reprend celle qui est ouverte).
     */
    public function commencerRedaction(User $user, Memoire $memoire): bool
    {
        return $this->ownsDocument($user, $memoire)
            && ! $memoire->isDelivered()
            && ($memoire->sessionClientActive() || $memoire->clientEditsRemaining() > 0);
    }

    public function commenter(User $user, Memoire $memoire): bool
    {
        return $user->isStaff();
    }
}
