@php
    // Mise en page d'une lettre de motivation selon les usages français :
    // expéditeur en haut à gauche, destinataire à droite, lieu et date, objet,
    // corps justifié, signature à droite.
    $date = ($lettre->updated_at ?? now())->locale('fr')->translatedFormat('j F Y');
    $lieu = $lettre->ville ? \Illuminate\Support\Str::title(mb_strtolower($lettre->ville)) : null;
    $paragraphes = preg_split('/\R\s*\R/u', trim((string) $lettre->corps));
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<title>Lettre de motivation de {{ $lettre->nom_complet }}</title>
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
.corps { margin-top: 8mm; }
.corps p { margin: 0 0 3.2mm 0; text-align: justify; }
.signature { margin-top: 10mm; margin-left: 92mm; }
.signature .nom { font-weight: bold; margin-top: 14mm; }
</style>
</head>
<body>
<div class="expediteur">
    <div class="nom">{{ $lettre->nom_complet }}</div>
    @if ($lettre->adresse)<div>{{ $lettre->adresse }}</div>@endif
    @if ($lettre->telephone)<div>Tél. : {{ $lettre->telephone }}</div>@endif
    @if ($lettre->email)<div>{{ $lettre->email }}</div>@endif
</div>

<div class="destinataire">
    @if ($lettre->destinataire)<div>{{ $lettre->destinataire }}</div>@endif
    <div class="entreprise">{{ $lettre->entreprise }}</div>
    @unless ($lettre->destinataire)<div>Service des ressources humaines</div>@endunless
</div>

<div class="date">{{ $lieu ? $lieu.', le '.$date : 'Le '.$date }}</div>

<div class="objet">Objet : candidature au poste de {{ \App\Ia\LettreRedaction::nomCommun((string) $lettre->poste) }}</div>
@if ($lettre->cv_id)
    <div class="pj">Pièce jointe : curriculum vitae</div>
@endif

<div class="corps">
    @foreach ($paragraphes as $paragraphe)
        <p>{!! nl2br(e(trim($paragraphe))) !!}</p>
    @endforeach
</div>

<div class="signature">
    <div class="nom">{{ $lettre->nom_complet }}</div>
</div>
</body>
</html>
