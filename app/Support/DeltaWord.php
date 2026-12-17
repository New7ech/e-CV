<?php

namespace App\Support;

use Closure;
use PhpOffice\PhpWord\Element\AbstractContainer;
use PhpOffice\PhpWord\Element\TextRun;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Shared\Converter;
use PhpOffice\PhpWord\SimpleType\Jc;

/**
 * Écrit dans le fichier Word le texte d'une partie rédigée en ligne :
 * paragraphes, gras/italique/souligné, titres de section et de
 * sous-section, listes, tableaux, images et légendes numérotées.
 *
 * Les titres de section des chapitres sont numérotés comme dans l'éditeur
 * (1.1., 1.2., 1.2.1.) et utilisent les styles « Titre 2 » et « Titre 3 »
 * de Word, pour le sommaire et la table des matières.
 */
class DeltaWord
{
    /** Titres de section numérotés (chapitres). */
    public const TITRES_NUMEROTES = 'numerotes';

    /** Titres de section sans numéro (introduction, conclusion, annexes). */
    public const TITRES_SIMPLES = 'simples';

    /** Titres en simple gras, hors table des matières (pièces liminaires). */
    public const TITRES_GRAS = 'gras';

    private const ALIGNEMENTS = [
        'center' => Jc::CENTER,
        'right' => Jc::END,
        'justify' => Jc::BOTH,
    ];

    /** Le mot qui ouvre chaque légende, et le nom de sa liste dans Word. */
    public const ETIQUETTES_LEGENDE = ['tableau' => 'Tableau', 'figure' => 'Figure'];

    private int $listes = 0;

    private bool $stylesPrets = false;

    /**
     * @param  Closure(string): ?string  $cheminImage  chemin sur le disque d'une image du texte, ou null
     */
    public function __construct(
        private readonly PhpWord $word,
        private readonly float $largeurCm,
        private readonly float $hauteurCm,
        private readonly Closure $cheminImage,
    ) {}

    public function ecrire(AbstractContainer $conteneur, array $ops, string $titres = self::TITRES_SIMPLES, int $chapitre = 0): void
    {
        $this->preparerStyles();

        $lignes = $this->sansLignesVidesAuxBords(Delta::lignes($ops));
        $section = 0;
        $sousSection = 0;
        $liste = null;

        for ($i = 0, $n = count($lignes); $i < $n; $i++) {
            $ligne = $lignes[$i];
            $attributs = $ligne['attributs'];

            if (isset($attributs['table'])) {
                // Toutes les cellules qui se suivent forment un tableau.
                $cellules = [];
                while ($i < $n && isset($lignes[$i]['attributs']['table'])) {
                    $cellules[] = $lignes[$i];
                    $i++;
                }
                $i--;
                $this->tableau($conteneur, $cellules);
                $liste = null;

                continue;
            }

            if (isset($attributs['list'])) {
                // Une nouvelle liste numérotée recommence à 1.
                if ($liste === null || $liste['type'] !== $attributs['list']) {
                    $liste = ['type' => $attributs['list'], 'style' => $this->styleListe($attributs['list'])];
                }
                $run = $conteneur->addListItemRun(0, $liste['style'], $this->styleParagraphe($attributs, ['spaceAfter' => 0]));
                $this->morceaux($run, $ligne['morceaux']);

                continue;
            }
            $liste = null;

            if (isset($attributs['header'])) {
                $texte = trim(implode('', array_map(fn ($m) => $m['texte'] ?? '', $ligne['morceaux'])));
                if ($texte === '') {
                    continue;
                }

                $niveau = (int) $attributs['header'];
                if ($niveau === 2) {
                    $section++;
                    $sousSection = 0;
                } else {
                    $sousSection++;
                }

                if ($titres === self::TITRES_GRAS) {
                    $conteneur->addText($texte, ['bold' => true], ['keepNext' => true, 'alignment' => Jc::START, 'spaceBefore' => self::pt(6)]);
                } elseif ($titres === self::TITRES_NUMEROTES) {
                    $numero = $niveau === 2 ? $chapitre.'.'.$section.'. ' : $chapitre.'.'.$section.'.'.$sousSection.'. ';
                    $conteneur->addTitle($numero.$texte, $niveau);
                } else {
                    $conteneur->addTitle($texte, $niveau);
                }

                continue;
            }

            if (isset($attributs['legende'])) {
                $this->legende($conteneur, $attributs['legende'], $ligne['morceaux']);
                $liste = null;

                continue;
            }

            $style = isset($attributs['blockquote'])
                ? $this->styleParagraphe($attributs, ['indentation' => ['left' => self::cm(1), 'right' => self::cm(1)], 'lineHeight' => 1.0])
                : $this->styleParagraphe($attributs);

            if ($this->seulementDesImages($ligne['morceaux']) && ! isset($attributs['align'])) {
                $style['alignment'] = Jc::CENTER;
            }

            $run = $conteneur->addTextRun($style);
            $this->morceaux($run, $ligne['morceaux'], isset($attributs['blockquote']) ? ['italic' => true] : []);
        }
    }

    /**
     * @param  list<array{texte?: string, image?: string, attributs: array}>  $morceaux
     */
    private function morceaux(TextRun $run, array $morceaux, array $policeDeBase = []): void
    {
        foreach ($morceaux as $morceau) {
            if (isset($morceau['image'])) {
                $this->image($run, $morceau['image']);

                continue;
            }

            $a = $morceau['attributs'];
            $police = $policeDeBase;
            if (! empty($a['bold'])) {
                $police['bold'] = true;
            }
            if (! empty($a['italic'])) {
                $police['italic'] = true;
            }
            if (! empty($a['underline'])) {
                $police['underline'] = 'single';
            }
            if (($a['script'] ?? null) === 'super') {
                $police['superScript'] = true;
            } elseif (($a['script'] ?? null) === 'sub') {
                $police['subScript'] = true;
            }

            $run->addText((string) $morceau['texte'], $police ?: null);
        }
    }

    /**
     * Une légende « Tableau 1 : … » ou « Figure 1 : … ». Le numéro est un
     * champ SEQ de Word : il se suit dans tout le mémoire et alimente les
     * listes des tableaux et des figures.
     *
     * @param  list<array>  $morceaux
     */
    private function legende(AbstractContainer $conteneur, string $type, array $morceaux): void
    {
        $etiquette = self::ETIQUETTES_LEGENDE[$type];
        $texte = trim(implode('', array_map(fn ($m) => $m['texte'] ?? '', $morceaux)));
        // Les accolades créent des champs dans un texte « préservé » : on les remplace.
        $texte = strtr($texte, ['{' => '(', '}' => ')']);

        $conteneur->addPreserveText(
            $etiquette.' {SEQ '.$etiquette.' \* ARABIC}'.($texte !== '' ? ' : '.$texte : ''),
            'LegendeTexte',
            'Legende',
        );
    }

    private function image(TextRun $run, string $url): void
    {
        $chemin = ($this->cheminImage)($url);
        $taille = $chemin ? @getimagesize($chemin) : false;

        if (! $chemin || ! $taille) {
            return;
        }

        // Pixels à 96 points par pouce, ramenés en points, sans dépasser la page.
        $largeur = $taille[0] * 0.75;
        $hauteur = $taille[1] * 0.75;
        $echelle = min(1, ($this->largeurCm * 28.35) / $largeur, ($this->hauteurCm * 28.35 * 0.8) / $hauteur);

        $run->addImage($chemin, [
            'width' => round($largeur * $echelle, 1),
            'height' => round($hauteur * $echelle, 1),
        ]);
    }

    /**
     * @param  list<array{morceaux: list<array>, attributs: array}>  $cellules
     */
    private function tableau(AbstractContainer $conteneur, array $cellules): void
    {
        $lignes = [];
        $courante = null;
        foreach ($cellules as $cellule) {
            if ($courante !== $cellule['attributs']['table']) {
                $courante = $cellule['attributs']['table'];
                $lignes[] = [];
            }
            $lignes[array_key_last($lignes)][] = $cellule;
        }

        $colonnes = max(array_map('count', $lignes));
        $largeurCellule = self::cm($this->largeurCm / $colonnes);

        $table = $conteneur->addTable([
            'borderSize' => 6,
            'borderColor' => '000000',
            'cellMarginLeft' => self::cm(0.15),
            'cellMarginRight' => self::cm(0.15),
            'alignment' => Jc::CENTER,
        ]);

        foreach ($lignes as $ligne) {
            $table->addRow();
            for ($c = 0; $c < $colonnes; $c++) {
                $cell = $table->addCell($largeurCellule, ['noWrap' => false]);
                $contenu = $ligne[$c] ?? ['morceaux' => [], 'attributs' => []];
                $style = ['lineHeight' => 1.0, 'spaceAfter' => 0, 'alignment' => Jc::START];
                if (isset($contenu['attributs']['align'], self::ALIGNEMENTS[$contenu['attributs']['align']])) {
                    $style['alignment'] = self::ALIGNEMENTS[$contenu['attributs']['align']];
                }
                $this->morceaux($cell->addTextRun($style), $contenu['morceaux']);
            }
        }

        // Un peu d'air après le tableau.
        $conteneur->addText('', null, ['spaceAfter' => self::pt(6), 'lineHeight' => 1.0]);
    }

    private function styleParagraphe(array $attributs, array $plus = []): array
    {
        $style = $plus;
        if (isset($attributs['align'], self::ALIGNEMENTS[$attributs['align']])) {
            $style['alignment'] = self::ALIGNEMENTS[$attributs['align']];
        }

        return $style;
    }

    private function styleListe(string $type): string
    {
        if ($type === 'bullet') {
            return 'ListePuces';
        }

        // Un style par liste numérotée, pour que chacune recommence à 1.
        $nom = 'ListeNumerotee'.(++$this->listes);
        $this->word->addNumberingStyle($nom, [
            'type' => 'singleLevel',
            'levels' => [['format' => 'decimal', 'text' => '%1.', 'left' => 720, 'hanging' => 360, 'tabPos' => 720]],
        ]);

        return $nom;
    }

    private function preparerStyles(): void
    {
        if ($this->stylesPrets) {
            return;
        }

        $this->word->addFontStyle('LegendeTexte', ['italic' => true]);
        $this->word->addParagraphStyle('Legende', [
            'alignment' => Jc::CENTER,
            'lineHeight' => 1.0,
            'spaceBefore' => self::pt(6),
            'spaceAfter' => self::pt(6),
            'keepNext' => true,
        ]);

        $this->word->addNumberingStyle('ListePuces', [
            'type' => 'singleLevel',
            'levels' => [['format' => 'bullet', 'text' => '•', 'left' => 720, 'hanging' => 360, 'tabPos' => 720]],
        ]);
        $this->stylesPrets = true;
    }

    /**
     * @param  list<array{morceaux: list<array>, attributs: array}>  $lignes
     * @return list<array{morceaux: list<array>, attributs: array}>
     */
    private function sansLignesVidesAuxBords(array $lignes): array
    {
        $vide = fn (array $ligne) => $ligne['morceaux'] === [] && $ligne['attributs'] === [];

        while ($lignes !== [] && $vide($lignes[0])) {
            array_shift($lignes);
        }
        while ($lignes !== [] && $vide($lignes[array_key_last($lignes)])) {
            array_pop($lignes);
        }

        return $lignes;
    }

    private function seulementDesImages(array $morceaux): bool
    {
        if ($morceaux === []) {
            return false;
        }

        foreach ($morceaux as $morceau) {
            if (! isset($morceau['image']) && trim((string) ($morceau['texte'] ?? '')) !== '') {
                return false;
            }
        }

        return true;
    }

    private static function cm(float $cm): int
    {
        return (int) round(Converter::cmToTwip($cm));
    }

    private static function pt(float $points): int
    {
        return (int) round(Converter::pointToTwip($points));
    }
}
