<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Historique simple : qui a fait quoi, et quand.
 */
class Historique extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'action',
        'details',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function sujet()
    {
        return $this->morphTo();
    }

    /**
     * Note une action dans l'historique.
     */
    public static function log(?User $user, string $action, ?string $details = null, ?Client $client = null, ?Model $sujet = null): self
    {
        $entry = new self(['action' => $action, 'details' => $details]);
        $entry->user()->associate($user);
        $entry->client()->associate($client);

        if ($sujet) {
            $entry->sujet()->associate($sujet);
        }

        $entry->save();

        return $entry;
    }

    /**
     * Qui a fait l'action, tel qu'on l'affiche.
     */
    public function auteur(): string
    {
        if (! $this->user) {
            return match ($this->action) {
                'paiement.reussi', 'paiement.echoue' => 'Service de paiement',
                'compte.supprime' => 'Client',
                default => 'Compte supprimé',
            };
        }

        return $this->user->name.' ('.$this->user->roleLabel().')';
    }
}
