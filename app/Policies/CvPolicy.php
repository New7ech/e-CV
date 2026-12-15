<?php

namespace App\Policies;

use App\Models\Cv;
use App\Models\User;

/**
 * Qui peut voir et modifier un CV.
 * - Secrétariat et administrateur : tous les CV, sans limite.
 * - Client : seulement les CV de sa propre fiche, et au plus
 *   Cv::CLIENT_EDIT_LIMIT modifications par document.
 */
class CvPolicy
{
    public function view(User $user, Cv $cv): bool
    {
        return $user->isStaff() || $this->ownsCv($user, $cv);
    }

    public function update(User $user, Cv $cv): bool
    {
        if ($user->isStaff()) {
            return true;
        }

        return $this->ownsCv($user, $cv) && $cv->clientEditsRemaining() > 0;
    }

    private function ownsCv(User $user, Cv $cv): bool
    {
        if (! $user->isClient() || $cv->client_id === null) {
            return false;
        }

        return $user->client !== null && $user->client->id === $cv->client_id;
    }
}
