<?php

namespace App\Support;

use App\Http\Controllers\MemoireRedactionController;
use App\Models\Memoire;
use App\Models\MemoirePartie;
use PhpOffice\PhpWord\Element\Section;
use PhpOffice\PhpWord\Element\TextRun;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Settings;
use PhpOffice\PhpWord\Shared\Converter;
use PhpOffice\PhpWord\SimpleType\Jc;
use PhpOffice\PhpWord\Style\Language;
use PhpOffice\PhpWord\Style\TOC;

/**
 * Construit le fichier Word d'un mémoire, au format de son modèle :
 *
 * 1. la page de garde (sans numéro de page) ;
 * 2. les pièces liminaires, numérotées en chiffres romains (dédicace,
 *    remerciements, sigles, sommaire, listes, résumé) ;
 * 3. le corps, numéroté à partir de 1 (introduction, chapitres et sections,
 *    conclusion, bibliographie, annexes, table des matières).
 *
 * Les titres utilisent les vrais styles « Titre 1, 2, 3 » de Word : le sommaire
 * et la table des matières se remplissent quand on met à jour les champs.
 * Les légendes « Tableau n » et « Figure n » alimentent de la même façon les
 * listes des tableaux et des figures (voir DocxRetouche). La bibliographie
 * reprend les références saisies, au style du modèle (voir Bibliographie).
 *
 * Une fois la rédaction en ligne commencée, chaque partie reprend le texte
 * rédigé (voir DeltaWord) ; une partie encore vide garde sa consigne en gris.
 * Avant, les chapitres viennent du plan, avec des consignes à compléter.
 */
class MemoireWord
{
    private const GRIS = '7F7F7F';

    private PhpWord $word;

    /** @var array<string, mixed> */
    private array $reglages;

    private DeltaWord $texte;

    /**
     * Les listes des tableaux et des figures à poser après l'écriture :
     * repère du paragraphe => étiquette des légendes (« Tableau », « Figure »).
     *
     * @var array<string, string>
     */
    private array $listes = [];

    /**
     * @param  bool  $apercu  mention « APERÇU – NON PAYÉ » en haut de chaque page
     */
    public function __construct(private readonly Memoire $memoire, private readonly bool $apercu = false)
    {
        $this->reglages = $memoire->reglages();
    }

    public function build(): PhpWord
    {
        Settings::setOutputEscapingEnabled(true);

        $this->word = new PhpWord;
        $this->configureDocument();
        $this->texte = new DeltaWord(
            $this->word,
            $this->largeurUtile(),
            29.7 - (float) $this->reglages['marge_haut'] - (float) $this->reglages['marge_bas'],
            fn (string $url) => MemoireRedactionController::cheminImage($this->memoire, $url),
        );

        $this->pageDeGarde($this->newSection());
        $this->piecesLiminaires($this->newSection(numerote: 'roman'));
        $this->corps($this->newSection(numerote: 'arabic'));

        return $this->word;
    }

    /**
     * Enregistre le fichier dans un dossier temporaire et renvoie son chemin.
     */
    public function saveTemporary(): string
    {
        $temporaire = tempnam(sys_get_temp_dir(), 'memoire-');
        $path = $temporaire.'.docx';
        @unlink($temporaire);
        IOFactory::createWriter($this->build(), 'Word2007')->save($path);

        DocxRetouche::appliquer($path, $this->listes, self::cm($this->largeurUtile()));

        return $path;
    }

    private function configureDocument(): void
    {
        $police = (string) $this->reglages['police'];
        $taille = (float) $this->reglages['taille_police'];

        $this->word->setDefaultFontName($police);
        $this->word->setDefaultFontSize($taille);
        $this->word->setDefaultParagraphStyle([
            'alignment' => Jc::BOTH,
            'lineHeight' => (float) $this->reglages['interligne'],
            'spaceAfter' => self::pt(6),
        ]);

        $settings = $this->word->getSettings();
        $settings->setThemeFontLang(new Language(Language::FR_FR));
        // Word propose de mettre à jour le sommaire et la table des matières à l'ouverture.
        $settings->setUpdateFields(true);

        $this->word->getDocInfo()
            ->setTitle($this->memoire->titre)
            ->setCreator($this->memoire->auteur)
            ->setSubject($this->memoire->diplome);

        $titre = ['alignment' => Jc::LEFT, 'lineHeight' => 1.0, 'keepNext' => true];
        $this->word->addTitleStyle(1, ['bold' => true, 'size' => $taille + 2, 'allCaps' => true],
            array_merge($titre, ['alignment' => Jc::CENTER, 'pageBreakBefore' => true, 'spaceBefore' => 0, 'spaceAfter' => self::pt(18)]));
        $this->word->addTitleStyle(2, ['bold' => true, 'size' => $taille + 1],
            $titre + ['spaceBefore' => self::pt(12), 'spaceAfter' => self::pt(6)]);
        $this->word->addTitleStyle(3, ['bold' => true, 'italic' => true, 'size' => $taille],
            $titre + ['spaceBefore' => self::pt(6), 'spaceAfter' => self::pt(6)]);

        // Titres des pièces liminaires : même aspect qu'un titre de chapitre,
        // mais hors du sommaire et de la table des matières.
        $this->word->addFontStyle('TitreLiminaireTexte', ['bold' => true, 'size' => $taille + 2, 'allCaps' => true]);
        $this->word->addParagraphStyle('TitreLiminaire', [
            'alignment' => Jc::CENTER,
            'lineHeight' => 1.0,
            'spaceAfter' => self::pt(18),
            'keepNext' => true,
        ]);
        $this->word->addFontStyle('ACompleter', ['italic' => true, 'color' => self::GRIS]);
        $this->word->addParagraphStyle('Centre', ['alignment' => Jc::CENTER, 'lineHeight' => 1.0, 'spaceAfter' => 0]);
    }

    /**
     * Une section A4 aux marges du modèle. Le pied de page porte le numéro
     * de page, en chiffres romains ou arabes, recommencé à 1.
     */
    private function newSection(?string $numerote = null): Section
    {
        // A4, en nombres entiers de twips (Word refuse les décimales).
        $style = [
            'pageSizeW' => 11906,
            'pageSizeH' => 16838,
            'marginTop' => self::cm((float) $this->reglages['marge_haut']),
            'marginBottom' => self::cm((float) $this->reglages['marge_bas']),
            'marginLeft' => self::cm((float) $this->reglages['marge_gauche']),
            'marginRight' => self::cm((float) $this->reglages['marge_droite']),
        ];

        if ($numerote) {
            $style['pageNumberingStart'] = 1;
        }

        $section = $this->word->addSection($style);

        if ($this->apercu) {
            $section->addHeader()->addText(Filigrane::TEXTE.' · aperçu du mémoire, disponible sans cette mention une fois payé',
                ['bold' => true, 'color' => 'C00000', 'size' => 10], ['alignment' => Jc::CENTER, 'spaceAfter' => 0]);
        }

        if ($numerote) {
            $run = $section->addFooter()->addTextRun(['alignment' => Jc::CENTER]);
            $run->addField('PAGE', ['format' => $numerote === 'roman' ? 'roman' : 'Arabic']);
        }

        return $section;
    }

    private function largeurUtile(): float
    {
        return 21.0 - (float) $this->reglages['marge_gauche'] - (float) $this->reglages['marge_droite'];
    }

    // ------------------------------------------------------------------
    // Page de garde
    // ------------------------------------------------------------------

    private function pageDeGarde(Section $section): void
    {
        $m = $this->memoire;
        $r = $this->reglages;
        $petit = max(9, (float) $r['taille_police'] - 1);
        $separateur = '**********';
        $centre = ['alignment' => Jc::CENTER, 'lineHeight' => 1.0, 'spaceAfter' => 0];

        // En-tête à deux colonnes : établissement à gauche, pays et devise à droite.
        $largeur = $this->largeurUtile();
        $entete = $section->addTable(['cellMargin' => 0, 'width' => self::cm($largeur)]);
        $entete->addRow();
        $gauche = $entete->addCell(self::cm($largeur * 0.62), ['noWrap' => false]);
        $droite = $entete->addCell(self::cm($largeur * 0.38), ['noWrap' => false]);

        $lignes = array_values(array_filter([
            mb_strtoupper((string) $r['ministere']),
            mb_strtoupper((string) $r['universite']),
            $m->ufr ?: null,
            $m->departement ? $this->ligneDepartement($m->departement) : null,
        ]));
        foreach ($lignes as $i => $ligne) {
            if ($i > 0) {
                $gauche->addText($separateur, ['size' => $petit], $centre);
            }
            $gauche->addText($ligne, ['bold' => true, 'size' => $petit], $centre);
        }

        $droite->addText(mb_strtoupper((string) $r['pays']), ['bold' => true, 'size' => $petit], $centre);
        $droite->addText($separateur, ['size' => $petit], $centre);
        $droite->addText((string) $r['devise'], ['italic' => true, 'size' => $petit], $centre);

        if ($m->numero_ordre) {
            $section->addText('N° d\'ordre : '.$m->numero_ordre, ['size' => $petit],
                ['alignment' => Jc::END, 'spaceBefore' => self::pt(12), 'spaceAfter' => 0]);
        }

        // Diplôme, option, spécialité
        $section->addText(mb_strtoupper($m->diplome), ['bold' => true, 'size' => 16],
            $centre + ['spaceBefore' => self::pt(30), 'spaceAfter' => self::pt(6)]);
        if ($m->filiere) {
            $section->addText('Option : '.$m->filiere, ['size' => $petit + 1], $centre);
        }
        if ($m->specialite) {
            $section->addText('Spécialité : '.$m->specialite, ['size' => $petit + 1], $centre);
        }

        // Le titre, encadré
        $section->addText('', null, $centre + ['spaceBefore' => self::pt(12)]);
        $cadre = $section->addTable([
            'borderSize' => 12,
            'borderColor' => '000000',
            'cellMargin' => self::cm(0.3),
            'alignment' => Jc::CENTER,
        ]);
        $cadre->addRow();
        $cellule = $cadre->addCell(self::cm($largeur), ['noWrap' => false]);
        $cellule->addText(mb_strtoupper($m->titre), ['bold' => true, 'size' => 15], $centre);
        if ($m->sous_titre) {
            $cellule->addText($m->sous_titre, ['italic' => true, 'size' => 13], $centre + ['spaceBefore' => self::pt(6)]);
        }

        // L'auteur
        $presente = $m->date_soutenance
            ? 'Présenté et soutenu publiquement le '.$m->date_soutenance->locale('fr')->translatedFormat('j F Y').' par :'
            : 'Présenté par :';
        $section->addText($presente, ['size' => $petit + 1], $centre + ['spaceBefore' => self::pt(24)]);
        $section->addText($m->auteur, ['bold' => true, 'size' => 14], $centre + ['spaceBefore' => self::pt(4)]);

        // Direction et encadrement
        $direction = array_values(array_filter([
            $m->directeur ? ['Directeur de mémoire', $m->directeur, $m->directeur_grade] : null,
            $m->codirecteur ? ['Codirecteur', $m->codirecteur, $m->codirecteur_grade] : null,
            $m->encadreur ? ['Encadreur', $m->encadreur, $m->encadreur_grade] : null,
        ]));
        if ($direction) {
            $section->addText('', null, $centre + ['spaceBefore' => self::pt(12)]);
            $table = $section->addTable(['cellMargin' => 0, 'alignment' => Jc::CENTER]);
            $table->addRow();
            foreach ($direction as [$role, $nom, $grade]) {
                $cell = $table->addCell(self::cm($largeur / count($direction)), ['noWrap' => false]);
                $cell->addText($role.' :', ['underline' => 'single', 'size' => $petit], $centre);
                $cell->addText($nom, ['bold' => true, 'size' => $petit], $centre);
                if ($grade) {
                    $cell->addText($grade, ['italic' => true, 'size' => $petit], $centre);
                }
            }
        }

        // Jury
        $jury = $m->membresJury();
        if ($jury) {
            $section->addText('Membres du jury :', ['bold' => true, 'underline' => 'single', 'size' => $petit],
                ['alignment' => Jc::START, 'lineHeight' => 1.0, 'spaceBefore' => self::pt(14), 'spaceAfter' => 0]);
            foreach ($jury as $membre) {
                $run = $section->addTextRun(['alignment' => Jc::START, 'lineHeight' => 1.0, 'spaceAfter' => 0]);
                if ($membre['role'] !== '') {
                    $run->addText($membre['role'].' : ', ['size' => $petit]);
                }
                $run->addText($membre['nom'], ['bold' => true, 'size' => $petit]);
                if ($membre['grade'] !== '') {
                    $run->addText(', '.$membre['grade'], ['italic' => true, 'size' => $petit]);
                }
            }
        }

        $section->addText('Année académique : '.$m->annee_academique, ['bold' => true, 'size' => $petit + 1],
            $centre + ['spaceBefore' => self::pt(24)]);
    }

    private function ligneDepartement(string $departement): string
    {
        return preg_match('/^d[ée]partement\b/iu', $departement) ? $departement : 'Département '.$departement;
    }

    // ------------------------------------------------------------------
    // Pièces liminaires
    // ------------------------------------------------------------------

    private function piecesLiminaires(Section $section): void
    {
        $premiere = true;
        foreach (['dedicace', 'remerciements', 'sigles'] as $type) {
            $this->titreLiminaire($section, MemoirePartie::TYPES[$type], ! $premiere);
            $this->contenuLiminaire($section, $type);
            $premiere = false;
        }

        $this->titreLiminaire($section, 'Sommaire');
        $section->addTOC(['size' => (float) $this->reglages['taille_police']], ['tabLeader' => TOC::TAB_LEADER_DOT], 1, 2);

        foreach (DeltaWord::ETIQUETTES_LEGENDE as $type => $etiquette) {
            $this->titreLiminaire($section, $type === 'tableau' ? 'Liste des tableaux' : 'Liste des figures');

            if ($this->aDesLegendes($type)) {
                // Un paragraphe repère, remplacé par une vraie liste Word (champ TOC \c) après l'écriture.
                $repere = 'ECV-LISTE-'.bin2hex(random_bytes(8));
                $this->listes[$repere] = $etiquette;
                $section->addText($repere);
            } else {
                $this->aCompleter($section, '[Ajoutez des légendes « '.$etiquette.' » dans la rédaction : la liste se remplit toute seule]');
            }
        }

        foreach (['resume', 'abstract'] as $type) {
            $this->titreLiminaire($section, MemoirePartie::TYPES[$type]);
            $this->contenuLiminaire($section, $type);
        }
    }

    private function contenuLiminaire(Section $section, string $type): void
    {
        $partie = $this->partie($type);

        if ($partie && ! $partie->estVide()) {
            $this->texte->ecrire($section, $partie->ops(), DeltaWord::TITRES_GRAS);
        } else {
            $this->aCompleter($section, '['.MemoirePartie::CONSIGNES[$type].']');
        }
    }

    /**
     * La partie rédigée d'un type donné, si la rédaction a commencé.
     */
    private function partie(string $type): ?MemoirePartie
    {
        return $this->memoire->parties->firstWhere('type', $type);
    }

    private function titreLiminaire(Section $section, string $titre, bool $nouvellePage = true): void
    {
        if ($nouvellePage) {
            $section->addPageBreak();
        }
        $section->addText($titre, 'TitreLiminaireTexte', 'TitreLiminaire');
    }

    private function aCompleter(Section $section, string $consigne): void
    {
        $section->addText($consigne, 'ACompleter');
    }

    // ------------------------------------------------------------------
    // Corps du mémoire
    // ------------------------------------------------------------------

    private function corps(Section $section): void
    {
        if ($this->memoire->parties->isEmpty()) {
            $this->corpsDepuisLePlan($section);
        } else {
            $this->corpsRedige($section);
        }

        $section->addPageBreak();
        $section->addText('Table des matières', 'TitreLiminaireTexte', 'TitreLiminaire');
        $section->addTOC(['size' => (float) $this->reglages['taille_police']], ['tabLeader' => TOC::TAB_LEADER_DOT], 1, 3);
    }

    /**
     * Avant la rédaction en ligne : le squelette tiré du plan, à compléter.
     */
    private function corpsDepuisLePlan(Section $section): void
    {
        $section->addTitle('Introduction générale', 1);
        $this->aCompleter($section, '[Contexte et justification, problématique, objectifs, hypothèses, plan du mémoire]');

        $chapitres = $this->memoire->chapitres() ?: [['titre' => 'Premier chapitre', 'sections' => []]];

        foreach ($chapitres as $i => $chapitre) {
            $section->addTitle($this->numeroChapitre($i + 1).$chapitre['titre'], 1);
            $this->aCompleter($section, '[Introduction du chapitre]');

            foreach ($chapitre['sections'] as $j => $titreSection) {
                $section->addTitle(($i + 1).'.'.($j + 1).'. '.$titreSection, 2);
                $section->addTitle(($i + 1).'.'.($j + 1).'.1. [Sous-section]', 3);
                $this->aCompleter($section, '[Texte]');
            }

            $this->aCompleter($section, '[Conclusion du chapitre]');
        }

        $section->addTitle('Conclusion générale', 1);
        $this->aCompleter($section, '[Rappel de la problématique, principaux résultats, limites et perspectives]');

        $this->bibliographie($section);

        $section->addTitle('Annexes', 1);
        $this->aCompleter($section, '[Annexe 1 : questionnaire, guide d\'entretien, cartes, tableaux détaillés…]');
    }

    /**
     * Le texte rédigé en ligne, partie par partie.
     */
    private function corpsRedige(Section $section): void
    {
        $this->partieRedigee($section, 'introduction', MemoirePartie::TYPES['introduction']);

        foreach ($this->memoire->chapitresRediges() as $i => $chapitre) {
            $section->addTitle($this->numeroChapitre($i + 1).($chapitre->titre ?: 'Chapitre à nommer'), 1);

            if ($chapitre->estVide()) {
                $this->aCompleter($section, '['.MemoirePartie::CONSIGNES['chapitre'].']');
            } else {
                $this->texte->ecrire($section, $chapitre->ops(), DeltaWord::TITRES_NUMEROTES, $i + 1);
            }
        }

        $this->partieRedigee($section, 'conclusion', MemoirePartie::TYPES['conclusion']);
        $this->bibliographie($section);
        $this->partieRedigee($section, 'annexes', MemoirePartie::TYPES['annexes']);
    }

    private function partieRedigee(Section $section, string $type, string $titre): void
    {
        $section->addTitle($titre, 1);
        $partie = $this->partie($type);

        if ($partie && ! $partie->estVide()) {
            $this->texte->ecrire($section, $partie->ops(), DeltaWord::TITRES_SIMPLES);
        } else {
            $this->aCompleter($section, '['.MemoirePartie::CONSIGNES[$type].']');
        }
    }

    /**
     * Le texte rédigé contient-il au moins une légende de ce type ?
     */
    private function aDesLegendes(string $type): bool
    {
        foreach ($this->memoire->parties as $partie) {
            foreach ($partie->ops() as $op) {
                if (($op['attributes']['legende'] ?? null) === $type) {
                    return true;
                }
            }
        }

        return false;
    }

    private function bibliographie(Section $section): void
    {
        $section->addTitle('Bibliographie', 1);

        $style = Bibliographie::pourModele((string) $this->reglages['citations']);
        $references = $style->trier($this->memoire->references);

        if ($references->isEmpty()) {
            $this->aCompleter($section, $style->estIeee()
                ? '[Références numérotées dans l\'ordre où elles sont citées, au style '.$this->reglages['citations'].']'
                : '[Références classées par ordre alphabétique des auteurs, au style '.$this->reglages['citations'].']');

            return;
        }

        if ($style->estIeee()) {
            // Numéro à gauche, référence à droite : un tableau sans bordure aligne les deux colonnes.
            $largeur = $this->largeurUtile();
            $table = $section->addTable(['cellMargin' => 0, 'width' => self::cm($largeur)]);
            foreach ($references as $i => $reference) {
                $table->addRow();
                $table->addCell(self::cm(1.2))->addText('['.($i + 1).']', null, ['alignment' => Jc::START, 'spaceAfter' => self::pt(6)]);
                $this->entreeBibliographique($table->addCell(self::cm($largeur - 1.2), ['noWrap' => false])
                    ->addTextRun(['alignment' => Jc::START, 'spaceAfter' => self::pt(6)]), $style->entree($reference));
            }

            return;
        }

        foreach ($references as $reference) {
            // Retrait suspendu de 1,27 cm, comme le demande l'APA.
            $this->entreeBibliographique($section->addTextRun([
                'alignment' => Jc::START,
                'indentation' => ['left' => self::cm(1.27), 'hanging' => self::cm(1.27)],
                'spaceAfter' => self::pt(6),
            ]), $style->entree($reference));
        }
    }

    /**
     * @param  list<array{0: string, 1: bool}>  $morceaux
     */
    private function entreeBibliographique(TextRun $run, array $morceaux): void
    {
        foreach ($morceaux as [$texte, $italique]) {
            $run->addText($texte, $italique ? ['italic' => true] : null);
        }
    }

    /**
     * Préfixe d'un titre de chapitre selon la numérotation du modèle.
     */
    private function numeroChapitre(int $n): string
    {
        if ($this->reglages['numerotation'] === 'decimal') {
            return $n.'. ';
        }

        return 'Chapitre '.self::romain($n).' : ';
    }

    /**
     * Centimètres en twips entiers : Word attend des nombres entiers.
     */
    private static function cm(float $cm): int
    {
        return (int) round(Converter::cmToTwip($cm));
    }

    private static function pt(float $points): int
    {
        return (int) round(Converter::pointToTwip($points));
    }

    public static function romain(int $n): string
    {
        $chiffres = ['M' => 1000, 'CM' => 900, 'D' => 500, 'CD' => 400, 'C' => 100, 'XC' => 90,
            'L' => 50, 'XL' => 40, 'X' => 10, 'IX' => 9, 'V' => 5, 'IV' => 4, 'I' => 1];
        $resultat = '';

        foreach ($chiffres as $lettres => $valeur) {
            while ($n >= $valeur) {
                $resultat .= $lettres;
                $n -= $valeur;
            }
        }

        return $resultat;
    }
}
