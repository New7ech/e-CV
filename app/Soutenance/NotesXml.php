<?php

namespace App\Soutenance;

/**
 * La page de notes d'une diapositive : durée conseillée puis texte à dire.
 */
class NotesXml
{
    public static function diapositive(string $texte, float $duree): string
    {
        $minutes = $duree < 1 ? (int) round($duree * 60).' s' : rtrim(rtrim(number_format($duree, 1, ',', ''), '0'), ',').' min';
        $paragraphes = '<a:p><a:r><a:rPr lang="fr-FR" b="1"/><a:t>'.self::e('Durée conseillée : '.$minutes).'</a:t></a:r></a:p>';
        foreach (preg_split("/\n+/", trim($texte)) ?: [] as $ligne) {
            if (trim($ligne) !== '') {
                $paragraphes .= '<a:p><a:r><a:rPr lang="fr-FR"/><a:t>'.self::e(trim($ligne)).'</a:t></a:r></a:p>';
            }
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<p:notes xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main">'
            .'<p:cSld><p:spTree><p:nvGrpSpPr><p:cNvPr id="1" name=""/><p:cNvGrpSpPr/><p:nvPr/></p:nvGrpSpPr>'
            .'<p:grpSpPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="0" cy="0"/><a:chOff x="0" y="0"/><a:chExt cx="0" cy="0"/></a:xfrm></p:grpSpPr>'
            .'<p:sp><p:nvSpPr><p:cNvPr id="2" name="Image de la diapositive"/><p:cNvSpPr><a:spLocks noGrp="1" noRot="1" noChangeAspect="1"/></p:cNvSpPr><p:nvPr><p:ph type="sldImg"/></p:nvPr></p:nvSpPr><p:spPr/></p:sp>'
            .'<p:sp><p:nvSpPr><p:cNvPr id="3" name="Notes"/><p:cNvSpPr><a:spLocks noGrp="1"/></p:cNvSpPr><p:nvPr><p:ph type="body" idx="1"/></p:nvPr></p:nvSpPr><p:spPr/>'
            .'<p:txBody><a:bodyPr/><a:lstStyle/>'.$paragraphes.'</p:txBody></p:sp>'
            .'</p:spTree></p:cSld><p:clrMapOvr><a:masterClrMapping/></p:clrMapOvr></p:notes>';
    }

    public static function e(string $texte): string
    {
        $texte = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $texte) ?? '';

        return htmlspecialchars($texte, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
