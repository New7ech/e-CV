<?php

namespace App\Soutenance;

use App\Http\Controllers\MemoireRedactionController;
use App\Ia\Claude;
use App\Ia\IaIndisponible;
use App\Models\Memoire;
use App\Models\MemoirePartie;
use App\Support\Delta;

/**
 * Le plan de la présentation de soutenance, tiré du mémoire rédigé dans e-CV.
 *
 * Chaque diapositive est un tableau :
 *   ['type' => couverture|plan|section|contenu|figure|merci, 'titre', 'etiquette',
 *    'puces' => [...], 'image' => chemin, 'legende', 'notes', 'duree' (minutes)]
 *
 * - avecIa() : l'IA lit le mémoire et propose des diapositives courtes, avec le
 *   texte à dire dans les notes. Elle ne reprend que le contenu du mémoire.
 * - sansIa() : les titres de section du mémoire deviennent les diapositives et
 *   la première phrase de chaque paragraphe une puce ; le texte va dans les notes.
 *
 * Couverture, plan, figures et remerciements sont toujours construits ici,
 * à partir des données du mémoire.
 */
class PlanSoutenance
{
    private const MAX_PUCES = 5;

    private const MOTS_PAR_PUCE = 18;

    private const MOTS_PAR_MINUTE = 130;

    /** Le contenu lu dans le mémoire : introduction, chapitres, conclusion. */
    private array $blocs = [];

    public function __construct(private readonly Memoire $memoire)
    {
        $this->memoire->loadMissing('parties');
        $this->blocs = $this->lireMemoire();
    }

    public function sansIa(): array
    {
        $diapos = [$this->couverture(), $this->plan()];

        foreach ($this->blocs as $bloc) {
            if ($bloc['chapitre'] !== null) {
                $diapos[] = $this->section($bloc);
            }
            // Une section d'un seul paragraphe (chapeau, transition) se joint à la suivante.
            $report = [];
            $faites = 0;
            $sections = $bloc['sections'];
            foreach ($sections as $k => $section) {
                $paragraphes = array_merge($report, $section['paragraphes']);
                $derniere = $k === array_key_last($sections);
                if (count($paragraphes) < 2 && ! $derniere) {
                    $report = $paragraphes;

                    continue;
                }
                $report = [];
                if ($paragraphes === [] || $faites >= 6) {
                    continue;
                }
                $faites++;
                $puces = array_slice(array_map(fn ($p) => $this->raccourcir($p), $paragraphes), 0, self::MAX_PUCES);
                $diapos[] = $this->contenu(
                    self::casse($section['titre'] ?? $bloc['titre']),
                    $bloc['etiquette'],
                    $puces,
                    implode("\n\n", array_slice($paragraphes, 0, 6)),
                );
            }
            foreach (array_slice($bloc['figures'], 0, 1) as $figure) {
                $diapos[] = ['type' => 'figure', 'titre' => $figure['legende'] ?: $bloc['titre'], 'etiquette' => $bloc['etiquette'],
                    'image' => $figure['chemin'], 'legende' => $figure['legende'], 'notes' => 'Commentez la figure : ce qu\'elle montre et ce qu\'il faut en retenir.', 'duree' => 1];
            }
        }

        $diapos[] = $this->merci();

        return $diapos;
    }

    /**
     * @throws IaIndisponible si l'IA n'est pas configurée ou ne répond pas correctement
     */
    public function avecIa(): array
    {
        $reponse = Claude::ecrire($this->consigneSysteme(), $this->consigneMemoire(), 8000);
        $json = $this->extraireJson($reponse);
        $proposees = $json['diapositives'] ?? null;

        if (! is_array($proposees) || count($proposees) < 4) {
            throw new IaIndisponible('Le plan proposé par l\'IA est incomplet.');
        }

        $diapos = [$this->couverture(), $this->plan()];
        $figuresPosees = [];
        $chapitreCourant = null;

        foreach (array_slice($proposees, 0, 30) as $p) {
            if (! is_array($p)) {
                continue;
            }
            $type = ($p['type'] ?? 'contenu') === 'section' ? 'section' : 'contenu';
            $cle = $this->cleBloc($p['partie'] ?? null);

            // Les figures d'un chapitre se placent juste avant qu'on passe au suivant.
            if ($chapitreCourant !== null && $cle !== $chapitreCourant) {
                $this->poserFigure($diapos, $chapitreCourant, $figuresPosees);
            }
            $chapitreCourant = $cle;
            $bloc = $this->blocs[$cle] ?? null;

            if ($type === 'section') {
                if ($bloc && $bloc['chapitre'] !== null) {
                    $diapos[] = $this->section($bloc);
                }

                continue;
            }

            $puces = array_values(array_filter(array_map(fn ($x) => is_string($x) ? $this->raccourcir($x, 22) : null, (array) ($p['puces'] ?? []))));
            if (! $puces) {
                continue;
            }
            $diapos[] = $this->contenu(
                mb_substr(trim((string) ($p['titre'] ?? '')), 0, 120) ?: ($bloc['titre'] ?? 'Présentation'),
                $bloc['etiquette'] ?? '',
                array_slice($puces, 0, self::MAX_PUCES + 1),
                trim((string) ($p['notes'] ?? '')),
            );
        }
        if ($chapitreCourant !== null) {
            $this->poserFigure($diapos, $chapitreCourant, $figuresPosees);
        }

        $diapos[] = $this->merci();

        return $diapos;
    }

    // ------------------------------------------------------------------ Diapositives fixes

    private function couverture(): array
    {
        $m = $this->memoire;

        return [
            'type' => 'couverture',
            'titre' => $m->titre,
            'sous_titre' => $m->sous_titre,
            'etablissement' => implode('  ·  ', array_filter([$m->modele?->reglagesMemoire()['universite'] ?? null, $m->ufr, $m->departement])),
            'diplome' => $m->diplome,
            'auteur' => $m->auteur,
            'direction' => array_values(array_filter([
                $m->directeur ? ['Sous la direction de', trim($m->directeur.($m->directeur_grade ? ', '.$m->directeur_grade : ''))] : null,
                $m->codirecteur ? ['Codirection', trim($m->codirecteur.($m->codirecteur_grade ? ', '.$m->codirecteur_grade : ''))] : null,
            ])),
            'bas' => implode('  ·  ', array_filter([
                $m->date_soutenance ? 'Soutenance du '.$m->date_soutenance->locale('fr')->translatedFormat('j F Y') : null,
                $m->annee_academique ? 'Année académique '.$m->annee_academique : null,
            ])),
            'notes' => 'Saluez le jury (président, membres) et l\'assistance, puis présentez le thème et le directeur de mémoire.',
            'duree' => 0.5,
        ];
    }

    private function plan(): array
    {
        $elements = [];
        foreach ($this->blocs as $bloc) {
            $elements[] = $bloc['titre'];
        }

        return [
            'type' => 'plan',
            'titre' => 'Plan de la présentation',
            'puces' => array_slice($elements, 0, 8),
            'notes' => 'Annoncez le plan : '.implode(' ; ', $elements).'.',
            'duree' => 0.5,
        ];
    }

    private function section(array $bloc): array
    {
        return [
            'type' => 'section',
            'numero' => str_pad((string) $bloc['chapitre'], 2, '0', STR_PAD_LEFT),
            'etiquette' => 'Chapitre '.self::romain($bloc['chapitre']),
            'titre' => $bloc['titre'],
            'notes' => 'Annoncez le chapitre : '.$bloc['titre'].'.',
            'duree' => 0.25,
        ];
    }

    private function contenu(string $titre, string $etiquette, array $puces, string $notes): array
    {
        $duree = $notes !== '' ? round(min(2.5, max(1, str_word_count($notes) / self::MOTS_PAR_MINUTE)) * 2) / 2 : 1;

        return ['type' => 'contenu', 'titre' => $titre, 'etiquette' => $etiquette, 'puces' => $puces, 'notes' => $notes, 'duree' => $duree];
    }

    private function merci(): array
    {
        return [
            'type' => 'merci',
            'titre' => 'Merci de votre attention',
            'sous_titre' => 'Place aux questions et aux échanges avec le jury',
            'auteur' => $this->memoire->auteur,
            'notes' => 'Remerciez le jury et l\'assistance, puis invitez aux questions.',
            'duree' => 0.25,
        ];
    }

    private function poserFigure(array &$diapos, string $cle, array &$posees): void
    {
        if (isset($posees[$cle]) || empty($this->blocs[$cle]['figures'])) {
            return;
        }
        $posees[$cle] = true;
        $figure = $this->blocs[$cle]['figures'][0];
        $diapos[] = ['type' => 'figure', 'titre' => $figure['legende'] ?: $this->blocs[$cle]['titre'], 'etiquette' => $this->blocs[$cle]['etiquette'],
            'image' => $figure['chemin'], 'legende' => $figure['legende'], 'notes' => 'Commentez la figure : ce qu\'elle montre et ce qu\'il faut en retenir.', 'duree' => 1];
    }

    // ------------------------------------------------------------------ Lecture du mémoire

    /**
     * @return array<string, array{titre: string, etiquette: string, chapitre: ?int, sections: list<array>, figures: list<array>}>
     */
    private function lireMemoire(): array
    {
        $blocs = [];
        $numero = 0;

        foreach ($this->memoire->partiesOrdonnees() as $partie) {
            if (! in_array($partie->type, ['introduction', MemoirePartie::TYPE_CHAPITRE, 'conclusion'], true)) {
                continue;
            }
            if ($partie->type === MemoirePartie::TYPE_CHAPITRE) {
                $numero++;
                $cle = 'chapitre-'.$numero;
                $titre = self::casse((string) $partie->titre);
                $etiquette = 'Chapitre '.self::romain($numero).' · '.$titre;
                $chapitre = $numero;
            } else {
                $cle = $partie->type;
                $titre = $partie->type === 'introduction' ? 'Introduction' : 'Conclusion';
                $etiquette = $titre;
                $chapitre = null;
            }

            $sections = [];
            $courante = ['titre' => null, 'paragraphes' => []];
            $figures = [];
            $derniereImage = null;

            foreach (Delta::lignes($partie->ops()) as $ligne) {
                $texte = trim(implode('', array_map(fn ($m) => $m['texte'] ?? '', $ligne['morceaux'])));
                foreach ($ligne['morceaux'] as $m) {
                    if (isset($m['image'])) {
                        $derniereImage = MemoireRedactionController::cheminImage($this->memoire, $m['image']);
                    }
                }
                $attributs = $ligne['attributs'];

                if (($attributs['legende'] ?? null) === 'figure' && $derniereImage) {
                    $figures[] = ['chemin' => $derniereImage, 'legende' => $texte];
                    $derniereImage = null;

                    continue;
                }
                if ($texte === '' || isset($attributs['table']) || isset($attributs['legende'])) {
                    continue;
                }
                if (isset($attributs['header'])) {
                    if ($courante['paragraphes'] || $courante['titre']) {
                        $sections[] = $courante;
                    }
                    $courante = ['titre' => $texte, 'paragraphes' => []];

                    continue;
                }
                // Les textes d'exemple (« [Texte] ») d'un mémoire vide ne font pas de diapositive.
                if (preg_match('/^\[[^\]]*\]$/u', $texte)) {
                    continue;
                }
                $courante['paragraphes'][] = $texte;
            }
            if ($courante['paragraphes'] || $courante['titre']) {
                $sections[] = $courante;
            }
            if ($derniereImage && ! $figures) {
                $figures[] = ['chemin' => $derniereImage, 'legende' => ''];
            }

            $blocs[$cle] = ['titre' => $titre, 'etiquette' => $etiquette, 'chapitre' => $chapitre, 'sections' => $sections, 'figures' => $figures];
        }

        return $blocs;
    }

    private function cleBloc(mixed $partie): string
    {
        if (is_int($partie) || (is_string($partie) && ctype_digit($partie))) {
            $cle = 'chapitre-'.(int) $partie;
        } else {
            $cle = mb_strtolower(trim((string) $partie));
        }

        return isset($this->blocs[$cle]) ? $cle : (array_key_first($this->blocs) ?? 'introduction');
    }

    /**
     * Première phrase d'un paragraphe, limitée à quelques mots, pour une puce lisible.
     */
    private function raccourcir(string $texte, int $maxMots = self::MOTS_PAR_PUCE): string
    {
        $texte = trim(preg_replace('/\s+/u', ' ', $texte));
        $phrase = preg_split('/(?<=[.!?;])\s+(?=\p{Lu})/u', $texte)[0] ?? $texte;
        $phrase = rtrim($phrase, ' .;:');
        $mots = preg_split('/\s+/u', $phrase);

        return count($mots) > $maxMots ? implode(' ', array_slice($mots, 0, $maxMots)).'…' : $phrase;
    }

    /**
     * Un titre tout en majuscules devient « Phrase normale » (plus lisible sur une diapositive).
     */
    public static function casse(string $titre): string
    {
        $titre = trim(preg_replace('/^(\d+(\.\d+)*\.?|[IVX]+\.|[A-Z]\.)\s+/u', '', trim($titre)));
        if ($titre !== '' && mb_strtoupper($titre) === $titre && preg_match('/\p{L}{4}/u', $titre)) {
            $titre = mb_strtoupper(mb_substr($titre, 0, 1)).mb_strtolower(mb_substr($titre, 1));
        }

        return $titre;
    }

    public static function romain(int $n): string
    {
        $valeurs = [10 => 'X', 9 => 'IX', 5 => 'V', 4 => 'IV', 1 => 'I'];
        $r = '';
        foreach ($valeurs as $v => $s) {
            while ($n >= $v) {
                $r .= $s;
                $n -= $v;
            }
        }

        return $r;
    }

    // ------------------------------------------------------------------ IA

    private function consigneSysteme(): string
    {
        return <<<'TXT'
Tu prépares la présentation de soutenance d'un mémoire universitaire (Burkina Faso), à partir du texte du mémoire.

Règles absolues :
- N'utilise que le contenu du mémoire : aucun chiffre, résultat, auteur ou citation qui n'y figure pas.
- 12 à 18 diapositives de contenu pour une soutenance de 15 à 20 minutes.
- Ordre : introduction (contexte, problématique, objectifs, hypothèses), puis chaque chapitre (une diapositive de type "section" pour l'ouvrir, puis ses diapositives de contenu), puis la conclusion (résultats clés, recommandations, perspectives).
- Chaque diapositive de contenu : un titre court (8 mots maximum), 3 à 5 puces de 12 mots maximum, sans phrase complète.
- Les notes contiennent le texte que l'étudiant dit pendant la diapositive, en phrases simples (60 à 150 mots).
- "partie" vaut "introduction", "conclusion" ou le numéro du chapitre (1, 2, 3…).

Réponds uniquement avec du JSON valide, sans texte autour :
{"diapositives": [{"type": "contenu" | "section", "partie": "introduction" | 1 | "conclusion", "titre": "…", "puces": ["…"], "notes": "…"}]}
TXT;
    }

    private function consigneMemoire(): string
    {
        $m = $this->memoire;
        $lignes = ['Thème : '.$m->titre, 'Diplôme : '.$m->diplome, ''];
        foreach ($this->blocs as $cle => $bloc) {
            $lignes[] = '### '.($bloc['chapitre'] ? 'Chapitre '.$bloc['chapitre'].' : ' : '').$bloc['titre'].' ['.($bloc['chapitre'] ?? $cle).']';
            foreach ($bloc['sections'] as $section) {
                if ($section['titre']) {
                    $lignes[] = '## '.$section['titre'];
                }
                foreach ($section['paragraphes'] as $p) {
                    $lignes[] = $p;
                }
            }
            $lignes[] = '';
        }

        return mb_substr(implode("\n", $lignes), 0, 90000);
    }

    private function extraireJson(string $texte): array
    {
        $debut = strpos($texte, '{');
        $fin = strrpos($texte, '}');
        if ($debut === false || $fin === false) {
            throw new IaIndisponible('La réponse de l\'IA n\'est pas lisible.');
        }
        $donnees = json_decode(substr($texte, $debut, $fin - $debut + 1), true);
        if (! is_array($donnees)) {
            throw new IaIndisponible('La réponse de l\'IA n\'est pas lisible.');
        }

        return $donnees;
    }
}
