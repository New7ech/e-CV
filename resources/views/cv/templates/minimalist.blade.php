<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CV de {{ $cv->prenom }} {{ $cv->nom }}</title>
    <style>
        body { font-family: 'Arial', sans-serif; color: #333; font-size: 15px; line-height: 1.35; }
        .container { padding: 5px 20px; }
        .header { text-align: left; margin-bottom: 20px; }
        .header h1 { margin: 0; font-size: 2em; }
        .header h2 { margin: 0; font-size: 1em; font-weight: normal; color: #777; }
        .section { margin-bottom: 14px; }
        .section h3 { font-size: 1.2em; font-weight: bold; margin-bottom: 10px; }
        .section p, .section ul { margin: 0; padding: 0; list-style: none; }
        .section ul li { margin-bottom: 8px; }
        .section ul.courte li { margin-bottom: 4px; }
        .experience .date { float: right; font-style: italic; color: #777; }
        .experience .company { font-weight: bold; }
        .metier { font-size: 1.2em; font-weight: bold; margin: 4px 0; }
        .section h3 { margin-top: 0; page-break-after: avoid; }
        .tete { page-break-inside: avoid; page-break-after: avoid; }
        .insecable { page-break-inside: avoid; }
        .tache { padding-left: 14px; text-indent: -10px; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>{{ $cv->prenom }} {{ $cv->nom }}</h1>
            @if($cv->titre)
                <div class="metier">{{ $cv->titre }}</div>
            @endif
            <h2>{{ implode(' | ', array_filter([$cv->email, $cv->telephone, $cv->adresse])) }}</h2>
        </div>

        @if($cv->objectif)
        <div class="section">
            <h3>Objectif</h3>
            <p>{{ $cv->objectif }}</p>
        </div>
        @endif

        @if($cv->experiences->count())
        <div class="section">
            <h3>Expériences Professionnelles</h3>
            <ul>
                @foreach($cv->experiences as $experience)
                <li class="experience {{ \App\Support\CvMesure::insecable($experience->description) ? 'insecable' : '' }}">
                    <div class="tete">
                    <div class="date">{{ $experience->periode }}</div>
                    <div class="company">{{ $experience->entreprise }}</div>
                    <div><strong>{{ $experience->poste }}</strong></div>
                    </div>
                    @include('cv.partials.taches', ['description' => $experience->description])
                </li>
                @endforeach
            </ul>
        </div>
        @endif

        @if($cv->educations->count())
        <div class="section">
            <h3>Formation</h3>
            <ul>
                @foreach($cv->educations as $education)
                <li class="experience insecable">
                    <div class="date">{{ $education->dates }}</div>
                    <div class="company">{{ $education->etablissement }}</div>
                    <div><strong>{{ $education->diplome }}</strong></div>
                </li>
                @endforeach
            </ul>
        </div>
        @endif

        @if($cv->skills->count())
        <div class="section">
            <h3>Compétences</h3>
            <ul class="courte">
                @foreach($cv->skills as $skill)
                <li>{{ $skill->libelle() }}</li>
                @endforeach
            </ul>
        </div>
        @endif

        @if($langues = $cv->languesListe())
        <div class="section">
            <h3>Langues</h3>
            <ul class="courte">
                @foreach($langues as $langue)
                <li>{{ implode(' : ', array_filter($langue)) }}</li>
                @endforeach
            </ul>
        </div>
        @endif

        @if($interets = $cv->interetsListe())
        <div class="section">
            <h3>Centres d'intérêt</h3>
            <p>{{ implode(', ', $interets) }}</p>
        </div>
        @endif
    </div>
</body>
</html>
