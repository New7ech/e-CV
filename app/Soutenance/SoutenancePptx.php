<?php

namespace App\Soutenance;

use RuntimeException;
use ZipArchive;

/**
 * Écrit le fichier PowerPoint (.pptx) de la soutenance à partir du plan
 * (PlanSoutenance), sans bibliothèque externe : on part d'un gabarit vide
 * (thème bleu nuit et or, polices Cambria/Calibri) et on y ajoute une
 * diapositive XML par élément du plan, avec ses notes pour l'orateur.
 *
 * Format 16:9 (33,867 × 19,05 cm). Les mesures sont en pouces puis converties en EMU.
 */
class SoutenancePptx
{
    private const EMU = 914400;

    private const LARGEUR = 13.333;

    private const HAUTEUR = 7.5;

    private const NUIT = '14213D';

    private const OR = 'C9A227';

    private const ARDOISE = '3D5A80';

    private const GRIS = '5C6B7A';

    private const PALE = 'EEF1F6';

    private const GABARIT = 'resources/pptx/gabarit-soutenance.pptx';

    private int $idForme = 2;

    /** @var array<string, string> fichiers à ajouter au paquet */
    private array $fichiers = [];

    private int $numeroMedia = 0;

    public function __construct(
        private readonly array $diapos,
        private readonly string $pied = '',
    ) {}

    public function enregistrer(string $chemin): string
    {
        $gabarit = base_path(self::GABARIT);
        $source = new ZipArchive;
        if ($source->open($gabarit) !== true) {
            throw new RuntimeException('Gabarit PowerPoint introuvable.');
        }

        $parts = [];
        for ($i = 0; $i < $source->numFiles; $i++) {
            $nom = $source->getNameIndex($i);
            if (preg_match('#^ppt/(slides|notesSlides)/#', $nom)) {
                continue;
            }
            $parts[$nom] = $source->getFromIndex($i);
        }
        $source->close();

        $total = count($this->diapos);
        $idsDiapos = '';
        $relsPres = '';
        $types = '';

        foreach (array_values($this->diapos) as $i => $diapo) {
            $n = $i + 1;
            $this->idForme = 2;
            $relsDiapo = [];
            $xml = $this->diapositive($diapo, $n, $total, $relsDiapo);

            $parts["ppt/slides/slide{$n}.xml"] = $xml;
            $parts["ppt/slides/_rels/slide{$n}.xml.rels"] = $this->rels(array_merge([
                ['rId1', 'slideLayout', '../slideLayouts/slideLayout1.xml'],
                ['rId2', 'notesSlide', "../notesSlides/notesSlide{$n}.xml"],
            ], $relsDiapo));
            $parts["ppt/notesSlides/notesSlide{$n}.xml"] = $this->notes($diapo, $n);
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
        $parts['ppt/_rels/presentation.xml.rels'] = str_replace(
            '</Relationships>',
            $relsPres.'</Relationships>',
            preg_replace('#<Relationship Id="[^"]+" Type="[^"]+/slide" Target="slides/slide1\.xml"/>#', '', $parts['ppt/_rels/presentation.xml.rels']),
        );
        $parts['[Content_Types].xml'] = str_replace(
            '</Types>',
            $types.'</Types>',
            preg_replace('#<Override PartName="/ppt/(slides/slide1|notesSlides/notesSlide1)\.xml"[^>]*/>#', '', $parts['[Content_Types].xml']),
        );
        $parts['docProps/app.xml'] = preg_replace('#<Slides>\d+</Slides>#', '<Slides>'.$total.'</Slides>', $parts['docProps/app.xml']);
        $parts['docProps/app.xml'] = preg_replace('#<Notes>\d+</Notes>#', '<Notes>'.$total.'</Notes>', $parts['docProps/app.xml']);
        $parts['docProps/core.xml'] = preg_replace('#<dc:title>.*?</dc:title>#s', '<dc:title>'.$this->e($this->pied ?: 'Soutenance').'</dc:title>', $parts['docProps/core.xml']);

        foreach ($this->fichiers as $nom => $contenu) {
            $parts[$nom] = $contenu;
        }

        @unlink($chemin);
        $zip = new ZipArchive;
        if ($zip->open($chemin, ZipArchive::CREATE) !== true) {
            throw new RuntimeException('Impossible d\'écrire le fichier PowerPoint.');
        }
        // [Content_Types].xml en premier, comme PowerPoint l'attend.
        $zip->addFromString('[Content_Types].xml', $parts['[Content_Types].xml']);
        unset($parts['[Content_Types].xml']);
        foreach ($parts as $nom => $contenu) {
            $zip->addFromString($nom, $contenu);
        }
        $zip->close();

        return $chemin;
    }

    public function saveTemporary(): string
    {
        return $this->enregistrer(tempnam(sys_get_temp_dir(), 'soutenance').'.pptx');
    }

    // ------------------------------------------------------------------ Diapositives

    private function diapositive(array $d, int $n, int $total, array &$rels): string
    {
        $formes = match ($d['type']) {
            'couverture' => $this->couverture($d),
            'plan' => $this->plan($d, $n, $total),
            'section' => $this->section($d, $n, $total),
            'figure' => $this->figure($d, $n, $total, $rels),
            'merci' => $this->merci($d),
            default => $this->contenu($d, $n, $total),
        };
        $fond = in_array($d['type'], ['couverture', 'section', 'merci'], true) ? self::NUIT : 'FFFFFF';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<p:sld xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main">'
            .'<p:cSld name="'.$this->e(mb_substr((string) ($d['titre'] ?? 'Diapositive'), 0, 60)).'">'
            .'<p:bg><p:bgPr><a:solidFill><a:srgbClr val="'.$fond.'"/></a:solidFill><a:effectLst/></p:bgPr></p:bg>'
            .'<p:spTree><p:nvGrpSpPr><p:cNvPr id="1" name=""/><p:cNvGrpSpPr/><p:nvPr/></p:nvGrpSpPr>'
            .'<p:grpSpPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="0" cy="0"/><a:chOff x="0" y="0"/><a:chExt cx="0" cy="0"/></a:xfrm></p:grpSpPr>'
            .$formes
            .'</p:spTree></p:cSld><p:clrMapOvr><a:masterClrMapping/></p:clrMapOvr></p:sld>';
    }

    private function couverture(array $d): string
    {
        $x = '';
        // Cadre or discret autour du contenu.
        $x .= $this->forme('Cadre', 0.45, 0.4, self::LARGEUR - 0.9, self::HAUTEUR - 0.8, null, self::OR, 1.25);
        if (! empty($d['etablissement'])) {
            $x .= $this->texte('Établissement', 0.9, 0.75, self::LARGEUR - 1.8, 0.5, [[$this->run(mb_strtoupper($d['etablissement']), 12, 'D9DEE8', espacement: 100)]], 'ctr');
        }
        if (! empty($d['diplome'])) {
            $x .= $this->texte('Diplôme', 0.9, 1.3, self::LARGEUR - 1.8, 0.45, [[$this->run($d['diplome'], 14, self::OR, italique: true)]], 'ctr');
        }
        $titre = (string) $d['titre'];
        $taille = $this->taille($titre, [[90, 34], [150, 30], [230, 26], [320, 22]], 20);
        $paragraphes = [[$this->run($titre, $taille, 'FFFFFF', gras: true, police: '+mj-lt')]];
        if (! empty($d['sous_titre'])) {
            $paragraphes[] = [$this->run($d['sous_titre'], 18, 'D9DEE8', italique: true)];
        }
        $x .= $this->texte('Thème', 1.2, 1.95, self::LARGEUR - 2.4, 2.35, $paragraphes, 'ctr', ancre: 'ctr', espaceApres: 8);
        $x .= $this->forme('Séparateur', self::LARGEUR / 2 - 0.6, 4.45, 1.2, 0.06, self::OR);

        $x .= $this->texte('Auteur', 1.2, 4.7, 5.4, 1.0, [
            [$this->run('Présenté par', 12, self::OR)],
            [$this->run((string) $d['auteur'], 18, 'FFFFFF', gras: true)],
        ], 'l');
        $direction = [];
        foreach ($d['direction'] ?? [] as [$libelle, $nom]) {
            $direction[] = [$this->run($libelle, 12, self::OR)];
            $direction[] = [$this->run($nom, 16, 'FFFFFF')];
        }
        if ($direction) {
            $x .= $this->texte('Direction', 6.7, 4.7, 5.4, 1.4, $direction, 'r');
        }
        if (! empty($d['bas'])) {
            $x .= $this->texte('Date', 0.9, 6.45, self::LARGEUR - 1.8, 0.4, [[$this->run($d['bas'], 12, 'B8C2D3')]], 'ctr');
        }

        return $x;
    }

    private function plan(array $d, int $n, int $total): string
    {
        $x = $this->entete('Sommaire', (string) $d['titre']);
        $elements = $d['puces'] ?? [];
        $colonnes = count($elements) > 4 ? 2 : 1;
        $parColonne = (int) ceil(count($elements) / $colonnes);
        $largeur = $colonnes === 2 ? 5.75 : 11.4;
        $hauteur = min(1.05, 4.9 / max(1, $parColonne));

        foreach (array_values($elements) as $i => $element) {
            $col = intdiv($i, $parColonne);
            $ligne = $i % $parColonne;
            $gx = 0.95 + $col * 6.0;
            $gy = 2.05 + $ligne * $hauteur;
            $x .= $this->forme('Pastille '.($i + 1), $gx, $gy + ($hauteur - 0.62) / 2, 0.62, 0.62, self::NUIT, geometrie: 'ellipse');
            $x .= $this->texte('Numéro '.($i + 1), $gx, $gy + ($hauteur - 0.62) / 2, 0.62, 0.62, [[$this->run(str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT), 14, self::OR, gras: true)]], 'ctr', ancre: 'ctr', marge: 0);
            $x .= $this->texte('Partie '.($i + 1), $gx + 0.85, $gy, $largeur - 0.95, $hauteur, [[$this->run($element, $this->taille($element, [[45, 20], [80, 17]], 15), self::NUIT, gras: true)]], 'l', ancre: 'ctr');
        }

        return $x.$this->pied($n, $total);
    }

    private function section(array $d, int $n, int $total): string
    {
        $x = $this->texte('Grand numéro', 0.9, 1.2, 4.2, 3.2, [[$this->run($d['numero'], 150, self::OR, gras: true, police: '+mj-lt')]], 'l', ancre: 'ctr', marge: 0);
        $x .= $this->texte('Étiquette', 5.2, 2.0, 7.3, 0.5, [[$this->run(mb_strtoupper($d['etiquette']), 14, self::OR, espacement: 150)]], 'l', marge: 0);
        $titre = (string) $d['titre'];
        $x .= $this->texte('Titre du chapitre', 5.2, 2.55, 7.3, 2.6, [[$this->run($titre, $this->taille($titre, [[50, 36], [90, 30], [140, 26]], 22), 'FFFFFF', gras: true, police: '+mj-lt')]], 'l', ancre: 't', marge: 0);

        return $x.$this->texte('Numéro de page', self::LARGEUR - 1.6, self::HAUTEUR - 0.6, 1.0, 0.35, [[$this->run($n.' / '.$total, 11, 'B8C2D3')]], 'r');
    }

    private function contenu(array $d, int $n, int $total): string
    {
        $x = $this->entete((string) ($d['etiquette'] ?? ''), (string) $d['titre']);
        $puces = array_values($d['puces'] ?? []);
        $longueur = array_sum(array_map('mb_strlen', $puces));
        $taille = $this->taille(str_repeat('x', $longueur), [[260, 22], [420, 20], [600, 18]], 16);

        // Une carte pâle par idée, numérotée : plus lisible qu'une liste à puces nue.
        $hauteurDispo = 4.85;
        $ecart = 0.18;
        $poids = array_map(fn ($p) => max(1, ceil(mb_strlen($p) * $taille / 18 / 78)), $puces);
        $unite = ($hauteurDispo - $ecart * (count($puces) - 1)) / max(1, array_sum($poids));
        $unite = min($unite, 0.9);
        $y = 2.0;
        foreach ($puces as $i => $puce) {
            $h = $unite * $poids[$i];
            $x .= $this->forme('Carte '.($i + 1), 0.9, $y, 11.55, $h, self::PALE, geometrie: 'roundRect', arrondi: 12000);
            $x .= $this->forme('Pastille '.($i + 1), 1.12, $y + ($h - 0.46) / 2, 0.46, 0.46, self::OR, geometrie: 'ellipse');
            $x .= $this->texte('Numéro '.($i + 1), 1.12, $y + ($h - 0.46) / 2, 0.46, 0.46, [[$this->run((string) ($i + 1), 13, self::NUIT, gras: true)]], 'ctr', ancre: 'ctr', marge: 0);
            $x .= $this->texte('Idée '.($i + 1), 1.8, $y, 10.45, $h, [[$this->run($puce, $taille, '1A1A2E')]], 'l', ancre: 'ctr');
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
            $media = 'soutenance'.(++$this->numeroMedia).'.'.$ext;
            $this->fichiers['ppt/media/'.$media] = file_get_contents($chemin);
            $rid = 'rIdImg'.$this->numeroMedia;
            $rels[] = [$rid, 'image', '../media/'.$media];

            $boiteL = 11.5;
            $boiteH = 4.55;
            $ratio = $infos[0] / max(1, $infos[1]);
            [$l, $h] = $ratio > $boiteL / $boiteH ? [$boiteL, $boiteL / $ratio] : [$boiteH * $ratio, $boiteH];
            $x .= $this->image($rid, (self::LARGEUR - $l) / 2, 1.95 + ($boiteH - $h) / 2, $l, $h, (string) ($d['legende'] ?? ''));
        }
        if (! empty($d['legende'])) {
            $x .= $this->texte('Légende', 0.9, 6.55, 11.55, 0.4, [[$this->run($d['legende'], 12, self::GRIS, italique: true)]], 'ctr');
        }

        return $x.$this->pied($n, $total, false);
    }

    private function merci(array $d): string
    {
        $x = $this->forme('Cadre', 0.45, 0.4, self::LARGEUR - 0.9, self::HAUTEUR - 0.8, null, self::OR, 1.25);
        $x .= $this->texte('Remerciement', 1, 2.2, self::LARGEUR - 2, 1.3, [[$this->run($d['titre'], 44, 'FFFFFF', gras: true, police: '+mj-lt')]], 'ctr', ancre: 'ctr');
        $x .= $this->forme('Séparateur', self::LARGEUR / 2 - 0.6, 3.65, 1.2, 0.06, self::OR);
        $x .= $this->texte('Questions', 1, 3.9, self::LARGEUR - 2, 0.6, [[$this->run($d['sous_titre'], 20, 'D9DEE8', italique: true)]], 'ctr');

        return $x.$this->texte('Auteur', 1, 5.6, self::LARGEUR - 2, 0.5, [[$this->run((string) $d['auteur'], 16, self::OR, gras: true)]], 'ctr');
    }

    private function entete(string $etiquette, string $titre): string
    {
        $x = '';
        if ($etiquette !== '') {
            $x .= $this->texte('Étiquette', 0.9, 0.5, 11.55, 0.4, [[$this->run(mb_strtoupper(mb_substr($etiquette, 0, 90)), 12, self::ARDOISE, gras: true, espacement: 100)]], 'l', marge: 0);
        }

        return $x.$this->texte('Titre', 0.9, 0.88, 11.55, 1.0, [[$this->run($titre, $this->taille($titre, [[45, 32], [70, 28], [100, 24]], 20), self::NUIT, gras: true, police: '+mj-lt')]], 'l', ancre: 'ctr', marge: 0);
    }

    private function pied(int $n, int $total, bool $avecTexte = true): string
    {
        $x = '';
        if ($avecTexte && $this->pied !== '') {
            $x .= $this->texte('Pied de page', 0.9, self::HAUTEUR - 0.55, 9.5, 0.35, [[$this->run(mb_substr($this->pied, 0, 110), 10, self::GRIS)]], 'l', marge: 0);
        }

        return $x.$this->texte('Numéro de page', self::LARGEUR - 1.9, self::HAUTEUR - 0.55, 1.0, 0.35, [[$this->run($n.' / '.$total, 10, self::GRIS)]], 'r', marge: 0);
    }

    // ------------------------------------------------------------------ Notes

    private function notes(array $d, int $n): string
    {
        $texte = trim((string) ($d['notes'] ?? ''));
        $duree = (float) ($d['duree'] ?? 1);
        $minutes = $duree < 1 ? (int) round($duree * 60).' s' : rtrim(rtrim(number_format($duree, 1, ',', ''), '0'), ',').' min';
        $paragraphes = '<a:p><a:r><a:rPr lang="fr-FR" b="1"/><a:t>'.$this->e('Durée conseillée : '.$minutes).'</a:t></a:r></a:p>';
        foreach (preg_split("/\n+/", $texte) ?: [] as $ligne) {
            if (trim($ligne) !== '') {
                $paragraphes .= '<a:p><a:r><a:rPr lang="fr-FR"/><a:t>'.$this->e(trim($ligne)).'</a:t></a:r></a:p>';
            }
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<p:notes xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main">'
            .'<p:cSld><p:spTree><p:nvGrpSpPr><p:cNvPr id="1" name=""/><p:cNvGrpSpPr/><p:nvPr/></p:nvGrpSpPr>'
            .'<p:grpSpPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="0" cy="0"/><a:chOff x="0" y="0"/><a:chExt cx="0" cy="0"/></a:xfrm></p:grpSpPr>'
            .'<p:sp><p:nvSpPr><p:cNvPr id="2" name="Image de la diapositive"/><p:cNvSpPr><a:spLocks noGrp="1" noRot="1" noChangeAspect="1"/></p:cNvSpPr><p:nvPr><p:ph type="sldImg"/></p:nvPr></p:nvSpPr><p:spPr/></p:sp>'
            .'<p:sp><p:nvSpPr><p:cNvPr id="3" name="Notes"/><p:cNvSpPr><a:spLocks noGrp="1"/></p:cNvSpPr><p:nvPr><p:ph type="body" idx="1"/></p:nvPr></p:nvSpPr><p:spPr/>'
            .'<p:txBody><a:bodyPr/><a:lstStyle/>'.$paragraphes.'</p:txBody></p:sp>'
            .'</p:spTree></p:cSld><p:clrMapOvr><a:masterClrMapping/></p:clrMapOvr></p:notes>';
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

    /**
     * @param  list<list<string>>  $paragraphes  chaque paragraphe = une liste de <a:r>
     */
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

    private function run(string $texte, float $taille, string $couleur, bool $gras = false, bool $italique = false, string $police = '+mn-lt', int $espacement = 0): string
    {
        return '<a:r><a:rPr lang="fr-FR" sz="'.(int) round($taille * 100).'"'.($gras ? ' b="1"' : '').($italique ? ' i="1"' : '').($espacement ? ' spc="'.$espacement.'"' : '').' dirty="0">'
            .'<a:solidFill><a:srgbClr val="'.$couleur.'"/></a:solidFill><a:latin typeface="'.$police.'"/></a:rPr>'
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

    /**
     * Taille de police selon la longueur du texte : [[longueur max, taille], …], puis $minimum.
     */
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
        // Retire les caractères de contrôle interdits en XML.
        $texte = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $texte) ?? '';

        return htmlspecialchars($texte, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
