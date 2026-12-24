<?php

namespace App\Support;

/**
 * Vignette d'un modèle réglable (PNG), dessinée d'après ses réglages : structure, couleurs,
 * photo et style des titres ; les textes sont figurés par des traits.
 *
 * Elle sert d'aperçu en direct dans l'administration, et d'image dans la galerie quand
 * l'administrateur n'en a pas envoyé.
 */
class Vignette
{
    /** Pixels par millimètre (page A4 de 420 × 594 px). */
    private const K = 2;

    private \GdImage $img;

    public static function cv(array $theme): string
    {
        return (new self)->dessinerCv(CvTheme::depuis($theme));
    }

    /** @param  array{fond: string, filet: string, titre: string, bandeau: bool, serif: bool}  $couleurs */
    public static function lettre(array $couleurs): string
    {
        return (new self)->dessinerLettre($couleurs);
    }

    private function __construct()
    {
        $this->img = imagecreatetruecolor(210 * self::K, 297 * self::K);
        imageantialias($this->img, true);
        imagefill($this->img, 0, 0, $this->c('FFFFFF'));
    }

    private function dessinerCv(array $t): string
    {
        $aGauche = $t['colonne'] === 'gauche';
        $colX = $aGauche ? 0 : 210 - CvTheme::COLONNE;
        $mainX = $aGauche ? CvTheme::COLONNE + 10 : 14;
        $mainL = 210 - CvTheme::COLONNE - 22;

        // Colonne, éventuellement arrondie du côté de la page.
        if ($t['arrondi']) {
            $r = 16;
            $this->rect($aGauche ? 0 : $colX + $r, 0, CvTheme::COLONNE - $r, 297, $t['couleur_colonne']);
            $bord = $aGauche ? CvTheme::COLONNE - $r : $colX;
            $this->rect($bord, $r, $r, 297 - 2 * $r, $t['couleur_colonne']);
            $centre = $aGauche ? CvTheme::COLONNE - $r : $colX + $r;
            $this->disque($centre, $r, 2 * $r, $t['couleur_colonne']);
            $this->disque($centre, 297 - $r, 2 * $r, $t['couleur_colonne']);
        } else {
            $this->rect($colX, 0, CvTheme::COLONNE, 297, $t['couleur_colonne']);
        }
        if ($t['bandeau']) {
            $this->rect($aGauche ? CvTheme::COLONNE : 0, 0, 210 - CvTheme::COLONNE, CvTheme::BANDEAU, $t['couleur_bandeau']);
        }

        // Photo.
        $y = CvTheme::MARGE_HAUT + 2;
        if ($t['photo'] !== 'aucune') {
            $cx = $colX + CvTheme::COLONNE / 2;
            $py = $t['bandeau'] ? 13 : 12;
            // Le même rond (ou carré) « CV » que dans le CV sans photo.
            if ($t['photo'] === 'ronde') {
                $this->disque($cx, $py + CvTheme::PHOTO / 2, CvTheme::PHOTO + 3.2, $t['anneau']);
            } else {
                $this->rect($cx - CvTheme::PHOTO / 2 - 1.6, $py - 1.6, CvTheme::PHOTO + 3.2, CvTheme::PHOTO + 3.2, $t['anneau']);
            }
            $png = base64_decode(substr(PhotoRonde::monogramme('CV', $t['cercle'], $t['texte_cercle'], $t['photo'] === 'ronde', (int) (CvTheme::PHOTO * self::K)), 22));
            $image = imagecreatefromstring($png);
            imagealphablending($this->img, true);
            imagecopy($this->img, $image, (int) round(($cx - CvTheme::PHOTO / 2) * self::K), (int) round($py * self::K), 0, 0, imagesx($image), imagesy($image));
            imagedestroy($image);
            $y = $py + CvTheme::PHOTO + 9;
        }

        // Nom et métier.
        $police = $t['police_titres'] === 'serif' ? base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSerif-Bold.ttf') : resource_path('fonts/Carlito-Bold.ttf');
        $couleurNom = $t['bandeau'] ? $t['texte_bandeau'] : $t['couleur_accent'];
        $this->texte('PRÉNOM NOM', $mainX, $t['bandeau'] ? 24 : 22, 19, $couleurNom, $police);
        $this->rect($mainX, $t['bandeau'] ? 30 : 28, 42, 1.6, $t['bandeau'] ? CvTheme::melange($t['texte_bandeau'], $t['couleur_bandeau'], 0.7) : '9A9A9A');
        if (! $t['bandeau']) {
            $this->rect($mainX, 36, 30, 0.8, $t['couleur_accent']);
        }

        // Colonne : quatre blocs.
        $cote = CvTheme::COTE;
        $cx = $colX + (CvTheme::COLONNE - $cote) / 2;
        $trait = CvTheme::melange($t['texte_colonne'], $t['couleur_colonne'], 0.55);
        foreach ([3, 5, 3, 2] as $i => $n) {
            $this->titreColonne($t, $cx, $y, $cote);
            $y += 10;
            for ($k = 0; $k < $n; $k++) {
                $this->rect($cx, $y, $cote * ($i === 1 && $t['niveaux'] !== 'texte' ? 0.45 : [0.8, 0.65, 0.72][$k % 3]), 1.4, $trait);
                if ($i === 1 && $t['niveaux'] !== 'texte') {
                    $this->niveau($t, $cx + $cote - 20, $y + 0.7, $k);
                }
                $y += 5.5;
            }
            $y += 6;
        }

        // Partie principale.
        $y = $t['bandeau'] ? CvTheme::BANDEAU + 9 : 46;
        foreach ([4, 9, 5] as $n) {
            $y = $this->titrePage($t, $mainX, $y, $mainL);
            for ($k = 0; $k < $n; $k++) {
                $this->rect($mainX + ($k % 4 === 0 ? 0 : 3), $y, $mainL * [0.55, 0.92, 0.85, 0.7][$k % 4], 1.4, $k % 4 === 0 ? '777777' : 'C4C4C4');
                $y += 5;
            }
            $y += 5;
        }

        return $this->png();
    }

    private function dessinerLettre(array $c): string
    {
        $police = $c['serif'] ? base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSerif-Bold.ttf') : resource_path('fonts/Carlito-Bold.ttf');
        if ($c['bandeau']) {
            $this->rect(0, 0, 210, 36, $c['fond']);
            $this->rect(0, 36, 210, 2.1, $c['filet']);
            $this->texte('Prénom NOM', 24, 20, 19, CvTheme::contraste($c['fond']), $police);
            $this->rect(24, 26, 90, 1.4, CvTheme::melange(CvTheme::contraste($c['fond']), $c['fond'], 0.7));
            $y = 50;
        } else {
            $this->texte('Prénom NOM', 24, 28, 19, $c['fond'], $police);
            $this->rect(24, 32, 162, 0.6, $c['filet']);
            $this->rect(24, 36, 90, 1.4, 'AAAAAA');
            $y = 50;
        }
        foreach ([60, 45, 40] as $l) {
            $this->rect(116, $y, $l, 1.4, '999999');
            $y += 5;
        }
        $this->rect(24, $y + 12, 95, 1.6, $c['titre']);
        $y += 26;
        foreach ([5, 4, 4, 3, 2] as $n) {
            for ($k = 0; $k < $n; $k++) {
                $this->rect(24, $y, $k === $n - 1 ? 110 : 162, 1.4, 'C4C4C4');
                $y += 5;
            }
            $y += 4;
        }
        $this->rect(116, $y + 10, 34, 1.6, $c['titre']);

        return $this->png();
    }

    private function titreColonne(array $t, float $x, float $y, float $l): void
    {
        if ($t['titres'] === 'pastille') {
            $this->pilule($x, $y, $l, 6, $t['couleur_accent']);
            $this->rect($x + $l / 2 - 9, $y + 2.4, 18, 1.4, $t['texte_accent']);
        } else {
            $this->rect($x, $y + 1, 22, 2, $t['titre_colonne']);
            $this->rect($x, $y + 5.5, $l, 0.4, $t['titre_colonne']);
        }
    }

    private function titrePage(array $t, float $x, float $y, float $l): float
    {
        if ($t['titres'] === 'barre') {
            $this->rect($x, $y, $l, 6, $t['couleur_accent']);
            $this->rect($x + 3, $y + 2.3, 30, 1.5, $t['texte_accent']);

            return $y + 10;
        }
        if ($t['titres'] === 'pastille') {
            $this->pilule($x, $y, 84, 7, $t['couleur_accent']);
            $this->rect($x + 42 - 14, $y + 2.8, 28, 1.5, $t['texte_accent']);

            return $y + 11;
        }
        $this->rect($x, $y + 1, 40, 2.6, $t['couleur_accent']);
        $this->rect($x, $y + 6, 22, 0.6, $t['couleur_accent']);

        return $y + 10;
    }

    private function niveau(array $t, float $x, float $y, int $k): void
    {
        $plein = $t['texte_colonne'];
        $eteint = $t['eteint_colonne'];
        $note = [4, 5, 3, 4, 2][$k % 5];
        if ($t['niveaux'] === 'barres') {
            $this->rect($x, $y - 0.6, 20, 1.4, $eteint);
            $this->rect($x, $y - 0.6, 4 * $note, 1.4, $plein);

            return;
        }
        for ($i = 0; $i < 5; $i++) {
            $this->disque($x + 2 + $i * 4, $y, $t['niveaux'] === 'etoiles' ? 2.6 : 2, $i < $note ? $plein : $eteint);
        }
    }

    private function pilule(float $x, float $y, float $l, float $h, string $couleur): void
    {
        $this->rect($x + $h / 2, $y, $l - $h, $h, $couleur);
        $this->disque($x + $h / 2, $y + $h / 2, $h, $couleur);
        $this->disque($x + $l - $h / 2, $y + $h / 2, $h, $couleur);
    }

    private function rect(float $x, float $y, float $l, float $h, string $couleur): void
    {
        imagefilledrectangle($this->img, (int) round($x * self::K), (int) round($y * self::K), (int) round(($x + $l) * self::K) - 1, (int) round(($y + $h) * self::K) - 1, $this->c($couleur));
    }

    private function disque(float $cx, float $cy, float $d, string $couleur): void
    {
        imagefilledellipse($this->img, (int) round($cx * self::K), (int) round($cy * self::K), (int) round($d * self::K), (int) round($d * self::K), $this->c($couleur));
    }

    private function texte(string $texte, float $x, float $y, float $taillePx, string $couleur, string $police): void
    {
        imagettftext($this->img, $taillePx, 0, (int) ($x * self::K), (int) ($y * self::K), $this->c($couleur), $police, $texte);
    }

    private function c(string $hex): int
    {
        return imagecolorallocate($this->img, hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2)));
    }

    private function png(): string
    {
        ob_start();
        imagepng($this->img, null, 9);
        imagedestroy($this->img);

        return (string) ob_get_clean();
    }
}
