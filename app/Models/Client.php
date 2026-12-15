<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Client extends Model
{
    use HasFactory;

    protected $fillable = [
        'nom',
        'telephone',
        'email',
    ];

    /**
     * Le compte en ligne du client, s'il en a un.
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * La personne du secrétariat qui a créé la fiche (fiche au comptoir).
     */
    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function cvs()
    {
        return $this->hasMany(Cv::class);
    }

    public function hasAccount(): bool
    {
        return $this->user_id !== null;
    }

    /**
     * Recherche par nom, téléphone ou e-mail.
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $like = '%'.$term.'%';

        return $query->where(function (Builder $q) use ($like) {
            $q->where('nom', 'like', $like)
                ->orWhere('telephone', 'like', $like)
                ->orWhere('email', 'like', $like);
        });
    }
}
