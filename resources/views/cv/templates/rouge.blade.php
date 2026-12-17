@php
    // Modèle figé « Bordeaux et rouge » : la mise en page ne change pas, seules les données changent.
    // Écrit pour dompdf : positions en mm, pas de flexbox, interlignes sans unité.
    $nomComplet = trim($cv->prenom.' '.$cv->nom);
    $tailleNom = min(36, round(36 * 19 / max(1, mb_strlen($nomComplet)), 1));
    $contact = array_values(array_filter([$cv->telephone, $cv->adresse, $cv->email]));
    $interets = $cv->interetsListe();
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<title>CV de {{ $nomComplet }}</title>
<style>
@page { size: A4; margin: 0; }
@font-face { font-family: 'Carlito'; font-weight: normal; src: url('{{ resource_path('fonts/Carlito-Regular.ttf') }}'); }
@font-face { font-family: 'Carlito'; font-weight: bold; src: url('{{ resource_path('fonts/Carlito-Bold.ttf') }}'); }
* { margin: 0; padding: 0; }
body { font-family: 'Carlito', sans-serif; width: 210mm; height: 297mm; position: relative; color: #000000; }
.colonne { position: absolute; left: 0; top: 0; width: 83mm; height: 297mm; background: #5B0000; }
.bandeau { position: absolute; left: 47mm; top: 10.5mm; width: 163mm; height: 72.6mm; background: #FF0000; }
.cercle { position: absolute; left: 12.3mm; top: 10.5mm; width: 72mm; height: 72mm; border-radius: 36mm; background: #FF0000; }
.photo { position: absolute; left: 19.2mm; top: 16.3mm; width: 62mm; height: 62mm; }
.entete { position: absolute; left: 86mm; top: 17.5mm; width: 121mm; color: #FFFFFF; }
.nom { font-size: {{ $tailleNom }}pt; font-weight: bold; line-height: 0.762; padding-left: 6.3mm; }
.metier { font-size: 30pt; line-height: 0.85; padding-left: 9.2mm; margin-top: 1.5mm; }
.metier span { border-bottom: 0.45mm solid #FFFFFF; }
.profil { font-size: 15.5pt; line-height: 0.926; margin-top: 3.2mm; }
.pg { position: absolute; left: 0; top: 100.5mm; width: 83mm; color: #FFFFFF; }
.pd { position: absolute; left: 83mm; top: 88mm; width: 125mm; }
.pilule-g { background: #FF0000; width: 63.6mm; height: 15.2mm; border-radius: 0 7.6mm 7.6mm 0; color: #FFFFFF;
  font-size: 26pt; font-weight: bold; line-height: 1.234; padding-left: 12mm; margin-bottom: 4.4mm; }
.pilule-d { background: #FF0000; width: 73.7mm; height: 15.2mm; border-radius: 0 7.6mm 7.6mm 0; color: #FFFFFF;
  font-size: 26pt; font-weight: bold; line-height: 1.234; padding-left: 12mm; margin-bottom: 2mm; }
.bloc-g { padding: 0 3mm 0 6.5mm; font-size: 16pt; line-height: 0.897; margin-bottom: 10.5mm; }
.bloc-g.formation { padding-left: 4.5mm; }
.puces-g { padding-left: 12.5mm; font-size: 16pt; line-height: 0.897; }
.exp { padding-left: 4mm; padding-right: 1mm; margin-bottom: 6.8mm; font-size: 16pt; line-height: 0.897; }
.tiret { padding-left: 9.5mm; text-indent: -4mm; }
.loisirs { padding-left: 4.5mm; font-size: 16pt; line-height: 0.897; margin-top: 2mm; }
.rond { font-size: 12pt; padding-right: 1.5mm; }
</style>
</head>
<body>
<div class="colonne"></div>
<div class="bandeau"></div>
<div class="cercle"></div>
<img class="photo" src="{{ \App\Support\PhotoRonde::dataUri($cv->photoPath()) }}" alt="">
<div class="entete">
    <div class="nom">{{ $nomComplet }}</div>
    @if ($cv->titre)
        <div class="metier"><span>{{ $cv->titre }}</span></div>
    @endif
    @if ($cv->objectif)
        <div class="profil">{{ $cv->objectif }}</div>
    @endif
</div>

<div class="pg">
    <div class="pilule-g">Contact</div>
    <div class="bloc-g">
        @foreach ($contact as $ligne)
            <div>{{ $ligne }}</div>
        @endforeach
    </div>
    @if ($cv->educations->count())
        <div class="pilule-g">Formation</div>
        <div class="bloc-g formation">
            @foreach ($cv->educations as $education)
                <div>{{ $education->diplome }}</div>
                <div><span class="rond">&#9679;</span>{{ $education->etablissement }}@if ($education->dates) ({{ $education->dates }})@endif</div>
            @endforeach
        </div>
    @endif
    @if ($cv->skills->count())
        <div class="pilule-g">Compétences</div>
        <div class="puces-g">
            @foreach ($cv->skills as $skill)
                <div><span class="rond">&#9679;</span> {{ $skill->nom }}</div>
            @endforeach
        </div>
    @endif
</div>

<div class="pd">
    @if ($cv->experiences->count())
        <div class="pilule-d">Expérience</div>
        @foreach ($cv->experiences as $experience)
            @php
                $entete = implode(', ', array_filter([$experience->poste, $experience->entreprise]));
            @endphp
            <div class="exp">
                <div><b>{{ $entete }}@if ($experience->periode) ({{ $experience->periode }})@endif</b></div>
                @foreach (\App\Models\Cv::lignes($experience->description) as $tache)
                    <div class="tiret">- {{ $tache }}</div>
                @endforeach
            </div>
        @endforeach
    @endif
    @if (count($interets))
        <div class="pilule-d">Loisirs</div>
        <div class="loisirs">
            @foreach ($interets as $interet)
                <div><span class="rond">&#9679;</span>&nbsp; {{ $interet }}</div>
            @endforeach
        </div>
    @endif
</div>
</body>
</html>
