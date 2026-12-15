<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Cv extends Model
{
    use HasFactory;

    /**
     * Nombre de modifications qu'un client peut faire lui-même sur un document.
     * Le secrétariat n'a pas de limite.
     */
    public const CLIENT_EDIT_LIMIT = 3;

    protected $fillable = [
        'nom',
        'prenom',
        'email',
        'telephone',
        'adresse',
        'photo',
        'objectif',
        'template',
    ];

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Modifications encore possibles pour le client lui-même.
     */
    public function clientEditsRemaining(): int
    {
        return max(0, self::CLIENT_EDIT_LIMIT - (int) $this->client_edits_count);
    }

    public function experiences()
    {
        return $this->hasMany(Experience::class);
    }

    public function educations()
    {
        return $this->hasMany(Education::class);
    }

    public function skills()
    {
        return $this->hasMany(Skill::class);
    }

    public function views()
    {
        return $this->hasMany(CvView::class);
    }
}
