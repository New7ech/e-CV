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
    public static function dataUri(?string $chemin, int $taille = 600): string
    {
        if (! $chemin || ! is_file($chemin)) {
            $chemin = public_path('images/cv/photo-defaut.jpg');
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
        for ($py = 0; $py < $grand; $py++) {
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

        ob_start();
        imagepng($final);
        $png = (string) ob_get_clean();

        imagedestroy($source);
        imagedestroy($carre);
        imagedestroy($final);

        return 'data:image/png;base64,'.base64_encode($png);
    }
}
