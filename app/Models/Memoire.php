<?php

namespace App\Models;

use App\Models\Concerns\HasClientEdits;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Mémoire de soutenance d'un client. Premier palier : les informations de
 * la page de garde et le plan des chapitres, d'où l'on tire un fichier Word
 * propre, au format du modèle choisi, à compléter.
 */
class Memoire extends Model
{
    use HasClientEdits;

    public const CLIENT_EDIT_LIMIT = Cv::CLIENT_EDIT_LIMIT;

    /**
     * Rôles proposés pour les membres du jury.
     */
    public const ROLES_JURY = ['Président', 'Rapporteur', 'Examinateur', 'Directeur', 'Codirecteur', 'Membre'];

    /**
     * Plan de départ : un chapitre par ligne, une section par ligne commençant par « - ».
     */
    public const PLAN_PAR_DEFAUT = "Cadre théorique et revue de la littérature\n"
        ."- Clarification des concepts\n"
        ."- Revue de la littérature\n"
        ."Matériel et méthodes\n"
        ."- Présentation de la zone d'étude\n"
        ."- Méthodologie de collecte et d'analyse des données\n"
        ."Résultats et discussion\n"
        ."- Présentation des résultats\n"
        .'- Discussion';

    protected $fillable = [
        'titre',
        'sous_titre',
        'auteur',
        'diplome',
        'ufr',
        'departement',
        'filiere',
        'specialite',
        'numero_ordre',
        'directeur',
        'directeur_grade',
        'codirecteur',
        'codirecteur_grade',
        'encadreur',
        'encadreur_grade',
        'date_soutenance',
        'annee_academique',
        'jury',
        'plan',
    ];

    protected function casts(): array
    {
        return [
            'date_soutenance' => 'date',
            'jury' => 'array',
        ];
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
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

    /**
     * Mise en forme du modèle choisi (ou celle par défaut si le modèle a été supprimé).
     *
     * @return array<string, mixed>
     */
    public function reglages(): array
    {
        return $this->modele?->reglagesMemoire() ?? Modele::REGLAGES_MEMOIRE_DEFAUT;
    }

    /**
     * Les chapitres et leurs sections, lus dans le plan saisi.
     *
     * @return list<array{titre: string, sections: list<string>}>
     */
    public function chapitres(): array
    {
        return self::parsePlan((string) $this->plan);
    }

    /**
     * @return list<array{titre: string, sections: list<string>}>
     */
    public static function parsePlan(string $plan): array
    {
        $chapitres = [];

        foreach (preg_split('/\R/u', $plan) as $ligne) {
            $ligne = trim($ligne);

            if ($ligne === '') {
                continue;
            }

            if (preg_match('/^[-–•*]\s*(.+)$/u', $ligne, $m)) {
                if ($chapitres === []) {
                    $chapitres[] = ['titre' => 'Chapitre à nommer', 'sections' => []];
                }
                $chapitres[array_key_last($chapitres)]['sections'][] = trim($m[1]);

                continue;
            }

            $chapitres[] = ['titre' => $ligne, 'sections' => []];
        }

        return $chapitres;
    }

    /**
     * Membres du jury renseignés (lignes vides retirées).
     *
     * @return list<array{role: string, nom: string, grade: string}>
     */
    public function membresJury(): array
    {
        return collect((array) $this->jury)
            ->filter(fn ($membre) => filled($membre['nom'] ?? null))
            ->map(fn ($membre) => [
                'role' => (string) ($membre['role'] ?? ''),
                'nom' => (string) $membre['nom'],
                'grade' => (string) ($membre['grade'] ?? ''),
            ])
            ->values()
            ->all();
    }

    /**
     * Année académique en cours : elle commence en octobre.
     */
    public static function anneeAcademiqueCourante(?Carbon $date = null): string
    {
        $date ??= now();
        $debut = $date->month >= 10 ? $date->year : $date->year - 1;

        return $debut.'-'.($debut + 1);
    }

    /**
     * Nom du fichier Word à télécharger.
     */
    public function nomFichier(): string
    {
        $slug = \Illuminate\Support\Str::slug($this->auteur) ?: 'client';

        return 'memoire-'.$slug.'.docx';
    }
}
