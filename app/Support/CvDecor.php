<?php

namespace App\Support;

/**
 * Dessine les éléments graphiques fixes des modèles de CV pour la version Word :
 * le fond de page (colonnes, bandeau, cercle avec la photo) et les intitulés
 * arrondis (« Contact », « FORMATION »…). Word ne sait pas reproduire ces formes
 * à l'identique ; on les pose donc en images, et tout le texte reste modifiable.
 *
 * Les mesures sont en millimètres, comme dans les vues PDF des mêmes modèles.
 */
class CvDecor
{
    /** Pixels par millimètre des images produites (environ 300 points par pouce). */
    private const PX = 12;

    /** Suréchantillonnage des formes arrondies, pour des bords nets. */
    private const SUR = 3;

    /**
     * @param  list<array{0: string, 1: array}>  $formes  [type, paramètres] dessinés dans l'ordre
     * @return string Chemin d'un PNG temporaire de la page A4 entière.
     */
    public static function fond(array $formes, ?string $photoDataUri, array $photo): string
    {
        $l = 210 * self::PX;
        $h = 297 * self::PX;
        $img = imagecreatetruecolor($l, $h);
        imagefill($img, 0, 0, self::couleur($img, 'FFFFFF'));

        foreach ($formes as [$type, $p]) {
            if ($type === 'rect') {
                imagefilledrectangle($img, self::px($p['x']), self::px($p['y']), self::px($p['x'] + $p['l']) - 1, self::px($p['y'] + $p['h']) - 1, self::couleur($img, $p['couleur']));
            } elseif ($type === 'cercle') {
                self::cercle($img, $p['x'], $p['y'], $p['d'], $p['couleur']);
            } elseif ($type === 'arrondi') {
                // Rectangle dont les deux coins d'un côté ('droite' ou 'gauche') sont arrondis de r mm.
                $r = $p['r'];
                $droite = $p['cote'] === 'droite';
                $c = self::couleur($img, $p['couleur']);
                $x1 = $droite ? $p['x'] : $p['x'] + $r;
                $x2 = $droite ? $p['x'] + $p['l'] - $r : $p['x'] + $p['l'];
                imagefilledrectangle($img, self::px($x1), self::px($p['y']), self::px($x2) - 1, self::px($p['y'] + $p['h']) - 1, $c);
                $xb = $droite ? $p['x'] + $p['l'] - $r : $p['x'];
                imagefilledrectangle($img, self::px($xb), self::px($p['y'] + $r), self::px($xb + $r) - 1, self::px($p['y'] + $p['h'] - $r) - 1, $c);
                $xc = $droite ? $p['x'] + $p['l'] - 2 * $r : $p['x'];
                self::cercle($img, $xc, $p['y'], 2 * $r, $p['couleur']);
                self::cercle($img, $xc, $p['y'] + $p['h'] - 2 * $r, 2 * $r, $p['couleur']);
            }
        }

        if ($photoDataUri) {
            $source = imagecreatefromstring(base64_decode(substr($photoDataUri, strpos($photoDataUri, ',') + 1)));
            imagealphablending($img, true);
            imagecopyresampled($img, $source, self::px($photo['x']), self::px($photo['y']), 0, 0, self::px($photo['d']), self::px($photo['d']), imagesx($source), imagesy($source));
            imagedestroy($source);
        }

        return self::enregistrer($img);
    }

    /**
     * Pastille pleine à bouts arrondis, avec son texte.
     *
     * @param  string  $arrondi  'droite' (bout droit arrondi) ou 'deux' (les deux bouts)
     */
    public static function pastille(string $texte, float $largeur, float $hauteur, string $fond, string $arrondi, float $taillePolice, string $aligne = 'gauche', float $retrait = 0, ?string $autour = null, string $couleurTexte = 'FFFFFF', ?string $police = null): string
    {
        [$img, $s] = self::toile($largeur, $hauteur, $autour);
        $r = $hauteur * self::PX * $s / 2;
        $c = self::couleur($img, $fond);
        $lp = (int) round($largeur * self::PX * $s);
        $hp = (int) round($hauteur * self::PX * $s);

        $gauche = $arrondi === 'deux' ? (int) $r : 0;
        imagefilledrectangle($img, $gauche, 0, (int) ($lp - $r), $hp - 1, $c);
        imagefilledellipse($img, (int) ($lp - $r), (int) $r, (int) (2 * $r), (int) (2 * $r), $c);
        if ($arrondi === 'deux') {
            imagefilledellipse($img, (int) $r, (int) $r, (int) (2 * $r), (int) (2 * $r), $c);
        }

        self::texte($img, $texte, $taillePolice * $s, $couleurTexte, $lp, $hp, $aligne, $retrait * self::PX * $s, $police);

        return self::reduire($img, $largeur, $hauteur);
    }

    /**
     * Rectangle plein (filet sous un titre, jauge de niveau). $part : la part remplie,
     * de la couleur $plein ; le reste est de la couleur $vide.
     */
    public static function jauge(float $largeur, float $hauteur, float $part, string $plein, string $vide): string
    {
        $img = imagecreatetruecolor(max(1, self::px($largeur)), max(1, self::px($hauteur)));
        imagefill($img, 0, 0, self::couleur($img, $vide));
        if ($part > 0) {
            imagefilledrectangle($img, 0, 0, max(0, self::px($largeur * min(1, $part)) - 1), self::px($hauteur), self::couleur($img, $plein));
        }

        return self::enregistrer($img);
    }

    /**
     * La même icône, de la couleur voulue, sur fond transparent (PDF) ou sur la couleur $fond (Word).
     */
    public static function teinter(string $fichier, string $couleur, ?string $fond = null, int $cote = 128): string
    {
        $source = imagecreatefrompng($fichier);
        $img = imagecreatetruecolor($cote, $cote);
        imagealphablending($img, false);
        imagesavealpha($img, true);
        imagefill($img, 0, 0, $fond ? self::couleur($img, $fond) : imagecolorallocatealpha($img, 0, 0, 0, 127));
        $petite = imagecreatetruecolor($cote, $cote);
        imagealphablending($petite, false);
        imagesavealpha($petite, true);
        imagecopyresampled($petite, $source, 0, 0, 0, 0, $cote, $cote, imagesx($source), imagesy($source));
        [$r, $v, $b] = [hexdec(substr($couleur, 0, 2)), hexdec(substr($couleur, 2, 2)), hexdec(substr($couleur, 4, 2))];
        imagealphablending($img, true);
        for ($y = 0; $y < $cote; $y++) {
            for ($x = 0; $x < $cote; $x++) {
                $alpha = (imagecolorat($petite, $x, $y) >> 24) & 0x7F;
                if ($alpha < 127) {
                    imagesetpixel($img, $x, $y, imagecolorallocatealpha($img, $r, $v, $b, $alpha));
                }
            }
        }
        imagedestroy($source);
        imagedestroy($petite);

        return self::enregistrer($img);
    }

    /**
     * Cadre à bord doré arrondi, sur la couleur de la colonne.
     */
    public static function cadre(string $texte, float $largeur, float $hauteur, string $bord, float $epaisseur, float $taillePolice, string $fond): string
    {
        [$img, $s] = self::toile($largeur, $hauteur, $fond);
        $lp = (int) round($largeur * self::PX * $s);
        $hp = (int) round($hauteur * self::PX * $s);
        $e = (int) round($epaisseur * self::PX * $s);
        $r = $hp / 2;
        // Forme pleine dorée, puis la même à la couleur de la colonne, plus petite de l'épaisseur du bord.
        self::piluleRemplie($img, 0, 0, $lp, $hp, $r, self::couleur($img, $bord));
        self::piluleRemplie($img, $e, $e, $lp - $e, $hp - $e, $r - $e, self::couleur($img, $fond));

        self::texte($img, $texte, $taillePolice * $s, 'FFFFFF', $lp, $hp, 'centre', 0);

        return self::reduire($img, $largeur, $hauteur);
    }

    /**
     * Une icône blanche posée sur la couleur de la colonne (Word gère mal la transparence
     * des petites images dans une zone de texte).
     */
    public static function icone(string $fichier, string $fond, float $cote): string
    {
        $source = imagecreatefrompng($fichier);
        $taille = (int) round($cote * self::PX);
        $img = imagecreatetruecolor($taille, $taille);
        imagefill($img, 0, 0, self::couleur($img, $fond));
        imagealphablending($img, true);
        imagecopyresampled($img, $source, 0, 0, 0, 0, $taille, $taille, imagesx($source), imagesy($source));
        imagedestroy($source);

        return self::enregistrer($img);
    }

    private static function piluleRemplie($img, int $x1, int $y1, int $x2, int $y2, float $r, int $c): void
    {
        $d = (int) round(2 * $r);
        imagefilledrectangle($img, (int) ($x1 + $r), $y1, (int) ($x2 - $r), $y2 - 1, $c);
        imagefilledellipse($img, (int) ($x1 + $r), (int) (($y1 + $y2) / 2), $d, $d, $c);
        imagefilledellipse($img, (int) ($x2 - $r), (int) (($y1 + $y2) / 2), $d, $d, $c);
    }

    /**
     * @param  string|null  $autour  Couleur du fond autour de la forme (opaque) ; transparent si null.
     */
    private static function toile(float $largeur, float $hauteur, ?string $autour = null): array
    {
        $s = self::SUR;
        $img = imagecreatetruecolor((int) round($largeur * self::PX * $s), (int) round($hauteur * self::PX * $s));
        imagealphablending($img, false);
        imagesavealpha($img, true);
        imagefill($img, 0, 0, $autour ? self::couleur($img, $autour) : imagecolorallocatealpha($img, 0, 0, 0, 127));
        imagealphablending($img, true);

        return [$img, $s];
    }

    private static function texte($img, string $texte, float $taillePt, string $couleur, int $lp, int $hp, string $aligne, float $retraitPx, ?string $police = null): void
    {
        $police ??= resource_path('fonts/Carlito-Bold.ttf');
        // GD compte la taille en points à 96 pixels par pouce ; nos images font PX pixels par mm.
        $taille = $taillePt * (25.4 / 72) * self::PX * 72 / 96;
        $boite = imagettfbbox($taille, 0, $police, $texte);
        $largeurTexte = $boite[2] - $boite[0];
        // Centrage vertical sur la hauteur des majuscules.
        $hautMaj = imagettfbbox($taille, 0, $police, 'H');
        $hauteurMaj = $hautMaj[1] - $hautMaj[7];
        $y = (int) round(($hp + $hauteurMaj) / 2);
        $x = $aligne === 'centre' ? (int) round(($lp - $largeurTexte) / 2) : (int) round($retraitPx);

        imagettftext($img, $taille, 0, $x, $y, self::couleur($img, $couleur), $police, $texte);
    }

    private static function reduire($img, float $largeur, float $hauteur): string
    {
        $final = imagecreatetruecolor((int) round($largeur * self::PX), (int) round($hauteur * self::PX));
        imagealphablending($final, false);
        imagesavealpha($final, true);
        imagecopyresampled($final, $img, 0, 0, 0, 0, imagesx($final), imagesy($final), imagesx($img), imagesy($img));
        imagedestroy($img);

        return self::enregistrer($final);
    }

    private static function cercle($img, float $x, float $y, float $d, string $couleur): void
    {
        $s = 4;
        $taille = self::px($d);
        $tuile = imagecreatetruecolor($taille * $s, $taille * $s);
        imagealphablending($tuile, false);
        imagesavealpha($tuile, true);
        imagefill($tuile, 0, 0, imagecolorallocatealpha($tuile, 0, 0, 0, 127));
        imagefilledellipse($tuile, (int) ($taille * $s / 2), (int) ($taille * $s / 2), $taille * $s, $taille * $s, self::couleur($tuile, $couleur));
        $petite = imagecreatetruecolor($taille, $taille);
        imagealphablending($petite, false);
        imagesavealpha($petite, true);
        imagecopyresampled($petite, $tuile, 0, 0, 0, 0, $taille, $taille, $taille * $s, $taille * $s);
        imagealphablending($img, true);
        imagecopy($img, $petite, self::px($x), self::px($y), 0, 0, $taille, $taille);
        imagedestroy($tuile);
        imagedestroy($petite);
    }

    private static function couleur($img, string $hex): int
    {
        return imagecolorallocate($img, hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2)));
    }

    private static function px(float $mm): int
    {
        return (int) round($mm * self::PX);
    }

    private static function enregistrer($img): string
    {
        $chemin = tempnam(sys_get_temp_dir(), 'cvdecor').'.png';
        imagepng($img, $chemin, 6);
        imagedestroy($img);

        return $chemin;
    }
}
