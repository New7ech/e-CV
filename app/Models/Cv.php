<?php

namespace App\Models;

use App\Models\Concerns\HasClientEdits;
use App\Support\CvRubriques;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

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
        'titre',
        'langues',
        'interets',
    ];

    protected $casts = [
        'rubriques' => 'array',
        'rubriques_actives' => 'array',
    ];

    /** La photo disparaît du disque avec le CV. */
    protected static function booted(): void
    {
        static::deleted(function (Cv $cv) {
            if ($cv->photo) {
                Storage::disk('public')->delete($cv->photo);
            }
        });
    }

    /**
     * Découpe un texte saisi « une ligne par élément » en liste, sans les lignes vides.
     *
     * @return list<string>
     */
    public static function lignes(?string $texte): array
    {
        return array_values(array_filter(
            array_map('trim', preg_split('/\R/u', (string) $texte)),
            fn ($ligne) => $ligne !== ''
        ));
    }

    /**
     * Les langues saisies « Français : courant », une par ligne.
     *
     * @return list<array{nom: string, niveau: string}>
     */
    public function languesListe(): array
    {
        return array_map(function ($ligne) {
            [$nom, $niveau] = array_pad(array_map('trim', explode(':', $ligne, 2)), 2, '');

            return ['nom' => $nom, 'niveau' => $niveau];
        }, self::lignes($this->langues));
    }

    /**
     * @return list<string>
     */
    public function interetsListe(): array
    {
        return self::lignes($this->interets);
    }

    /**
     * Rubriques cochées pour paraître sur le CV ; sans choix enregistré, les rubriques habituelles.
     *
     * @return list<string>
     */
    public function rubriquesCochees(): array
    {
        return $this->rubriques_actives ?? array_keys(CvRubriques::HABITUELLES);
    }

    public function affiche(string $cle): bool
    {
        return in_array($cle, $this->rubriquesCochees(), true);
    }

    /**
     * Éléments d'une nouvelle rubrique en liste (stages, certifications…), sans les vides.
     *
     * @return list<array{titre: string, lieu: string, date: string, details: string}>
     */
    public function elements(string $cle): array
    {
        return array_values(array_filter((array) ($this->rubriques[$cle] ?? []), fn ($e) => filled($e['titre'] ?? null)));
    }

    /**
     * Lignes des informations personnelles (« Nationalité : burkinabè »…).
     *
     * @return list<string>
     */
    public function infosListe(): array
    {
        $lignes = [];
        foreach (CvRubriques::INFOS as $cle => $libelle) {
            $valeur = trim((string) ($this->rubriques['infos'][$cle] ?? ''));
            if ($valeur !== '') {
                $lignes[] = ($cle === 'naissance' ? 'Né(e) le' : $libelle.' :').' '.$valeur;
            }
        }

        return $lignes;
    }

    /**
     * Logiciels saisis « Excel : avancé », un par ligne.
     *
     * @return list<array{nom: string, niveau: string}>
     */
    public function logicielsListe(): array
    {
        return array_map(function ($ligne) {
            [$nom, $niveau] = array_pad(array_map('trim', explode(':', $ligne, 2)), 2, '');

            return ['nom' => $nom, 'niveau' => $niveau];
        }, self::lignes($this->rubriques['logiciels'] ?? null));
    }

    /** @return list<string> */
    public function qualitesListe(): array
    {
        return self::lignes($this->rubriques['qualites'] ?? null);
    }

    /**
     * Le CV tel qu'il doit paraître : les rubriques habituelles décochées sont vidées.
     * Sert à tous les modèles (PDF et Word) ; rien n'est enregistré.
     */
    public function avecChoix(): self
    {
        $this->loadMissing('experiences', 'educations', 'skills');
        $cv = clone $this;
        foreach (['profil' => 'objectif', 'langues' => 'langues', 'interets' => 'interets'] as $cle => $champ) {
            if (! $cv->affiche($cle)) {
                $cv->setAttribute($champ, null);
            }
        }
        foreach (['experiences' => 'experiences', 'formation' => 'educations', 'competences' => 'skills'] as $cle => $relation) {
            if (! $cv->affiche($cle)) {
                $cv->setRelation($relation, collect());
            }
        }

        return $cv;
    }

    /**
     * Chemin de la photo sur le disque, ou null s'il n'y en a pas.
     */
    public function photoPath(): ?string
    {
        return $this->photo ? Storage::disk('public')->path($this->photo) : null;
    }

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
