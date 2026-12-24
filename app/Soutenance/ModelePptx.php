<?php

namespace App\Soutenance;

use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;
use ZipArchive;

/**
 * Un PowerPoint de soutenance déjà fait (souvent celui d'un camarade), utilisé
 * comme modèle : on garde son design (thème, mises en page, formes, couleurs,
 * logos, images décoratives, transitions et animations) et on remplace tout son
 * texte par celui du nouveau mémoire.
 *
 * 1. analyser() : décrit chaque diapositive du modèle, zone de texte par zone
 *    de texte (z1, z2… pour les formes, t1, t2… pour les cellules de tableau).
 * 2. L'IA choisit, pour chaque nouvelle diapositive, une diapositive du modèle
 *    et réécrit chacune de ses zones (PlanSoutenance::avecModele).
 * 3. construire() : écrit le nouveau fichier. Le contenu propre au camarade
 *    (textes non réécrits, photos et figures, graphiques, commentaires, notes,
 *    nom de l'auteur dans les propriétés du fichier) est retiré.
 */
class ModelePptx
{
    private const NS = [
        'p' => 'http://schemas.openxmlformats.org/presentationml/2006/main',
        'a' => 'http://schemas.openxmlformats.org/drawingml/2006/main',
        'r' => 'http://schemas.openxmlformats.org/officeDocument/2006/relationships',
    ];

    private const REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/';

    /** @var array<string, string> les parties du paquet d'origine */
    private array $parts = [];

    /** @var list<array{chemin: string, rels: string, notes: string, zones: list<array>, images: list<array>}> */
    private array $diapos = [];

    /** @var array<string, true> images présentes sur beaucoup de diapositives : décor à garder */
    private array $decor = [];

    public function __construct(string $chemin)
    {
        $zip = new ZipArchive;
        if ($zip->open($chemin) !== true) {
            throw new RuntimeException('Ce fichier n\'est pas un PowerPoint (.pptx) lisible.');
        }
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $nom = $zip->getNameIndex($i);
            if (! str_ends_with($nom, '/')) {
                $this->parts[$nom] = $zip->getFromIndex($i);
            }
        }
        $zip->close();

        if (! isset($this->parts['ppt/presentation.xml'], $this->parts['ppt/_rels/presentation.xml.rels'])) {
            throw new RuntimeException('Ce fichier n\'est pas un PowerPoint (.pptx) lisible.');
        }
        $this->lire();
        if ($this->diapos === []) {
            throw new RuntimeException('Le PowerPoint modèle ne contient aucune diapositive.');
        }
    }

    public function nombre(): int
    {
        return count($this->diapos);
    }

    // ------------------------------------------------------------------ Lecture

    private function lire(): void
    {
        $relsPres = $this->relations('ppt/_rels/presentation.xml.rels', 'ppt/');
        $pres = $this->dom($this->parts['ppt/presentation.xml']);
        $xp = $this->xpath($pres);

        foreach ($xp->query('//p:sldIdLst/p:sldId') as $id) {
            $rid = $id->getAttributeNS(self::NS['r'], 'id');
            $chemin = $relsPres[$rid]['cible'] ?? null;
            if (! $chemin || ! isset($this->parts[$chemin])) {
                continue;
            }
            $dossier = dirname($chemin).'/';
            $relsChemin = $dossier.'_rels/'.basename($chemin).'.rels';
            $rels = $this->relations($relsChemin, $dossier);
            $notes = '';
            foreach ($rels as $rel) {
                if (str_ends_with($rel['type'], '/notesSlide') && isset($this->parts[$rel['cible']])) {
                    $notes = $this->texteNotes($this->parts[$rel['cible']]);
                }
            }

            $dom = $this->dom($this->parts[$chemin]);
            $sx = $this->xpath($dom);
            $images = [];
            foreach ($sx->query('//p:pic//a:blip') as $blip) {
                $cible = $rels[$blip->getAttributeNS(self::NS['r'], 'embed')]['cible'] ?? null;
                if ($cible) {
                    $images[] = $cible;
                }
            }

            $this->diapos[] = [
                'chemin' => $chemin,
                'relsChemin' => $relsChemin,
                'notes' => $notes,
                'zones' => $this->zones($sx),
                'images' => array_values(array_unique($images)),
            ];
        }

        // Une image répétée sur plusieurs diapositives (bandeau, logo de pied de page) est un décor.
        $compte = [];
        foreach ($this->diapos as $d) {
            foreach ($d['images'] as $img) {
                $compte[$img] = ($compte[$img] ?? 0) + 1;
            }
        }
        foreach ($compte as $img => $n) {
            if ($n >= 2) {
                $this->decor[$img] = true;
            }
        }
    }

    /**
     * Les zones de texte d'une diapositive, dans l'ordre du document.
     */
    private function zones(DOMXPath $xp): array
    {
        $zones = [];
        $n = 0;
        foreach ($xp->query('//p:sp[p:txBody]') as $sp) {
            $n++;
            $zones[] = $this->decrireZone('z'.$n, $sp, $xp);
        }
        $n = 0;
        foreach ($xp->query('//a:tbl//a:tc[a:txBody]') as $tc) {
            $n++;
            $zones[] = $this->decrireZone('t'.$n, $tc, $xp);
        }

        return $zones;
    }

    private function decrireZone(string $id, DOMElement $noeud, DOMXPath $xp): array
    {
        $paragraphes = [];
        foreach ($xp->query('.//a:p', $noeud) as $p) {
            $paragraphes[] = trim($this->texteParagraphe($p, $xp));
        }
        $paragraphes = array_values(array_filter($paragraphes, fn ($t) => $t !== ''));
        $ph = $xp->query('.//p:nvPr/p:ph', $noeud)->item(0);
        $typePh = $ph?->getAttribute('type') ?: ($ph ? 'body' : '');
        $taille = 0;
        foreach ($xp->query('.//a:rPr[@sz] | .//a:defRPr[@sz]', $noeud) as $rpr) {
            $taille = max($taille, (int) $rpr->getAttribute('sz') / 100);
        }
        $texte = implode(' / ', $paragraphes);

        return [
            'id' => $id,
            'paragraphes' => $paragraphes,
            'texte' => $texte,
            'longueur' => mb_strlen($texte),
            'titre' => in_array($typePh, ['title', 'ctrTitle'], true),
            'taille' => $taille,
            'fixe' => $this->estFixe($noeud, $xp, $typePh, $texte),
        ];
    }

    /** Numéros de page, dates automatiques, numéros seuls : on n'y touche pas. */
    private function estFixe(DOMElement $noeud, DOMXPath $xp, string $typePh, string $texte): bool
    {
        if (in_array($typePh, ['sldNum', 'dt'], true) || $xp->query('.//a:fld', $noeud)->length > 0) {
            return true;
        }

        return $texte === '' || (bool) preg_match('/^[\s\d.\-–‹›N°]{1,6}$/u', $texte);
    }

    // ------------------------------------------------------------------ Description pour l'IA

    /**
     * Description lisible du modèle, pour la consigne de l'IA.
     */
    public function description(): string
    {
        $lignes = [];
        foreach ($this->diapos as $i => $d) {
            $n = $i + 1;
            $photos = $i === 0 ? 0 : count(array_filter($d['images'], fn ($img) => ! isset($this->decor[$img])));
            $lignes[] = "### Modèle {$n}".($photos ? " ({$photos} image(s) de contenu)" : '');
            foreach ($d['zones'] as $z) {
                if ($z['fixe']) {
                    continue;
                }
                $info = [];
                if ($z['titre']) {
                    $info[] = 'titre';
                }
                $info[] = count($z['paragraphes']).' paragraphe(s)';
                $info[] = '≈ '.$z['longueur'].' car.';
                if ($z['taille']) {
                    $info[] = $z['taille'].' pt';
                }
                $lignes[] = $z['id'].' ['.implode(', ', $info).'] « '.mb_substr($z['texte'], 0, 220).' »';
            }
            if ($d['notes'] !== '') {
                $lignes[] = 'Notes du camarade (pour le ton seulement) : « '.mb_substr($d['notes'], 0, 300).' »';
            }
            $lignes[] = '';
        }

        return implode("\n", $lignes);
    }

    /** Les identifiants de zone modifiables de la diapositive modèle n (1…). */
    public function zonesModifiables(int $n): array
    {
        return array_column(array_filter($this->diapos[$n - 1]['zones'] ?? [], fn ($z) => ! $z['fixe']), 'id');
    }

    // ------------------------------------------------------------------ Écriture

    /**
     * @param  list<array{modele: int, textes: array<string, string|list<string>>, notes?: string, image?: ?string, duree?: float}>  $nouvelles
     * @param  array{auteur?: string, titre?: string}  $proprietes
     */
    public function construire(array $nouvelles, string $chemin, array $proprietes = []): string
    {
        $parts = array_filter($this->parts, fn ($nom) => ! preg_match(
            '#^ppt/(slides|notesSlides|comments)/|^ppt/(commentAuthors|authors)\.xml$#',
            $nom
        ), ARRAY_FILTER_USE_KEY);
        $ajouts = [];
        $media = 0;
        $total = count($nouvelles);

        $notesMaster = $this->assurerNotesMaster($parts);

        $idsDiapos = '';
        $relsPres = '';
        $types = '';
        foreach (array_values($nouvelles) as $i => $nouvelle) {
            $n = $i + 1;
            $source = $this->diapos[max(1, min(count($this->diapos), (int) $nouvelle['modele'])) - 1];
            [$xml, $rels] = $this->diapositive($source, $nouvelle, $n, $parts, $ajouts, $media);

            $parts["ppt/slides/slide{$n}.xml"] = $xml;
            $parts["ppt/slides/_rels/slide{$n}.xml.rels"] = $rels;
            $parts["ppt/notesSlides/notesSlide{$n}.xml"] = NotesXml::diapositive((string) ($nouvelle['notes'] ?? ''), (float) ($nouvelle['duree'] ?? 1));
            $parts["ppt/notesSlides/_rels/notesSlide{$n}.xml.rels"] = $this->relsXml([
                ['rId1', 'notesMaster', '../notesMasters/'.basename($notesMaster)],
                ['rId2', 'slide', "../slides/slide{$n}.xml"],
            ]);
            $idsDiapos .= '<p:sldId id="'.(255 + $n).'" r:id="rIdEcv'.$n.'"/>';
            $relsPres .= '<Relationship Id="rIdEcv'.$n.'" Type="'.self::REL.'slide" Target="slides/slide'.$n.'.xml"/>';
            $types .= '<Override PartName="/ppt/slides/slide'.$n.'.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.slide+xml"/>'
                .'<Override PartName="/ppt/notesSlides/notesSlide'.$n.'.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.notesSlide+xml"/>';
        }

        // presentation.xml : nouvelle liste de diapositives, sans sections ni diaporamas personnalisés.
        $pres = $parts['ppt/presentation.xml'];
        $pres = preg_replace('#<p:sldIdLst>.*?</p:sldIdLst>|<p:sldIdLst/>#s', '<p:sldIdLst>'.$idsDiapos.'</p:sldIdLst>', $pres, 1);
        if (! str_contains($pres, '<p:sldIdLst>')) {
            $pres = preg_replace('#(</p:notesMasterIdLst>|</p:sldMasterIdLst>)#', '$1<p:sldIdLst>'.$idsDiapos.'</p:sldIdLst>', $pres, 1);
        }
        $pres = preg_replace('#<p:custShowLst>.*?</p:custShowLst>#s', '', $pres);
        $pres = preg_replace('#<p:ext uri="\{521415D9-36F7-43E2-AB2F-B90AF26B5E84\}">.*?</p:ext>#s', '', $pres);
        $parts['ppt/presentation.xml'] = $pres;

        $rp = preg_replace('#<Relationship [^>]*Type="[^"]*/(slide|commentAuthors|authors)"[^>]*/>#', '', $parts['ppt/_rels/presentation.xml.rels']);
        $parts['ppt/_rels/presentation.xml.rels'] = str_replace('</Relationships>', $relsPres.'</Relationships>', $rp);

        $ct = preg_replace('#<Override PartName="/ppt/(slides/|notesSlides/|comments/|commentAuthors\.xml|authors\.xml)[^"]*"[^>]*/>#', '', $parts['[Content_Types].xml']);
        foreach (['png' => 'image/png', 'jpeg' => 'image/jpeg', 'jpg' => 'image/jpeg'] as $ext => $mime) {
            if (! preg_match('#<Default Extension="'.$ext.'"#i', $ct)) {
                $ct = str_replace('</Types>', '<Default Extension="'.$ext.'" ContentType="'.$mime.'"/></Types>', $ct);
            }
        }
        $parts['[Content_Types].xml'] = str_replace('</Types>', $types.'</Types>', $ct);

        Proprietes::ecrire($parts, $proprietes['auteur'] ?? '', $proprietes['titre'] ?? '', $total);

        foreach ($ajouts as $nom => $contenu) {
            $parts[$nom] = $contenu;
        }

        return Paquet::ecrire($this->sansOrphelins($parts), $chemin);
    }

    /**
     * Une nouvelle diapositive : copie de la diapositive modèle, textes réécrits,
     * contenu du camarade retiré.
     *
     * @return array{0: string, 1: string} XML de la diapositive et de ses relations
     */
    private function diapositive(array $source, array $nouvelle, int $n, array $parts, array &$ajouts, int &$media): array
    {
        $dom = $this->dom($this->parts[$source['chemin']]);
        $xp = $this->xpath($dom);
        $rels = $this->relations($source['relsChemin'], dirname($source['chemin']).'/');
        $textes = is_array($nouvelle['textes'] ?? null) ? $nouvelle['textes'] : [];
        $change = false; // une forme retirée ou un nombre de paragraphes modifié

        $zones = array_column($source['zones'], null, 'id');
        $noeuds = [];
        $k = 0;
        foreach ($xp->query('//p:sp[p:txBody]') as $sp) {
            $noeuds['z'.(++$k)] = $sp;
        }
        $k = 0;
        foreach ($xp->query('//a:tbl//a:tc[a:txBody]') as $tc) {
            $noeuds['t'.(++$k)] = $tc;
        }

        foreach ($noeuds as $id => $noeud) {
            if ($zones[$id]['fixe'] ?? true) {
                continue;
            }
            $valeur = $textes[$id] ?? '';
            $lignes = array_values(array_filter(
                array_map(fn ($l) => trim((string) $l), is_array($valeur) ? $valeur : preg_split('/\n+/', (string) $valeur)),
                fn ($l) => $l !== ''
            ));

            if ($lignes === [] && $noeud->localName === 'sp' && ! $this->aUnFond($noeud, $xp)) {
                $noeud->parentNode->removeChild($noeud);
                $change = true;

                continue;
            }
            $change = $this->remplacerTexte($noeud, $lignes, $xp) || $change;
        }

        // Images : le décor reste ; une figure du nouveau mémoire prend la place de la plus grande image de contenu ; le reste part.
        $nouvelleImage = $nouvelle['image'] ?? null;
        $relsAjoutees = [];
        $contenu = [];
        foreach ($xp->query('//p:pic') as $pic) {
            $blip = $xp->query('.//a:blip', $pic)->item(0);
            $cible = $blip ? ($rels[$blip->getAttributeNS(self::NS['r'], 'embed')]['cible'] ?? null) : null;
            if ($cible && (isset($this->decor[$cible]) || $n === 1 && (int) $nouvelle['modele'] === 1)) {
                continue;
            }
            $contenu[] = $pic;
        }
        usort($contenu, fn ($a, $b) => $this->surface($b, $xp) <=> $this->surface($a, $xp));
        foreach ($contenu as $j => $pic) {
            $infos = $nouvelleImage && $j === 0 && is_file($nouvelleImage) ? @getimagesize($nouvelleImage) : false;
            if ($infos && in_array($infos[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)) {
                $ext = $infos[2] === IMAGETYPE_PNG ? 'png' : 'jpeg';
                $nom = 'ppt/media/soutenance-'.(++$media).'.'.$ext;
                $ajouts[$nom] = file_get_contents($nouvelleImage);
                $rid = 'rIdEcvImg'.$media;
                $relsAjoutees[] = [$rid, 'image', '../media/'.basename($nom)];
                $xp->query('.//a:blip', $pic)->item(0)->setAttributeNS(self::NS['r'], 'r:embed', $rid);
                $this->ajusterImage($pic, $xp, $infos[0] / max(1, $infos[1]));
                foreach ($xp->query('.//a:srcRect', $pic) as $rect) {
                    $rect->parentNode->removeChild($rect);
                }

                continue;
            }
            $pic->parentNode->removeChild($pic);
            $change = true;
        }

        // Graphiques, schémas SmartArt, objets incorporés : données du camarade.
        foreach ($xp->query('//p:graphicFrame[not(.//a:tbl)]') as $cadre) {
            if ((int) $nouvelle['modele'] === 1) {
                continue;
            }
            $cadre->parentNode->removeChild($cadre);
            $change = true;
        }

        // Les animations désignent des formes et des paragraphes précis : si la diapositive a changé, on les retire, la transition reste.
        if ($change) {
            foreach ($xp->query('/p:sld/p:timing') as $t) {
                $t->parentNode->removeChild($t);
            }
        }
        foreach ($xp->query('//p:custDataLst') as $c) {
            $c->parentNode->removeChild($c);
        }

        $xml = $dom->saveXML();

        // Relations : on garde celles encore utilisées, une nouvelle page de notes.
        $liste = [];
        foreach ($rels as $id => $rel) {
            $type = substr($rel['type'], strrpos($rel['type'], '/') + 1);
            if ($type === 'notesSlide' || ($type !== 'slideLayout' && ! str_contains($xml, '"'.$id.'"'))) {
                continue;
            }
            $liste[] = [$id, $rel['type'], $rel['brut'], $rel['externe']];
        }
        $liste[] = ['rIdEcvNotes', 'notesSlide', "../notesSlides/notesSlide{$n}.xml", false];
        foreach ($relsAjoutees as $r) {
            $liste[] = [...$r, false];
        }

        return [$xml, $this->relsXml($liste)];
    }

    /**
     * Remplace le texte d'une forme ou d'une cellule en gardant la mise en forme
     * de ses paragraphes (le n-ième nouveau paragraphe prend le style du n-ième ancien).
     *
     * @return bool vrai si le nombre de paragraphes a changé
     */
    private function remplacerTexte(DOMElement $noeud, array $lignes, DOMXPath $xp): bool
    {
        $corps = $xp->query('./p:txBody | ./a:txBody', $noeud)->item(0);
        $anciens = [];
        foreach ($xp->query('./a:p', $corps) as $p) {
            $anciens[] = $p;
        }
        $modeles = array_values(array_filter($anciens, fn ($p) => $xp->query('.//a:r', $p)->length > 0)) ?: $anciens;
        if ($modeles === []) {
            return false;
        }
        $lignes = $lignes ?: [''];

        foreach ($lignes as $i => $ligne) {
            $modele = $modeles[min($i, count($modeles) - 1)];
            $p = $modele->cloneNode(true);
            $premierRun = $xp->query('.//a:r', $modele)->item(0);
            foreach ([...$p->childNodes] as $enfant) {
                if (in_array($enfant->localName, ['r', 'br', 'fld'], true)) {
                    $p->removeChild($enfant);
                }
            }
            if ($ligne !== '') {
                $run = $premierRun ? $premierRun->cloneNode(true) : $p->ownerDocument->createElementNS(self::NS['a'], 'a:r');
                if (! $premierRun) {
                    $run->appendChild($p->ownerDocument->createElementNS(self::NS['a'], 'a:t'));
                }
                $t = $xp->query('./a:t', $run)->item(0);
                $t->textContent = '';
                $t->appendChild($p->ownerDocument->createTextNode($ligne));
                $fin = $xp->query('./a:endParaRPr', $p)->item(0);
                $fin ? $p->insertBefore($run, $fin) : $p->appendChild($run);
            }
            $corps->appendChild($p);
        }
        foreach ($anciens as $p) {
            $corps->removeChild($p);
        }

        return count($lignes) !== count($anciens);
    }

    private function aUnFond(DOMElement $sp, DOMXPath $xp): bool
    {
        if ($xp->query('./p:nvSpPr/p:nvPr/p:ph', $sp)->length > 0) {
            return false;
        }

        return $xp->query('./p:spPr/a:solidFill | ./p:spPr/a:gradFill | ./p:spPr/a:blipFill | ./p:style/a:fillRef[@idx!="0"]', $sp)->length > 0;
    }

    private function surface(DOMElement $pic, DOMXPath $xp): int
    {
        $ext = $xp->query('./p:spPr/a:xfrm/a:ext', $pic)->item(0);

        return $ext ? (int) $ext->getAttribute('cx') * (int) $ext->getAttribute('cy') / 1000 : 0;
    }

    /** Garde les proportions de la nouvelle image dans le cadre de l'ancienne, centrée. */
    private function ajusterImage(DOMElement $pic, DOMXPath $xp, float $ratio): void
    {
        $off = $xp->query('./p:spPr/a:xfrm/a:off', $pic)->item(0);
        $ext = $xp->query('./p:spPr/a:xfrm/a:ext', $pic)->item(0);
        if (! $off || ! $ext) {
            return;
        }
        $x = (int) $off->getAttribute('x');
        $y = (int) $off->getAttribute('y');
        $l = (int) $ext->getAttribute('cx');
        $h = (int) $ext->getAttribute('cy');
        if ($l <= 0 || $h <= 0) {
            return;
        }
        [$nl, $nh] = $ratio > $l / $h ? [$l, (int) ($l / $ratio)] : [(int) ($h * $ratio), $h];
        $off->setAttribute('x', (string) ($x + intdiv($l - $nl, 2)));
        $off->setAttribute('y', (string) ($y + intdiv($h - $nh, 2)));
        $ext->setAttribute('cx', (string) $nl);
        $ext->setAttribute('cy', (string) $nh);
    }

    /**
     * Les pages de notes ont besoin d'un masque des notes : on ajoute celui d'e-CV si le modèle n'en a pas.
     *
     * @return string chemin du masque des notes
     */
    private function assurerNotesMaster(array &$parts): string
    {
        foreach (array_keys($parts) as $nom) {
            if (preg_match('#^ppt/notesMasters/notesMaster\d+\.xml$#', $nom)) {
                return $nom;
            }
        }

        $gabarit = new ZipArchive;
        $gabarit->open(base_path('resources/pptx/gabarit-soutenance.pptx'));
        $parts['ppt/notesMasters/notesMaster1.xml'] = $gabarit->getFromName('ppt/notesMasters/notesMaster1.xml');
        $parts['ppt/theme/themeNotesEcv.xml'] = $gabarit->getFromName('ppt/theme/theme1.xml');
        $gabarit->close();
        $parts['ppt/notesMasters/_rels/notesMaster1.xml.rels'] = $this->relsXml([['rId1', 'theme', '../theme/themeNotesEcv.xml']]);
        $parts['[Content_Types].xml'] = str_replace('</Types>',
            '<Override PartName="/ppt/notesMasters/notesMaster1.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.notesMaster+xml"/>'
            .'<Override PartName="/ppt/theme/themeNotesEcv.xml" ContentType="application/vnd.openxmlformats-officedocument.theme+xml"/></Types>',
            $parts['[Content_Types].xml']);
        $parts['ppt/_rels/presentation.xml.rels'] = str_replace('</Relationships>',
            '<Relationship Id="rIdEcvNotesMaster" Type="'.self::REL.'notesMaster" Target="notesMasters/notesMaster1.xml"/></Relationships>',
            $parts['ppt/_rels/presentation.xml.rels']);
        $parts['ppt/presentation.xml'] = preg_replace('#</p:sldMasterIdLst>#',
            '</p:sldMasterIdLst><p:notesMasterIdLst><p:notesMasterId r:id="rIdEcvNotesMaster"/></p:notesMasterIdLst>',
            $parts['ppt/presentation.xml'], 1);

        return 'ppt/notesMasters/notesMaster1.xml';
    }

    /**
     * Retire les parties que plus rien ne désigne (images, graphiques, notes du
     * camarade) : PowerPoint signale sinon un fichier endommagé.
     */
    private function sansOrphelins(array $parts): array
    {
        do {
            $cibles = [];
            foreach ($parts as $nom => $contenu) {
                if (! str_ends_with($nom, '.rels')) {
                    continue;
                }
                $source = preg_replace('#_rels/([^/]+)\.rels$#', '$1', $nom);
                $dossier = $nom === '_rels/.rels' ? '' : (dirname($source) === '.' ? '' : dirname($source).'/');
                preg_match_all('#<Relationship\b[^>]*>#', $contenu, $m);
                foreach ($m[0] as $rel) {
                    if (str_contains($rel, 'TargetMode="External"') || ! preg_match('#Target="([^"]+)"#', $rel, $t)) {
                        continue;
                    }
                    $cibles[self::resoudre($dossier, html_entity_decode($t[1], ENT_XML1 | ENT_QUOTES))] = true;
                }
            }
            $retires = 0;
            foreach (array_keys($parts) as $nom) {
                if ($nom === '[Content_Types].xml' || str_ends_with($nom, '.rels') || isset($cibles[$nom])) {
                    continue;
                }
                unset($parts[$nom]);
                $relsPart = (dirname($nom) === '.' ? '' : dirname($nom).'/').'_rels/'.basename($nom).'.rels';
                unset($parts[$relsPart]);
                $parts['[Content_Types].xml'] = str_replace('<Override PartName="/'.$nom.'"', '<Override PartName="/__retire__"', $parts['[Content_Types].xml']);
                $retires++;
            }
            // Fichiers .rels dont la partie a disparu.
            foreach (array_keys($parts) as $nom) {
                if (str_ends_with($nom, '.rels') && $nom !== '_rels/.rels') {
                    $source = preg_replace('#_rels/([^/]+)\.rels$#', '$1', $nom);
                    if (! isset($parts[$source])) {
                        unset($parts[$nom]);
                    }
                }
            }
        } while ($retires > 0);

        $parts['[Content_Types].xml'] = preg_replace('#<Override PartName="/__retire__"[^>]*/>#', '', $parts['[Content_Types].xml']);

        return $parts;
    }

    // ------------------------------------------------------------------ Outils

    private function dom(string $xml): DOMDocument
    {
        $dom = new DOMDocument;
        $dom->preserveWhiteSpace = true;
        if (! @$dom->loadXML($xml, LIBXML_NONET | LIBXML_PARSEHUGE)) {
            throw new RuntimeException('Le PowerPoint modèle est endommagé.');
        }

        return $dom;
    }

    private function xpath(DOMDocument $dom): DOMXPath
    {
        $xp = new DOMXPath($dom);
        foreach (self::NS as $prefixe => $uri) {
            $xp->registerNamespace($prefixe, $uri);
        }

        return $xp;
    }

    /**
     * @return array<string, array{type: string, cible: string, brut: string, externe: bool}>
     */
    private function relations(string $chemin, string $dossier): array
    {
        if (! isset($this->parts[$chemin])) {
            return [];
        }
        $rels = [];
        preg_match_all('#<Relationship\b([^>]*)/?>#', $this->parts[$chemin], $m);
        foreach ($m[1] as $attributs) {
            preg_match_all('#(\w+)="([^"]*)"#', $attributs, $a);
            $att = array_combine($a[1], $a[2]);
            if (! isset($att['Id'], $att['Target'])) {
                continue;
            }
            $externe = ($att['TargetMode'] ?? '') === 'External';
            $rels[$att['Id']] = [
                'type' => $att['Type'] ?? '',
                'brut' => html_entity_decode($att['Target'], ENT_XML1 | ENT_QUOTES),
                'cible' => $externe ? $att['Target'] : self::resoudre($dossier, html_entity_decode($att['Target'], ENT_XML1 | ENT_QUOTES)),
                'externe' => $externe,
            ];
        }

        return $rels;
    }

    private static function resoudre(string $dossier, string $cible): string
    {
        if (str_starts_with($cible, '/')) {
            return ltrim($cible, '/');
        }
        $morceaux = [];
        foreach (explode('/', $dossier.$cible) as $m) {
            if ($m === '..') {
                array_pop($morceaux);
            } elseif ($m !== '' && $m !== '.') {
                $morceaux[] = $m;
            }
        }

        return implode('/', $morceaux);
    }

    private function relsXml(array $liste): string
    {
        $x = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        foreach ($liste as $r) {
            [$id, $type, $cible] = $r;
            $externe = $r[3] ?? false;
            $typeComplet = str_contains($type, '/') ? $type : self::REL.$type;
            $x .= '<Relationship Id="'.$id.'" Type="'.$typeComplet.'" Target="'.htmlspecialchars($cible, ENT_XML1 | ENT_QUOTES).'"'.($externe ? ' TargetMode="External"' : '').'/>';
        }

        return $x.'</Relationships>';
    }

    private function texteParagraphe(DOMElement $p, DOMXPath $xp): string
    {
        $t = '';
        foreach ($xp->query('.//a:t | .//a:br', $p) as $n) {
            $t .= $n->localName === 'br' ? ' ' : $n->textContent;
        }

        return $t;
    }

    private function texteNotes(string $xml): string
    {
        $dom = $this->dom($xml);
        $xp = $this->xpath($dom);
        $lignes = [];
        foreach ($xp->query('//p:sp[.//p:ph[@type="body"]]//a:p') as $p) {
            $t = trim($this->texteParagraphe($p, $xp));
            if ($t !== '') {
                $lignes[] = $t;
            }
        }

        return implode(' ', $lignes);
    }
}
