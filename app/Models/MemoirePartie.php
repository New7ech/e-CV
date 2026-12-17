<?php

namespace App\Models;

use App\Support\Delta;
use Illuminate\Database\Eloquent\Model;

/**
 * Une partie du mémoire rédigée en ligne : pièce liminaire, introduction,
 * chapitre, conclusion ou annexes. Le texte est au format de l'éditeur
 * (une liste d'opérations JSON), voir App\Support\Delta.
 */
class MemoirePartie extends Model
{
    protected $table = 'memoire_parties';

    public const TYPE_CHAPITRE = 'chapitre';

    /**
     * Les parties, dans l'ordre du mémoire, avec leur titre affiché.
     * Les chapitres se placent entre l'introduction et la conclusion.
     */
    public const TYPES = [
        'dedicace' => 'Dédicace',
        'remerciements' => 'Remerciements',
        'sigles' => 'Sigles et abréviations',
        'resume' => 'Résumé',
        'abstract' => 'Abstract',
        'introduction' => 'Introduction générale',
        'chapitre' => 'Chapitre',
        'conclusion' => 'Conclusion générale',
        'annexes' => 'Annexes',
    ];

    public const LIMINAIRES = ['dedicace', 'remerciements', 'sigles', 'resume', 'abstract'];

    /**
     * Ce qu'on attend dans chaque partie, affiché quand elle est vide.
     */
    public const CONSIGNES = [
        'dedicace' => 'Texte de la dédicace.',
        'remerciements' => 'Vos remerciements : directeur de mémoire, encadreurs, membres du jury, famille…',
        'sigles' => 'SIGLE : signification, un sigle par ligne, par ordre alphabétique.',
        'resume' => 'Résumé du mémoire, suivi de quelques mots-clés.',
        'abstract' => 'Summary of the dissertation, followed by keywords.',
        'introduction' => 'Contexte et justification, problématique, objectifs, hypothèses, plan du mémoire.',
        'chapitre' => 'Introduction du chapitre, sections, conclusion du chapitre.',
        'conclusion' => 'Rappel de la problématique, principaux résultats, limites et perspectives.',
        'annexes' => 'Annexe 1 : questionnaire, guide d\'entretien, cartes, tableaux détaillés…',
    ];

    protected $fillable = [
        'type',
        'titre',
        'ordre',
    ];

    protected function casts(): array
    {
        return [
            'ordre' => 'integer',
            'mots' => 'integer',
            'version' => 'integer',
        ];
    }

    public function memoire()
    {
        return $this->belongsTo(Memoire::class);
    }

    public function commentaires()
    {
        return $this->hasMany(MemoireCommentaire::class, 'partie_id');
    }

    public function editor()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function isChapitre(): bool
    {
        return $this->type === self::TYPE_CHAPITRE;
    }

    public function isLiminaire(): bool
    {
        return in_array($this->type, self::LIMINAIRES, true);
    }

    /**
     * Rang de la partie dans le mémoire, pour les trier.
     */
    public function rang(): array
    {
        return [array_search($this->type, array_keys(self::TYPES), true), $this->ordre, $this->id];
    }

    /**
     * Les opérations de l'éditeur.
     *
     * @return list<array<string, mixed>>
     */
    public function ops(): array
    {
        $data = json_decode((string) $this->contenu, true);

        return is_array($data['ops'] ?? null) ? $data['ops'] : [];
    }

    public function setOps(array $ops): void
    {
        $this->contenu = json_encode(['ops' => $ops], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->mots = Delta::mots($ops);
    }

    public function estVide(): bool
    {
        return trim(Delta::texte($this->ops())) === '';
    }

    /**
     * Le titre affiché dans la liste des parties.
     */
    public function libelle(?int $numero = null): string
    {
        if (! $this->isChapitre()) {
            return self::TYPES[$this->type] ?? $this->type;
        }

        return 'Chapitre '.($numero ?? '').($this->titre ? ' : '.$this->titre : '');
    }
}
