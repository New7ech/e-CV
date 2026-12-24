@php
    // Écrit pour dompdf : pas de flexbox, de dégradé ni de police en ligne.
    $sections = array_filter([
        'Mes Atouts' => $cv->skills->map->libelle()->filter()->values()->all(),
        'Langues' => array_map(fn ($l) => implode(' : ', array_filter($l)), $cv->languesListe()),
        "Centres d'intérêt" => $cv->interetsListe(),
    ]);
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>CV de {{ $cv->prenom }} {{ $cv->nom }}</title>
    <style>
        @page { size: A4; margin: 14mm 16mm; }
        body, div, h1, h3, p, table, td { margin: 0; padding: 0; }
        body { font-family: 'Helvetica', sans-serif; font-size: 11pt; line-height: 1.3; color: #444; }
        .header { margin: -14mm -16mm 9mm; padding: 9mm 16mm; text-align: center; color: #fff; background: #764ba2; border-bottom: 2.5mm solid #667eea; }
        .photo { width: 36mm; height: 36mm; border-radius: 20mm; border: 1.5mm solid #fff; margin-bottom: 4mm; }
        .header h1 { font-size: 30pt; line-height: 1.1; }
        .metier { font-size: 15pt; font-weight: bold; margin-top: 2mm; }
        .contact { font-size: 11pt; margin-top: 3mm; }
        .section { margin-bottom: 4mm; }
        .section h3 { font-size: 15pt; color: #764ba2; border-bottom: 0.7mm solid #764ba2; padding-bottom: 1.5mm; margin-bottom: 3mm; text-transform: uppercase; letter-spacing: 1px; page-break-after: avoid; }
        .experience { position: relative; padding-left: 7mm; margin-bottom: 3mm; }
        .tete { page-break-inside: avoid; page-break-after: avoid; }
        .insecable { page-break-inside: avoid; }
        .point { position: absolute; left: 1mm; top: 1.4mm; width: 2.6mm; height: 2.6mm; background: #667eea; border-radius: 1.3mm; }
        .date { float: right; font-weight: bold; color: #667eea; }
        .company { font-size: 12.5pt; font-weight: bold; color: #555; }
        .tache { padding-left: 4mm; text-indent: -3mm; }
        .etiquette { display: inline-block; background: #f0f2f5; color: #555; font-weight: bold; padding: 1.3mm 3.5mm; border-radius: 2mm; margin: 0 2mm 2mm 0; }
    </style>
</head>
<body>
    <div class="header">
        @if($cv->photo)
            <img src="{{ \App\Support\PhotoRonde::dataUri($cv->photoPath()) }}" alt="Photo de profil" class="photo">
        @endif
        <h1>{{ $cv->prenom }} {{ $cv->nom }}</h1>
        @if($cv->titre)
            <div class="metier">{{ $cv->titre }}</div>
        @endif
        <div class="contact">{{ implode(' | ', array_filter([$cv->email, $cv->telephone, $cv->adresse])) }}</div>
    </div>

    @if($cv->objectif)
    <div class="section">
        <h3>Mon Objectif</h3>
        <p>{{ $cv->objectif }}</p>
    </div>
    @endif

    @if($cv->experiences->count())
    <div class="section">
        <h3>Expériences Créatives</h3>
        @foreach($cv->experiences as $experience)
        <div class="experience {{ \App\Support\CvMesure::insecable($experience->description) ? 'insecable' : '' }}">
            <div class="point"></div>
            <div class="tete">
            <div class="date">{{ $experience->periode }}</div>
            <div class="company">{{ $experience->entreprise }}</div>
            <div><strong>{{ $experience->poste }}</strong></div>
            </div>
            @include('cv.partials.taches', ['description' => $experience->description])
        </div>
        @endforeach
    </div>
    @endif

    @if($cv->educations->count())
    <div class="section">
        <h3>Parcours Inspirant</h3>
        @foreach($cv->educations as $education)
        <div class="experience insecable">
            <div class="point"></div>
            <div class="date">{{ $education->dates }}</div>
            <div class="company">{{ $education->etablissement }}</div>
            <div><strong>{{ $education->diplome }}</strong></div>
        </div>
        @endforeach
    </div>
    @endif

    @foreach($sections as $titre => $liste)
    <div class="section">
        <h3>{{ $titre }}</h3>
        <div>
            @foreach($liste as $ligne)
                <span class="etiquette">{{ $ligne }}</span>
            @endforeach
        </div>
    </div>
    @endforeach
</body>
</html>
