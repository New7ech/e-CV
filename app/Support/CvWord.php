<?php

namespace App\Support;

use App\Models\Cv;
use PhpOffice\PhpWord\Element\AbstractContainer;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Settings;
use PhpOffice\PhpWord\SimpleType\Jc;

/**
 * Le CV en Word, avec le même rendu que le PDF du modèle choisi.
 *
 * Les formes fixes (colonnes, bandeau, cercle, photo, intitulés arrondis) sont des
 * images ; le texte est dans des zones de texte placées aux mêmes endroits que dans
 * le PDF, avec la même police (Calibri, dont Carlito est le jumeau libre) et les mêmes
 * tailles. La secrétaire peut ainsi corriger un mot sans casser la mise en page.
 *
 * Modèles reproduits : « rouge », « marine » et les modèles réglables. Les autres
 * modèles sortent en Word sobre, d'une seule colonne.
 */
class CvWord
{
    public const MODELES_FIDELES = ['rouge', 'marine', CvTheme::VUE];

    private const POLICE = 'Calibri';

    private PhpWord $word;

    /** @var list<string> Images temporaires à supprimer après l'enregistrement. */
    private array $temporaires = [];

    /**
     * @param  array|null  $theme  Réglages d'un modèle réglable (CvTheme::depuis) ; sinon ceux du modèle du CV.
     */
    public function __construct(private readonly Cv $cv, private readonly string $modele, private readonly ?array $theme = null)
    {
    }

    public function enregistrerTemporaire(): string
    {
        $this->cv->loadMissing('experiences', 'educations', 'skills');
        // Sans cela, un « & » dans un texte (« Kaboré & Associés ») rend le fichier illisible pour Word.
        Settings::setOutputEscapingEnabled(true);
        $this->word = new PhpWord;
        $this->word->setDefaultFontName(self::POLICE);
        $this->word->getSettings()->setThemeFontLang(new \PhpOffice\PhpWord\Style\Language('fr-FR'));

        match ($this->modele) {
            'rouge' => $this->rouge(),
            'marine' => $this->marine(),
            CvTheme::VUE => $this->reglable(),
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
        $bandeau = CvMesure::bandeauRouge($cv);
        $aGauche = CvMesure::colonneRouge($cv);
        $this->pagesSuivantes($section, 83, '5B0000');
        $this->fond($section, [
            ['rect', ['x' => 0, 'y' => 0, 'l' => 83, 'h' => 297, 'couleur' => '5B0000']],
            ['rect', ['x' => 47, 'y' => 10.5, 'l' => 163, 'h' => 72.6, 'couleur' => 'FF0000']],
            ['cercle', ['x' => 12.3, 'y' => 10.5, 'd' => 72, 'couleur' => 'FF0000']],
        ], PhotoRonde::dataUri($cv->photoPath()), ['x' => 19.2, 'y' => 16.3, 'd' => 62]);
        $tableau = $this->tableau($section, [83, 127]);
        [, $entete] = $this->rangee($tableau, [83, 127], 87.4, [[0, 0, 0], [17.5, 3, 3]], true);
        [$gauche, $droite] = $this->rangee($tableau, [83, 127], 10, [[12.5, 0, 0], [0, 0, 2]]);
        $this->finDePage($section);

        $this->ligne($entete, $nomComplet, $tailleNom, 'FFFFFF', true, 13, ['indentation' => ['left' => self::tw(6.3)]]);
        if ($cv->titre) {
            $this->ligne($entete, $cv->titre, $bandeau['metier'], 'FFFFFF', false, max(6.5, 13 * $bandeau['metier'] / 30), ['indentation' => ['left' => self::tw(9.2)], 'spaceBefore' => self::tw(1.5)], ['underline' => 'single']);
        }
        if ($cv->objectif && $bandeau['profil']) {
            $this->ligne($entete, $cv->objectif, $bandeau['profil'], 'FFFFFF', false, 6.8 * $bandeau['profil'] / 15.5, ['spaceBefore' => self::tw(3.2)]);
        }

        $pastilleG = fn (string $t) => $this->image(CvDecor::pastille($t, 75.6, 15.2, 'FF0000', 'droite', 26, 'gauche', 12, '5B0000'), 75.6, 15.2);
        $pastilleD = fn (string $t) => $this->image(CvDecor::pastille($t, 85.7, 15.2, 'FF0000', 'droite', 26, 'gauche', 12, 'FFFFFF'), 85.7, 15.2);

        // Colonne de gauche.
        $this->poserImage($gauche, $pastilleG('Contact'), 4.4);
        $contact = [];
        foreach (array_filter([$cv->telephone, $cv->adresse, $cv->email]) as $texte) {
            $c = CvMesure::contact($texte, 16, 73);
            array_push($contact, ...array_map(fn ($l) => [$l, $c['taille']], $c['lignes']));
        }
        foreach ($contact as $i => [$l, $taille]) {
            $this->ligne($gauche, $l, $taille, 'FFFFFF', false, 6.8, ['indentation' => ['left' => self::tw(6.5), 'right' => self::tw(3)], 'spaceAfter' => $i === count($contact) - 1 ? self::tw(10.5) : 0]);
        }
        if (in_array('formation', $aGauche, true)) {
            $this->poserImage($gauche, $pastilleG('Formation'), 4.4);
            foreach ($cv->educations as $i => $f) {
                $this->ligne($gauche, (string) $f->diplome, 16, 'FFFFFF', false, 6.8, ['indentation' => ['left' => self::tw(4.5), 'right' => self::tw(3)]]);
                $this->ligne($gauche, '● '.$f->etablissement.($f->dates ? ' ('.$f->dates.')' : ''), 16, 'FFFFFF', false, 6.8,
                    ['indentation' => ['left' => self::tw(4.5), 'right' => self::tw(3)], 'spaceAfter' => $i === $cv->educations->count() - 1 ? self::tw(10.5) : 0]);
            }
        }
        $competences = $cv->skills->pluck('nom')->filter()->values()->all();
        $langues = array_map(fn ($l) => implode(' : ', array_filter($l)), $cv->languesListe());
        foreach (['competences' => ['Compétences', $competences], 'langues' => ['Langues', $langues]] as $cle => [$titre, $liste]) {
            if (in_array($cle, $aGauche, true)) {
                $this->poserImage($gauche, $pastilleG($titre), 4.4);
                foreach ($liste as $i => $l) {
                    $this->ligne($gauche, '●  '.$l, 16, 'FFFFFF', false, 6.8,
                        ['indentation' => ['left' => self::tw(12.5)], 'spaceAfter' => $i === count($liste) - 1 ? self::tw(10.5) : 0]);
                }
            }
        }

        // Colonne de droite, avec ce qui n'a pas tenu dans le bandeau ou à gauche.
        if ($cv->objectif && ! $bandeau['profil']) {
            $this->poserImage($droite, $pastilleD('Profil'), 2);
            $this->ligne($droite, $cv->objectif, 16, '000000', false, 6.8, ['indentation' => ['left' => self::tw(4), 'right' => self::tw(1)], 'spaceAfter' => self::tw(6.8)]);
        }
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
        $formations = $cv->educations->map(fn ($f) => implode(', ', array_filter([$f->diplome, $f->etablissement])).($f->dates ? ' ('.$f->dates.')' : ''))->all();
        $suite = [
            'Formation' => in_array('formation', $aGauche, true) ? [] : $formations,
            'Compétences' => in_array('competences', $aGauche, true) ? [] : $competences,
            'Langues' => in_array('langues', $aGauche, true) ? [] : $langues,
            'Loisirs' => $cv->interetsListe(),
        ];
        foreach (array_filter($suite) as $titre => $liste) {
            $this->poserImage($droite, $pastilleD($titre), 2);
            foreach ($liste as $i => $l) {
                $this->ligne($droite, '●  '.$l, 16, '000000', false, 6.8,
                    ['indentation' => ['left' => self::tw(4.5)], 'spaceAfter' => $i === count($liste) - 1 ? self::tw(6.8) : 0]);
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

        $this->pagesSuivantes($section, 72, $navy);
        $this->fond($section, [
            ['rect', ['x' => 0, 'y' => 0, 'l' => 72, 'h' => 297, 'couleur' => $navy]],
            ['rect', ['x' => 202.7, 'y' => 0, 'l' => 7.3, 'h' => 117, 'couleur' => $or]],
            ['cercle', ['x' => 6.2, 'y' => 8.4, 'd' => 58.5, 'couleur' => $or]],
        ], PhotoRonde::dataUri($cv->photoPath()), ['x' => 7.6, 'y' => 9.8, 'd' => 55.7]);
        $tableau = $this->tableau($section, [72, 138]);
        [$gauche, $droite] = $this->rangee($tableau, [72, 138], 10, [[0, 0, 0], [6.5, 6.8, 11.2]]);
        $this->finDePage($section);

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
            $c = CvMesure::contact($texte, 13, 52);
            foreach ($c['lignes'] as $j => $l) {
                if ($j > 0) {
                    $run->addTextBreak();
                }
                $run->addText(($j > 0 ? '          ' : '     ').$l, ['size' => $c['taille'], 'color' => 'FFFFFF']);
            }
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

    // ---------------------------------------------------------------- Modèles réglables

    /**
     * Même disposition que la vue PDF « reglable » (CvTheme::disposition) : la colonne,
     * le bandeau et la photo sont dans l'image de fond ; tout le texte reste modifiable.
     */
    private function reglable(): void
    {
        $cv = $this->cv;
        $t = $this->theme ?? CvTheme::pour($cv->modele);
        $d = CvTheme::disposition($cv, $t);
        $aGauche = $t['colonne'] === 'gauche';
        $serif = $t['police_titres'] === 'serif';
        $policeTitres = $serif ? ['name' => 'Georgia'] : [];
        $gdTitres = $serif ? base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSerif-Bold.ttf') : null;
        $mm = fn (float $pt) => CvTheme::ligne($pt);
        $section = $this->sectionSansMarge();

        $colonne = $t['arrondi']
            ? ['arrondi', ['x' => $d['colonne_x'], 'y' => 0, 'l' => CvTheme::COLONNE, 'h' => 297, 'couleur' => $t['couleur_colonne'], 'r' => 16, 'cote' => $aGauche ? 'droite' : 'gauche']]
            : ['rect', ['x' => $d['colonne_x'], 'y' => 0, 'l' => CvTheme::COLONNE, 'h' => 297, 'couleur' => $t['couleur_colonne']]];
        $this->pagesSuivantes($section, CvTheme::COLONNE, $t['couleur_colonne'], [$colonne]);

        $formes = [$colonne];
        if ($t['bandeau']) {
            $formes[] = ['rect', ['x' => $d['bandeau_x'], 'y' => 0, 'l' => $d['bandeau_l'], 'h' => CvTheme::BANDEAU, 'couleur' => $t['couleur_bandeau']]];
        }
        $p = $d['photo'];
        if ($p) {
            $formes[] = $t['photo'] === 'ronde'
                ? ['cercle', ['x' => $p['x'] - 1.6, 'y' => $p['y'] - 1.6, 'd' => $p['d'] + 3.2, 'couleur' => $t['anneau']]]
                : ['rect', ['x' => $p['x'] - 1.6, 'y' => $p['y'] - 1.6, 'l' => $p['d'] + 3.2, 'h' => $p['d'] + 3.2, 'couleur' => $t['anneau']]];
        }
        $this->fond($section, $formes, $p ? CvTheme::photo($cv, $t) : null, $p ?? []);

        $largeurs = $aGauche ? [CvTheme::COLONNE, 210 - CvTheme::COLONNE] : [210 - CvTheme::COLONNE, CvTheme::COLONNE];
        $margeCote = [0, 7, 7];
        $margeMain = $aGauche ? [0, 10, 12] : [0, 14, 10];
        $marges = $aGauche ? [$margeCote, $margeMain] : [$margeMain, $margeCote];
        $tableau = $this->tableau($section, $largeurs, $marges[0][1]);

        // Bandeau : une rangée de sa hauteur exacte, le nom centré dedans.
        $nomCouleur = $t['bandeau'] ? $t['texte_bandeau'] : $t['couleur_accent'];
        $metierCouleur = $t['bandeau'] ? $t['texte_bandeau'] : '555555';
        $nom = function ($zone) use ($cv, $d, $t, $policeTitres, $nomCouleur, $metierCouleur) {
            $this->ligne($zone, mb_strtoupper(trim($cv->prenom.' '.$cv->nom)), $d['taille_nom'], $nomCouleur, true, CvTheme::ligne($d['taille_nom'], 1.08), [], $policeTitres + ['spacing' => 12]);
            if ($cv->titre) {
                $this->ligne($zone, mb_strtoupper($cv->titre), 12, $metierCouleur, false, 6, ['spaceBefore' => self::tw(2)], ['spacing' => 30]);
            }
            if (! $t['bandeau']) {
                $this->poserImage($zone, $this->image(CvDecor::jauge(30, 0.7, 1, $t['couleur_accent'], $t['couleur_accent']), 30, 0.7), 0, 0, 3.5);
            }
        };
        $debutCote = $d['cote_y'] - 0.5;
        if ($t['bandeau']) {
            $cellules = $this->rangee($tableau, $largeurs, CvTheme::BANDEAU - 0.5, [[0, ...array_slice($marges[0], 1)], [0, ...array_slice($marges[1], 1)]], true, 'center');
            [$coteHaut, $mainHaut] = $aGauche ? $cellules : array_reverse($cellules);
            $this->espace($coteHaut, 0.1);
            $nom($mainHaut);
            $debutCote -= CvTheme::BANDEAU - 0.5;
        }
        $cellules = $this->rangee($tableau, $largeurs, 10, $marges);
        [$cote, $main] = $aGauche ? $cellules : array_reverse($cellules);
        $this->finDePage($section);

        if (! $t['bandeau']) {
            $this->espace($main, CvTheme::MARGE_HAUT - 0.5);
            $nom($main);
        }
        // Même écart que la vue PDF (.premier) entre le bandeau et le premier titre.
        $this->espace($main, $t['bandeau'] ? 4 : 0.1);

        // Intitulés de la partie principale. Dans le PDF, la marge sous un élément (4 mm) se confond
        // avec celle au-dessus du titre (7 mm) : après un élément, le titre n'ajoute que 3 mm.
        $apresElement = false;
        $titre = function (string $texte) use ($main, $t, $policeTitres, $gdTitres, $d, &$apresElement) {
            $texte = mb_strtoupper($texte);
            $avant = $apresElement ? 3 : 7;
            $apresElement = false;
            if ($t['titres'] === 'barre') {
                $main->addText('  '.$texte, ['size' => 11.5, 'bold' => true, 'color' => $t['texte_accent'], 'spacing' => 20] + $policeTitres, [
                    'shading' => ['fill' => $t['couleur_accent']], 'keepNext' => true,
                    'spaceBefore' => self::tw($avant), 'spaceAfter' => self::tw(3.5), 'spacing' => self::tw(CvTheme::ligne(11.5) + 2.4), 'spacingLineRule' => 'exact',
                ]);
            } elseif ($t['titres'] === 'souligne') {
                $this->ligne($main, $texte, 15, $t['couleur_accent'], true, CvTheme::ligne(15, 1.2), ['spaceBefore' => self::tw($avant), 'keepNext' => true], $policeTitres);
                $this->poserImage($main, $this->image(CvDecor::jauge(22, 0.6, 1, $t['couleur_accent'], $t['couleur_accent']), 22, 0.6), 3.5, 0, 1.2);
            } else {
                $this->poserImage($main, $this->image(CvDecor::pastille($texte, 84, 7.5, $t['couleur_accent'], 'deux', 12, 'centre', 0, null, $t['texte_accent'], $gdTitres), 84, 7.5), 3.5, 0, $avant);
            }
        };

        // Une liste (compétences, langues, centres d'intérêt), dans la colonne ou à la suite.
        $liste = function ($zone, string $cle, array $lignes, float $largeur, bool $suite) use ($t, $mm) {
            $taille = $suite ? CvTheme::TAILLE_TEXTE : CvTheme::TAILLE_COLONNE;
            $couleur = $suite ? '2B2B2B' : $t['texte_colonne'];
            $plein = $suite ? $t['couleur_accent'] : $t['texte_colonne'];
            $eteint = $suite ? $t['eteint_page'] : $t['eteint_colonne'];
            $fond = $suite ? 'FFFFFF' : $t['couleur_colonne'];
            foreach ($lignes as $l) {
                $texte = (in_array($cle, ['interets', 'qualites'], true) ? '•  ' : '').$l['nom'].($l['note'] === null && $l['niveau'] !== '' ? ' : '.$l['niveau'] : '');
                $paragraphe = ['spacing' => self::tw($mm($taille)), 'spacingLineRule' => 'exact', 'spaceAfter' => self::tw(1.6)];
                if ($l['note'] !== null && $t['niveaux'] === 'barres') {
                    $this->ligne($zone, $texte, $taille, $couleur, false, $mm($taille), ['keepNext' => true]);
                    $this->poserImage($zone, $this->image(CvDecor::jauge($suite ? 60 : $largeur, 1.6, $l['note'] / 5, $plein, $eteint), $suite ? 60 : $largeur, 1.6), 1.6, 0, 0.8);
                } elseif ($l['note'] !== null) {
                    $run = $zone->addTextRun($paragraphe + ['tabs' => [new \PhpOffice\PhpWord\Style\Tab('right', self::tw($largeur))]]);
                    $run->addText($texte."\t", ['size' => $taille, 'color' => $couleur]);
                    $signe = $t['niveaux'] === 'etoiles' ? '★' : '●';
                    $symbole = ['name' => 'Segoe UI Symbol', 'size' => $t['niveaux'] === 'etoiles' ? 9.5 : 7, 'spacing' => 10];
                    $run->addText(str_repeat($signe, $l['note']), $symbole + ['color' => $plein]);
                    if ($l['note'] < 5) {
                        $run->addText(str_repeat($signe, 5 - $l['note']), $symbole + ['color' => $eteint]);
                    }
                } else {
                    $this->ligne($zone, $texte, $taille, $couleur, false, $mm($taille), ['spaceAfter' => self::tw(1.6)]);
                }
            }
            unset($fond);
        };

        // Colonne.
        $this->espace($cote, max(0.1, $debutCote));
        foreach ($d['colonne'] as $cle) {
            $bloc = $d['blocs'][$cle];
            $intitule = mb_strtoupper($bloc['titre']);
            if ($t['titres'] === 'pastille') {
                $this->poserImage($cote, $this->image(CvDecor::pastille($intitule, CvTheme::COTE, 7, $t['couleur_accent'], 'deux', 11, 'centre', 0, $t['couleur_colonne'], $t['texte_accent'], $gdTitres), CvTheme::COTE, 7), 3);
            } else {
                $cote->addText($intitule, ['size' => 11, 'bold' => true, 'color' => $t['titre_colonne'], 'spacing' => 10] + $policeTitres, [
                    'keepNext' => true, 'spaceAfter' => self::tw(3), 'borderBottomSize' => 6, 'borderBottomColor' => $t['titre_colonne'],
                    'spacing' => self::tw(CvTheme::ligne(11)), 'spacingLineRule' => 'exact',
                ]);
            }
            if ($cle === 'contact') {
                foreach ($bloc['lignes'] as $l) {
                    $run = $cote->addTextRun(['spacing' => self::tw($mm(CvTheme::TAILLE_COLONNE)), 'spacingLineRule' => 'atLeast', 'spaceAfter' => self::tw(2),
                        'indentation' => ['left' => self::tw(7), 'hanging' => self::tw(7)], 'tabs' => [new \PhpOffice\PhpWord\Style\Tab('left', self::tw(7))]]);
                    $icone = $this->temp(CvDecor::teinter(public_path('images/cv/ic_'.$l['icone'].'.png'), $t['texte_colonne']));
                    $run->addImage($this->temp(CvDecor::icone($icone, $t['couleur_colonne'], 4)), ['width' => self::pt(4), 'height' => self::pt(4), 'unit' => 'pt']);
                    foreach ($l['lignes'] as $j => $ligne) {
                        if ($j > 0) {
                            $run->addTextBreak();
                        }
                        $run->addText(($j === 0 ? "\t" : '').$ligne, ['size' => $l['taille'], 'color' => $t['texte_colonne']]);
                    }
                }
            } else {
                $liste($cote, $cle, $bloc['lignes'], CvTheme::COTE, false);
            }
            $this->espace($cote, 5.4);
        }

        // Partie principale.
        $texte = fn (string $s, array $plus = [], array $police = []) => $this->ligne($main, $s, CvTheme::TAILLE_TEXTE, '2B2B2B', false, $mm(CvTheme::TAILLE_TEXTE), $plus, $police);
        $element = function (string $quoi, ?string $quand, ?string $ou, array $taches, bool $puces = true) use ($main, $t, $d, $texte, $mm, &$apresElement) {
            $run = $main->addTextRun(['keepNext' => true, 'spacing' => self::tw($mm(11)), 'spacingLineRule' => 'exact', 'spaceAfter' => 0,
                'tabs' => [new \PhpOffice\PhpWord\Style\Tab('right', self::tw($d['main_l']))]]);
            $run->addText($quoi, ['size' => 11, 'bold' => true, 'color' => '2B2B2B']);
            if ($quand) {
                $run->addText("\t".$quand, ['size' => CvTheme::TAILLE_TEXTE, 'bold' => true, 'color' => $t['couleur_accent']]);
            }
            if ($ou) {
                $texte($ou, ['keepNext' => (bool) $taches], ['color' => '666666']);
            }
            foreach ($taches as $i => $tache) {
                $garde = ['keepNext' => $i < count($taches) - 1 && count($taches) <= 8];
                $puces
                    ? $texte("•\t".$tache, $garde + ['indentation' => ['left' => self::tw(4), 'hanging' => self::tw(4)], 'tabs' => [new \PhpOffice\PhpWord\Style\Tab('left', self::tw(4))]])
                    : $texte($tache, $garde);
            }
            $this->espace($main, 4);
            $apresElement = true;
        };

        // Rubriques cochées et remplies, dans le même ordre que le PDF.
        foreach (CvRubriques::principales($cv) as $rubrique) {
            $titre($rubrique['titre']);
            if (isset($rubrique['texte'])) {
                $texte($rubrique['texte'], ['alignment' => Jc::BOTH]);

                continue;
            }
            foreach ($rubrique['elements'] as $e) {
                $element($e['quoi'], $e['quand'], $e['ou'], $e['lignes'], $e['puces']);
            }
        }
        foreach ($d['suite'] as $cle) {
            $titre($d['blocs'][$cle]['titre']);
            if ($cle === 'contact') {
                foreach ($d['blocs'][$cle]['lignes'] as $l) {
                    $texte(implode(' ', $l['lignes']));
                }
            } else {
                $liste($main, $cle, $d['blocs'][$cle]['lignes'], $d['main_l'], true);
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
     * Le fond de la première page, ancré dans une ligne de 0,5 mm avant le tableau
     * (ancré dans une cellule, Word le décale de la marge haute de la rangée).
     */
    private function fond($section, array $formes, ?string $photo, array $placePhoto): void
    {
        $fichier = $this->temp(CvDecor::fond($formes, $photo, $placePhoto));
        $run = $section->addTextRun(['spacing' => self::tw(0.5), 'spacingLineRule' => 'exact', 'spaceAfter' => 0]);
        $run->addImage($fichier, [
            'width' => self::pt(210), 'height' => self::pt(297), 'unit' => 'pt',
            'positioning' => 'absolute', 'posHorizontal' => 'absolute', 'posVertical' => 'absolute',
            'posHorizontalRel' => 'page', 'posVerticalRel' => 'page',
            'marginLeft' => 0, 'marginTop' => 0, 'wrappingStyle' => 'behind',
        ]);
    }

    /**
     * À partir de la deuxième page : la colonne de couleur, et un peu de blanc en haut.
     * La première page a son propre fond (voir fond()) et un en-tête presque sans hauteur.
     */
    private function pagesSuivantes($section, float $largeur, string $couleur, ?array $formes = null): void
    {
        $this->espace($section->addHeader('first'), 0.1);
        $this->espace($section->addFooter('first'), 5);
        $this->espace($section->addFooter(), 10);

        $entete = $section->addHeader();
        $run = $entete->addTextRun(['spacing' => self::tw(12), 'spacingLineRule' => 'exact', 'spaceAfter' => 0]);
        $run->addImage($this->temp(CvDecor::fond($formes ?? [['rect', ['x' => 0, 'y' => 0, 'l' => $largeur, 'h' => 297, 'couleur' => $couleur]]], null, [])), [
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
    private function tableau($section, array $largeurs, float $margePremiere = 0)
    {
        // Word aligne le texte de la première cellule sur la marge : le tableau recule de la
        // marge gauche de cette cellule. On l'avance d'autant pour qu'il parte du bord de la page.
        return $section->addTable([
            'width' => self::tw(array_sum($largeurs)), 'unit' => 'dxa', 'layout' => 'fixed',
            'cellMargin' => 0, 'indent' => new \PhpOffice\PhpWord\ComplexType\TblWidth(self::tw($margePremiere)),
        ]);
    }

    /**
     * Une rangée d'au moins cette hauteur (mm), qui continue à la page suivante si le CV est long.
     * $fixe : la hauteur est exacte (en-tête posé sur le bandeau du fond). Chaque cellule a ses marges [haut, gauche, droite] en mm.
     *
     * @return list<\PhpOffice\PhpWord\Element\Cell>
     */
    private function rangee($tableau, array $largeurs, float $hauteur, array $marges, bool $fixe = false, string $vertical = 'top'): array
    {
        $tableau->addRow(self::tw($hauteur), ['exactHeight' => $fixe, 'cantSplit' => $fixe]);
        $cellules = [];
        foreach ($largeurs as $i => $largeur) {
            [$haut, $gauche, $droite] = $marges[$i];
            $cellules[] = $tableau->addCell(self::tw($largeur), [
                'valign' => $vertical,
                'paddingTop' => 0, 'paddingLeft' => self::tw($gauche),
                'paddingRight' => self::tw($droite), 'paddingBottom' => 0,
            ]);
            // Une ligne vide plutôt qu'une marge : Word donne à toute la rangée la plus grande marge haute.
            if ($haut > 0) {
                $this->espace($cellules[$i], $haut);
            }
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
        $run = $zone->addTextRun(['keepNext' => true, 'spaceBefore' => self::tw($espaceAvant), 'spaceAfter' => self::tw($espaceApres), 'indentation' => ['left' => self::tw($retrait)], 'spacing' => self::tw($h), 'spacingLineRule' => 'exact']);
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
