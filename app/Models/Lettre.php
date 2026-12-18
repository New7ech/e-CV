<?php

namespace App\Models;

use App\Models\Concerns\HasClientEdits;
use Illuminate\Database\Eloquent\Model;

/**
 * Lettre de motivation enregistrée, liée à un client et éventuellement à un CV.
 */
class Lettre extends Model
{
    use HasClientEdits;

    public const CLIENT_EDIT_LIMIT = Cv::CLIENT_EDIT_LIMIT;

    protected $fillable = [
        'nom_complet',
        'email',
        'telephone',
        'adresse',
        'ville',
        'entreprise',
        'destinataire',
        'poste',
        'offre',
        'corps',
    ];

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function cv()
    {
        return $this->belongsTo(Cv::class);
    }

    public function modele()
    {
        return $this->belongsTo(Modele::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function demande()
    {
        return $this->hasOne(Demande::class);
    }
}
