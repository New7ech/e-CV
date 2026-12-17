<?php

namespace App\Notifications;

use App\Models\Demande;
use App\Models\User;
use Illuminate\Notifications\Notification as BaseNotification;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Envoie les e-mails de suivi des demandes. Un e-mail qui ne part pas
 * (serveur de courrier absent ou en panne) ne bloque jamais la page :
 * l'erreur est seulement notée dans le journal.
 */
class Avertir
{
    public static function nouvelleDemande(Demande $demande, User $auteur): void
    {
        // Une demande créée par le secrétariat n'a pas besoin de le prévenir.
        if ($auteur->isStaff()) {
            return;
        }

        self::envoyer(User::whereIn('role', [User::ROLE_SECRETARIAT, User::ROLE_ADMIN])->get(), new NouvelleDemande($demande));
    }

    public static function changementEtat(Demande $demande, User $auteur, ?string $commentaire = null): void
    {
        $client = $demande->client->user;

        $destinataires = match (true) {
            // Le client demande une relecture au secrétariat.
            $demande->statut === Demande::STATUT_A_RELIRE && $demande->mode === Demande::MODE_CLIENT && ! $auteur->isStaff() => User::whereIn('role', [User::ROLE_SECRETARIAT, User::ROLE_ADMIN])->get(),
            // Le secrétariat fait avancer le document du client.
            $auteur->isStaff() && $client && in_array($demande->statut, [Demande::STATUT_A_RELIRE, Demande::STATUT_TERMINE, Demande::STATUT_LIVRE], true) => collect([$client]),
            default => collect(),
        };

        self::envoyer($destinataires->reject(fn (User $u) => $u->is($auteur)), new DemandeAvancee($demande, $commentaire));
    }

    private static function envoyer($destinataires, BaseNotification $notification): void
    {
        if ($destinataires->isEmpty()) {
            return;
        }

        try {
            Notification::send($destinataires, $notification);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
