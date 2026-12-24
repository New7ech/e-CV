<?php

namespace App\Soutenance;

/**
 * Propriétés du fichier (Fichier > Informations dans PowerPoint) : l'auteur est
 * l'étudiant, sans trace du modèle d'origine ni de l'outil qui l'a produit.
 */
class Proprietes
{
    public static function ecrire(array &$parts, string $auteur, string $titre, int $diapositives): void
    {
        $e = fn (string $t) => NotesXml::e($t);
        $maintenant = gmdate('Y-m-d\TH:i:s\Z');

        $parts['docProps/core.xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:dcmitype="http://purl.org/dc/dcmitype/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            .'<dc:title>'.$e($titre).'</dc:title><dc:creator>'.$e($auteur).'</dc:creator><cp:lastModifiedBy>'.$e($auteur).'</cp:lastModifiedBy>'
            .'<cp:revision>'.random_int(3, 40).'</cp:revision>'
            .'<dcterms:created xsi:type="dcterms:W3CDTF">'.$maintenant.'</dcterms:created><dcterms:modified xsi:type="dcterms:W3CDTF">'.$maintenant.'</dcterms:modified>'
            .'</cp:coreProperties>';

        $parts['docProps/app.xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties" xmlns:vt="http://schemas.openxmlformats.org/officeDocument/2006/docPropsVTypes">'
            .'<Application>Microsoft Office PowerPoint</Application><PresentationFormat>Grand écran</PresentationFormat>'
            .'<Slides>'.$diapositives.'</Slides><Notes>'.$diapositives.'</Notes><HiddenSlides>0</HiddenSlides><AppVersion>16.0000</AppVersion>'
            .'</Properties>';

        unset($parts['docProps/custom.xml'], $parts['docProps/thumbnail.jpeg']);
        $parts['_rels/.rels'] = preg_replace('#<Relationship [^>]*Target="docProps/(custom\.xml|thumbnail\.jpeg)"[^>]*/>#', '', $parts['_rels/.rels'] ?? '');
        $parts['[Content_Types].xml'] = preg_replace('#<Override PartName="/docProps/custom\.xml"[^>]*/>#', '', $parts['[Content_Types].xml']);
    }
}
