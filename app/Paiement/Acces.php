<?php

namespace App\Paiement;

use App\Models\Cv;
use App\Models\Lettre;
use App\Models\Memoire;
use App\Models\User;

/**
 * Qui peut télécharger un document sans la mention « non payé » :
 * le secrétariat toujours, le client une fois la demande payée.
 */
class Acces
{
    public static function complet(User $user, Cv|Lettre|Memoire $document): bool
    {
        return $user->isStaff() || (bool) $document->demande?->estPayee();
    }
}
