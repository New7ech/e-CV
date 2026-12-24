@php
    // Mise en page d'une lettre de motivation selon les usages français :
    // expéditeur en haut à gauche, destinataire à droite, lieu et date, objet,
    // corps justifié, signature à droite.
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<title>Lettre de {{ $lettre->nom_complet }}</title>
<style>
@page { margin: 22mm 24mm 20mm 24mm; }
body { font-family: 'Times', serif; font-size: 11.5pt; line-height: 1.4; color: #111111; }
.expediteur { width: 85mm; }
.expediteur .nom { font-size: 13pt; font-weight: bold; margin-bottom: 1mm; }
.expediteur div { margin: 0; }
.destinataire { margin-left: 92mm; margin-top: 10mm; }
.destinataire .entreprise { font-weight: bold; }
.date { margin-left: 92mm; margin-top: 8mm; }
.objet { margin-top: 12mm; font-weight: bold; }
.pj { margin-top: 1mm; font-size: 10.5pt; }
.corps { margin-top: 8mm; page-break-after: avoid; }
.corps p { margin: 0 0 3.2mm 0; text-align: justify; }
.signature { margin-top: 10mm; margin-left: 92mm; }
.signature .nom { font-weight: bold; margin-top: 14mm; }
.voie { margin-top: 2mm; font-style: italic; }
.reference { font-size: 10.5pt; }
.reference.premiere { margin-top: 8mm; }
.signature .fonction { font-weight: bold; }
.copies { margin-top: 10mm; font-size: 10pt; page-break-inside: avoid; }
.titre-copies { text-decoration: underline; }
.qualite { font-style: italic; }
</style>
</head>
<body>
<div class="expediteur">
    <div class="nom">{{ $lettre->nom_complet }}</div>
    @if ($lettre->qualite())
        <div class="qualite">{{ $lettre->qualite() }}</div>
    @endif
    @foreach ($lettre->coordonnees() as $ligne)
        <div>{{ $ligne }}</div>
    @endforeach
</div>

@include('letter.partials.corps')
</body>
</html>
