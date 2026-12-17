<?php

namespace App\Models;

use App\Support\Bibliographie;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Une référence de la bibliographie d'un mémoire, saisie champ par champ.
 * Sa mise en forme (APA, IEEE) se fait à l'affichage : voir {@see Bibliographie}.
 */
class MemoireReference extends Model
{
    public const TYPES = [
        'ouvrage' => 'Ouvrage',
        'article' => 'Article de revue',
        'chapitre' => 'Chapitre d\'un ouvrage collectif',
        'these' => 'Mémoire ou thèse',
        'rapport' => 'Rapport, document officiel',
        'web' => 'Page web',
    ];

    /**
     * Les champs proposés pour chaque type, avec leur libellé dans le formulaire.
     * Auteurs, année et titre valent pour tous.
     */
    public const CHAMPS = [
        'ouvrage' => ['edition' => 'Édition (si ce n\'est pas la première)', 'editeur' => 'Maison d\'édition', 'lieu' => 'Lieu d\'édition', 'url' => 'DOI ou adresse web'],
        'article' => ['source' => 'Nom de la revue', 'volume' => 'Volume', 'numero' => 'Numéro', 'pages' => 'Pages (ex. 12-34)', 'url' => 'DOI ou adresse web'],
        'chapitre' => ['directeurs' => 'Directeurs de l\'ouvrage (ex. Kaboré, A. et Traoré, S.)', 'source' => 'Titre de l\'ouvrage', 'pages' => 'Pages du chapitre', 'editeur' => 'Maison d\'édition', 'lieu' => 'Lieu d\'édition', 'url' => 'DOI ou adresse web'],
        'these' => ['source' => 'Nature (ex. Mémoire de master, Thèse de doctorat)', 'editeur' => 'Université', 'lieu' => 'Ville', 'url' => 'Adresse web'],
        'rapport' => ['numero' => 'Numéro du rapport', 'editeur' => 'Organisme qui publie (s\'il n\'est pas l\'auteur)', 'lieu' => 'Lieu', 'url' => 'Adresse web'],
        'web' => ['source' => 'Nom du site', 'url' => 'Adresse web', 'consulte_le' => 'Consulté le'],
    ];

    protected $table = 'memoire_references';

    protected $fillable = [
        'type', 'auteurs', 'annee', 'titre', 'source', 'directeurs', 'edition',
        'volume', 'numero', 'pages', 'editeur', 'lieu', 'url', 'consulte_le',
    ];

    protected function casts(): array
    {
        return [
            'consulte_le' => 'date',
        ];
    }

    public function memoire(): BelongsTo
    {
        return $this->belongsTo(Memoire::class);
    }

    /**
     * Les auteurs, un par ligne, tels que saisis.
     *
     * @return list<string>
     */
    public function listeAuteurs(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/u', (string) $this->auteurs))));
    }
}
