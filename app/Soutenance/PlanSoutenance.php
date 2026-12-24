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

    /**
     * @param  array{duree?: int, consignes?: string, rapport_exemple?: string}  $options
     */
    public function __construct(private readonly Memoire $memoire, private readonly array $options = [])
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
        $reponse = Claude::ecrire($this->consigneSysteme(), $this->consigneMemoire().$this->consignesEnPlus(), 9000, 180);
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
        [$min, $max] = $this->nombreDiapositives();

        return <<<TXT
Tu prépares la présentation de soutenance d'un mémoire universitaire (Burkina Faso), à partir du texte du mémoire de l'étudiant.

Fond :
- N'utilise que le contenu du mémoire : aucun chiffre, résultat, auteur ou citation qui n'y figure pas.
- {$min} à {$max} diapositives de contenu pour une soutenance d'environ {$this->duree()} minutes.
- Ordre : introduction (contexte, problématique, objectifs, hypothèses), puis chaque chapitre (une diapositive de type "section" pour l'ouvrir, puis ses diapositives de contenu), puis la conclusion (résultats clés, recommandations, perspectives).
- Chaque diapositive de contenu : un titre court, 2 à 5 puces sans phrase complète. Fais varier le nombre de puces d'une diapositive à l'autre.
- "partie" vaut "introduction", "conclusion" ou le numéro du chapitre (1, 2, 3…).

{$this->regleStyle()}

Réponds uniquement avec du JSON valide, sans texte autour :
{"diapositives": [{"type": "contenu" | "section", "partie": "introduction" | 1 | "conclusion", "titre": "…", "puces": ["…"], "notes": "…"}]}
TXT;
    }

    /**
     * Règles pour un texte qui sonne comme l'étudiant et non comme une machine,
     * avec une manière d'écrire tirée au hasard pour que deux soutenances diffèrent.
     */
    private function regleStyle(): string
    {
        $titres = [
            'Titres sous forme de courtes affirmations qui disent ce que la diapositive montre (ex. « Les PME dépendent du carburant »).',
            'Titres nominaux, sobres et académiques (ex. « Dépendance des PME au carburant »).',
            'Titres mêlant quelques questions de recherche et des titres nominaux, sans excès de questions.',
            'Titres courts reprenant les mots exacts des intitulés du mémoire quand ils sont clairs.',
        ];
        $puces = [
            'Puces très brèves (3 à 7 mots), comme des mots-clés.',
            'Puces de longueur moyenne (6 à 12 mots).',
            'Puces de longueur variable : certaines très courtes, d\'autres plus explicatives.',
        ];
        $notes = [
            'Notes au « nous » de modestie, ton posé, phrases courtes.',
            'Notes au « je », ton direct et simple, comme on parle à un jury.',
            'Notes alternant « nous » et tournures impersonnelles, ton sobre.',
        ];

        return 'Style (important) :'
            ."\n- ".$titres[array_rand($titres)]
            ."\n- ".$puces[array_rand($puces)]
            ."\n- ".$notes[array_rand($notes)]
            ."\n- Écris comme un étudiant burkinabè qui présente son propre travail : vocabulaire du mémoire, termes de sa discipline, exemples et noms de son terrain."
            ."\n- Interdits : emojis, tiret long (—), points d'exclamation, formules creuses (« plongeons », « au cœur de », « crucial », « essentiel », « il est important de noter », « en somme », « véritable levier », « révolutionnaire », « dans un monde où »), triades systématiques, titres avec deux-points accrocheurs, conclusions grandiloquentes."
            ."\n- Les notes (60 à 150 mots par diapositive) sont le texte que l'étudiant dit à l'oral : phrases simples, enchaînements naturels et variés d'une diapositive à l'autre, sans répéter le texte des puces mot pour mot."
            ."\n- Ne commence pas toutes les notes de la même façon et ne termine pas chaque diapositive par une phrase de transition.";
    }

    private function duree(): int
    {
        return max(8, min(40, (int) ($this->options['duree'] ?? 15)));
    }

    /** @return array{0: int, 1: int} */
    private function nombreDiapositives(): array
    {
        $d = $this->duree();

        return [max(6, (int) round($d * 0.7)), max(8, (int) round($d * 1.05))];
    }

    private function consignesEnPlus(): string
    {
        $x = '';
        $consignes = trim((string) ($this->options['consignes'] ?? ''));
        if ($consignes !== '') {
            $x .= "\n\nConsignes du secrétariat ou de l'étudiant (à respecter si elles ne contredisent pas les règles) :\n".mb_substr($consignes, 0, 1500);
        }
        $rapport = trim((string) ($this->options['rapport_exemple'] ?? ''));
        if ($rapport !== '') {
            $x .= "\n\nRapport d'un camarade, fourni comme exemple du niveau de résumé attendu (n'en reprends ni le contenu, ni les phrases, ni les noms) :\n".mb_substr($rapport, 0, 15000);
        }

        return $x;
    }

    /**
     * Présentation construite sur le design d'un PowerPoint modèle : l'IA choisit
     * une diapositive du modèle pour chaque nouvelle diapositive et réécrit toutes
     * ses zones de texte avec le contenu du mémoire.
     *
     * @return list<array{modele: int, textes: array, notes: string, image: ?string, duree: float}>
     *
     * @throws IaIndisponible
     */
    public function avecModele(ModelePptx $modele): array
    {
        [$min, $max] = $this->nombreDiapositives();
        $m = $this->memoire;
        $figures = [];
        foreach ($this->blocs as $cle => $bloc) {
            foreach (array_slice($bloc['figures'], 0, 2) as $i => $f) {
                $figures[$cle.'#'.$i] = $f;
            }
        }
        $listeFigures = $figures
            ? implode("\n", array_map(fn ($id, $f) => '- '.$id.' : '.($f['legende'] ?: 'figure sans légende'), array_keys($figures), $figures))
            : '(aucune)';
        $couverture = $this->couverture();
        $direction = implode(' ; ', array_map(fn ($d) => $d[0].' : '.$d[1], $couverture['direction']));
        $modeleTexte = $modele->description();
        $nbModele = $modele->nombre();

        $systeme = <<<TXT
Tu prépares la présentation de soutenance d'un mémoire universitaire (Burkina Faso). L'étudiant fournit le PowerPoint d'un camarade comme modèle : il faut garder son design et sa façon de présenter, mais tout le texte doit venir du nouveau mémoire.

Le modèle est décrit diapositive par diapositive : chaque zone de texte a un identifiant (z1, z2… pour les formes, t1, t2… pour les cellules de tableau), son nombre de paragraphes, sa longueur et son texte actuel.

Comment faire :
- Choisis pour chaque nouvelle diapositive le numéro de la diapositive du modèle dont la mise en page convient (couverture, plan, ouverture de partie, diapositive à trois colonnes, tableau, schéma, figure, remerciements…). Tu peux réutiliser une même diapositive du modèle plusieurs fois et en laisser de côté.
- Donne un nouveau texte pour CHAQUE zone listée de la diapositive choisie. Une chaîne = un paragraphe ; une liste = plusieurs paragraphes (même rôle que les paragraphes d'origine : titre de carte puis puces, etc.). Chaîne vide = la zone est retirée.
- Respecte la longueur d'origine de chaque zone (pas plus de 120 % du nombre de caractères indiqué), sinon le texte débordera.
- Les intitulés fixes (« THÈME », « Présenté par », « Sous la direction de », « Plan », « Merci de votre attention »…) peuvent être gardés tels quels. Les noms de l'établissement sont à adapter à ceux du nouveau mémoire.
- N'écris jamais le nom du camarade, son thème, ses données, ses auteurs ou ses phrases : la présentation doit être entièrement celle du nouvel étudiant.
- {$min} à {$max} diapositives au total pour environ {$this->duree()} minutes, dans l'ordre : couverture, plan, introduction, chapitres, conclusion, remerciements.
- "figure" : identifiant d'une figure du nouveau mémoire à placer à la place de l'image de la diapositive modèle, ou null.
- N'utilise que le contenu du mémoire : aucun chiffre, résultat, auteur ou citation qui n'y figure pas.

{$this->regleStyle()}

Réponds uniquement avec du JSON valide, sans texte autour :
{"diapositives": [{"modele": 3, "textes": {"z1": "…", "z2": ["…", "…"], "t1": "…"}, "figure": null, "notes": "…"}]}
TXT;

        $consigne = "## Nouveau mémoire\nAuteur : {$m->auteur}\nThème : {$m->titre}\n"
            .($m->sous_titre ? "Sous-titre : {$m->sous_titre}\n" : '')
            ."Diplôme : {$m->diplome}\nÉtablissement : {$couverture['etablissement']}\nDirection : {$direction}\n"
            .($couverture['bas'] ? "Date / année : {$couverture['bas']}\n" : '')
            ."Figures disponibles :\n{$listeFigures}\n\n"
            .$this->consigneMemoire()
            ."\n\n## PowerPoint modèle ({$nbModele} diapositives)\n".$modeleTexte
            .$this->consignesEnPlus();

        $json = $this->extraireJson(Claude::ecrire($systeme, $consigne, 16000, 300));
        $proposees = $json['diapositives'] ?? null;
        if (! is_array($proposees) || count($proposees) < 4) {
            throw new IaIndisponible('Le plan proposé par l\'IA est incomplet.');
        }

        $diapos = [];
        foreach (array_slice($proposees, 0, 40) as $p) {
            $numero = (int) ($p['modele'] ?? 0);
            if (! is_array($p) || $numero < 1 || $numero > $nbModele) {
                continue;
            }
            $permises = array_flip($modele->zonesModifiables($numero));
            $textes = array_intersect_key(is_array($p['textes'] ?? null) ? $p['textes'] : [], $permises);
            $notes = trim((string) ($p['notes'] ?? ''));
            $diapos[] = [
                'modele' => $numero,
                'textes' => $textes,
                'notes' => $notes,
                'image' => isset($p['figure'], $figures[$p['figure']]) ? $figures[$p['figure']]['chemin'] : null,
                'duree' => $notes !== '' ? round(min(2.5, max(0.5, str_word_count($notes) / self::MOTS_PAR_MINUTE)) * 2) / 2 : 1,
            ];
        }
        if (count($diapos) < 4) {
            throw new IaIndisponible('Le plan proposé par l\'IA ne correspond pas au modèle.');
        }

        return $diapos;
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
