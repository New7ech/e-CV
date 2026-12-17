<?php

namespace App\Support;

use RuntimeException;
use ZipArchive;

/**
 * Retouches du fichier Word après son écriture par PHPWord, pour ce que
 * PHPWord ne sait pas écrire :
 *
 * - le niveau hiérarchique des styles « Titre 1, 2, 3 » (outlineLvl), sans
 *   lequel LibreOffice laisse le sommaire et la table des matières vides ;
 * - les listes des tableaux et des figures : un champ TOC \c "Tableau" qui
 *   recense les légendes numérotées (champs SEQ). Word et LibreOffice le
 *   remplissent quand on met à jour les champs.
 */
class DocxRetouche
{
    /**
     * @param  array<string, string>  $listes  texte repère du paragraphe => étiquette des légendes
     * @param  int  $largeurTwips  largeur utile de la page, pour aligner les numéros de page à droite
     */
    public static function appliquer(string $chemin, array $listes, int $largeurTwips): void
    {
        $zip = new ZipArchive;
        if ($zip->open($chemin) !== true) {
            throw new RuntimeException('Impossible d\'ouvrir le fichier Word à retoucher.');
        }

        $styles = $zip->getFromName('word/styles.xml');
        if ($styles !== false) {
            $zip->addFromString('word/styles.xml', self::niveauxDesTitres($styles));
        }

        if ($listes !== []) {
            $document = $zip->getFromName('word/document.xml');
            if ($document !== false) {
                $zip->addFromString('word/document.xml', self::listes($document, $listes, $largeurTwips));
            }
        }

        $zip->close();
    }

    public static function niveauxDesTitres(string $styles): string
    {
        foreach ([1, 2, 3] as $niveau) {
            $styles = preg_replace_callback(
                '#(<w:style w:type="paragraph" w:styleId="Heading'.$niveau.'">)(.*?)(</w:style>)#s',
                function (array $m) use ($niveau) {
                    if (str_contains($m[2], '<w:outlineLvl')) {
                        return $m[0];
                    }

                    $niveauXml = '<w:outlineLvl w:val="'.($niveau - 1).'"/>';
                    if (str_contains($m[2], '<w:pPr>')) {
                        $corps = preg_replace('#<w:pPr>#', '<w:pPr>'.$niveauXml, $m[2], 1);
                    } elseif (str_contains($m[2], '<w:pPr/>')) {
                        $corps = str_replace('<w:pPr/>', '<w:pPr>'.$niveauXml.'</w:pPr>', $m[2]);
                    } else {
                        $corps = preg_replace('#(<w:name [^>]*/>)#', '$1<w:pPr>'.$niveauXml.'</w:pPr>', $m[2], 1);
                    }

                    return $m[1].$corps.$m[3];
                },
                $styles,
            );
        }

        return $styles;
    }

    /**
     * @param  array<string, string>  $listes
     */
    public static function listes(string $document, array $listes, int $largeurTwips): string
    {
        foreach ($listes as $repere => $etiquette) {
            $etiquette = preg_replace('/[^\pL]/u', '', $etiquette);

            // Le champ s'étend sur deux paragraphes : c'est la forme que LibreOffice reconnaît comme une liste.
            $champ = '<w:p><w:pPr><w:tabs><w:tab w:val="right" w:leader="dot" w:pos="'.$largeurTwips.'"/></w:tabs>'
                .'<w:spacing w:after="0"/></w:pPr>'
                .'<w:r><w:fldChar w:fldCharType="begin"/></w:r>'
                .'<w:r><w:instrText xml:space="preserve"> TOC \h \z \c "'.$etiquette.'" </w:instrText></w:r>'
                .'<w:r><w:fldChar w:fldCharType="separate"/></w:r>'
                .'<w:r><w:rPr><w:i/><w:color w:val="7F7F7F"/></w:rPr><w:t xml:space="preserve">[Mettez à jour les champs (F9) pour afficher la liste.]</w:t></w:r></w:p>'
                .'<w:p><w:r><w:fldChar w:fldCharType="end"/></w:r></w:p>';

            $document = preg_replace_callback(
                '#<w:p(?:\s[^>]*)?>(?:(?!</w:p>).)*?'.preg_quote($repere, '#').'.*?</w:p>#s',
                fn () => $champ,
                $document,
                1,
            );
        }

        return $document;
    }
}
