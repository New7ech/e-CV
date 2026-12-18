<?php

namespace App\Support;

use App\Models\Cv;
use PhpOffice\PhpWord\Element\AbstractContainer;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\SimpleType\Jc;

/**
 * Le CV en Word, avec le même rendu que le PDF du modèle choisi.
 *
 * Les formes fixes (colonnes, bandeau, cercle, photo, intitulés arrondis) sont des
 * images ; le texte est dans des zones de texte placées aux mêmes endroits que dans
 * le PDF, avec la même police (Calibri, dont Carlito est le jumeau libre) et les mêmes
 * tailles. La secrétaire peut ainsi corriger un mot sans casser la mise en page.
 *
 * Modèles reproduits : « rouge » et « marine ». Les autres modèles sortent en Word
 * sobre, d'une seule colonne.
 */
class CvWord
{
    public const MODELES_FIDELES = ['rouge', 'marine'];

    private const POLICE = 'Calibri';

    private PhpWord $word;

    /** @var list<string> Images temporaires à supprimer après l'enregistrement. */
    private array $temporaires = [];

    public function __construct(private readonly Cv $cv, private readonly string $modele)
    {
    }

    public function enregistrerTemporaire(): string
    {
        $this->cv->loadMissing('experiences', 'educations', 'skills');
        $this->word = new PhpWord;
        $this->word->setDefaultFontName(self::POLICE);
        $this->word->getSettings()->setThemeFontLang(new \PhpOffice\PhpWord\Style\Language('fr-FR'));

        match ($this->modele) {
            'rouge' => $this->rouge(),
            'marine' => $this->marine(),
            default => $this->sobre(),
        };

        $chemin = tempnam(sys_get_temp_dir(), 'cvword').'.docx';
        $this->word->save($chemin, 'Word2007');

        foreach ($this->temporaires as $fichier) {
            @unlink($fichier);
            @unlink(preg_replace('/\.png$/', '', $fichier));
        }

        return $chemin;
    }

    // ---------------------------------------------------------------- Bordeaux et rouge

    private function rouge(): void
    {
        $cv = $this->cv;
        $section = $this->sectionSansMarge();

        // En-tête : nom, métier, profil, en blanc sur le bandeau rouge.
        $nomComplet = trim($cv->prenom.' '.$cv->nom);
        $tailleNom = min(36, round(36 * 19 / max(1, mb_strlen($nomComplet)), 1));
        $tableau = $this->tableau($section, [83, 127]);
        [$coin, $entete] = $this->rangee($tableau, [83, 127], 88, [[0, 0, 0], [17.5, 3, 3]]);
        [$gauche, $droite] = $this->rangee($tableau, [83, 127], 208, [[12.5, 0, 0], [0, 0, 2]]);
        $this->finDePage($section);

        $this->fond($coin, [
            ['rect', ['x' => 0, 'y' => 0, 'l' => 83, 'h' => 297, 'couleur' => '5B0000']],
            ['rect', ['x' => 47, 'y' => 10.5, 'l' => 163, 'h' => 72.6, 'couleur' => 'FF0000']],
            ['cercle', ['x' => 12.3, 'y' => 10.5, 'd' => 72, 'couleur' => 'FF0000']],
        ], PhotoRonde::dataUri($cv->photoPath()), ['x' => 19.2, 'y' => 16.3, 'd' => 62]);

        $this->ligne($entete, $nomComplet, $tailleNom, 'FFFFFF', true, 13, ['indentation' => ['left' => self::tw(6.3)]]);
        if ($cv->titre) {
            $this->ligne($entete, $cv->titre, 30, 'FFFFFF', false, 13, ['indentation' => ['left' => self::tw(9.2)], 'spaceBefore' => self::tw(1.5)], ['underline' => 'single']);
        }
        if ($cv->objectif) {
            $this->ligne($entete, $cv->objectif, 15.5, 'FFFFFF', false, 6.8, ['spaceBefore' => self::tw(3.2)]);
        }

        $pastilleG = fn (string $t) => $this->image(CvDecor::pastille($t, 75.6, 15.2, 'FF0000', 'droite', 26, 'gauche', 12, '5B0000'), 75.6, 15.2);
        $pastilleD = fn (string $t) => $this->image(CvDecor::pastille($t, 85.7, 15.2, 'FF0000', 'droite', 26, 'gauche', 12, 'FFFFFF'), 85.7, 15.2);

        // Colonne de gauche.
        $this->poserImage($gauche, $pastilleG('Contact'), 4.4);
        $contact = array_values(array_filter([$cv->telephone, $cv->adresse, $cv->email]));
        foreach ($contact as $i => $l) {
            $this->ligne($gauche, $l, 16, 'FFFFFF', false, 6.8, ['indentation' => ['left' => self::tw(6.5), 'right' => self::tw(3)], 'spaceAfter' => $i === count($contact) - 1 ? self::tw(10.5) : 0]);
        }
        if ($cv->educations->count()) {
            $this->poserImage($gauche, $pastilleG('Formation'), 4.4);
            foreach ($cv->educations as $i => $f) {
                $this->ligne($gauche, (string) $f->diplome, 16, 'FFFFFF', false, 6.8, ['indentation' => ['left' => self::tw(4.5), 'right' => self::tw(3)]]);
                $this->ligne($gauche, '● '.$f->etablissement.($f->dates ? ' ('.$f->dates.')' : ''), 16, 'FFFFFF', false, 6.8,
                    ['indentation' => ['left' => self::tw(4.5), 'right' => self::tw(3)], 'spaceAfter' => $i === $cv->educations->count() - 1 ? self::tw(10.5) : 0]);
            }
        }
        if ($cv->skills->count()) {
            $this->poserImage($gauche, $pastilleG('Compétences'), 4.4);
            foreach ($cv->skills as $s) {
                $this->ligne($gauche, '●  '.$s->nom, 16, 'FFFFFF', false, 6.8, ['indentation' => ['left' => self::tw(12.5)]]);
            }
        }

        // Colonne de droite.
        if ($cv->experiences->count()) {
            $this->poserImage($droite, $pastilleD('Expérience'), 2);
            foreach ($cv->experiences as $e) {
                $entete = implode(', ', array_filter([$e->poste, $e->entreprise])).($e->periode ? ' ('.$e->periode.')' : '');
                $this->ligne($droite, $entete, 16, '000000', true, 6.8, ['indentation' => ['left' => self::tw(4), 'right' => self::tw(1)]]);
                $taches = Cv::lignes($e->description);
                foreach ($taches as $j => $t) {
                    $this->ligne($droite, '- '.$t, 16, '000000', false, 6.8,
                        ['indentation' => ['left' => self::tw(9.5), 'hanging' => self::tw(4), 'right' => self::tw(1)], 'spaceAfter' => $j === count($taches) - 1 ? self::tw(6.8) : 0]);
                }
                if (! $taches) {
                    $droite->addTextBreak(1, ['size' => 6]);
                }
            }
        }
        $interets = $cv->interetsListe();
        if ($interets) {
            $this->poserImage($droite, $pastilleD('Loisirs'), 2);
            foreach ($interets as $l) {
                $this->ligne($droite, '●  '.$l, 16, '000000', false, 6.8, ['indentation' => ['left' => self::tw(4.5)]]);
            }
        }
    }

    // ---------------------------------------------------------------- Marine et or

    private function marine(): void
    {
        $cv = $this->cv;
        $section = $this->sectionSansMarge();
        $navy = '1B3358';
        $or = 'E0A531';

        $cadre = fn (string $t) => $this->image(CvDecor::cadre($t, 66, 10.2, $or, 0.8, 17, $navy), 66, 10.2);
        $section_ = fn (string $t) => $this->image(CvDecor::pastille($t, 101, 10.2, $navy, 'deux', 17, 'centre', 0, 'FFFFFF'), 101, 10.2);

        $tableau = $this->tableau($section, [72, 138]);
        [$gauche, $droite] = $this->rangee($tableau, [72, 138], 296, [[0, 0, 0], [6.5, 6.8, 11.2]]);
        $this->finDePage($section);

        // Le fond est ancré dans la première cellule : aucune ligne vide ne le précède.
        $this->fond($gauche, [
            ['rect', ['x' => 0, 'y' => 0, 'l' => 72, 'h' => 297, 'couleur' => $navy]],
            ['rect', ['x' => 202.7, 'y' => 0, 'l' => 7.3, 'h' => 117, 'couleur' => $or]],
            ['cercle', ['x' => 6.2, 'y' => 8.4, 'd' => 58.5, 'couleur' => $or]],
        ], PhotoRonde::dataUri($cv->photoPath()), ['x' => 7.6, 'y' => 9.8, 'd' => 55.7]);
        $this->espace($gauche, 76.5 - 0.5);

        // Colonne de gauche.
        $this->poserImage($gauche, $cadre('CONTACT'), 4.5, 3);
        $icones = array_values(array_filter([
            $cv->telephone ? ['tel', $cv->telephone] : null,
            $cv->email ? ['mail', $cv->email] : null,
            $cv->adresse ? ['pin', $cv->adresse] : null,
        ]));
        foreach ($icones as $i => [$icone, $texte]) {
            $run = $gauche->addTextRun(['spacing' => self::tw(8.4), 'spacingLineRule' => 'atLeast', 'indentation' => ['left' => self::tw(3.5)],
                'spaceAfter' => $i === count($icones) - 1 ? self::tw(8) : 0]);
            $run->addImage($this->temp(CvDecor::icone(public_path('images/cv/ic_'.$icone.'.png'), $navy, 4.6)), ['width' => self::pt(4.6), 'height' => self::pt(4.6), 'unit' => 'pt']);
            $run->addText('     '.$texte, ['size' => 13, 'color' => 'FFFFFF']);
        }
        $langues = $cv->languesListe();
        if ($langues) {
            $this->poserImage($gauche, $cadre('LANGUES'), 4.5, 3);
            foreach ($langues as $i => $l) {
                $run = $gauche->addTextRun(['spacing' => self::tw(7.6), 'spacingLineRule' => 'exact',
                    'indentation' => ['left' => self::tw(10), 'hanging' => self::tw(4.5)], 'spaceAfter' => $i === count($langues) - 1 ? self::tw(9) : 0]);
                $run->addText('•  ', ['size' => 13.5, 'color' => 'FFFFFF']);
                $run->addText($l['nom'], ['size' => 13.5, 'color' => 'FFFFFF', 'bold' => true]);
                if ($l['niveau']) {
                    $run->addText(' : '.$l['niveau'], ['size' => 13.5, 'color' => 'FFFFFF']);
                }
            }
        }
        $interets = $cv->interetsListe();
        if ($interets) {
            $this->poserImage($gauche, $cadre('CENTRES D’INTÉRÊT'), 4.5, 3);
            foreach ($interets as $l) {
                $this->ligne($gauche, '•  '.$l, 13.5, 'FFFFFF', false, 6.3,
                    ['indentation' => ['left' => self::tw(10), 'hanging' => self::tw(4.5), 'right' => self::tw(3)], 'spaceAfter' => self::tw(3.5)]);
            }
        }

        // Colonne de droite.
        $nomComplet = trim($cv->prenom.' '.$cv->nom);
        $tailleNom = min(40, round(40 * 14 / max(1, mb_strlen($nomComplet)), 1));
        $run = $droite->addTextRun(['spacing' => self::tw(14), 'spacingLineRule' => 'exact']);
        $run->addText(mb_strtoupper((string) $cv->prenom).' ', ['size' => $tailleNom, 'bold' => true, 'color' => $or]);
        $run->addText(mb_strtoupper((string) $cv->nom), ['size' => $tailleNom, 'bold' => true, 'color' => '1A1A1A']);
        if ($cv->titre) {
            $this->ligne($droite, $cv->titre, 15, '1A1A1A', true, 6.5, ['spaceBefore' => self::tw(4.5)]);
        }
        if ($cv->objectif) {
            $this->ligne($droite, 'PROFIL', 15, '1A1A1A', true, 6.5, ['spaceBefore' => self::tw(3)]);
            $this->ligne($droite, $cv->objectif, 14.5, '1A1A1A', false, 8.9, ['alignment' => Jc::BOTH, 'indentation' => ['right' => self::tw(6)]]);
        }

        $bloc = function (?string $date, string $titre, array $lignes) use ($droite) {
            if ($date) {
                $run = $droite->addTextRun(['spacing' => self::tw(8.9), 'spacingLineRule' => 'exact', 'indentation' => ['left' => self::tw(5)]]);
                $run->addText(' '.$date.' ', ['size' => 14.5, 'bold' => true, 'color' => 'FFFFFF', 'bgColor' => '000000']);
            }
            $this->ligne($droite, $titre, 14.5, '1A1A1A', true, 8.9, ['indentation' => ['left' => self::tw(5), 'right' => self::tw(8)]]);
            foreach ($lignes as $i => $l) {
                $this->ligne($droite, $l, 14.5, '4A4A4A', false, 8.9, ['indentation' => ['left' => self::tw(5), 'right' => self::tw(8)]]);
            }
            $droite->addTextBreak(1, ['size' => 7]);
        };

        if ($cv->experiences->count()) {
            $this->espace($droite, 5);
            $this->poserImage($droite, $section_('EXPÉRIENCE'), 6, 10.8);
            foreach ($cv->experiences as $e) {
                $bloc($e->periode, (string) $e->poste, array_values(array_filter(array_merge([$e->entreprise], Cv::lignes($e->description)))));
            }
        }
        if ($cv->educations->count()) {
            $this->espace($droite, 5);
            $this->poserImage($droite, $section_('FORMATION'), 6, 10.8);
            foreach ($cv->educations as $f) {
                $bloc($f->dates, (string) $f->diplome, array_values(array_filter([$f->etablissement])));
            }
        }
        $competences = $cv->skills->pluck('nom')->filter()->values()->all();
        if ($competences) {
            $this->espace($droite, 3);
            $this->poserImage($droite, $section_('COMPÉTENCES'), 6, 10.8);
            foreach (array_chunk($competences, 2) as $paire) {
                $droite->addText('■   '.$paire[0].(isset($paire[1]) ? "\t■   ".$paire[1] : ''), ['size' => 14, 'color' => '4A4A4A'], [
                    'spacing' => self::tw(8.1), 'spacingLineRule' => 'exact', 'spaceAfter' => 0,
                    'indentation' => ['left' => self::tw(5)],
                    'tabs' => [new \PhpOffice\PhpWord\Style\Tab('left', self::tw(66))],
                ]);
            }
        }
    }

    // ---------------------------------------------------------------- Autres modèles : Word sobre

    private function sobre(): void
    {
        $cv = $this->cv;
        $section = $this->word->addSection(['marginTop' => self::tw(18), 'marginBottom' => self::tw(18), 'marginLeft' => self::tw(20), 'marginRight' => self::tw(20)]);
        $section->addText(trim($cv->prenom.' '.$cv->nom), ['size' => 24, 'bold' => true, 'color' => '1F3864']);
        if ($cv->titre) {
            $section->addText($cv->titre, ['size' => 14, 'color' => '404040']);
        }
        $section->addText(implode('  |  ', array_filter([$cv->telephone, $cv->email, $cv->adresse])), ['size' => 10, 'color' => '555555'], ['spaceAfter' => self::tw(4)]);

        $titre = fn (string $t) => $section->addText(mb_strtoupper($t), ['size' => 12, 'bold' => true, 'color' => '1F3864'],
            ['spaceBefore' => self::tw(4), 'spaceAfter' => self::tw(1.5), 'borderBottomSize' => 8, 'borderBottomColor' => '1F3864']);

        if ($cv->objectif) {
            $titre('Profil');
            $section->addText($cv->objectif, ['size' => 11], ['alignment' => Jc::BOTH]);
        }
        if ($cv->experiences->count()) {
            $titre('Expérience professionnelle');
            foreach ($cv->experiences as $e) {
                $section->addText(implode(', ', array_filter([$e->poste, $e->entreprise])).($e->periode ? ' — '.$e->periode : ''), ['size' => 11, 'bold' => true], ['spaceBefore' => self::tw(1.5)]);
                foreach (Cv::lignes($e->description) as $t) {
                    $section->addListItem($t, 0, ['size' => 11]);
                }
            }
        }
        if ($cv->educations->count()) {
            $titre('Formation');
            foreach ($cv->educations as $f) {
                $section->addText(trim($f->dates.'  '.$f->diplome), ['size' => 11, 'bold' => true], ['spaceBefore' => self::tw(1.5)]);
                $section->addText((string) $f->etablissement, ['size' => 11, 'italic' => true]);
            }
        }
        if ($cv->skills->count()) {
            $titre('Compétences');
            foreach ($cv->skills as $s) {
                $section->addListItem(trim($s->nom.($s->niveau ? ' : '.$s->niveau : '')), 0, ['size' => 11]);
            }
        }
        if ($langues = $cv->languesListe()) {
            $titre('Langues');
            foreach ($langues as $l) {
                $section->addListItem(trim($l['nom'].($l['niveau'] ? ' : '.$l['niveau'] : '')), 0, ['size' => 11]);
            }
        }
        if ($interets = $cv->interetsListe()) {
            $titre('Centres d’intérêt');
            $section->addText(implode(' • ', $interets), ['size' => 11]);
        }
    }

    // ---------------------------------------------------------------- Outils

    private function sectionSansMarge()
    {
        return $this->word->addSection([
            'pageSizeW' => self::tw(210), 'pageSizeH' => self::tw(297),
            'marginTop' => 0, 'marginBottom' => 0, 'marginLeft' => 0, 'marginRight' => 0,
            'headerHeight' => 0, 'footerHeight' => 0,
        ]);
    }

    /**
     * Le fond de page, ancré dans une ligne de 0,5 mm en haut de la cellule donnée.
     */
    private function fond($cellule, array $formes, ?string $photo, array $placePhoto): void
    {
        $fichier = $this->temp(CvDecor::fond($formes, $photo, $placePhoto));
        $run = $cellule->addTextRun(['spacing' => self::tw(0.5), 'spacingLineRule' => 'exact', 'spaceAfter' => 0]);
        $run->addImage($fichier, [
            'width' => self::pt(210), 'height' => self::pt(297), 'unit' => 'pt',
            'positioning' => 'absolute', 'posHorizontal' => 'absolute', 'posVertical' => 'absolute',
            'posHorizontalRel' => 'page', 'posVerticalRel' => 'page',
            'marginLeft' => 0, 'marginTop' => 0, 'wrappingStyle' => 'behind',
        ]);
    }

    /**
     * Une ligne vide de la hauteur voulue (mm).
     */
    private function espace($zone, float $mm): void
    {
        $zone->addText('', ['size' => 1], ['spacing' => self::tw($mm), 'spacingLineRule' => 'exact', 'spaceAfter' => 0, 'spaceBefore' => 0]);
    }

    /**
     * Word veut un paragraphe après un tableau : on le rend minuscule pour rester sur une page.
     */
    private function finDePage($section): void
    {
        $section->addText('', ['size' => 1], ['spacing' => 20, 'spacingLineRule' => 'exact', 'spaceAfter' => 0]);
    }

    /**
     * Tableau pleine page, sans bordure ni marge : il porte les colonnes du modèle.
     */
    private function tableau($section, array $largeurs)
    {
        return $section->addTable([
            'width' => self::tw(array_sum($largeurs)), 'unit' => 'dxa', 'layout' => 'fixed',
            'cellMargin' => 0, 'indent' => new \PhpOffice\PhpWord\ComplexType\TblWidth(0),
        ]);
    }

    /**
     * Une rangée de hauteur fixe (mm) ; chaque cellule a ses marges [haut, gauche, droite] en mm.
     *
     * @return list<\PhpOffice\PhpWord\Element\Cell>
     */
    private function rangee($tableau, array $largeurs, float $hauteur, array $marges): array
    {
        $tableau->addRow(self::tw($hauteur), ['exactHeight' => true, 'cantSplit' => true]);
        $cellules = [];
        foreach ($largeurs as $i => $largeur) {
            [$haut, $gauche, $droite] = $marges[$i];
            $cellules[] = $tableau->addCell(self::tw($largeur), [
                'valign' => 'top',
                'paddingTop' => self::tw($haut), 'paddingLeft' => self::tw($gauche),
                'paddingRight' => self::tw($droite), 'paddingBottom' => 0,
            ]);
        }

        return $cellules;
    }

    /**
     * Un paragraphe d'une seule police, avec un interligne exact (mm), comme dans le PDF.
     */
    private function ligne(AbstractContainer $zone, string $texte, float $taille, string $couleur, bool $gras, float $interligne, array $paragraphe = [], array $police = []): void
    {
        $zone->addText($texte, ['size' => $taille, 'color' => $couleur, 'bold' => $gras] + $police,
            array_merge(['spacing' => self::tw($interligne), 'spacingLineRule' => 'exact', 'spaceAfter' => 0, 'spaceBefore' => 0], $paragraphe));
    }

    /**
     * @return array{0: string, 1: float, 2: float}
     */
    private function image(string $fichier, float $l, float $h): array
    {
        return [$this->temp($fichier), $l, $h];
    }

    private function poserImage(AbstractContainer $zone, array $image, float $espaceApres, float $retrait = 0, float $espaceAvant = 0): void
    {
        [$fichier, $l, $h] = $image;
        $run = $zone->addTextRun(['spaceBefore' => self::tw($espaceAvant), 'spaceAfter' => self::tw($espaceApres), 'indentation' => ['left' => self::tw($retrait)], 'spacing' => self::tw($h), 'spacingLineRule' => 'exact']);
        $run->addImage($fichier, ['width' => self::pt($l), 'height' => self::pt($h), 'unit' => 'pt']);
    }

    private function temp(string $fichier): string
    {
        $this->temporaires[] = $fichier;

        return $fichier;
    }

    /** Millimètres en vingtièmes de point (unité des paragraphes Word). */
    private static function tw(float $mm): int
    {
        return (int) round($mm * 1440 / 25.4);
    }

    /** Millimètres en points. */
    private static function pt(float $mm): float
    {
        return round($mm * 72 / 25.4, 2);
    }
}
