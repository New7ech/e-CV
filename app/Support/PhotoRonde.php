<?php

namespace App\Support;

/**
 * Découpe une photo en rond, pour les modèles de CV qui l'affichent dans un cercle.
 *
 * dompdf ne sait pas arrondir une image : on prépare donc un PNG carré, recadré
 * au centre (un peu vers le haut, là où se trouve le visage), dont les coins sont
 * transparents. Le résultat est donné en adresse « data: » pour être utilisé
 * directement dans la vue du PDF.
 */
class PhotoRonde
{
    /**
     * @param  string|null  $chemin  Fichier image sur le disque ; la photo par défaut si absent.
     */
    public static function dataUri(?string $chemin, int $taille = 600, bool $ronde = true): string
    {
        if (! $chemin || ! is_file($chemin)) {
            $chemin = public_path('images/cv/photo-defaut.jpg');
        }

        // Sans l'extension GD, la photo reste carrée, mais le CV sort quand même.
        if (! function_exists('imagecreatetruecolor')) {
            return 'data:'.(mime_content_type($chemin) ?: 'image/jpeg').';base64,'.base64_encode((string) file_get_contents($chemin));
        }

        $source = @imagecreatefromstring((string) file_get_contents($chemin));

        if (! $source) {
            $source = imagecreatefromjpeg(public_path('images/cv/photo-defaut.jpg'));
        }

        $largeur = imagesx($source);
        $hauteur = imagesy($source);
        $cote = min($largeur, $hauteur);
        $x = (int) (($largeur - $cote) / 2);
        // Portrait : on garde le haut de l'image, où se trouve le visage.
        $y = (int) (($hauteur - $cote) * 0.35);

        // On travaille en grand puis on réduit, pour un bord de cercle sans escalier.
        $grand = $taille * 3;
        $carre = imagecreatetruecolor($grand, $grand);
        imagealphablending($carre, false);
        imagesavealpha($carre, true);
        imagecopyresampled($carre, $source, 0, 0, $x, $y, $grand, $grand, $cote, $cote);

        $transparent = imagecolorallocatealpha($carre, 0, 0, 0, 127);
        $rayon = $grand / 2;
        $rayon2 = $rayon * $rayon;
        // Photo carrée : même recadrage, sans découpe en rond.
        for ($py = 0; $ronde && $py < $grand; $py++) {
            $dy = $py + 0.5 - $rayon;
            $dx = sqrt(max(0, $rayon2 - $dy * $dy));
            $gauche = (int) floor($rayon - $dx);
            $droite = (int) ceil($rayon + $dx);
            if ($gauche > 0) {
                imagefilledrectangle($carre, 0, $py, $gauche - 1, $py, $transparent);
            }
            if ($droite < $grand) {
                imagefilledrectangle($carre, $droite, $py, $grand - 1, $py, $transparent);
            }
        }

        $final = imagecreatetruecolor($taille, $taille);
        imagealphablending($final, false);
        imagesavealpha($final, true);
        imagecopyresampled($final, $carre, 0, 0, 0, 0, $taille, $taille, $grand, $grand);
        imagedestroy($source);
        imagedestroy($carre);

        return self::png($final);
    }

    /**
     * À la place d'une photo absente : un rond (ou un carré) de couleur, avec un texte court
     * centré (« CV »), en lettres fines et espacées.
     */
    public static function monogramme(string $texte, string $fond, string $couleurTexte, bool $ronde = true, int $taille = 600): string
    {
        $grand = $taille * 3;
        $img = imagecreatetruecolor($grand, $grand);
        imagealphablending($img, false);
        imagesavealpha($img, true);
        imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
        imagealphablending($img, true);
        $rvb = fn (string $hex) => [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
        $c = imagecolorallocate($img, ...$rvb($fond));
        if ($ronde) {
            imagefilledellipse($img, intdiv($grand, 2), intdiv($grand, 2), $grand, $grand, $c);
        } else {
            imagefilledrectangle($img, 0, 0, $grand - 1, $grand - 1, $c);
        }

        // Lettres posées une à une, pour les espacer ; l'ensemble est centré sur sa hauteur réelle.
        $police = resource_path('fonts/Carlito-Regular.ttf');
        $corps = $grand * 0.26;
        $espace = $corps * 0.12;
        $lettres = mb_str_split($texte);
        $largeurs = array_map(fn ($l) => imagettfbbox($corps, 0, $police, $l)[2], $lettres);
        $boite = imagettfbbox($corps, 0, $police, $texte);
        $total = array_sum($largeurs) + $espace * (count($lettres) - 1);
        $x = ($grand - $total) / 2;
        $y = ($grand - ($boite[1] - $boite[7])) / 2 - $boite[7];
        $ct = imagecolorallocate($img, ...$rvb($couleurTexte));
        foreach ($lettres as $i => $l) {
            imagettftext($img, $corps, 0, (int) round($x), (int) round($y), $ct, $police, $l);
            $x += $largeurs[$i] + $espace;
        }

        $final = imagecreatetruecolor($taille, $taille);
        imagealphablending($final, false);
        imagesavealpha($final, true);
        imagecopyresampled($final, $img, 0, 0, 0, 0, $taille, $taille, $grand, $grand);
        imagedestroy($img);

        return self::png($final);
    }

    /** L'image en PNG, en adresse « data: ». */
    private static function png(\GdImage $image): string
    {
        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();
        imagedestroy($image);

        return 'data:image/png;base64,'.base64_encode($png);
    }
}
