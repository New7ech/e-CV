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
        'civilite',
        'prenom',
        'nom_famille',
        'date_naissance',
        'lieu_naissance',
        'nationalite',
        'adresse',
        'ville',
        'titre',
        'objectif',
    ];

    public const CIVILITES = ['M.', 'Mme', 'Mlle'];

    protected function casts(): array
    {
        return [
            'date_naissance' => 'date',
        ];
    }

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

    public function lettres()
    {
        return $this->hasMany(Lettre::class);
    }

    public function memoires()
    {
        return $this->hasMany(Memoire::class);
    }

    public function demandes()
    {
        return $this->hasMany(Demande::class);
    }

    public function historiques()
    {
        return $this->hasMany(Historique::class);
    }

    public function experiences()
    {
        return $this->hasMany(ClientExperience::class)->orderBy('position');
    }

    public function educations()
    {
        return $this->hasMany(ClientEducation::class)->orderBy('position');
    }

    public function skills()
    {
        return $this->hasMany(ClientSkill::class)->orderBy('position');
    }

    /**
     * Prénom pour un document. Une fiche créée au comptoir n'a que le nom complet.
     */
    public function prenomPourDocument(): string
    {
        return (string) $this->prenom;
    }

    /**
     * Nom de famille pour un document, ou le nom complet si la fiche n'est pas détaillée.
     */
    public function nomPourDocument(): string
    {
        if ($this->nom_famille) {
            return $this->nom_famille;
        }

        return $this->prenom ? '' : (string) $this->nom;
    }

    /**
     * La fiche a-t-elle déjà un parcours (expériences, formations ou compétences) ?
     */
    public function hasParcours(): bool
    {
        return $this->experiences()->exists()
            || $this->educations()->exists()
            || $this->skills()->exists();
    }

    /**
     * Valeurs de départ d'un nouveau CV, reprises de la fiche.
     */
    public function cvDefaults(): array
    {
        return [
            'prenom' => $this->prenomPourDocument(),
            'nom' => $this->nomPourDocument(),
            'email' => (string) ($this->email ?: $this->user?->email),
            'telephone' => (string) $this->telephone,
            'adresse' => trim(implode(', ', array_filter([$this->adresse, $this->ville]))),
            'objectif' => (string) $this->objectif,
            'titre' => (string) $this->titre,
            'langues' => '',
            'interets' => '',
            'experiences' => $this->experiences->map->only(['poste', 'entreprise', 'periode', 'description'])->values()->all(),
            'educations' => $this->educations->map->only(['diplome', 'etablissement', 'dates'])->values()->all(),
            'skills' => $this->skills->map->only(['nom', 'niveau'])->values()->all(),
        ];
    }

    /**
     * Nom de l'auteur pour une page de garde : NOM en capitales puis prénom(s),
     * comme sur les mémoires au Burkina ; le nom complet si la fiche n'est pas détaillée.
     */
    public function auteurPourMemoire(): string
    {
        if ($this->nom_famille) {
            return trim(mb_strtoupper($this->nom_famille).' '.$this->prenom);
        }

        return (string) $this->nom;
    }

    /**
     * Remplace le parcours de la fiche par les lignes données.
     *
     * @param  array{experiences?: array, educations?: array, skills?: array}  $rows
     */
    public function replaceParcours(array $rows): void
    {
        foreach (['experiences', 'educations', 'skills'] as $relation) {
            if (! array_key_exists($relation, $rows)) {
                continue;
            }

            $this->{$relation}()->delete();

            foreach (array_values($rows[$relation]) as $position => $row) {
                $this->{$relation}()->create($row + ['position' => $position]);
            }
        }

        $this->unsetRelation('experiences')->unsetRelation('educations')->unsetRelation('skills');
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
