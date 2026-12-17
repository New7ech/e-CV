<?php

namespace App\Notifications;

use App\Models\Demande;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Une demande change d'état : document prêt à relire, terminé ou livré
 * (pour le client), ou relecture demandée par le client (pour le secrétariat).
 */
class DemandeAvancee extends Notification
{
    public function __construct(public readonly Demande $demande, public readonly ?string $commentaire = null) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $d = $this->demande;
        $document = mb_strtolower($d->typeLabel());
        $pourLeClient = ! $notifiable->isStaff();

        [$sujet, $texte] = match (true) {
            ! $pourLeClient => ['Relecture demandée : demande #'.$d->id, $d->client->nom.' demande une relecture de son '.$document.'.'],
            $d->statut === Demande::STATUT_A_RELIRE => ['Votre '.$document.' est prêt à relire', 'Le secrétariat de Techné a préparé votre '.$document.'. Relisez-le, puis validez-le ou demandez une correction.'],
            $d->statut === Demande::STATUT_LIVRE => ['Votre '.$document.' est livré', 'Votre '.$document.' est livré.'],
            default => ['Votre '.$document.' est prêt', 'Votre '.$document.' est terminé.'],
        };

        $message = (new MailMessage)
            ->subject($sujet)
            ->greeting('Bonjour '.$notifiable->name.',')
            ->line($texte)
            ->when(filled($this->commentaire), fn (MailMessage $m) => $m->line('Commentaire : '.$this->commentaire));

        if ($pourLeClient && in_array($d->statut, [Demande::STATUT_TERMINE, Demande::STATUT_LIVRE], true) && ! $d->estPayee()) {
            $message->line('Le document complet se télécharge une fois payé, au comptoir ou en ligne.');
        }

        return $message
            ->action('Voir la demande', route('demandes.show', $d))
            ->salutation('e-CV · Techné');
    }
}
