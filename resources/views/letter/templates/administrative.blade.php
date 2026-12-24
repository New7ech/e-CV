@php
    // Lettre administrative, à la française : expéditeur en haut à gauche avec ses coordonnées
    // libellées, lieu et date à droite, « À Monsieur… » centré dans la moitié droite, « Objet »
    // souligné, formule d'appel en retrait, paragraphes justifiés avec alinéa, signature à droite.
    $paragraphes = $lettre->paragraphes();
    $appel = count($paragraphes) > 1 && mb_strlen($paragraphes[0]) <= 80 && str_ends_with($paragraphes[0], ',') ? array_shift($paragraphes) : null;
    $destinataire = $lettre->blocDestinataire();
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<title>Lettre de {{ $lettre->nom_complet }}</title>
<style>
@page { size: A4; margin: 20mm 22mm 18mm 25mm; }
body, div, p { margin: 0; padding: 0; }
body { font-family: 'Times', serif; font-size: 12pt; line-height: 1.3; color: #000000; }
.haut { width: 100%; border-collapse: collapse; }
.haut td { vertical-align: top; padding: 0; }
.expediteur .nom { font-weight: bold; }
.expediteur .qualite { font-weight: bold; }
.date { text-align: right; white-space: nowrap; }
.destinataire { margin-top: 14mm; margin-left: 88mm; text-align: center; font-weight: bold; }
.voie { margin-top: 2mm; font-style: italic; font-weight: normal; }
.reference { font-size: 11pt; }
.reference.premiere { margin-top: 10mm; }
.objet { margin-top: 12mm; font-weight: bold; }
.objet .etiquette { text-decoration: underline; }
.pj { margin-top: 1mm; font-size: 11pt; }
.appel { margin-top: 6mm; margin-left: 12mm; font-weight: bold; }
.corps { margin-top: 4mm; page-break-after: avoid; }
.corps p { margin: 0 0 3mm 0; text-align: justify; text-indent: 12mm; }
.signature { margin-top: 12mm; margin-left: 100mm; text-align: center; page-break-inside: avoid; }
.signature .fonction { font-weight: bold; margin-bottom: 14mm; }
.signature .nom { font-weight: bold; }
.copies { margin-top: 12mm; font-size: 10.5pt; page-break-inside: avoid; }
.titre-copies { text-decoration: underline; }
</style>
</head>
<body>
<table class="haut"><tr>
    <td class="expediteur">
        <div class="nom">{{ $lettre->nom_complet }}</div>
        @if ($lettre->qualite())
            <div class="qualite">{{ $lettre->qualite() }}</div>
        @endif
        @foreach ($lettre->coordonneesEtiquetees() as [$etiquette, $valeur])
            <div>{{ $etiquette }} : {{ $valeur }}</div>
        @endforeach
    </td>
    @if ($lettre->lieuEtDate())
        <td class="date">{{ $lettre->lieuEtDate() }}</td>
    @endif
</tr></table>

@if ($destinataire || $lettre->voieHierarchique())
    <div class="destinataire">
        @foreach ($destinataire as $i => [$ligne])
            <div>{{ $i === 0 ? 'À '.$ligne : $ligne }}</div>
        @endforeach
        @if ($lettre->voieHierarchique())
            <div class="voie">Par voie hiérarchique</div>
        @endif
    </div>
@endif

@foreach ($lettre->references() as $i => $reference)
    <div class="reference {{ $i === 0 ? 'premiere' : '' }}">{{ $reference }}</div>
@endforeach

@if ($lettre->ligneObjet())
    <div class="objet"><span class="etiquette">Objet</span> : {{ $lettre->objetTexte() }}</div>
@endif
@if ($lettre->lignePieces())
    <div class="pj">{{ $lettre->lignePieces() }}</div>
@endif

@if ($appel)
    <div class="appel">{{ $appel }}</div>
@endif
<div class="corps">
    @foreach ($paragraphes as $paragraphe)
        <p>{!! nl2br(e($paragraphe)) !!}</p>
    @endforeach
</div>

@if ($lettre->affiche('signature'))
    <div class="signature">
        @if ($lettre->fonctionSignature())
            <div class="fonction">{{ $lettre->fonctionSignature() }}</div>
        @endif
        <div class="nom">{{ $lettre->nom_complet }}</div>
    </div>
@endif

@if ($lettre->copies())
    <div class="copies">
        <div class="titre-copies">Copie :</div>
        @foreach ($lettre->copies() as $copie)
            <div>- {{ $copie }}</div>
        @endforeach
    </div>
@endif
</body>
</html>
