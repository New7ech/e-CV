<?php

namespace App\Models;

use App\Models\Concerns\HasClientEdits;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Cv extends Model
{
    use HasClientEdits, HasFactory;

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

    public function modele()
    {
        return $this->belongsTo(Modele::class);
    }

    public function demande()
    {
        return $this->hasOne(Demande::class);
    }

    public function lettres()
    {
        return $this->hasMany(Lettre::class);
    }

    /**
     * Nom du modèle tel qu'on l'affiche.
     */
    public function modeleLabel(): string
    {
        return $this->modele?->nom ?? ucfirst((string) $this->template);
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
