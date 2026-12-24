<?php

namespace App\Support;

use App\Models\Cv;
use App\Models\Modele;

/**
 * Les modèles de CV « réglables » : une seule mise en page (vue « reglable »)
 * dont l'administrateur choisit la structure, les couleurs et le style depuis
 * l'administration, sans écrire de code.
 *
 * Cette classe valide les réglages et calcule la disposition de la page, la même
 * pour le PDF (cv/templates/reglable) et pour le Word (CvWord::reglable) :
 * positions en millimètres, et blocs de la colonne qui tiennent sur la première page.
 */
class CvTheme
{
    public const VUE = 'reglable';

    /** Choix proposés dans l'administration, avec leur libellé. */
    public const CHOIX = [
        'colonne' => ['gauche' => 'Colonne à gauche', 'droite' => 'Colonne à droite'],
        'photo' => ['ronde' => 'Ronde', 'carree' => 'Carrée', 'aucune' => 'Sans photo'],
        'titres' => ['barre' => 'Barre pleine', 'souligne' => 'Texte souligné', 'pastille' => 'Pastille arrondie'],
        'niveaux' => ['points' => 'Points ●●●●○', 'etoiles' => 'Étoiles ★★★★☆', 'barres' => 'Barres', 'texte' => 'En toutes lettres'],
        'police_titres' => ['calibri' => 'Calibri (sans empattement)', 'serif' => 'Georgia (avec empattement)'],
    ];

    public const DEFAUT = [
        'colonne' => 'gauche',
        'bandeau' => true,
        'arrondi' => false,
        'couleur_colonne' => '3B2A35',
        'couleur_bandeau' => '3B2A35',
        'couleur_accent' => '3B2A35',
        'photo' => 'ronde',
        'titres' => 'barre',
        'niveaux' => 'points',
        'police_titres' => 'calibri',
    ];

    /** Points de départ proposés à l'administrateur (et modèles livrés avec e-CV). */
    public const EXEMPLES = [
        'prune' => [
            'nom' => 'Prune et lin',
            'reglages' => ['colonne' => 'gauche', 'bandeau' => true, 'arrondi' => false, 'couleur_colonne' => 'D9CFCB', 'couleur_bandeau' => '3B2A35', 'couleur_accent' => '3B2A35', 'photo' => 'ronde', 'titres' => 'barre', 'niveaux' => 'points', 'police_titres' => 'calibri'],
        ],
        'grenat' => [
            'nom' => 'Grenat arrondi',
            'reglages' => ['colonne' => 'gauche', 'bandeau' => false, 'arrondi' => true, 'couleur_colonne' => '761A36', 'couleur_bandeau' => '761A36', 'couleur_accent' => '761A36', 'photo' => 'ronde', 'titres' => 'souligne', 'niveaux' => 'texte', 'police_titres' => 'serif'],
        ],
        'foret' => [
            'nom' => 'Forêt et bleu',
            'reglages' => ['colonne' => 'droite', 'bandeau' => true, 'arrondi' => false, 'couleur_colonne' => '4E7A55', 'couleur_bandeau' => '4E7A55', 'couleur_accent' => '2E5A86', 'photo' => 'ronde', 'titres' => 'pastille', 'niveaux' => 'etoiles', 'police_titres' => 'calibri'],
        ],
    ];

    // Dimensions de la page (mm).
    public const COLONNE = 70;

    public const MARGE_HAUT = 14;

    public const MARGE_BAS = 12;

    public const BANDEAU = 46;

    public const PHOTO = 44;

    /** Largeur utile dans la colonne. */
    public const COTE = 56;

    // Tailles des textes (points) et interligne (multiple de la taille).
    public const TAILLE_TEXTE = 10.5;

    public const TAILLE_COLONNE = 10;

    /** Interligne, en multiple de la taille du texte, le même dans le PDF et dans le Word. */
    public const INTERLIGNE = 1.35;

    /**
     * dompdf multiplie le line-height par la hauteur propre de la police (Carlito : 1,3431 ;
     * DejaVu : 1,2804). La vue divise donc par ce facteur pour obtenir INTERLIGNE.
     */
    public const CARLITO = 1.3431;

    public const DEJAVU = 1.2804;

    /** Hauteur d'une ligne de texte de cette taille (points), en mm. */
    public static function ligne(float $taille, float $interligne = self::INTERLIGNE): float
    {
        return $taille * $interligne * 25.4 / 72;
    }

    /** Valeur CSS de line-height qui donne cet interligne dans dompdf. */
    public static function css(float $interligne = self::INTERLIGNE, bool $serif = false): float
    {
        return round($interligne / ($serif ? self::DEJAVU : self::CARLITO), 4);
    }

    /**
     * Réglages complets et sûrs, à partir de ce qui est enregistré (valeurs inconnues ignorées),
     * avec les couleurs de texte déduites des fonds.
     *
     * @return array<string, mixed>
     */
    public static function depuis(?array $reglages): array
    {
        $theme = self::DEFAUT;

        foreach ((array) $reglages as $cle => $valeur) {
            if (! array_key_exists($cle, self::DEFAUT)) {
                continue;
            }
            if (is_bool(self::DEFAUT[$cle])) {
                $theme[$cle] = filter_var($valeur, FILTER_VALIDATE_BOOLEAN);
            } elseif (str_starts_with($cle, 'couleur_')) {
                $hex = strtoupper(ltrim((string) $valeur, '#'));
                if (preg_match('/^[0-9A-F]{6}$/', $hex)) {
                    $theme[$cle] = $hex;
                }
            } elseif (isset(self::CHOIX[$cle][$valeur])) {
                $theme[$cle] = $valeur;
            }
        }

        $theme['texte_colonne'] = self::contraste($theme['couleur_colonne']);
        $theme['texte_bandeau'] = self::contraste($theme['couleur_bandeau']);
        $theme['texte_accent'] = self::contraste($theme['couleur_accent']);
        // Sur une colonne claire, les intitulés prennent la couleur d'accent ; sur une foncée, celle du texte.
        $theme['titre_colonne'] = $theme['texte_colonne'] === 'FFFFFF' ? 'FFFFFF' : $theme['couleur_accent'];
        $theme['eteint_colonne'] = self::melange($theme['texte_colonne'], $theme['couleur_colonne'], 0.3);
        $theme['eteint_page'] = self::melange($theme['couleur_accent'], 'FFFFFF', 0.25);
        // Le cercle autour de la photo se détache de la colonne.
        $theme['anneau'] = $theme['texte_colonne'] === 'FFFFFF' ? 'FFFFFF' : $theme['couleur_accent'];
        // Sans photo, le rond « CV » prend la couleur du bandeau (ou des titres), comme le nom.
        $theme['cercle'] = $theme['bandeau'] ? $theme['couleur_bandeau'] : $theme['couleur_accent'];
        $theme['texte_cercle'] = self::contraste($theme['cercle']);

        return $theme;
    }

    /**
     * Les réglages d'un modèle s'il est réglable ; sinon ceux par défaut.
     */
    public static function pour(?Modele $modele): array
    {
        return self::depuis($modele?->vue === self::VUE ? $modele->reglages : null);
    }

    /**
     * L'image à la place de la photo (adresse « data: ») : la photo du CV, recadrée en rond ou
     * en carré ; sans photo, un rond (ou carré) de couleur marqué « CV ».
     */
    public static function photo(Cv $cv, array $theme): string
    {
        $ronde = $theme['photo'] === 'ronde';
        $chemin = $cv->photoPath();

        return $chemin && is_file($chemin)
            ? PhotoRonde::dataUri($chemin, 600, $ronde)
            : PhotoRonde::monogramme('CV', $theme['cercle'], $theme['texte_cercle'], $ronde);
    }

    /**
     * Pour le PDF : la même image entourée de son anneau (PHOTO + 3,2 mm de côté), posée sur la
     * couleur de la colonne. Elle n'a pas de transparence : dompdf traite une image transparente
     * avec des fichiers temporaires dont les noms peuvent se croiser quand plusieurs PDF sont
     * faits en même temps.
     */
    public static function photoAvecAnneau(Cv $cv, array $theme): string
    {
        $k = 600 / self::PHOTO;
        $cote = (int) round((self::PHOTO + 3.2) * $k);
        $img = imagecreatetruecolor($cote, $cote);
        $couleur = fn (string $hex) => imagecolorallocate($img, hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2)));
        imagefill($img, 0, 0, $couleur($theme['couleur_colonne']));
        if ($theme['photo'] === 'ronde') {
            // Anneau dessiné en grand puis réduit, pour un bord sans escalier.
            $grand = imagecreatetruecolor($cote * 3, $cote * 3);
            imagecopyresized($grand, $img, 0, 0, 0, 0, $cote * 3, $cote * 3, $cote, $cote);
            imagefilledellipse($grand, intdiv($cote * 3, 2), intdiv($cote * 3, 2), $cote * 3, $cote * 3,
                imagecolorallocate($grand, hexdec(substr($theme['anneau'], 0, 2)), hexdec(substr($theme['anneau'], 2, 2)), hexdec(substr($theme['anneau'], 4, 2))));
            imagecopyresampled($img, $grand, 0, 0, 0, 0, $cote, $cote, $cote * 3, $cote * 3);
            imagedestroy($grand);
        } else {
            imagefill($img, 0, 0, $couleur($theme['anneau']));
        }
        $photo = imagecreatefromstring(base64_decode(substr(self::photo($cv, $theme), 22)));
        imagealphablending($img, true);
        $marge = (int) round(1.6 * $k);
        imagecopy($img, $photo, $marge, $marge, 0, 0, imagesx($photo), imagesy($photo));
        imagedestroy($photo);

        ob_start();
        imagepng($img);
        imagedestroy($img);

        return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
    }

    /** Ne garde que les réglages connus, pour l'enregistrement. */
    public static function nettoyer(array $saisis): array
    {
        return array_intersect_key(self::depuis($saisis), self::DEFAUT);
    }

    /** Texte blanc sur un fond foncé, presque noir sur un fond clair. */
    public static function contraste(string $hex): string
    {
        return self::luminance($hex) > 0.55 ? '2B2B2B' : 'FFFFFF';
    }

    public static function luminance(string $hex): float
    {
        [$r, $g, $b] = self::rvb($hex);

        return (0.299 * $r + 0.587 * $g + 0.114 * $b) / 255;
    }

    /** @return array{0: int, 1: int, 2: int} */
    private static function rvb(string $hex): array
    {
        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }

    /** $part de la première couleur, le reste de la seconde. */
    public static function melange(string $a, string $b, float $part): string
    {
        $x = self::rvb($a);
        $y = self::rvb($b);

        return sprintf('%02X%02X%02X', ...array_map(fn ($i) => (int) round($x[$i] * $part + $y[$i] * (1 - $part)), [0, 1, 2]));
    }

    /**
     * Un niveau saisi librement, ramené sur 5 : « 4/5 », « 80 % », « avancé », « courant »…
     * null si le niveau n'est pas reconnu (il est alors écrit en toutes lettres).
     */
    public static function niveau(?string $texte): ?int
    {
        $t = mb_strtolower(trim((string) $texte));
        if ($t === '') {
            return null;
        }
        if (preg_match('/^(\d+(?:[.,]\d+)?)\s*\/\s*(\d+)$/', $t, $m) && (float) $m[2] > 0) {
            return max(1, min(5, (int) round(5 * (float) str_replace(',', '.', $m[1]) / (float) $m[2])));
        }
        if (preg_match('/^(\d{1,3})\s*%$/', $t, $m)) {
            return max(1, min(5, (int) round((int) $m[1] / 20)));
        }

        $mots = [
            5 => ['expert', 'excellent', 'maternelle', 'natif', 'native', 'bilingue', 'parfait', 'maîtrise parfaite'],
            4 => ['avancé', 'avancée', 'courant', 'très bon', 'très bien', 'confirmé', 'confirmée', 'maîtrise'],
            3 => ['intermédiaire', 'moyen', 'bon', 'bien', 'opérationnel', 'opérationnelle', 'assez bien'],
            2 => ['débutant', 'débutante', 'notions', 'élémentaire', 'scolaire', 'passable'],
            1 => ['faible', 'quelques notions'],
        ];
        foreach ($mots as $note => $liste) {
            if (in_array($t, $liste, true)) {
                return $note;
            }
        }

        return null;
    }

    /**
     * Disposition de la page pour ce CV : positions (mm), tailles, et blocs de la colonne
     * qui tiennent sur la première page (les autres passent à la suite, dans la partie principale).
     *
     * @return array<string, mixed>
     */
    public static function disposition(Cv $cv, array $theme): array
    {
        $aGauche = $theme['colonne'] === 'gauche';
        $colX = $aGauche ? 0 : 210 - self::COLONNE;
        // Partie principale : 10 mm après la colonne, 12 mm du bord de la page.
        $mainX = $aGauche ? self::COLONNE + 10 : 14;
        $mainL = $aGauche ? 210 - $mainX - 12 : 210 - self::COLONNE - 10 - $mainX;

        $photo = $theme['photo'] !== 'aucune';
        $photoY = $theme['bandeau'] ? 13 : 12;
        $coteY = $photo ? $photoY + self::PHOTO + 9 : self::MARGE_HAUT + 2;

        $nom = trim($cv->prenom.' '.$cv->nom);
        $police = $theme['police_titres'] === 'serif' ? 1.22 : 1.0;
        // Un nom long passe sur deux lignes plutôt que d'être écrit trop petit.
        $tailleNom = max(17, min(26, round(26 * $mainL / max(1, CvMesure::largeur(mb_strtoupper($nom), 26, $police * 1.08)), 1)));

        $blocs = self::blocsColonne($cv, $theme);
        $hauteurs = array_map(fn ($b) => $b['hauteur'], $blocs);
        $tiennent = CvMesure::quiTiennent($hauteurs, 297 - self::MARGE_BAS - $coteY);
        // Les coordonnées restent toujours dans la colonne.
        if (isset($blocs['contact']) && ! in_array('contact', $tiennent, true)) {
            $tiennent = ['contact'];
        }

        return [
            'colonne_x' => $colX,
            'main_x' => $mainX,
            'main_l' => $mainL,
            'bandeau_x' => $aGauche ? self::COLONNE : 0,
            'bandeau_l' => 210 - self::COLONNE,
            'photo' => $photo ? ['x' => $colX + (self::COLONNE - self::PHOTO) / 2, 'y' => $photoY, 'd' => self::PHOTO] : null,
            'cote_x' => $colX + (self::COLONNE - self::COTE) / 2,
            'cote_y' => $coteY,
            'taille_nom' => $tailleNom,
            'blocs' => $blocs,
            'colonne' => $tiennent,
            'suite' => array_values(array_diff(array_keys($blocs), $tiennent)),
        ];
    }

    /**
     * Les blocs de la colonne (coordonnées, compétences, langues, centres d'intérêt),
     * avec leurs lignes et leur hauteur estimée.
     *
     * @return array<string, array{titre: string, lignes: list<array>, hauteur: float}>
     */
    private static function blocsColonne(Cv $cv, array $theme): array
    {
        $interligne = self::ligne(self::TAILLE_COLONNE);
        $titre = 10.5;
        $blocs = [];

        $contact = [];
        foreach (array_filter(['tel' => $cv->telephone, 'mail' => $cv->email, 'pin' => $cv->adresse]) as $icone => $texte) {
            $c = CvMesure::contact((string) $texte, self::TAILLE_COLONNE, self::COTE - 8);
            $contact[] = ['icone' => $icone] + $c;
        }
        if ($contact) {
            $h = collect($contact)->sum(fn ($c) => max(5, count($c['lignes']) * $interligne) + 2);
            $blocs['contact'] = ['titre' => 'Contact', 'lignes' => $contact, 'hauteur' => $titre + $h + 7];
        }

        $avecNiveau = function (string $nom, ?string $niveau) use ($theme) {
            $note = $theme['niveaux'] === 'texte' ? null : self::niveau($niveau);

            return ['nom' => $nom, 'niveau' => trim((string) $niveau), 'note' => $note];
        };
        $hauteurListe = function (array $lignes) use ($interligne, $theme) {
            return collect($lignes)->sum(function ($l) use ($interligne, $theme) {
                $texte = $l['note'] === null && $l['niveau'] !== '' ? $l['nom'].' : '.$l['niveau'] : $l['nom'];
                $largeur = $l['note'] !== null && $theme['niveaux'] !== 'barres' ? self::COTE - 22 : self::COTE;
                $h = CvMesure::lignes($texte, self::TAILLE_COLONNE, $largeur) * $interligne;

                return $h + ($l['note'] !== null && $theme['niveaux'] === 'barres' ? 3.2 : 0) + 1.6;
            });
        };

        // Seules les rubriques cochées (Cv::affiche), dans cet ordre.
        $simple = fn (string $texte) => ['nom' => $texte, 'niveau' => '', 'note' => null];
        $listes = [
            'infos' => fn () => array_map($simple, $cv->infosListe()),
            'competences' => fn () => $cv->skills->filter(fn ($s) => filled($s->nom))->map(fn ($s) => $avecNiveau(trim($s->nom), $s->niveau))->values()->all(),
            'logiciels' => fn () => array_map(fn ($l) => $avecNiveau($l['nom'], $l['niveau']), $cv->logicielsListe()),
            'langues' => fn () => array_map(fn ($l) => $avecNiveau($l['nom'], $l['niveau']), $cv->languesListe()),
            'qualites' => fn () => array_map($simple, $cv->qualitesListe()),
            'interets' => fn () => array_map($simple, $cv->interetsListe()),
        ];
        foreach ($listes as $cle => $lignes) {
            if (! $cv->affiche($cle) || ! ($lignes = $lignes())) {
                continue;
            }
            $intitule = CvRubriques::toutes()[$cle];
            // Un intitulé long (« Informations personnelles ») peut tenir sur deux lignes dans la colonne.
            $lignesTitre = $theme['titres'] === 'pastille' ? 1 : CvMesure::lignes(mb_strtoupper($intitule), 11, self::COTE, $theme['police_titres'] === 'serif' ? 1.25 : 1.0);
            $blocs[$cle] = ['titre' => $intitule, 'lignes' => $lignes, 'hauteur' => $titre + ($lignesTitre - 1) * self::ligne(11) + $hauteurListe($lignes) + 7];
        }

        return $blocs;
    }
}
