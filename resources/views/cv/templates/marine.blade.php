@php
    // Modèle figé « Marine et or » : la mise en page ne change pas, seules les données changent.
    // Écrit pour dompdf : positions en mm, pas de flexbox, interlignes sans unité.
    // La colonne de gauche est posée à une place fixe ; celle de droite suit le cours normal
    // et passe à la page suivante. Les positions partent des marges de page (78,8 et 12 mm).
    $nomComplet = trim($cv->prenom.' '.$cv->nom);
    $tailleNom = min(40, round(40 * 14 / max(1, mb_strlen($nomComplet)), 1));
    $contact = array_values(array_filter([
        $cv->telephone ? ['icone' => 'tel', 'texte' => $cv->telephone] : null,
        $cv->email ? ['icone' => 'mail', 'texte' => $cv->email] : null,
        $cv->adresse ? ['icone' => 'pin', 'texte' => $cv->adresse] : null,
    ]));
    $contact = array_map(fn ($l) => $l + \App\Support\CvMesure::contact($l['texte'], 13, 55), $contact);
    $langues = $cv->languesListe();
    $interets = $cv->interetsListe();
    $competences = $cv->skills->pluck('nom')->filter()->values()->all();

    // Ce qui ne tient pas à gauche est mis à la suite, à droite.
    $lignesDe = fn (array $liste, float $pas) => collect($liste)->sum(fn ($l) => $pas + 6.7 * (\App\Support\CvMesure::lignes(is_array($l) ? implode(' : ', $l) : $l, 13.5, 58) - 1));
    $lignesContact = collect($contact)->sum(fn ($l) => max(8.4, 5.7 * collect($l['lignes'])->sum(fn ($m) => \App\Support\CvMesure::lignes($m, 13, 54))));
    $aGauche = \App\Support\CvMesure::quiTiennent([
        'langues' => count($langues) ? 23.7 + $lignesDe($langues, 7.6) : 0,
        'interets' => count($interets) ? 23.7 + $lignesDe($interets, 9.3) : 0,
    ], 297 - 76.5 - 5 - 22.7 - $lignesContact);
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<title>CV de {{ $nomComplet }}</title>
<style>
@page { size: A4; margin: 12mm 11.2mm 10mm 78.8mm; }
@font-face { font-family: 'Carlito'; font-weight: normal; src: url('{{ resource_path('fonts/Carlito-Regular.ttf') }}'); }
@font-face { font-family: 'Carlito'; font-weight: bold; src: url('{{ resource_path('fonts/Carlito-Bold.ttf') }}'); }
body, div, h1, h3, p, table, td { margin: 0; padding: 0; }
.tete { page-break-inside: avoid; page-break-after: avoid; }
body { font-family: 'Carlito', sans-serif; color: #1A1A1A; }
.colonne { position: fixed; z-index: -3; left: -78.8mm; top: -12mm; width: 72mm; height: 297mm; background: #1B3358; }
.barre-or { position: absolute; z-index: -2; left: 123.9mm; top: -12mm; width: 7.3mm; height: 117mm; background: #E0A531; }
.anneau { position: absolute; left: -72.6mm; top: -3.6mm; width: 58.5mm; height: 58.5mm; border-radius: 29.25mm; background: #E0A531; }
.photo { position: absolute; left: -71.2mm; top: -2.2mm; width: 55.7mm; height: 55.7mm; }
.pg { position: absolute; left: -78.8mm; top: 64.5mm; width: 72mm; color: #FFFFFF; }
.cadre { margin: 0 3mm 4.5mm 3mm; height: 8.6mm; border: 0.8mm solid #E0A531; border-radius: 5.1mm; text-align: center;
  font-size: 17pt; font-weight: bold; line-height: 1.068; }
.contact { width: 67mm; margin: 0 0 8mm 3.5mm; font-size: 13pt; line-height: 1.0; border-collapse: collapse; }
.contact td { height: 8.4mm; vertical-align: middle; }
.contact img { width: 4.6mm; height: 4.6mm; }
.liste-g { margin: 0 3mm 9mm 5.5mm; font-size: 13.5pt; line-height: 1.188; }
.liste-g .p { padding-left: 4.5mm; text-indent: -4.5mm; }
.liste-g.interets { line-height: 1.0; }
.liste-g.interets .p { margin-bottom: 3.5mm; }
.pd { margin-top: -5.5mm; }
.section { page-break-after: avoid; }
.insecable { page-break-inside: avoid; }
.nom { font-size: {{ $tailleNom }}pt; font-weight: bold; line-height: 0.739; height: 14mm; }
.nom .prenom { color: #E0A531; }
.poste { font-size: 15pt; font-weight: bold; margin-top: 6.8mm; line-height: 1.0; }
.titre-profil { font-size: 15pt; font-weight: bold; margin-top: 4.6mm; line-height: 1.0; }
.profil { font-size: 14.5pt; line-height: 1.38; text-align: justify; margin-top: 0.8mm; padding-right: 6mm; }
.section { margin: 7.6mm 0 9mm 10.8mm; width: 101mm; height: 10.2mm; border-radius: 5.1mm; background: #1B3358; color: #FFFFFF;
  text-align: center; font-size: 17pt; font-weight: bold; line-height: 1.267; }
.bloc { margin-left: 5mm; margin-bottom: 6mm; font-size: 14.5pt; line-height: 1.296; color: #4A4A4A; padding-right: 8mm; }
.bloc b { color: #1A1A1A; }
.date { background: #000000; color: #FFFFFF; font-weight: bold; padding: 0 0.9mm; }
.competences { margin-left: 5mm; font-size: 14pt; line-height: 1.221; color: #4A4A4A; border-collapse: collapse; }
.competences td { width: 61mm; height: 8.1mm; vertical-align: middle; }
.carre { display: inline-block; width: 1.7mm; height: 1.7mm; background: #333333; margin-right: 3.4mm; margin-bottom: 0.5mm; }
</style>
</head>
<body>
<div class="colonne"></div>
<div class="barre-or"></div>
<div class="anneau"></div>
<img class="photo" src="{{ \App\Support\PhotoRonde::dataUri($cv->photoPath()) }}" alt="">

<div class="pg">
    <div class="cadre">CONTACT</div>
    <table class="contact">
        @foreach ($contact as $ligne)
            <tr>
                <td style="width: 11mm"><img src="{{ public_path('images/cv/ic_'.$ligne['icone'].'.png') }}" alt=""></td>
                <td style="font-size: {{ $ligne['taille'] }}pt">{!! implode('<br>', array_map('e', $ligne['lignes'])) !!}</td>
            </tr>
        @endforeach
    </table>
    @if (in_array('langues', $aGauche, true))
        <div class="cadre">LANGUES</div>
        <div class="liste-g">
            @foreach ($langues as $langue)
                <div class="p">&#8226;&nbsp;&nbsp;<b>{{ $langue['nom'] }}</b>@if ($langue['niveau']) : {{ $langue['niveau'] }}@endif</div>
            @endforeach
        </div>
    @endif
    @if (in_array('interets', $aGauche, true))
        <div class="cadre">CENTRES D’INTÉRÊT</div>
        <div class="liste-g interets">
            @foreach ($interets as $interet)
                <div class="p">&#8226;&nbsp;&nbsp;{{ $interet }}</div>
            @endforeach
        </div>
    @endif
</div>

<div class="pd">
    <div class="nom"><span class="prenom">{{ mb_strtoupper($cv->prenom) }}</span> {{ mb_strtoupper($cv->nom) }}</div>
    @if ($cv->titre)
        <div class="poste">{{ $cv->titre }}</div>
    @endif
    @if ($cv->objectif)
        <div class="titre-profil">PROFIL</div>
        <div class="profil">{{ $cv->objectif }}</div>
    @endif
    @if ($cv->experiences->count())
        <div class="section">EXPÉRIENCE</div>
        @foreach ($cv->experiences as $experience)
            <div class="bloc {{ \App\Support\CvMesure::insecable($experience->description) ? 'insecable' : '' }}">
                <div class="tete">
                @if ($experience->periode)
                    <div><span class="date">{{ $experience->periode }}</span></div>
                @endif
                <div><b>{{ $experience->poste }}</b></div>
                @if ($experience->entreprise)
                    <div>{{ $experience->entreprise }}</div>
                @endif
                </div>
                @foreach (\App\Models\Cv::lignes($experience->description) as $tache)
                    <div>{{ $tache }}</div>
                @endforeach
            </div>
        @endforeach
    @endif
    @if ($cv->educations->count())
        <div class="section">FORMATION</div>
        @foreach ($cv->educations as $education)
            <div class="bloc insecable">
                @if ($education->dates)
                    <div><span class="date">{{ $education->dates }}</span></div>
                @endif
                <div><b>{{ $education->diplome }}</b></div>
                <div>{{ $education->etablissement }}</div>
            </div>
        @endforeach
    @endif
    @if (count($competences))
        <div class="section">COMPÉTENCES</div>
        <table class="competences">
            @foreach (array_chunk($competences, 2) as $paire)
                <tr>
                    <td><span class="carre"></span>{{ $paire[0] }}</td>
                    <td>@if (isset($paire[1]))<span class="carre"></span>{{ $paire[1] }}@endif</td>
                </tr>
            @endforeach
        </table>
    @endif
    @if (count($langues) && ! in_array('langues', $aGauche, true))
        <div class="section">LANGUES</div>
        <div class="bloc">
            @foreach ($langues as $langue)
                <div><b>{{ $langue['nom'] }}</b>@if ($langue['niveau']) : {{ $langue['niveau'] }}@endif</div>
            @endforeach
        </div>
    @endif
    @if (count($interets) && ! in_array('interets', $aGauche, true))
        <div class="section">CENTRES D’INTÉRÊT</div>
        <div class="bloc">
            @foreach ($interets as $interet)
                <div>{{ $interet }}</div>
            @endforeach
        </div>
    @endif
</div>
</body>
</html>
