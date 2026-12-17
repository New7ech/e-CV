<?php

namespace App\Support;

use Barryvdh\DomPDF\PDF;
use Dompdf\Canvas;
use Dompdf\FontMetrics;

/**
 * La mention « APERÇU – NON PAYÉ » posée en travers de chaque page d'un PDF
 * fait avec DomPDF (CV, lettre), tant que le document n'est pas payé.
 */
class Filigrane
{
    public const TEXTE = 'APERÇU – NON PAYÉ';

    public const BANDEAU = 'Aperçu : le document sans cette mention est disponible une fois payé.';

    public static function appliquer(PDF $pdf): PDF
    {
        $pdf->render();

        $pdf->getDomPDF()->getCanvas()->page_script(function (int $page, int $pages, Canvas $canvas, FontMetrics $metrics) {
            $gras = $metrics->getFont('helvetica', 'bold');
            $normal = $metrics->getFont('helvetica');
            $largeur = $canvas->get_width();
            $hauteur = $canvas->get_height();

            $canvas->set_opacity(0.25);
            $taille = 54;
            $texte = $metrics->getTextWidth(self::TEXTE, $gras, $taille);
            // Diagonale du bas à gauche vers le haut à droite, centrée sur la page.
            $angle = -35;
            $rad = deg2rad(-$angle);
            $x = $largeur / 2 - cos($rad) * $texte / 2;
            $y = $hauteur / 2 + sin($rad) * $texte / 2;
            $canvas->text($x, $y, self::TEXTE, $gras, $taille, [0.8, 0, 0], 0, 0, $angle);

            $canvas->set_opacity(1);
            $taille = 8;
            $bandeau = $metrics->getTextWidth(self::BANDEAU, $normal, $taille);
            $canvas->text(($largeur - $bandeau) / 2, 8, self::BANDEAU, $normal, $taille, [0.7, 0, 0]);
        });

        return $pdf;
    }
}
