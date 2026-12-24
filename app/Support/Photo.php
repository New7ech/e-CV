<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Range la photo d'un CV : remise droite (un téléphone note seulement dans quel
 * sens tourner l'image, ce que le PDF et le Word ignorent), réduite, et sans les
 * données de l'appareil (lieu et date de la prise de vue).
 */
class Photo
{
    /** Le plus grand côté gardé : largement assez pour l'impression. */
    private const COTE_MAX = 1200;

    /** Enregistre la photo sur le disque public et renvoie son chemin. */
    public static function enregistrer(UploadedFile $fichier): string
    {
        $octets = (string) file_get_contents($fichier->getRealPath());
        $image = function_exists('imagecreatefromstring') ? @imagecreatefromstring($octets) : false;

        // Sans l'extension GD, la photo est gardée telle quelle.
        if (! $image) {
            return $fichier->store('photos', 'public');
        }

        $jpeg = str_starts_with($octets, "\xFF\xD8");
        $largeur = imagesx($image);
        $hauteur = imagesy($image);
        $echelle = min(1, self::COTE_MAX / max($largeur, $hauteur));
        $l = max(1, (int) round($largeur * $echelle));
        $h = max(1, (int) round($hauteur * $echelle));
        $final = imagecreatetruecolor($l, $h);
        imagealphablending($final, false);
        imagesavealpha($final, true);
        imagecopyresampled($final, $image, 0, 0, 0, 0, $l, $h, $largeur, $hauteur);
        imagedestroy($image);

        $sens = $jpeg ? self::orientation($octets) : 1;
        if (in_array($sens, [2, 4, 5, 7], true)) {
            imageflip($final, $sens === 4 ? IMG_FLIP_VERTICAL : IMG_FLIP_HORIZONTAL);
        }
        // Angles dans le sens inverse des aiguilles d'une montre.
        $angle = [3 => 180, 5 => 90, 6 => 270, 7 => 270, 8 => 90][$sens] ?? 0;
        if ($angle) {
            $final = imagerotate($final, $angle, 0);
        }

        ob_start();
        $jpeg ? imagejpeg($final, null, 90) : imagepng($final);
        $contenu = (string) ob_get_clean();
        imagedestroy($final);

        $chemin = 'photos/'.Str::random(40).($jpeg ? '.jpg' : '.png');
        Storage::disk('public')->put($chemin, $contenu);

        return $chemin;
    }

    /**
     * Le sens noté par l'appareil dans un JPEG (EXIF, 1 à 8 ; 1 = déjà droite).
     * Lu ici directement : l'extension PHP « exif » n'est pas toujours installée.
     */
    private static function orientation(string $octets): int
    {
        $fin = strlen($octets);
        for ($p = 2; $p + 4 <= $fin && $octets[$p] === "\xFF" && $octets[$p + 1] !== "\xDA";) {
            $taille = unpack('n', $octets, $p + 2)[1];
            if ($octets[$p + 1] === "\xE1" && substr($octets, $p + 4, 6) === "Exif\0\0") {
                $tiff = substr($octets, $p + 10, max(0, $taille - 8));
                if (strlen($tiff) < 10) {
                    return 1;
                }
                [$court, $long] = str_starts_with($tiff, 'II') ? ['v', 'V'] : ['n', 'N'];
                $debut = unpack($long, $tiff, 4)[1];
                if ($debut + 2 > strlen($tiff)) {
                    return 1;
                }
                $nombre = unpack($court, $tiff, $debut)[1];
                for ($i = 0; $i < $nombre && $debut + 14 + $i * 12 <= strlen($tiff); $i++) {
                    $entree = $debut + 2 + $i * 12;
                    if (unpack($court, $tiff, $entree)[1] === 0x0112) {
                        return unpack($court, $tiff, $entree + 8)[1];
                    }
                }

                return 1;
            }
            $p += 2 + $taille;
        }

        return 1;
    }
}
