<?php

namespace App\Notifications;

use App\Models\Demande;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Pour le secrétariat : un client vient de faire une demande.
 */
class NouvelleDemande extends Notification
{
    public function __construct(public readonly Demande $demande) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $d = $this->demande;

        return (new MailMessage)
            ->subject('Nouvelle demande #'.$d->id.' : '.$d->typeLabel())
            ->greeting('Bonjour '.$notifiable->name.',')
            ->line($d->client->nom.' a fait une demande de '.mb_strtolower($d->typeLabel()).' (modèle « '.($d->modele?->nom ?? 'supprimé').' », '.mb_strtolower($d->modeLabel()).').')
            ->when(filled($d->consignes), fn (MailMessage $m) => $m->line('Consignes : '.$d->consignes))
            ->action('Voir la demande', route('demandes.show', $d))
            ->salutation('e-CV · Techné');
    }
}
