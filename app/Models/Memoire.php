<?php

namespace App\Models;

use App\Models\Concerns\HasClientEdits;
use App\Support\Delta;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Mémoire de soutenance d'un client : les informations de la page de garde,
 * le plan des chapitres, puis le texte rédigé en ligne partie par partie
 * (voir MemoirePartie). Le fichier Word sort au format du modèle choisi.
 */
class Memoire extends Model
{
    use HasClientEdits;

    public const CLIENT_EDIT_LIMIT = Cv::CLIENT_EDIT_LIMIT;

    /**
     * Une modification du client reste ouverte tant qu'il écrit, et se
     * ferme après ce nombre de minutes sans enregistrement.
     */
    public const SESSION_CLIENT_MINUTES = 120;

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
            'redaction_client_jusqua' => 'datetime',
            'redaction_client_ecrit' => 'boolean',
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

    public function parties()
    {
        return $this->hasMany(MemoirePartie::class);
    }

    public function references()
    {
        return $this->hasMany(MemoireReference::class);
    }

    public function commentaires()
    {
        return $this->hasMany(MemoireCommentaire::class);
    }

    /**
     * Les parties dans l'ordre du mémoire.
     *
     * @return Collection<int, MemoirePartie>
     */
    public function partiesOrdonnees(): Collection
    {
        return $this->parties->sortBy(fn (MemoirePartie $partie) => $partie->rang())->values();
    }

    /**
     * Les chapitres rédigés, dans l'ordre.
     *
     * @return Collection<int, MemoirePartie>
     */
    public function chapitresRediges(): Collection
    {
        return $this->partiesOrdonnees()->filter->isChapitre()->values();
    }

    public function redactionCommencee(): bool
    {
        return $this->parties()->exists();
    }

    /**
     * Crée les parties à rédiger la première fois qu'on ouvre la rédaction :
     * les pièces liminaires, l'introduction, un chapitre par chapitre du plan
     * (avec ses sections comme titres), la conclusion et les annexes.
     */
    public function preparerRedaction(): void
    {
        DB::transaction(function () {
            if ($this->parties()->lockForUpdate()->exists()) {
                return;
            }

            $chapitres = $this->chapitres() ?: [['titre' => 'Premier chapitre', 'sections' => []]];

            foreach (array_keys(MemoirePartie::TYPES) as $type) {
                if ($type === MemoirePartie::TYPE_CHAPITRE) {
                    foreach ($chapitres as $i => $chapitre) {
                        $partie = new MemoirePartie(['type' => $type, 'titre' => $chapitre['titre'], 'ordre' => $i + 1]);
                        $partie->setOps(Delta::depuisSections($chapitre['sections']));
                        $this->parties()->save($partie);
                    }

                    continue;
                }

                $partie = new MemoirePartie(['type' => $type, 'ordre' => 0]);
                $partie->setOps([['insert' => "\n"]]);
                $this->parties()->save($partie);
            }
        });

        $this->unsetRelation('parties');
    }

    /**
     * Le client a-t-il une modification ouverte en ce moment ?
     */
    public function sessionClientActive(): bool
    {
        return $this->redaction_client_jusqua !== null && $this->redaction_client_jusqua->isFuture();
    }

    /**
     * Garde la modification du client ouverte pour la durée prévue.
     */
    public function prolongerSessionClient(): void
    {
        $this->redaction_client_jusqua = now()->addMinutes(self::SESSION_CLIENT_MINUTES);
    }

    /**
     * Le client vient de changer quelque chose pendant sa modification ouverte.
     * Elle ne compte qu'à ce moment-là, et une seule fois : ouvrir une
     * modification puis repartir sans rien écrire ne coûte rien.
     *
     * @return bool vrai si la modification vient d'être comptée
     */
    public function noterEcritureClient(): bool
    {
        $this->prolongerSessionClient();

        // Mise à jour atomique : deux enregistrements simultanés ne comptent qu'une fois.
        $compte = static::whereKey($this->getKey())
            ->where('redaction_client_ecrit', false)
            ->update([
                'redaction_client_ecrit' => true,
                'client_edits_count' => DB::raw('client_edits_count + 1'),
            ]) === 1;

        $this->refresh();
        $this->prolongerSessionClient();

        return $compte;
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
