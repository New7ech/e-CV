<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Remarque du secrétariat sur une partie du mémoire, pour la relecture.
 * Le client la voit et peut la marquer comme traitée.
 */
class MemoireCommentaire extends Model
{
    protected $table = 'memoire_commentaires';

    protected $fillable = [
        'extrait',
        'texte',
    ];

    protected function casts(): array
    {
        return [
            'resolu_at' => 'datetime',
        ];
    }

    public function memoire()
    {
        return $this->belongsTo(Memoire::class);
    }

    public function partie()
    {
        return $this->belongsTo(MemoirePartie::class, 'partie_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function resoluPar()
    {
        return $this->belongsTo(User::class, 'resolu_par');
    }

    public function estResolu(): bool
    {
        return $this->resolu_at !== null;
    }

    /**
     * Ce que la page de rédaction reçoit.
     *
     * @return array<string, mixed>
     */
    public function pourEditeur(): array
    {
        return [
            'id' => $this->id,
            'partie_id' => $this->partie_id,
            'extrait' => $this->extrait,
            'texte' => $this->texte,
            'auteur' => $this->user?->name ?? 'Compte supprimé',
            'date' => $this->created_at?->format('d/m/Y H:i'),
            'resolu' => $this->estResolu(),
            'resolu_par' => $this->resoluPar?->name,
        ];
    }
}
