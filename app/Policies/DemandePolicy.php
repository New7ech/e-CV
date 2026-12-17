<?php

namespace App\Policies;

use App\Models\Demande;
use App\Models\User;

/**
 * Le client voit et fait avancer ses propres demandes ;
 * le secrétariat et l'administrateur voient et gèrent toutes les demandes.
 */
class DemandePolicy
{
    public function view(User $user, Demande $demande): bool
    {
        return $user->isStaff() || $this->owns($user, $demande);
    }

    /**
     * Changer l'état : le client seulement vers les états que la demande lui propose.
     */
    public function changeStatus(User $user, Demande $demande, string $statut): bool
    {
        if ($user->isStaff()) {
            return array_key_exists($statut, Demande::STATUTS);
        }

        return $this->owns($user, $demande)
            && array_key_exists($statut, $demande->clientTransitions());
    }

    /**
     * Créer le document de la demande : le client s'il rédige lui-même,
     * le secrétariat toujours.
     */
    public function write(User $user, Demande $demande): bool
    {
        if ($user->isStaff()) {
            return true;
        }

        return $this->owns($user, $demande)
            && $demande->mode === Demande::MODE_CLIENT
            && $demande->statut !== Demande::STATUT_LIVRE;
    }

    /**
     * Payer en ligne : le client, pour ses propres demandes.
     */
    public function payer(User $user, Demande $demande): bool
    {
        return $this->owns($user, $demande);
    }

    /**
     * Encaisser au comptoir : le secrétariat.
     */
    public function encaisser(User $user, Demande $demande): bool
    {
        return $user->isStaff();
    }

    private function owns(User $user, Demande $demande): bool
    {
        return $user->isClient()
            && $user->client !== null
            && $user->client->id === $demande->client_id;
    }
}
