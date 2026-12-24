<?php

namespace App\Soutenance;

use RuntimeException;
use ZipArchive;

/**
 * Écrit un paquet OOXML : [Content_Types].xml en premier, comme Office l'attend.
 */
class Paquet
{
    public static function ecrire(array $parts, string $chemin): string
    {
        @unlink($chemin);
        $zip = new ZipArchive;
        if ($zip->open($chemin, ZipArchive::CREATE) !== true) {
            throw new RuntimeException('Impossible d\'écrire le fichier PowerPoint.');
        }
        $zip->addFromString('[Content_Types].xml', $parts['[Content_Types].xml']);
        unset($parts['[Content_Types].xml']);
        foreach ($parts as $nom => $contenu) {
            $zip->addFromString($nom, $contenu);
        }
        $zip->close();

        return $chemin;
    }
}
