<?php

namespace App\Soutenance;

use Random\Engine\Mt19937;
use Random\Randomizer;
use RuntimeException;
use ZipArchive;

/**
 * Écrit le PowerPoint de soutenance « à partir de zéro » (sans modèle), sans
 * bibliothèque externe : une diapositive XML par élément du plan, avec ses notes.
 *
 * Pour que deux soutenances ne se ressemblent pas, chaque génération tire au
 * hasard un design : couleurs, polices, mise en page de la couverture, des
 * chapitres et des diapositives de contenu, forme des pastilles, transition.
 *
 * Format 16:9 (33,867 × 19,05 cm). Mesures en pouces, converties en EMU.
 */
class SoutenancePptx
{
    private const EMU = 914400;

    private const LARGEUR = 13.333;

    private const HAUTEUR = 7.5;

    private const GABARIT = 'resources/pptx/gabarit-soutenance.pptx';

    /** [fond sombre, accent, teinte pâle, texte clair secondaire] */
    private const PALETTES = [
        ['14213D', 'C9A227', 'EEF1F6', 'C9D1DE'],
        ['1F4D3A', 'D4A24C', 'EDF3EE', 'C5D6CB'],
        ['6D1F2E', 'D08C3B', 'F6EEEF', 'E3C9CD'],
        ['0F4C5C', 'E36F4C', 'EAF3F5', 'BFD7DD'],
        ['2E3440', 'E07A1F', 'EFF1F4', 'C8CDD6'],
        ['2B2D6E', '2BB3A3', 'EEEEF8', 'C9CAE6'],
        ['4A3426', '6E9C3F', 'F3EFEA', 'DCCFC4'],
        ['133B5C', 'E8B04B', 'EAF0F6', 'BCCCDC'],
    ];

    /** [police des titres, police du texte] */
    private const POLICES = [
        ['Cambria', 'Calibri'],
        ['Georgia', 'Arial'],
        ['Century Schoolbook', 'Calibri'],
        ['Bookman Old Style', 'Arial'],
        ['Times New Roman', 'Calibri'],
        ['Calibri', 'Calibri'],
        ['Arial', 'Arial'],
    ];

    private array $s;

    private int $idForme = 2;

    /** @var array<string, string> */
    private array $fichiers = [];

    private int $numeroMedia = 0;

    public function __construct(
        private readonly array $diapos,
        private readonly string $pied = '',
        ?int $graine = null,
        private readonly string $auteur = '',
    ) {
        $hasard = new Randomizer(new Mt19937($graine ?? random_int(1, PHP_INT_MAX)));
        $choisir = fn (array $liste) => $liste[$hasard->getInt(0, count($liste) - 1)];
        [$sombre, $accent, $pale, $doux] = $choisir(self::PALETTES);
        [$titre, $corps] = $choisir(self::POLICES);

        $this->s = [
            'sombre' => $sombre, 'accent' => $accent, 'pale' => $pale, 'doux' => $doux,
            'texte' => '1E2228', 'gris' => '5E6670',
            'titre' => $titre, 'corps' => $corps,
            'couverture' => $choisir(['cadre', 'bande', 'haut']),
            'contenu' => $choisir(['cartes', 'liste', 'colonne']),
            'section' => $choisir(['numero', 'centre', 'moitie']),
            'pastille' => $choisir(['ellipse', 'roundRect', 'rect']),
            'transition' => $choisir(['fade', 'push', 'wipe', 'aucune']),
            'majuscules' => $hasard->getInt(0, 1) === 1,
        ];
    }

    /** Le design tiré pour cette génération (utile aux tests). */
    public function style(): array
    {
        return $this->s;
    }

    public function enregistrer(string $chemin): string
    {
        $source = new ZipArchive;
        if ($source->open(base_path(self::GABARIT)) !== true) {
            throw new RuntimeException('Gabarit PowerPoint introuvable.');
        }
        $parts = [];
        for ($i = 0; $i < $source->numFiles; $i++) {
            $nom = $source->getNameIndex($i);
            if (! preg_match('#^ppt/(slides|notesSlides)/#', $nom)) {
                $parts[$nom] = $source->getFromIndex($i);
            }
        }
        $source->close();

        $total = count($this->diapos);
        $idsDiapos = $relsPres = $types = '';
        foreach (array_values($this->diapos) as $i => $diapo) {
            $n = $i + 1;
            $this->idForme = 2;
            $relsDiapo = [];
            $parts["ppt/slides/slide{$n}.xml"] = $this->diapositive($diapo, $n, $total, $relsDiapo);
            $parts["ppt/slides/_rels/slide{$n}.xml.rels"] = $this->rels(array_merge([
                ['rId1', 'slideLayout', '../slideLayouts/slideLayout1.xml'],
                ['rId2', 'notesSlide', "../notesSlides/notesSlide{$n}.xml"],
            ], $relsDiapo));
            $parts["ppt/notesSlides/notesSlide{$n}.xml"] = NotesXml::diapositive((string) ($diapo['notes'] ?? ''), (float) ($diapo['duree'] ?? 1));
            $parts["ppt/notesSlides/_rels/notesSlide{$n}.xml.rels"] = $this->rels([
                ['rId1', 'notesMaster', '../notesMasters/notesMaster1.xml'],
                ['rId2', 'slide', "../slides/slide{$n}.xml"],
            ]);
            $idsDiapos .= '<p:sldId id="'.(255 + $n).'" r:id="rIdS'.$n.'"/>';
            $relsPres .= '<Relationship Id="rIdS'.$n.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/slide" Target="slides/slide'.$n.'.xml"/>';
            $types .= '<Override PartName="/ppt/slides/slide'.$n.'.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.slide+xml"/>'
                .'<Override PartName="/ppt/notesSlides/notesSlide'.$n.'.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.notesSlide+xml"/>';
        }

        $parts['ppt/presentation.xml'] = preg_replace('#<p:sldIdLst>.*?</p:sldIdLst>#s', '<p:sldIdLst>'.$idsDiapos.'</p:sldIdLst>', $parts['ppt/presentation.xml']);
        $parts['ppt/_rels/presentation.xml.rels'] = str_replace('</Relationships>', $relsPres.'</Relationships>',
            preg_replace('#<Relationship Id="[^"]+" Type="[^"]+/slide" Target="slides/slide1\.xml"/>#', '', $parts['ppt/_rels/presentation.xml.rels']));
        $parts['[Content_Types].xml'] = str_replace('</Types>', $types.'</Types>',
            preg_replace('#<Override PartName="/ppt/(slides/slide1|notesSlides/notesSlide1)\.xml"[^>]*/>#', '', $parts['[Content_Types].xml']));
        Proprietes::ecrire($parts, $this->auteur, $this->pied ?: 'Soutenance', $total);

        foreach ($this->fichiers as $nom => $contenu) {
            $parts[$nom] = $contenu;
        }

        return Paquet::ecrire($parts, $chemin);
    }

    public function saveTemporary(): string
    {
        return $this->enregistrer(tempnam(sys_get_temp_dir(), 'soutenance').'.pptx');
    }

    // ------------------------------------------------------------------ Diapositives

    private function diapositive(array $d, int $n, int $total, array &$rels): string
    {
        $sombre = in_array($d['type'], ['couverture', 'merci'], true) && $this->s['couverture'] !== 'bande'
            || $d['type'] === 'section' && $this->s['section'] !== 'centre';
        $formes = match ($d['type']) {
            'couverture' => $this->couverture($d),
            'plan' => $this->plan($d, $n, $total),
            'section' => $this->section($d, $n, $total),
            'figure' => $this->figure($d, $n, $total, $rels),
            'merci' => $this->merci($d),
            default => $this->contenu($d, $n, $total),
        };
        $fond = $sombre ? $this->s['sombre'] : 'FFFFFF';
        $transition = match ($this->s['transition']) {
            'fade' => '<p:transition spd="med"><p:fade/></p:transition>',
            'push' => '<p:transition spd="med"><p:push dir="u"/></p:transition>',
            'wipe' => '<p:transition spd="med"><p:wipe dir="r"/></p:transition>',
            default => '',
        };

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<p:sld xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main">'
            .'<p:cSld name="'.$this->e(mb_substr((string) ($d['titre'] ?? 'Diapositive'), 0, 60)).'">'
            .'<p:bg><p:bgPr><a:solidFill><a:srgbClr val="'.$fond.'"/></a:solidFill><a:effectLst/></p:bgPr></p:bg>'
            .'<p:spTree><p:nvGrpSpPr><p:cNvPr id="1" name=""/><p:cNvGrpSpPr/><p:nvPr/></p:nvGrpSpPr>'
            .'<p:grpSpPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="0" cy="0"/><a:chOff x="0" y="0"/><a:chExt cx="0" cy="0"/></a:xfrm></p:grpSpPr>'
            .$formes
            .'</p:spTree></p:cSld><p:clrMapOvr><a:masterClrMapping/></p:clrMapOvr>'.$transition.'</p:sld>';
    }

    private function couverture(array $d): string
    {
        $s = $this->s;
        $titre = (string) $d['titre'];
        $direction = [];
        foreach ($d['direction'] ?? [] as [$libelle, $nom]) {
            $direction[] = [$libelle, $nom];
        }

        if ($s['couverture'] === 'bande') {
            // Fond blanc, bande sombre à gauche avec l'établissement ; thème à droite.
            $x = $this->forme('Bande', 0, 0, 4.6, self::HAUTEUR, $s['sombre']);
            $gauche = [];
            if (! empty($d['etablissement'])) {
                $gauche[] = [$this->run($d['etablissement'], 14, 'FFFFFF', gras: true)];
            }
            if (! empty($d['diplome'])) {
                $gauche[] = [$this->run($d['diplome'], 13, $s['accent'], italique: true)];
            }
            $x .= $this->texte('Établissement', 0.5, 0.7, 3.6, 3.0, $gauche, 'l', espaceApres: 10);
            if (! empty($d['bas'])) {
                $x .= $this->texte('Date', 0.5, 6.2, 3.6, 0.8, [[$this->run($d['bas'], 11, $s['doux'])]], 'l', ancre: 'b');
            }
            $paragraphes = [[$this->run($titre, $this->taille($titre, [[90, 32], [150, 28], [230, 24]], 20), $s['sombre'], gras: true, police: $s['titre'])]];
            if (! empty($d['sous_titre'])) {
                $paragraphes[] = [$this->run($d['sous_titre'], 17, $s['gris'], italique: true)];
            }
            $x .= $this->texte('Thème', 5.2, 0.9, 7.4, 3.4, $paragraphes, 'l', ancre: 'b', espaceApres: 8);
            $x .= $this->forme('Repère', 5.3, 4.55, 1.0, 0.07, $s['accent']);
            $x .= $this->texte('Auteur', 5.2, 4.85, 3.5, 1.2, [[$this->run('Présenté par', 12, $s['accent'], gras: true)], [$this->run((string) $d['auteur'], 17, $s['texte'], gras: true)]], 'l');
            $lignes = [];
            foreach ($direction as [$libelle, $nom]) {
                $lignes[] = [$this->run($libelle, 12, $s['accent'], gras: true)];
                $lignes[] = [$this->run($nom, 14, $s['texte'])];
            }

            return $x.($lignes ? $this->texte('Direction', 8.8, 4.85, 3.9, 2.0, $lignes, 'l') : '');
        }

        if ($s['couverture'] === 'haut') {
            // Fond sombre, thème en haut à gauche, bloc clair en bas avec auteur et direction.
            $x = '';
            $haut = [];
            if (! empty($d['etablissement'])) {
                $haut[] = [$this->run($this->maj($d['etablissement']), 12, $s['doux'], espacement: 80)];
            }
            $x .= $this->texte('Établissement', 0.8, 0.55, 11.7, 0.6, $haut, 'l');
            $paragraphes = [[$this->run($titre, $this->taille($titre, [[90, 34], [150, 30], [230, 26]], 22), 'FFFFFF', gras: true, police: $s['titre'])]];
            if (! empty($d['diplome'])) {
                $paragraphes[] = [$this->run($d['diplome'], 15, $s['accent'], italique: true)];
            }
            $x .= $this->texte('Thème', 0.8, 1.2, 11.2, 3.0, $paragraphes, 'l', ancre: 'ctr', espaceApres: 10);
            $x .= $this->forme('Bloc', 0, 4.6, self::LARGEUR, 2.9, 'FFFFFF');
            $x .= $this->texte('Auteur', 0.8, 4.95, 4.4, 1.2, [[$this->run('Présenté par', 12, $s['accent'], gras: true)], [$this->run((string) $d['auteur'], 18, $s['sombre'], gras: true)]], 'l');
            $col = 5.4;
            foreach (array_slice($direction, 0, 2) as [$libelle, $nom]) {
                $x .= $this->texte($libelle, $col, 4.95, 3.6, 1.4, [[$this->run($libelle, 12, $s['accent'], gras: true)], [$this->run($nom, 14, $s['texte'])]], 'l');
                $col += 3.8;
            }
            if (! empty($d['bas'])) {
                $x .= $this->texte('Date', 0.8, 6.6, 11.7, 0.45, [[$this->run($d['bas'], 12, $s['gris'])]], 'l');
            }

            return $x;
        }

        // « cadre » : fond sombre, tout centré dans un fin cadre.
        $x = $this->forme('Cadre', 0.45, 0.4, self::LARGEUR - 0.9, self::HAUTEUR - 0.8, null, $s['accent'], 1.25);
        if (! empty($d['etablissement'])) {
            $x .= $this->texte('Établissement', 0.9, 0.75, self::LARGEUR - 1.8, 0.5, [[$this->run($this->maj($d['etablissement']), 12, $s['doux'], espacement: 100)]], 'ctr');
        }
        if (! empty($d['diplome'])) {
            $x .= $this->texte('Diplôme', 0.9, 1.3, self::LARGEUR - 1.8, 0.45, [[$this->run($d['diplome'], 14, $s['accent'], italique: true)]], 'ctr');
        }
        $paragraphes = [[$this->run($titre, $this->taille($titre, [[90, 34], [150, 30], [230, 26], [320, 22]], 20), 'FFFFFF', gras: true, police: $s['titre'])]];
        if (! empty($d['sous_titre'])) {
            $paragraphes[] = [$this->run($d['sous_titre'], 18, $s['doux'], italique: true)];
        }
        $x .= $this->texte('Thème', 1.2, 1.95, self::LARGEUR - 2.4, 2.35, $paragraphes, 'ctr', ancre: 'ctr', espaceApres: 8);
        $x .= $this->forme('Séparateur', self::LARGEUR / 2 - 0.6, 4.45, 1.2, 0.06, $s['accent']);
        $x .= $this->texte('Auteur', 1.2, 4.7, 5.4, 1.0, [[$this->run('Présenté par', 12, $s['accent'])], [$this->run((string) $d['auteur'], 18, 'FFFFFF', gras: true)]], 'l');
        $lignes = [];
        foreach ($direction as [$libelle, $nom]) {
            $lignes[] = [$this->run($libelle, 12, $s['accent'])];
            $lignes[] = [$this->run($nom, 16, 'FFFFFF')];
        }
        if ($lignes) {
            $x .= $this->texte('Direction', 6.7, 4.7, 5.4, 1.4, $lignes, 'r');
        }
        if (! empty($d['bas'])) {
            $x .= $this->texte('Date', 0.9, 6.45, self::LARGEUR - 1.8, 0.4, [[$this->run($d['bas'], 12, $s['doux'])]], 'ctr');
        }

        return $x;
    }

    private function plan(array $d, int $n, int $total): string
    {
        $s = $this->s;
        $x = $this->entete('', (string) $d['titre']);
        $elements = array_values($d['puces'] ?? []);
        $colonnes = count($elements) > 4 ? 2 : 1;
        $parColonne = (int) ceil(count($elements) / $colonnes);
        $largeur = $colonnes === 2 ? 5.75 : 11.4;
        $hauteur = min(1.05, 4.9 / max(1, $parColonne));

        foreach ($elements as $i => $element) {
            $gx = 0.95 + intdiv($i, $parColonne) * 6.0;
            $gy = 2.05 + ($i % $parColonne) * $hauteur;
            $py = $gy + ($hauteur - 0.62) / 2;
            $x .= $this->forme('Pastille '.($i + 1), $gx, $py, 0.62, 0.62, $s['sombre'], geometrie: $s['pastille']);
            $x .= $this->texte('Numéro '.($i + 1), $gx, $py, 0.62, 0.62, [[$this->run(str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT), 14, $s['accent'], gras: true)]], 'ctr', ancre: 'ctr', marge: 0);
            $x .= $this->texte('Partie '.($i + 1), $gx + 0.85, $gy, $largeur - 0.95, $hauteur, [[$this->run($element, $this->taille($element, [[45, 20], [80, 17]], 15), $s['sombre'], gras: true)]], 'l', ancre: 'ctr');
        }

        return $x.$this->pied($n, $total);
    }

    private function section(array $d, int $n, int $total): string
    {
        $s = $this->s;
        $titre = (string) $d['titre'];

        if ($s['section'] === 'centre') {
            $x = $this->forme('Cercle', self::LARGEUR / 2 - 0.9, 1.3, 1.8, 1.8, $s['sombre'], geometrie: $s['pastille'] === 'rect' ? 'rect' : 'ellipse');
            $x .= $this->texte('Numéro', self::LARGEUR / 2 - 0.9, 1.3, 1.8, 1.8, [[$this->run($d['numero'], 40, $s['accent'], gras: true, police: $s['titre'])]], 'ctr', ancre: 'ctr', marge: 0);
            $x .= $this->texte('Étiquette', 1, 3.35, self::LARGEUR - 2, 0.5, [[$this->run($this->maj($d['etiquette']), 14, $s['accent'], gras: true, espacement: 120)]], 'ctr');
            $x .= $this->texte('Titre du chapitre', 1.2, 3.9, self::LARGEUR - 2.4, 2.0, [[$this->run($titre, $this->taille($titre, [[50, 36], [90, 30], [140, 26]], 22), $s['sombre'], gras: true, police: $s['titre'])]], 'ctr');

            return $x.$this->pied($n, $total, false);
        }

        if ($s['section'] === 'moitie') {
            $x = $this->forme('Moitié', 0, 0, 4.9, self::HAUTEUR, $s['accent']);
            $x .= $this->texte('Grand numéro', 0, 0, 4.9, self::HAUTEUR, [[$this->run($d['numero'], 130, $s['sombre'], gras: true, police: $s['titre'])]], 'ctr', ancre: 'ctr', marge: 0);
            $x .= $this->texte('Étiquette', 5.6, 2.1, 7.0, 0.5, [[$this->run($this->maj($d['etiquette']), 14, $s['accent'], espacement: 150)]], 'l', marge: 0);
            $x .= $this->texte('Titre du chapitre', 5.6, 2.65, 7.0, 2.6, [[$this->run($titre, $this->taille($titre, [[50, 34], [90, 28], [140, 24]], 20), 'FFFFFF', gras: true, police: $s['titre'])]], 'l', marge: 0);

            return $x;
        }

        $x = $this->texte('Grand numéro', 0.9, 1.2, 4.2, 3.2, [[$this->run($d['numero'], 150, $s['accent'], gras: true, police: $s['titre'])]], 'l', ancre: 'ctr', marge: 0);
        $x .= $this->texte('Étiquette', 5.2, 2.0, 7.3, 0.5, [[$this->run($this->maj($d['etiquette']), 14, $s['accent'], espacement: 150)]], 'l', marge: 0);
        $x .= $this->texte('Titre du chapitre', 5.2, 2.55, 7.3, 2.6, [[$this->run($titre, $this->taille($titre, [[50, 36], [90, 30], [140, 26]], 22), 'FFFFFF', gras: true, police: $s['titre'])]], 'l', marge: 0);

        return $x.$this->texte('Numéro de page', self::LARGEUR - 1.6, self::HAUTEUR - 0.6, 1.0, 0.35, [[$this->run($n.' / '.$total, 11, $s['doux'])]], 'r');
    }

    private function contenu(array $d, int $n, int $total): string
    {
        $s = $this->s;
        $puces = array_values($d['puces'] ?? []);
        $longueur = array_sum(array_map('mb_strlen', $puces));

        if ($s['contenu'] === 'colonne') {
            // Colonne sombre à gauche avec le titre, idées numérotées à droite.
            $x = $this->forme('Colonne', 0, 0, 4.4, self::HAUTEUR, $s['sombre']);
            if (! empty($d['etiquette'])) {
                $x .= $this->texte('Étiquette', 0.55, 0.7, 3.4, 0.9, [[$this->run($this->maj(mb_substr($d['etiquette'], 0, 70)), 11, $s['accent'], gras: true, espacement: 80)]], 'l', marge: 0);
            }
            $titre = (string) $d['titre'];
            $x .= $this->texte('Titre', 0.55, 1.7, 3.4, 3.8, [[$this->run($titre, $this->taille($titre, [[40, 30], [70, 26], [100, 22]], 19), 'FFFFFF', gras: true, police: $s['titre'])]], 'l', marge: 0);
            $taille = $this->taille(str_repeat('x', $longueur), [[260, 21], [420, 19], [600, 17]], 15);
            $y = 0.85;
            $pas = min(1.25, 5.6 / max(1, count($puces)));
            foreach ($puces as $i => $puce) {
                $x .= $this->texte('Numéro '.($i + 1), 4.95, $y, 0.8, $pas, [[$this->run(str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT), 24, $s['accent'], gras: true, police: $s['titre'])]], 'l', ancre: 't', marge: 0);
                $x .= $this->texte('Idée '.($i + 1), 5.85, $y + 0.06, 6.75, $pas, [[$this->run($puce, $taille, $s['texte'])]], 'l', ancre: 't', marge: 0);
                $y += $pas;
            }

            return $x.$this->texte('Numéro de page', self::LARGEUR - 1.9, self::HAUTEUR - 0.55, 1.0, 0.35, [[$this->run($n.' / '.$total, 10, $s['gris'])]], 'r', marge: 0);
        }

        if ($s['contenu'] === 'liste') {
            // Bloc de titre pâle pleine largeur, liste à repères en dessous.
            $x = $this->forme('Bloc titre', 0, 0, self::LARGEUR, 1.85, $s['pale']);
            $x .= $this->entete((string) ($d['etiquette'] ?? ''), (string) $d['titre'], 0.42);
            $taille = $this->taille(str_repeat('x', $longueur), [[260, 22], [420, 20], [600, 18]], 16);
            $y = 2.25;
            $pas = min(1.0, 4.6 / max(1, count($puces)));
            foreach ($puces as $i => $puce) {
                $x .= $this->forme('Repère '.($i + 1), 1.0, $y + 0.16, 0.16, 0.16, $s['accent'], geometrie: $s['pastille']);
                $x .= $this->texte('Idée '.($i + 1), 1.4, $y, 11.0, $pas, [[$this->run($puce, $taille, $s['texte'])]], 'l', ancre: 't', marge: 0);
                $y += $pas;
            }

            return $x.$this->pied($n, $total);
        }

        // « cartes » : une carte pâle numérotée par idée.
        $x = $this->entete((string) ($d['etiquette'] ?? ''), (string) $d['titre']);
        $taille = $this->taille(str_repeat('x', $longueur), [[260, 22], [420, 20], [600, 18]], 16);
        $ecart = 0.18;
        $poids = array_map(fn ($p) => max(1, ceil(mb_strlen($p) * $taille / 18 / 78)), $puces);
        $unite = min(0.9, (4.85 - $ecart * (count($puces) - 1)) / max(1, array_sum($poids)));
        $y = 2.0;
        foreach ($puces as $i => $puce) {
            $h = $unite * $poids[$i];
            $x .= $this->forme('Carte '.($i + 1), 0.9, $y, 11.55, $h, $s['pale'], geometrie: 'roundRect', arrondi: 12000);
            $x .= $this->forme('Pastille '.($i + 1), 1.12, $y + ($h - 0.46) / 2, 0.46, 0.46, $s['accent'], geometrie: $s['pastille']);
            $x .= $this->texte('Numéro '.($i + 1), 1.12, $y + ($h - 0.46) / 2, 0.46, 0.46, [[$this->run((string) ($i + 1), 13, $s['sombre'], gras: true)]], 'ctr', ancre: 'ctr', marge: 0);
            $x .= $this->texte('Idée '.($i + 1), 1.8, $y, 10.45, $h, [[$this->run($puce, $taille, $s['texte'])]], 'l', ancre: 'ctr');
            $y += $h + $ecart;
        }

        return $x.$this->pied($n, $total);
    }

    private function figure(array $d, int $n, int $total, array &$rels): string
    {
        $x = $this->entete((string) ($d['etiquette'] ?? ''), (string) $d['titre']);
        $chemin = $d['image'] ?? null;
        $infos = $chemin && is_file($chemin) ? @getimagesize($chemin) : false;

        if ($infos && in_array($infos[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)) {
            $ext = $infos[2] === IMAGETYPE_PNG ? 'png' : 'jpeg';
            $media = 'image-'.(++$this->numeroMedia).'.'.$ext;
            $this->fichiers['ppt/media/'.$media] = file_get_contents($chemin);
            $rid = 'rIdImg'.$this->numeroMedia;
            $rels[] = [$rid, 'image', '../media/'.$media];
            $ratio = $infos[0] / max(1, $infos[1]);
            [$l, $h] = $ratio > 11.5 / 4.55 ? [11.5, 11.5 / $ratio] : [4.55 * $ratio, 4.55];
            $x .= $this->image($rid, (self::LARGEUR - $l) / 2, 1.95 + (4.55 - $h) / 2, $l, $h, (string) ($d['legende'] ?? ''));
        }
        if (! empty($d['legende'])) {
            $x .= $this->texte('Légende', 0.9, 6.55, 11.55, 0.4, [[$this->run($d['legende'], 12, $this->s['gris'], italique: true)]], 'ctr');
        }

        return $x.$this->pied($n, $total, false);
    }

    private function merci(array $d): string
    {
        $s = $this->s;
        $clair = $s['couverture'] === 'bande';
        $couleur = $clair ? $s['sombre'] : 'FFFFFF';
        $x = $clair ? $this->forme('Bande', 0, 0, 0.35, self::HAUTEUR, $s['sombre']) : $this->forme('Cadre', 0.45, 0.4, self::LARGEUR - 0.9, self::HAUTEUR - 0.8, null, $s['accent'], 1.25);
        $x .= $this->texte('Remerciement', 1, 2.2, self::LARGEUR - 2, 1.3, [[$this->run($d['titre'], 44, $couleur, gras: true, police: $s['titre'])]], 'ctr', ancre: 'ctr');
        $x .= $this->forme('Séparateur', self::LARGEUR / 2 - 0.6, 3.65, 1.2, 0.06, $s['accent']);
        $x .= $this->texte('Questions', 1, 3.9, self::LARGEUR - 2, 0.6, [[$this->run($d['sous_titre'], 20, $clair ? $s['gris'] : $s['doux'], italique: true)]], 'ctr');

        return $x.$this->texte('Auteur', 1, 5.6, self::LARGEUR - 2, 0.5, [[$this->run((string) $d['auteur'], 16, $s['accent'], gras: true)]], 'ctr');
    }

    private function entete(string $etiquette, string $titre, float $haut = 0.5): string
    {
        $s = $this->s;
        $x = '';
        if ($etiquette !== '') {
            $x .= $this->texte('Étiquette', 0.9, $haut, 11.55, 0.4, [[$this->run($this->maj(mb_substr($etiquette, 0, 90)), 12, $s['accent'], gras: true, espacement: 100)]], 'l', marge: 0);
        }

        return $x.$this->texte('Titre', 0.9, $haut + 0.38, 11.55, 1.0, [[$this->run($titre, $this->taille($titre, [[45, 32], [70, 28], [100, 24]], 20), $s['sombre'], gras: true, police: $s['titre'])]], 'l', ancre: 'ctr', marge: 0);
    }

    private function pied(int $n, int $total, bool $avecTexte = true): string
    {
        $x = '';
        if ($avecTexte && $this->pied !== '') {
            $x .= $this->texte('Pied de page', 0.9, self::HAUTEUR - 0.55, 9.5, 0.35, [[$this->run(mb_substr($this->pied, 0, 110), 10, $this->s['gris'])]], 'l', marge: 0);
        }

        return $x.$this->texte('Numéro de page', self::LARGEUR - 1.9, self::HAUTEUR - 0.55, 1.0, 0.35, [[$this->run($n.' / '.$total, 10, $this->s['gris'])]], 'r', marge: 0);
    }

    // ------------------------------------------------------------------ Briques XML

    private function forme(string $nom, float $x, float $y, float $l, float $h, ?string $fond, ?string $trait = null, float $epaisseur = 1, string $geometrie = 'rect', ?int $arrondi = null): string
    {
        $id = $this->idForme++;
        $av = $arrondi !== null ? '<a:gd name="adj" fmla="val '.$arrondi.'"/>' : '';

        return '<p:sp><p:nvSpPr><p:cNvPr id="'.$id.'" name="'.$this->e($nom).'"/><p:cNvSpPr/><p:nvPr/></p:nvSpPr>'
            .'<p:spPr>'.$this->xfrm($x, $y, $l, $h).'<a:prstGeom prst="'.$geometrie.'"><a:avLst>'.$av.'</a:avLst></a:prstGeom>'
            .($fond ? '<a:solidFill><a:srgbClr val="'.$fond.'"/></a:solidFill>' : '<a:noFill/>')
            .($trait ? '<a:ln w="'.(int) round($epaisseur * 12700).'"><a:solidFill><a:srgbClr val="'.$trait.'"/></a:solidFill></a:ln>' : '<a:ln><a:noFill/></a:ln>')
            .'</p:spPr></p:sp>';
    }

    private function texte(string $nom, float $x, float $y, float $l, float $h, array $paragraphes, string $aligne = 'l', string $ancre = 't', ?float $marge = null, int $espaceApres = 0): string
    {
        $id = $this->idForme++;
        $m = $marge === null ? '' : ' lIns="'.(int) ($marge * self::EMU).'" tIns="0" rIns="'.(int) ($marge * self::EMU).'" bIns="0"';
        $corps = '';
        foreach ($paragraphes as $runs) {
            $corps .= '<a:p><a:pPr algn="'.$aligne.'">'.($espaceApres ? '<a:spcAft><a:spcPts val="'.($espaceApres * 100).'"/></a:spcAft>' : '').'<a:buNone/></a:pPr>'.implode('', $runs).'</a:p>';
        }

        return '<p:sp><p:nvSpPr><p:cNvPr id="'.$id.'" name="'.$this->e($nom).'"/><p:cNvSpPr txBox="1"/><p:nvPr/></p:nvSpPr>'
            .'<p:spPr>'.$this->xfrm($x, $y, $l, $h).'<a:prstGeom prst="rect"><a:avLst/></a:prstGeom><a:noFill/></p:spPr>'
            .'<p:txBody><a:bodyPr wrap="square" rtlCol="0" anchor="'.$ancre.'"'.$m.'><a:normAutofit/></a:bodyPr><a:lstStyle/>'.$corps.'</p:txBody></p:sp>';
    }

    private function run(string $texte, float $taille, string $couleur, bool $gras = false, bool $italique = false, ?string $police = null, int $espacement = 0): string
    {
        $police ??= $this->s['corps'];

        return '<a:r><a:rPr lang="fr-FR" sz="'.(int) round($taille * 100).'"'.($gras ? ' b="1"' : '').($italique ? ' i="1"' : '').($espacement ? ' spc="'.$espacement.'"' : '').' dirty="0">'
            .'<a:solidFill><a:srgbClr val="'.$couleur.'"/></a:solidFill><a:latin typeface="'.$this->e($police).'"/></a:rPr>'
            .'<a:t>'.$this->e($texte).'</a:t></a:r>';
    }

    private function image(string $rid, float $x, float $y, float $l, float $h, string $description): string
    {
        $id = $this->idForme++;

        return '<p:pic><p:nvPicPr><p:cNvPr id="'.$id.'" name="Figure" descr="'.$this->e($description).'"/><p:cNvPicPr><a:picLocks noChangeAspect="1"/></p:cNvPicPr><p:nvPr/></p:nvPicPr>'
            .'<p:blipFill><a:blip r:embed="'.$rid.'"/><a:stretch><a:fillRect/></a:stretch></p:blipFill>'
            .'<p:spPr>'.$this->xfrm($x, $y, $l, $h).'<a:prstGeom prst="rect"><a:avLst/></a:prstGeom></p:spPr></p:pic>';
    }

    private function xfrm(float $x, float $y, float $l, float $h): string
    {
        $e = fn (float $v) => (int) round($v * self::EMU);

        return '<a:xfrm><a:off x="'.$e($x).'" y="'.$e($y).'"/><a:ext cx="'.$e($l).'" cy="'.$e($h).'"/></a:xfrm>';
    }

    private function rels(array $liste): string
    {
        $x = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        foreach ($liste as [$id, $type, $cible]) {
            $x .= '<Relationship Id="'.$id.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/'.$type.'" Target="'.$cible.'"/>';
        }

        return $x.'</Relationships>';
    }

    private function maj(string $texte): string
    {
        return $this->s['majuscules'] ? mb_strtoupper($texte) : $texte;
    }

    private function taille(string $texte, array $paliers, float $minimum): float
    {
        $n = mb_strlen($texte);
        foreach ($paliers as [$max, $taille]) {
            if ($n <= $max) {
                return $taille;
            }
        }

        return $minimum;
    }

    private function e(string $texte): string
    {
        return NotesXml::e($texte);
    }
}
