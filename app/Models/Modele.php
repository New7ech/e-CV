<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Un modèle de document (CV, lettre…) proposé dans la galerie.
 * L'administrateur gère la liste : nom, type, mise en page, aperçu, actif ou non.
 */
class Modele extends Model
{
    public const TYPE_CV = 'cv';

    public const TYPE_LETTRE = 'lettre';

    public const TYPE_MEMOIRE = 'memoire';

    /**
     * Types de documents proposés.
     */
    public const TYPES = [
        self::TYPE_CV => 'CV',
        self::TYPE_LETTRE => 'Lettre de motivation',
        self::TYPE_MEMOIRE => 'Mémoire',
    ];

    /**
     * Numérotation des titres d'un mémoire.
     */
    public const NUMEROTATIONS = [
        'romain' => 'Chapitre I, puis 1.1 et 1.1.1',
        'decimal' => '1, puis 1.1 et 1.1.1',
    ];

    /**
     * Mise en forme d'un modèle de mémoire : en-tête de la page de garde et
     * règles de présentation. Chaque modèle (établissement ou filière) peut
     * changer ces valeurs depuis l'administration ; une valeur absente
     * reprend celle-ci.
     */
    public const REGLAGES_MEMOIRE_DEFAUT = [
        'pays' => 'BURKINA FASO',
        'devise' => 'La Patrie ou la Mort, Nous vaincrons',
        'ministere' => 'Ministère de l\'Enseignement Supérieur, de la Recherche et de l\'Innovation',
        'universite' => 'Université Joseph KI-ZERBO',
        'police' => 'Times New Roman',
        'taille_police' => 12,
        'interligne' => 1.5,
        'marge_haut' => 2.5,
        'marge_bas' => 2.5,
        'marge_gauche' => 3.0,
        'marge_droite' => 2.5,
        'numerotation' => 'romain',
        'citations' => 'APA (7e édition)',
    ];

    /**
     * Dossier des fichiers de mise en page, par type de document.
     */
    private const VIEW_FOLDERS = [
        self::TYPE_CV => 'cv/templates',
        self::TYPE_LETTRE => 'letter/templates',
        self::TYPE_MEMOIRE => 'memoire/templates',
    ];

    protected $fillable = [
        'nom',
        'type_document',
        'vue',
        'description',
        'reglages',
        'actif',
        'ordre',
    ];

    protected function casts(): array
    {
        return [
            'actif' => 'boolean',
            'ordre' => 'integer',
            'reglages' => 'array',
        ];
    }

    /**
     * Mise en forme d'un modèle de mémoire, complétée par les valeurs par défaut.
     *
     * @return array<string, mixed>
     */
    public function reglagesMemoire(): array
    {
        return array_merge(
            self::REGLAGES_MEMOIRE_DEFAUT,
            array_filter((array) $this->reglages, fn ($value) => $value !== null && $value !== '')
        );
    }

    public function scopeActifs(Builder $query): Builder
    {
        return $query->where('actif', true);
    }

    public function scopeOfType(Builder $query, string $type): Builder
    {
        return $query->where('type_document', $type);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('ordre')->orderBy('nom');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type_document] ?? ucfirst($this->type_document);
    }

    /**
     * Nom Blade de la mise en page, par exemple « cv.templates.modern ».
     */
    public function viewName(): string
    {
        return self::viewNameFor($this->type_document, $this->vue);
    }

    public static function viewNameFor(string $type, string $vue): string
    {
        return str_replace('/', '.', self::VIEW_FOLDERS[$type] ?? $type).'.'.$vue;
    }

    /**
     * Mises en page disponibles pour un type, lues dans le dossier des vues :
     * un nouveau fichier de mise en page apparaît ici sans autre changement.
     *
     * @return list<string>
     */
    public static function availableViews(string $type): array
    {
        $folder = resource_path('views/'.(self::VIEW_FOLDERS[$type] ?? $type));

        if (! File::isDirectory($folder)) {
            return [];
        }

        return collect(File::files($folder))
            ->map(fn ($file) => Str::before($file->getFilename(), '.blade.php'))
            ->filter(fn ($name) => preg_match('/^[a-z0-9_-]+$/', $name))
            ->sort()
            ->values()
            ->all();
    }

    /**
     * Adresse de l'image d'aperçu : image livrée avec e-CV (public/images)
     * ou image envoyée par l'administrateur (disque public).
     */
    public function apercuUrl(): ?string
    {
        if (! $this->apercu) {
            return null;
        }

        if (Str::startsWith($this->apercu, 'images/')) {
            return File::exists(public_path($this->apercu)) ? asset($this->apercu) : null;
        }

        return Storage::disk('public')->url($this->apercu);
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

    public function isUsed(): bool
    {
        return $this->cvs()->exists()
            || $this->lettres()->exists()
            || $this->memoires()->exists()
            || $this->demandes()->exists();
    }
}
