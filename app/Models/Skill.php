<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Skill extends Model
{
    use HasFactory;

    protected $fillable = [
        'cv_id',
        'nom',
        'niveau',
    ];

    public function cv()
    {
        return $this->belongsTo(Cv::class);
    }

    /**
     * « Excel : avancé », ou seulement « Excel » si le niveau n'est pas indiqué.
     */
    public function libelle(): string
    {
        return implode(' : ', array_filter([trim((string) $this->nom), trim((string) $this->niveau)], fn ($v) => $v !== ''));
    }
}
