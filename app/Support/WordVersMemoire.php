<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;
use ZipArchive;

/**
 * Lit le mémoire Word d'un étudiant (.docx) et le découpe en parties
 * (pièces liminaires, introduction, chapitres, conclusion, annexes), au format
 * de l'éditeur en ligne, pour le remettre au format de l'établissement.
 *
 * Gardés : titres de section (2 niveaux), paragraphes, gras, italique, souligné,
 * exposant et indice, listes, tableaux, images (PNG, JPG), légendes, centrage.
 * Retirés : page de garde, sommaire et listes automatiques (refaits par e-CV),
 * numérotation des titres (refaite par e-CV), couleurs et polices.
 *
 * Les titres sont reconnus par leur style Word (Titre 1, Titre 2…) ou, si le
 * document n'en utilise pas, par leur forme (« CHAPITRE II : … », « 1.2. … »).
 */
class WordVersMemoire
{
    private const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    private const R = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /** Titres de niveau 1 reconnus, et la partie du mémoire qu'ils ouvrent. */
    private const PARTIES = [
        '/^d[ée]dicaces?$/iu' => 'dedicace',
        '/^remerciements?$/iu' => 'remerciements',
        '/^(liste des )?(sigles|abr[ée]viations|acronymes)/iu' => 'sigles',
        '/^r[ée]sum[ée]$/iu' => 'resume',
        '/^abstract$/iu' => 'abstract',
        '/^introduction( g[ée]n[ée]rale)?$/iu' => 'introduction',
        '/^conclusion( g[ée]n[ée]rale)?( et (recommandations|perspectives|suggestions))?$/iu' => 'conclusion',
        '/^annexes?\b/iu' => 'annexes',
        '/^(bibliographie|r[ée]f[ée]rences( bibliographiques)?|webographie)\b/iu' => 'bibliographie',
        '/^(sommaire|table des mati[èe]res|liste des (tableaux|figures|graphiques|illustrations|cartes|photos))\b/iu' => 'ignore',
    ];

    private DOMXPath $xpath;

    /** @var array<string, array{nom: string, niveau: ?int, liste: ?string}> */
    private array $styles = [];

    /** @var array<string, string> numId => 'bullet' | 'ordered' */
    private array $listes = [];

    /** @var array<string, string> rId => chemin dans le zip */
    private array $liens = [];

    private ZipArchive $zip;

    /** @var callable(string $octets, string $extension): ?string */
    private $enregistrerImage;

    private bool $stylesDeTitre = false;

    /** Bilan de l'import, pour l'afficher à la personne. */
    public array $bilan = ['chapitres' => 0, 'tableaux' => 0, 'images' => 0, 'images_ignorees' => 0, 'references' => []];

    /**
     * @param  callable(string $octets, string $extension): ?string  $enregistrerImage  garde une image et renvoie son adresse
     */
    public function __construct(private readonly string $chemin, callable $enregistrerImage)
    {
        $this->enregistrerImage = $enregistrerImage;
    }

    /**
     * @return list<array{type: string, titre: ?string, ops: list<array>}>
     *
     * @throws RuntimeException si le fichier n'est pas un Word lisible
     */
    public function lire(): array
    {
        $this->zip = new ZipArchive;
        if ($this->zip->open($this->chemin) !== true || ($xml = $this->zip->getFromName('word/document.xml')) === false) {
            throw new RuntimeException('Ce fichier n\'est pas un document Word (.docx) lisible.');
        }

        $this->lireStyles();
        $this->lireListes();
        $this->lireLiens();

        $doc = new DOMDocument;
        $doc->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT);
        $this->xpath = new DOMXPath($doc);
        $this->xpath->registerNamespace('w', self::W);
        $this->xpath->registerNamespace('r', self::R);
        $this->xpath->registerNamespace('a', 'http://schemas.openxmlformats.org/drawingml/2006/main');
        $this->xpath->registerNamespace('v', 'urn:schemas-microsoft-com:vml');

        $corps = $this->xpath->query('/w:document/w:body')->item(0);
        $blocs = $this->blocs($corps);
        $this->stylesDeTitre = (bool) array_filter($blocs, fn ($b) => $b['genre'] === 'p' && $b['niveau'] !== null);

        $parties = $this->decouper($blocs);
        $this->zip->close();

        return $parties;
    }

    // ------------------------------------------------------------------ Lecture du document

    /**
     * Les paragraphes et tableaux du corps, dans l'ordre (en entrant dans les contrôles de contenu).
     */
    private function blocs(DOMElement $parent): array
    {
        $blocs = [];
        foreach ($parent->childNodes as $noeud) {
            if (! $noeud instanceof DOMElement || $noeud->namespaceURI !== self::W) {
                continue;
            }
            if ($noeud->localName === 'p') {
                $blocs[] = $this->paragraphe($noeud);
            } elseif ($noeud->localName === 'tbl') {
                $blocs[] = ['genre' => 'tbl', 'noeud' => $noeud];
            } elseif ($noeud->localName === 'sdt') {
                // Un sommaire automatique est un contrôle de contenu : on le saute.
                if ($this->xpath->query('w:sdtPr/w:docPartObj/w:docPartGallery[contains(@w:val, "Table of Contents")]', $noeud)->length) {
                    continue;
                }
                $contenu = $this->xpath->query('w:sdtContent', $noeud)->item(0);
                if ($contenu instanceof DOMElement) {
                    array_push($blocs, ...$this->blocs($contenu));
                }
            }
        }

        return $blocs;
    }

    private function paragraphe(DOMElement $p): array
    {
        $style = $this->valeur($p, 'w:pPr/w:pStyle');
        $infos = $style !== null ? ($this->styles[$style] ?? null) : null;
        $niveau = $infos['niveau'] ?? null;
        $contour = $this->valeur($p, 'w:pPr/w:outlineLvl');
        if ($contour !== null && (int) $contour < 9) {
            $niveau = (int) $contour + 1;
        }
        // Le style « Titre » (Title) sert à la page de garde : ce n'est pas un titre de partie.
        if ($infos && preg_match('/^(title|titre)$/i', $infos['nom'])) {
            $niveau = null;
        }

        $numero = $this->valeur($p, 'w:pPr/w:numPr/w:numId') ?? ($infos['liste'] ?? null);
        if ($numero === null && $infos && preg_match('/^(list bullet|liste à puces)/iu', $infos['nom'])) {
            $numero = 'puces';
        }
        $alignement = $this->valeur($p, 'w:pPr/w:jc');

        $morceaux = [];
        foreach ($this->xpath->query('.//w:r[not(ancestor::w:r)]', $p) as $r) {
            $this->run($r, $morceaux);
        }

        $texte = trim(implode('', array_map(fn ($m) => $m['texte'] ?? '', $morceaux)));

        return [
            'genre' => 'p',
            'texte' => $texte,
            'morceaux' => $morceaux,
            'niveau' => $niveau,
            'style' => $infos['nom'] ?? '',
            'liste' => $numero !== null && $numero !== '0' && $numero !== '' ? ($this->listes[$numero] ?? 'bullet') : null,
            'centre' => in_array($alignement, ['center'], true),
            'droite' => in_array($alignement, ['right', 'end'], true),
            'gras' => $morceaux !== [] && ! array_filter($morceaux, fn ($m) => isset($m['texte']) && trim($m['texte']) !== '' && empty($m['attributs']['bold'])),
        ];
    }

    private function run(DOMElement $r, array &$morceaux): void
    {
        // Le texte d'un champ (numéro de page, sommaire…) ne sert pas.
        if ($this->xpath->query('w:instrText', $r)->length) {
            return;
        }

        $attributs = [];
        if ($this->actif($r, 'w:rPr/w:b')) {
            $attributs['bold'] = true;
        }
        if ($this->actif($r, 'w:rPr/w:i')) {
            $attributs['italic'] = true;
        }
        $souligne = $this->valeur($r, 'w:rPr/w:u');
        if ($souligne !== null && $souligne !== 'none') {
            $attributs['underline'] = true;
        }
        $position = $this->valeur($r, 'w:rPr/w:vertAlign');
        if ($position === 'superscript') {
            $attributs['script'] = 'super';
        } elseif ($position === 'subscript') {
            $attributs['script'] = 'sub';
        }
        $majuscules = $this->actif($r, 'w:rPr/w:caps');

        foreach ($r->childNodes as $enfant) {
            if (! $enfant instanceof DOMElement) {
                continue;
            }
            $texte = match ($enfant->localName) {
                't' => $enfant->textContent,
                'tab' => "\t",
                'br', 'cr' => ' ',
                'noBreakHyphen' => '-',
                default => null,
            };
            if ($texte !== null) {
                $morceaux[] = ['texte' => $majuscules ? mb_strtoupper($texte) : $texte, 'attributs' => $attributs];

                continue;
            }
            if (in_array($enfant->localName, ['drawing', 'pict', 'object'], true)) {
                $url = $this->image($enfant);
                if ($url !== null) {
                    $morceaux[] = ['image' => $url];
                }
            }
        }
    }

    private function image(DOMElement $noeud): ?string
    {
        $id = $this->xpath->query('.//a:blip/@r:embed | .//v:imagedata/@r:id', $noeud)->item(0)?->nodeValue;
        $cible = $id !== null ? ($this->liens[$id] ?? null) : null;
        $extension = $cible ? strtolower(pathinfo($cible, PATHINFO_EXTENSION)) : '';

        if (! in_array($extension, ['png', 'jpg', 'jpeg'], true)) {
            $this->bilan['images_ignorees']++;

            return null;
        }

        $octets = $this->zip->getFromName('word/'.ltrim($cible, '/'));
        $url = $octets !== false ? ($this->enregistrerImage)($octets, $extension === 'png' ? 'png' : 'jpg') : null;
        $url ? $this->bilan['images']++ : $this->bilan['images_ignorees']++;

        return $url;
    }

    // ------------------------------------------------------------------ Découpage en parties

    /**
     * @return list<array{type: string, titre: ?string, ops: list<array>}>
     */
    private function decouper(array $blocs): array
    {
        $parties = [];
        $courante = null;   // index dans $parties, ou null avant la première partie (page de garde)
        $mode = 'garde';    // garde | partie | ignore | bibliographie
        $base = 1;          // niveau du titre qui a ouvert la partie

        foreach ($blocs as $bloc) {
            if ($bloc['genre'] === 'tbl') {
                if ($mode === 'partie') {
                    $this->tableau($bloc['noeud'], $parties[$courante]['ops']);
                }

                continue;
            }

            if ($bloc['texte'] === '' && ! array_filter($bloc['morceaux'], fn ($m) => isset($m['image']))) {
                continue;
            }

            $niveau = $this->niveauTitre($bloc);
            $titre = $niveau !== null ? $this->nettoyerTitre($bloc['texte']) : null;

            if ($niveau !== null && $niveau <= 2) {
                // « PREMIÈRE PARTIE : … » regroupe des chapitres : le titre ne se garde pas.
                if (preg_match('/^((premi[èe]re|deuxi[èe]me|seconde|troisi[èe]me|quatri[èe]me)\s+partie|partie\s+([ivx]+|\d+))\b/iu', $bloc['texte'])) {
                    $mode = 'ignore';

                    continue;
                }
                if (preg_match('/^chapitre\b/iu', $bloc['texte'])) {
                    $parties[] = ['type' => 'chapitre', 'titre' => $this->titreChapitre($bloc['texte']), 'ops' => []];
                    $courante = array_key_last($parties);
                    $mode = 'partie';
                    $base = $niveau;
                    $this->bilan['chapitres']++;

                    continue;
                }
                if ($niveau === 1 || $mode !== 'partie') {
                    $type = $this->typePartie($titre);
                    if ($type === 'ignore') {
                        $mode = 'ignore';

                        continue;
                    }
                    if ($type === 'bibliographie') {
                        $mode = 'bibliographie';

                        continue;
                    }
                    if ($type !== null) {
                        $parties[] = ['type' => $type, 'titre' => null, 'ops' => []];
                        $courante = array_key_last($parties);
                        $mode = 'partie';
                        $base = $niveau;

                        continue;
                    }
                    if ($niveau === 1) {
                        // Un titre de niveau 1 qui n'est pas une partie connue : un chapitre.
                        $parties[] = ['type' => 'chapitre', 'titre' => $titre, 'ops' => []];
                        $courante = array_key_last($parties);
                        $mode = 'partie';
                        $base = 1;
                        $this->bilan['chapitres']++;

                        continue;
                    }
                }
            }

            if ($mode === 'bibliographie') {
                $this->bilan['references'][] = $bloc['texte'];

                continue;
            }
            if ($mode !== 'partie') {
                continue;
            }

            $ops = &$parties[$courante]['ops'];
            if ($niveau !== null && $titre !== '') {
                $ops[] = ['insert' => $titre];
                $ops[] = ['insert' => "\n", 'attributes' => ['header' => $niveau >= 10 ? 'profondeur-'.($niveau - 10) : max(2, min(3, $niveau - $base + 1))]];
            } else {
                $this->lignes($bloc, $ops);
            }
            unset($ops);
        }

        return array_map(fn ($partie) => ['ops' => $this->niveauxRelatifs($partie['ops'])] + $partie, $parties);
    }

    /**
     * Titres repérés par leur numérotation : dans chaque partie, la profondeur la plus
     * haute devient titre de section (2) et les suivantes sous-sections (3).
     */
    private function niveauxRelatifs(array $ops): array
    {
        $profondeurs = [];
        foreach ($ops as $op) {
            if (is_string($op['attributes']['header'] ?? null)) {
                $profondeurs[] = (int) substr($op['attributes']['header'], strlen('profondeur-'));
            }
        }
        if (! $profondeurs) {
            return $ops;
        }
        $distinctes = array_values(array_unique($profondeurs));
        sort($distinctes);

        foreach ($ops as &$op) {
            if (is_string($op['attributes']['header'] ?? null)) {
                $p = (int) substr($op['attributes']['header'], strlen('profondeur-'));
                $op['attributes']['header'] = array_search($p, $distinctes, true) === 0 ? 2 : 3;
            }
        }

        return $ops;
    }

    /**
     * Niveau de titre d'un paragraphe : par son style, ou par sa forme si le document n'a pas de styles de titre.
     */
    private function niveauTitre(array $bloc): ?int
    {
        if ($bloc['liste'] !== null && $bloc['niveau'] === null) {
            return null;
        }
        // Une ligne de sommaire tapé à la main (« Chapitre I ........ 3 ») n'est pas un titre.
        if (preg_match('/(\.{4,}|…{2,}|\t)\s*\d*\s*$/u', $bloc['texte'])) {
            return null;
        }
        if ($this->stylesDeTitre) {
            return $bloc['niveau'];
        }

        $texte = $bloc['texte'];
        $court = mb_strlen($texte) <= 160 && ! preg_match('/[.;,]$/u', $texte);
        $marque = $bloc['gras'] || ($texte === mb_strtoupper($texte) && preg_match('/\p{Lu}{3,}/u', $texte));

        if (! $court) {
            return null;
        }
        if (preg_match('/^chapitre\b/iu', $texte)
            || ($marque && preg_match('/^((premi[èe]re|deuxi[èe]me|seconde|troisi[èe]me)\s+partie|partie\s+([ivx]+|\d+))\b/iu', $texte))
            || ($marque && $this->typePartie($this->nettoyerTitre($texte)) !== null)) {
            return 1;
        }
        if (! $marque) {
            return null;
        }
        // Titre numéroté : sa profondeur (« I. » = 1, « 1.2. » = 2, « 1.2.3. » = 3) est
        // convertie plus bas en niveau relatif à la partie (voir niveauxRelatifs()).
        if (preg_match('/^((?:\d+|[IVX]+|[A-Z])(?:\.\d+)*)[\.\)]?\s/u', $texte, $m) && preg_match('/[\.\)]/u', mb_substr($texte, 0, mb_strlen($m[1]) + 1))) {
            return 10 + substr_count($m[1], '.') + 1;
        }

        return null;
    }

    private function typePartie(?string $titre): ?string
    {
        $titre = trim((string) $titre);
        foreach (self::PARTIES as $motif => $type) {
            if (preg_match($motif, $titre)) {
                return $type;
            }
        }

        return null;
    }

    /**
     * « 1.2. Les objectifs » → « Les objectifs » : e-CV numérote lui-même les titres.
     */
    private function nettoyerTitre(string $texte): string
    {
        $texte = preg_replace('/^\s*((\d+|[IVXLC]+|[A-Z])[\.\)]\s*)+(\d+[\.\)]?\s*)*[-–—:]?\s*/u', '', $texte);

        return trim((string) preg_replace('/\s+/u', ' ', (string) $texte));
    }

    /**
     * « CHAPITRE II : PRÉSENTATION DE LA ZONE » → « Présentation de la zone ».
     */
    private function titreChapitre(string $texte): string
    {
        $titre = preg_replace('/^chapitre\s*([ivxlc]+|\d+|premier|deuxi[èe]me|troisi[èe]me|quatri[èe]me|cinqui[èe]me)?\s*[:.\-–—]?\s*/iu', '', $texte);
        $titre = trim((string) $titre);

        if ($titre !== '' && $titre === mb_strtoupper($titre)) {
            $titre = mb_strtoupper(mb_substr($titre, 0, 1)).mb_strtolower(mb_substr($titre, 1));
        }

        return $titre !== '' ? $titre : 'Chapitre à nommer';
    }

    /**
     * Un paragraphe ordinaire, une liste ou une légende, en opérations de l'éditeur.
     */
    private function lignes(array $bloc, array &$ops): void
    {
        $ligne = [];
        if ($bloc['liste']) {
            $ligne['list'] = $bloc['liste'];
        } elseif ($bloc['centre']) {
            $ligne['align'] = 'center';
        } elseif ($bloc['droite']) {
            $ligne['align'] = 'right';
        }

        $morceaux = $bloc['morceaux'];
        if (preg_match('/^(tableau|figure|graphique|carte|photo|image)\s*(n°\s*)?\d+\s*[:.\-–—]\s*(.+)$/iu', $bloc['texte'], $m)
            && (mb_strlen($bloc['texte']) <= 250 || preg_match('/caption|l[ée]gende/i', $bloc['style']))) {
            // Légende numérotée : e-CV refait « Tableau N : » et la liste des tableaux.
            $ligne = ['legende' => mb_strtolower($m[1]) === 'tableau' ? 'tableau' : 'figure'];
            $morceaux = [['texte' => trim($m[3]), 'attributs' => []]];
        }

        foreach ($morceaux as $morceau) {
            if (isset($morceau['image'])) {
                // Une image se place sur sa propre ligne.
                $ops[] = ['insert' => ['image' => $morceau['image']]];

                continue;
            }
            $texte = str_replace("\t", ' ', $morceau['texte']);
            if ($texte === '') {
                continue;
            }
            $ops[] = $morceau['attributs'] ? ['insert' => $texte, 'attributes' => $morceau['attributs']] : ['insert' => $texte];
        }

        $ops[] = $ligne ? ['insert' => "\n", 'attributes' => $ligne] : ['insert' => "\n"];
    }

    private function tableau(DOMElement $tableau, array &$ops): void
    {
        $this->bilan['tableaux']++;
        foreach ($this->xpath->query('w:tr', $tableau) as $tr) {
            $rangee = 'row-'.substr(bin2hex(random_bytes(6)), 0, 10);
            foreach ($this->xpath->query('w:tc', $tr) as $tc) {
                $texte = [];
                foreach ($this->xpath->query('.//w:p', $tc) as $p) {
                    $t = trim($this->paragraphe($p)['texte']);
                    if ($t !== '') {
                        $texte[] = $t;
                    }
                }
                $cellule = implode(' ', $texte);
                if ($cellule !== '') {
                    $ops[] = ['insert' => str_replace("\t", ' ', $cellule)];
                }
                $ops[] = ['insert' => "\n", 'attributes' => ['table' => $rangee]];
            }
        }
    }

    // ------------------------------------------------------------------ Styles, listes, liens

    private function lireStyles(): void
    {
        $xml = $this->zip->getFromName('word/styles.xml');
        if ($xml === false) {
            return;
        }
        $doc = new DOMDocument;
        $doc->loadXML($xml, LIBXML_NONET);
        $xpath = new DOMXPath($doc);
        $xpath->registerNamespace('w', self::W);

        foreach ($xpath->query('//w:style[@w:type="paragraph"]') as $style) {
            $id = $style->getAttributeNS(self::W, 'styleId');
            $nom = (string) $xpath->query('w:name/@w:val', $style)->item(0)?->nodeValue;
            $niveau = null;
            if (preg_match('/^(heading|titre|überschrift|titulo)\s*(\d)$/iu', $nom, $m)) {
                $niveau = (int) $m[2];
            }
            $contour = $xpath->query('w:pPr/w:outlineLvl/@w:val', $style)->item(0)?->nodeValue;
            if ($contour !== null && (int) $contour < 9) {
                $niveau = (int) $contour + 1;
            }
            // Un style de liste (« Liste à puces ») porte sa numérotation dans le style.
            $liste = $xpath->query('w:pPr/w:numPr/w:numId/@w:val', $style)->item(0)?->nodeValue;
            $this->styles[$id] = ['nom' => $nom, 'niveau' => $niveau, 'liste' => $liste];
        }
    }

    private function lireListes(): void
    {
        $xml = $this->zip->getFromName('word/numbering.xml');
        if ($xml === false) {
            return;
        }
        $doc = new DOMDocument;
        $doc->loadXML($xml, LIBXML_NONET);
        $xpath = new DOMXPath($doc);
        $xpath->registerNamespace('w', self::W);

        $formats = [];
        foreach ($xpath->query('//w:abstractNum') as $abstrait) {
            $format = $xpath->query('w:lvl[@w:ilvl="0"]/w:numFmt/@w:val', $abstrait)->item(0)?->nodeValue;
            $formats[$abstrait->getAttributeNS(self::W, 'abstractNumId')] = $format === 'bullet' || $format === null ? 'bullet' : 'ordered';
        }
        foreach ($xpath->query('//w:num') as $num) {
            $abstrait = $xpath->query('w:abstractNumId/@w:val', $num)->item(0)?->nodeValue;
            $this->listes[$num->getAttributeNS(self::W, 'numId')] = $formats[$abstrait] ?? 'bullet';
        }
    }

    private function lireLiens(): void
    {
        $xml = $this->zip->getFromName('word/_rels/document.xml.rels');
        if ($xml === false) {
            return;
        }
        $doc = new DOMDocument;
        $doc->loadXML($xml, LIBXML_NONET);
        foreach ($doc->getElementsByTagName('Relationship') as $lien) {
            if (str_ends_with($lien->getAttribute('Type'), '/image') && $lien->getAttribute('TargetMode') !== 'External') {
                $this->liens[$lien->getAttribute('Id')] = $lien->getAttribute('Target');
            }
        }
    }

    private function valeur(DOMElement $noeud, string $chemin): ?string
    {
        $element = $this->xpath->query($chemin, $noeud)->item(0);

        return $element instanceof DOMElement && $element->hasAttributeNS(self::W, 'val')
            ? $element->getAttributeNS(self::W, 'val')
            : ($element instanceof DOMElement ? '' : null);
    }

    /**
     * Une propriété comme <w:b/> est active si elle est présente sans w:val="0"/"false".
     */
    private function actif(DOMElement $noeud, string $chemin): bool
    {
        $valeur = $this->valeur($noeud, $chemin);

        return $valeur !== null && ! in_array($valeur, ['0', 'false', 'off'], true);
    }
}
