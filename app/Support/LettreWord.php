<?php

namespace App\Support;

use App\Models\Lettre;
use PhpOffice\PhpWord\ComplexType\TblWidth;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Settings;
use PhpOffice\PhpWord\SimpleType\Jc;
use PhpOffice\PhpWord\Style\Language;

/**
 * La lettre de motivation en Word, avec la même mise en page que le PDF du modèle choisi.
 */
class LettreWord
{
    /**
     * Modèles à bandeau de couleur, assortis aux CV du même nom (PDF et Word) :
     * fond du bandeau, filet sous le bandeau, couleur de l'objet et de la signature.
     */
    public const BANDEAUX = [
        'moderne' => ['fond' => '333333', 'filet' => '8A8A8A', 'titre' => '333333'],
        'marine' => ['fond' => '1B3358', 'filet' => 'E0A531', 'titre' => '1B3358'],
        'rouge' => ['fond' => '5B0000', 'filet' => 'FF0000', 'titre' => '5B0000'],
    ];

    /** Modèles de CV livrés avec e-CV, et la lettre de la même couleur. */
    public const CV_ASSORTIS = ['modern' => 'moderne', 'marine' => 'marine', 'rouge' => 'rouge'];

    private const MARGE = 24;

    /**
     * Couleurs et en-tête de la lettre, communs au PDF et au Word ; null pour la lettre classique.
     *
     * Une lettre « reglable » prend ses propres couleurs (réglage « source » = « propre ») ou,
     * par défaut, celles du CV joint : un modèle de CV réglable, ou un des modèles livrés.
     *
     * @return array{fond: string, filet: string, titre: string, bandeau: bool, serif: bool}|null
     */
    public static function couleurs(Lettre $lettre): ?array
    {
        if (isset(self::BANDEAUX[$lettre->template])) {
            return self::BANDEAUX[$lettre->template] + ['bandeau' => true, 'serif' => false];
        }
        if ($lettre->template !== CvTheme::VUE) {
            return null;
        }

        $reglages = (array) $lettre->modele?->reglages;
        if (($reglages['source'] ?? 'cv') !== 'propre') {
            $cv = $lettre->cv;
            if ($cv && $cv->template !== CvTheme::VUE && isset(self::CV_ASSORTIS[$cv->template])) {
                return self::BANDEAUX[self::CV_ASSORTIS[$cv->template]] + ['bandeau' => true, 'serif' => false];
            }
            $reglages = $cv?->template === CvTheme::VUE ? (array) $cv->modele?->reglages : [];
        }

        return self::depuisTheme(CvTheme::depuis($reglages));
    }

    /** Les couleurs de la lettre tirées des réglages d'un modèle réglable. */
    public static function depuisTheme(array $t): array
    {
        // Avec bandeau : le bandeau du CV ; sans : la couleur de la colonne, en titre et en filet.
        $fond = $t['bandeau'] ? $t['couleur_bandeau'] : $t['couleur_colonne'];
        if (CvTheme::luminance($fond) > 0.55) {
            $fond = $t['couleur_accent'];
        }
        $filet = $t['couleur_accent'] !== $fond ? $t['couleur_accent'] : CvTheme::melange($fond, 'FFFFFF', 0.55);
        $titre = CvTheme::luminance($t['couleur_accent']) < 0.6 ? $t['couleur_accent'] : $fond;

        return ['fond' => $fond, 'filet' => $filet, 'titre' => $titre, 'bandeau' => $t['bandeau'], 'serif' => $t['police_titres'] === 'serif'];
    }

    private PhpWord $word;

    public function __construct(private readonly Lettre $lettre)
    {
    }

    public function enregistrerTemporaire(): string
    {
        $bandeau = self::couleurs($this->lettre);

        // Sans cela, un « & » dans un texte (« Kaboré & Associés ») rend le fichier illisible pour Word.
        Settings::setOutputEscapingEnabled(true);
        $this->word = new PhpWord;
        $this->word->setDefaultFontName($bandeau ? 'Calibri' : 'Times New Roman');
        $this->word->setDefaultFontSize(11.5);
        $this->word->getSettings()->setThemeFontLang(new Language('fr-FR'));

        if ($this->lettre->template === 'administrative') {
            $this->word->setDefaultFontSize(12);
            $this->administrative();
        } else {
            $section = match (true) {
                $bandeau === null => $this->classique(),
                $bandeau['bandeau'] => $this->avecBandeau($bandeau),
                default => $this->sobre($bandeau),
            };
            $this->corps($section, $bandeau['titre'] ?? '111111');
        }

        $temporaire = tempnam(sys_get_temp_dir(), 'lettreword');
        $chemin = $temporaire.'.docx';
        $this->word->save($chemin, 'Word2007');
        @unlink($temporaire);

        return $chemin;
    }

    private function classique()
    {
        $section = $this->word->addSection($this->page(22));
        $section->addText($this->lettre->nom_complet, ['size' => 13, 'bold' => true], self::paragraphe(0, 1));
        if ($qualite = $this->lettre->qualite()) {
            $section->addText($qualite, ['italic' => true], self::paragraphe());
        }
        foreach ($this->lettre->coordonnees() as $ligne) {
            $section->addText($ligne, [], self::paragraphe());
        }

        return $section;
    }

    private function avecBandeau(array $bandeau)
    {
        // Le bandeau touche le haut de la page 1. À partir de la page 2, l'en-tête rend la marge.
        $section = $this->word->addSection($this->page(0));
        $vide = fn (float $mm) => ['spacing' => self::tw($mm), 'spacingLineRule' => 'exact', 'spaceAfter' => 0];
        $section->addHeader('first')->addText('', ['size' => 1], $vide(0.1));
        $section->addHeader()->addText('', ['size' => 1], $vide(20));

        $tableau = $section->addTable([
            'width' => self::tw(210), 'unit' => 'dxa', 'layout' => 'fixed', 'cellMargin' => 0,
            'indent' => new TblWidth(-self::tw(self::MARGE)),
        ]);
        $tableau->addRow(self::tw(36), ['cantSplit' => true]);
        $cellule = $tableau->addCell(self::tw(210), [
            'bgColor' => $bandeau['fond'], 'valign' => 'center',
            'borderBottomSize' => 48, 'borderBottomColor' => $bandeau['filet'],
        ]);
        $retrait = ['indentation' => ['left' => self::tw(self::MARGE), 'right' => self::tw(self::MARGE)]];
        $cellule->addText($this->lettre->nom_complet, ['size' => 24, 'bold' => true, 'color' => CvTheme::contraste($bandeau['fond'])] + (($bandeau['serif'] ?? false) ? ['name' => 'Georgia'] : []), self::paragraphe(0, 1.5) + $retrait);
        if ($qualite = $this->lettre->qualite()) {
            $cellule->addText($qualite, ['size' => 11, 'italic' => true, 'color' => CvTheme::contraste($bandeau['fond'])], self::paragraphe() + $retrait);
        }
        if ($this->lettre->coordonnees()) {
            $cellule->addText(implode('  |  ', $this->lettre->coordonnees()), ['size' => 11, 'color' => CvTheme::contraste($bandeau['fond'])], self::paragraphe() + $retrait);
        }

        return $section;
    }

    /**
     * En-tête sans bandeau (modèle réglable) : le nom en couleur, un filet, puis les coordonnées.
     */
    private function sobre(array $c)
    {
        $section = $this->word->addSection($this->page(20));
        $section->addText($this->lettre->nom_complet, ['size' => 24, 'bold' => true, 'color' => $c['fond']] + ($c['serif'] ? ['name' => 'Georgia'] : []),
            self::paragraphe(0, 1.5) + ['borderBottomSize' => 12, 'borderBottomColor' => $c['filet'], 'borderBottomSpace' => 6]);
        if ($qualite = $this->lettre->qualite()) {
            $section->addText($qualite, ['size' => 11, 'italic' => true, 'color' => '444444'], self::paragraphe(1.5));
        }
        if ($this->lettre->coordonnees()) {
            $section->addText(implode('  |  ', $this->lettre->coordonnees()), ['size' => 11, 'color' => '444444'], self::paragraphe($qualite ? 0 : 1.5));
        }

        return $section;
    }

    private function corps($section, string $couleur): void
    {
        $lettre = $this->lettre;
        $adroite = ['indentation' => ['left' => self::tw(92)]];

        $premier = true;
        foreach ($lettre->blocDestinataire() as [$ligne, $gras]) {
            $section->addText($ligne, ['bold' => $gras], self::paragraphe($premier ? 10 : 0) + $adroite);
            $premier = false;
        }
        if ($lettre->voieHierarchique()) {
            $section->addText('Par voie hiérarchique', ['italic' => true], self::paragraphe($premier ? 10 : 2) + $adroite);
        }
        if ($date = $lettre->lieuEtDate()) {
            $section->addText($date, [], self::paragraphe(8) + $adroite);
        }

        $this->references($section, 8, 10.5);
        if ($objet = $lettre->ligneObjet()) {
            $section->addText($objet, ['bold' => true, 'color' => $couleur], self::paragraphe(11));
        }
        if ($pieces = $lettre->lignePieces()) {
            $section->addText($pieces, ['size' => 10.5], self::paragraphe(1));
        }

        $this->paragraphes($section, $lettre->paragraphes(), 8, 0);
        $this->signature($section, $couleur, 18, ['indentation' => ['left' => self::tw(92)]]);
        $this->copies($section, 10);
    }

    /**
     * Lettre administrative (même mise en page que le PDF) : expéditeur à gauche et date à droite
     * sur la même hauteur, « À Monsieur… » centré dans la moitié droite, « Objet » souligné,
     * formule d'appel en retrait, paragraphes avec alinéa, signature centrée à droite.
     */
    private function administrative(): void
    {
        $lettre = $this->lettre;
        $section = $this->word->addSection($this->page(20, 25, 22));
        $largeur = 210 - 25 - 22;

        $tableau = $section->addTable(['width' => self::tw($largeur), 'unit' => 'dxa', 'layout' => 'fixed', 'cellMargin' => 0]);
        $tableau->addRow();
        $gauche = $tableau->addCell(self::tw($largeur - 62));
        $droite = $tableau->addCell(self::tw(62));
        $gauche->addText($lettre->nom_complet, ['bold' => true], self::paragraphe());
        if ($qualite = $lettre->qualite()) {
            $gauche->addText($qualite, ['bold' => true], self::paragraphe());
        }
        foreach ($lettre->coordonneesEtiquetees() as [$etiquette, $valeur]) {
            $gauche->addText($etiquette.' : '.$valeur, [], self::paragraphe());
        }
        if ($date = $lettre->lieuEtDate()) {
            $droite->addText($date, [], self::paragraphe() + ['alignment' => Jc::END]);
        } else {
            $droite->addText('', [], self::paragraphe());
        }

        $centre = ['indentation' => ['left' => self::tw(88)], 'alignment' => Jc::CENTER];
        $premier = true;
        foreach ($lettre->blocDestinataire() as $i => [$ligne]) {
            $section->addText($i === 0 ? 'À '.$ligne : $ligne, ['bold' => true], self::paragraphe($premier ? 14 : 0) + $centre);
            $premier = false;
        }
        if ($lettre->voieHierarchique()) {
            $section->addText('Par voie hiérarchique', ['italic' => true], self::paragraphe($premier ? 14 : 2) + $centre);
        }

        $this->references($section, 10, 11);
        if ($lettre->ligneObjet()) {
            $run = $section->addTextRun(self::paragraphe(12));
            $run->addText('Objet', ['bold' => true, 'underline' => 'single']);
            $run->addText(' : '.$lettre->objetTexte(), ['bold' => true]);
        }
        if ($pieces = $lettre->lignePieces()) {
            $section->addText($pieces, ['size' => 11], self::paragraphe(1));
        }

        $paragraphes = $lettre->paragraphes();
        if (count($paragraphes) > 1 && mb_strlen($paragraphes[0]) <= 80 && str_ends_with($paragraphes[0], ',')) {
            $section->addText(array_shift($paragraphes), ['bold' => true], self::paragraphe(6) + ['indentation' => ['left' => self::tw(12)], 'keepNext' => true]);
            $this->paragraphes($section, $paragraphes, 4, 12, 3);
        } else {
            $this->paragraphes($section, $paragraphes, 6, 12, 3);
        }

        $this->signature($section, '000000', 12, ['indentation' => ['left' => self::tw(100)], 'alignment' => Jc::CENTER]);
        $this->copies($section, 12);
    }

    /** Les paragraphes du texte, justifiés ; $alinea : retrait de première ligne en mm. */
    private function paragraphes($section, array $paragraphes, float $avant, float $alinea, float $apres = 3.2): void
    {
        foreach ($paragraphes as $i => $paragraphe) {
            // Le dernier paragraphe reste avec la signature.
            $dernier = $i === count($paragraphes) - 1;
            $style = ['keepNext' => $dernier, 'keepLines' => $dernier, 'alignment' => Jc::BOTH, 'lineHeight' => 1.1] + self::paragraphe($i === 0 ? $avant : 0, $apres);
            if ($alinea > 0) {
                $style['indentation'] = ['firstLine' => self::tw($alinea), 'hanging' => null];
            }
            $run = $section->addTextRun($style);
            foreach (preg_split('/\R/u', $paragraphe) as $j => $ligne) {
                if ($j > 0) {
                    $run->addTextBreak();
                }
                $run->addText($ligne);
            }
        }
    }

    private function references($section, float $avant, float $taille): void
    {
        foreach ($this->lettre->references() as $i => $reference) {
            $section->addText($reference, ['size' => $taille], self::paragraphe($i === 0 ? $avant : 0));
        }
    }

    private function signature($section, string $couleur, float $avant, array $position): void
    {
        if (! $this->lettre->affiche('signature')) {
            return;
        }
        if ($fonction = $this->lettre->fonctionSignature()) {
            $section->addText($fonction, ['bold' => true], self::paragraphe($avant, 14) + $position + ['keepNext' => true]);
            $avant = 0;
        }
        $section->addText($this->lettre->nom_complet, ['bold' => true, 'color' => $couleur], self::paragraphe($avant) + $position);
    }

    private function copies($section, float $avant): void
    {
        $copies = $this->lettre->copies();
        if (! $copies) {
            return;
        }
        $section->addText('Copie :', ['size' => 10.5, 'underline' => 'single'], self::paragraphe($avant) + ['keepNext' => true]);
        foreach ($copies as $copie) {
            $section->addText('- '.$copie, ['size' => 10.5], self::paragraphe());
        }
    }

    private function page(float $haut, float $gauche = self::MARGE, float $droite = self::MARGE): array
    {
        return [
            'pageSizeW' => self::tw(210), 'pageSizeH' => self::tw(297),
            'marginTop' => self::tw($haut), 'marginBottom' => self::tw(18),
            'marginLeft' => self::tw($gauche), 'marginRight' => self::tw($droite),
            'headerHeight' => 0, 'footerHeight' => 0,
        ];
    }

    private static function paragraphe(float $avant = 0, float $apres = 0): array
    {
        return ['spaceBefore' => self::tw($avant), 'spaceAfter' => self::tw($apres)];
    }

    /** Millimètres en vingtièmes de point (unité de Word). */
    private static function tw(float $mm): int
    {
        return (int) round($mm * 1440 / 25.4);
    }
}
