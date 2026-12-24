{{-- Lettre réglable : couleurs du modèle de lettre, ou du CV joint (App\Support\LettreWord::couleurs). --}}
@php
    $couleurs = \App\Support\LettreWord::couleurs($lettre);
@endphp
@if ($couleurs['bandeau'])
    @include('letter.partials.bandeau', ['couleurs' => $couleurs])
@else
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<title>Lettre de {{ $lettre->nom_complet }}</title>
<style>
@page { size: A4; margin: 20mm 24mm 18mm 24mm; }
@font-face { font-family: 'Carlito'; font-weight: normal; src: url('{{ resource_path('fonts/Carlito-Regular.ttf') }}'); }
@font-face { font-family: 'Carlito'; font-weight: bold; src: url('{{ resource_path('fonts/Carlito-Bold.ttf') }}'); }
body, div, p { margin: 0; padding: 0; }
body { font-family: 'Carlito', sans-serif; font-size: 11.5pt; line-height: 1.15; color: #1A1A1A; }
.entete .nom { font-size: 24pt; font-weight: bold; line-height: 1; color: #{{ $couleurs['fond'] }};
  font-family: {!! $couleurs['serif'] ? "'DejaVu Serif', serif" : "'Carlito', sans-serif" !!};
  padding-bottom: 2mm; border-bottom: 0.6mm solid #{{ $couleurs['filet'] }}; }
.entete .contact { font-size: 11pt; margin-top: 2mm; color: #444444; }
.destinataire { margin-left: 92mm; margin-top: 10mm; }
.entreprise { font-weight: bold; }
.date { margin-left: 92mm; margin-top: 8mm; }
.objet { margin-top: 11mm; font-weight: bold; color: #{{ $couleurs['titre'] }}; }
.pj { margin-top: 1mm; font-size: 10.5pt; }
.corps { margin-top: 8mm; page-break-after: avoid; }
.corps p { margin: 0 0 3.2mm 0; text-align: justify; }
.signature { margin-left: 92mm; margin-top: 16mm; page-break-inside: avoid; }
.signature .nom { font-weight: bold; color: #{{ $couleurs['titre'] }}; }
.voie { margin-top: 2mm; font-style: italic; }
.reference { font-size: 10.5pt; }
.reference.premiere { margin-top: 8mm; }
.signature .fonction { font-weight: bold; margin-bottom: 14mm; }
.copies { margin-top: 10mm; font-size: 10pt; page-break-inside: avoid; }
.titre-copies { text-decoration: underline; }
.qualite { font-style: italic; }
</style>
</head>
<body>
<div class="entete">
    <div class="nom">{{ $lettre->nom_complet }}</div>
    @if ($lettre->qualite())
        <div class="contact qualite">{{ $lettre->qualite() }}</div>
    @endif
    @if ($lettre->coordonnees())
        <div class="contact">{{ implode('  |  ', $lettre->coordonnees()) }}</div>
    @endif
</div>

@include('letter.partials.corps')
</body>
</html>
@endif
