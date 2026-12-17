<?php

namespace App\Support;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Throwable;

/**
 * Convertit un fichier Word en PDF avec LibreOffice, installé sur le serveur.
 *
 * Le PDF est donc la copie exacte du Word : mêmes pages, même page de garde.
 * Le script resources/scripts/word-en-pdf.py met d'abord à jour le sommaire,
 * la table des matières, les listes des tableaux et des figures et les
 * numéros des légendes, que Word ne remplit qu'à l'ouverture.
 */
class WordEnPdf
{
    /**
     * Renvoie le chemin d'un PDF temporaire.
     *
     * @throws WordEnPdfException
     */
    public function convertir(string $docx): string
    {
        $config = config('services.libreoffice');
        $dossier = storage_path('app/libreoffice/'.Str::random(16));
        File::ensureDirectoryExists($dossier);
        $pdf = $dossier.'/memoire.pdf';

        try {
            $resultat = Process::timeout((int) ($config['timeout'] ?? 180))
                ->env(['HOME' => $dossier])
                ->run([
                    (string) $config['python'],
                    resource_path('scripts/word-en-pdf.py'),
                    (string) $config['binary'],
                    $docx,
                    $pdf,
                    $dossier.'/profil',
                ]);
        } catch (Throwable $e) {
            File::deleteDirectory($dossier);
            Log::warning('Export PDF : '.$e->getMessage());

            throw new WordEnPdfException(installation: ! str_contains(strtolower($e->getMessage()), 'timed out'), previous: $e);
        }

        if (! $resultat->successful() || ! is_file($pdf) || filesize($pdf) === 0) {
            $erreur = trim($resultat->errorOutput()) ?: trim($resultat->output());
            File::deleteDirectory($dossier);
            Log::warning('Export PDF : '.$erreur);

            throw new WordEnPdfException(installation: self::manqueInstallation($resultat->exitCode(), $erreur));
        }

        // Le PDF sort du dossier de travail, qu'on supprime.
        $sortie = tempnam(sys_get_temp_dir(), 'memoire-pdf-');
        rename($pdf, $sortie);
        File::deleteDirectory($dossier);

        return $sortie;
    }

    /**
     * Python, le module uno ou LibreOffice introuvables : rien n'est installé.
     */
    private static function manqueInstallation(?int $code, string $erreur): bool
    {
        return in_array($code, [127, 9009], true)
            || Str::contains($erreur, ['No module named', 'No such file', 'not found', 'introuvable', 'cannot find', 'n\'est pas reconnu'], true);
    }
}
