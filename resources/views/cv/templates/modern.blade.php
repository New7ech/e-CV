@php
    // Écrit pour dompdf : pas de flexbox. La colonne de gauche est posée à une place fixe,
    // la colonne de droite suit le cours normal et passe seule à la page suivante.
    $h = \App\Support\CvMesure::HELVETICA;
    $contact = array_values(array_filter([$cv->email, $cv->telephone, $cv->adresse]));
    $coupe = fn ($texte) => \App\Support\CvMesure::contact($texte, 11, 57, $h);
    $nomComplet = mb_strtoupper(trim($cv->prenom.' '.$cv->nom));
    $tailleNom = \App\Support\CvMesure::tailleDuMot($nomComplet, 23, 54, $h);
    $listes = array_filter([
        'Compétences' => $cv->skills->map->libelle()->filter()->values()->all(),
        'Langues' => array_map(fn ($l) => implode(' : ', array_filter($l)), $cv->languesListe()),
        "Centres d'intérêt" => $cv->interetsListe(),
    ]);
    $hauteur = fn (array $liste) => 17 + collect($liste)->sum(fn ($l) => 2.2 + 4.9 * \App\Support\CvMesure::lignes($l, 11, 56, $h));
    $place = 297 - 24 - ($cv->photo ? 48 : 0)
        - \App\Support\CvMesure::lignes($nomComplet, $tailleNom, 56, $h) * 10.5
        - $hauteur(collect($contact)->flatMap(fn ($t) => $coupe($t)['lignes'])->all());
    // Ce qui ne tient pas à gauche est mis à la suite, à droite.
    $aGauche = \App\Support\CvMesure::quiTiennent(array_map($hauteur, $listes), $place);
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>CV de {{ $cv->prenom }} {{ $cv->nom }}</title>
    <style>
        @page { size: A4; margin: 12mm 10mm 12mm 82mm; }
        body, div, h1, h3, p, table, td { margin: 0; padding: 0; }
        body { font-family: 'Helvetica', sans-serif; font-size: 11pt; line-height: 1.25; color: #fff; }
        .fond { position: fixed; z-index: -3; top: -12mm; left: -82mm; width: 210mm; height: 297mm; background: #4A4A4A; }
        .fond-gauche { position: fixed; z-index: -2; top: -12mm; left: -82mm; width: 73.5mm; height: 297mm; background: #333; }
        .gauche { position: absolute; top: 0; left: -74mm; width: 57.5mm; }
        .photo { width: 38mm; height: 38mm; border-radius: 20mm; border: 1.3mm solid #fff; margin: 0 0 7mm 8.5mm; }
        h1 { font-size: {{ $tailleNom }}pt; line-height: 1.1; margin-bottom: 7mm; }
        .metier { font-size: 16pt; font-weight: bold; margin-bottom: 6mm; }
        h3 { font-size: 13pt; text-transform: uppercase; border-bottom: 0.5mm solid #fff; padding-bottom: 1.3mm; margin-bottom: 2.6mm; page-break-after: avoid; }
        .section { margin-bottom: 7mm; }
        .ligne { margin-bottom: 2.2mm; }
        .experience { margin-bottom: 4mm; }
        .tete { page-break-inside: avoid; page-break-after: avoid; }
        .insecable { page-break-inside: avoid; }
        .date { font-style: italic; color: #ccc; }
        .tache { padding-left: 4mm; text-indent: -3mm; }
    </style>
</head>
<body>
    <div class="fond"></div>
    <div class="fond-gauche"></div>
    <div class="gauche">
        @if($cv->photo)
            <img src="{{ \App\Support\PhotoRonde::dataUri($cv->photoPath()) }}" alt="Photo de profil" class="photo">
        @endif
        <h1>{{ $nomComplet }}</h1>
        <div class="section">
            <h3>Contact</h3>
            @foreach($contact as $texte)
                <div class="ligne" style="font-size: {{ $coupe($texte)['taille'] }}pt">{!! implode('<br>', array_map('e', $coupe($texte)['lignes'])) !!}</div>
            @endforeach
        </div>
        @foreach($aGauche as $titre)
        <div class="section">
            <h3>{{ $titre }}</h3>
            @foreach($listes[$titre] as $ligne)
                <div class="ligne">{{ $ligne }}</div>
            @endforeach
        </div>
        @endforeach
    </div>

    @if($cv->titre)
        <div class="metier">{{ $cv->titre }}</div>
    @endif
    @if($cv->objectif)
    <div class="section">
        <h3>Objectif</h3>
        <p>{{ $cv->objectif }}</p>
    </div>
    @endif

    @if($cv->experiences->count())
    <div class="section">
        <h3>Expériences Professionnelles</h3>
        @foreach($cv->experiences as $experience)
        <div class="experience {{ \App\Support\CvMesure::insecable($experience->description) ? 'insecable' : '' }}">
            <div class="tete">
            <div><strong>{{ $experience->entreprise }}</strong></div>
            <div><strong>{{ $experience->poste }}</strong> @if($experience->periode)<span class="date">({{ $experience->periode }})</span>@endif</div>
            </div>
            @include('cv.partials.taches', ['description' => $experience->description])
        </div>
        @endforeach
    </div>
    @endif

    @if($cv->educations->count())
    <div class="section">
        <h3>Formation</h3>
        @foreach($cv->educations as $education)
        <div class="experience insecable">
            <div><strong>{{ $education->etablissement }}</strong></div>
            <div><strong>{{ $education->diplome }}</strong> @if($education->dates)<span class="date">({{ $education->dates }})</span>@endif</div>
        </div>
        @endforeach
    </div>
    @endif

    @foreach($listes as $titre => $liste)
        @unless(in_array($titre, $aGauche, true))
        <div class="section">
            <h3>{{ $titre }}</h3>
            @foreach($liste as $ligne)
                <div class="ligne">{{ $ligne }}</div>
            @endforeach
        </div>
        @endunless
    @endforeach
</body>
</html>
