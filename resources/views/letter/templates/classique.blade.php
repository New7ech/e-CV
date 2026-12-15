<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lettre de motivation</title>
    <style>
        body { font-family: 'Helvetica', sans-serif; color: #333; font-size: 12px; line-height: 1.6; }
        .header { text-align: right; margin-bottom: 40px; }
        .header h1 { margin: 0; font-size: 1.5em; }
        .header p { margin: 0; }
        .company-info { margin-bottom: 30px; }
        .date { text-align: right; margin-bottom: 30px; }
        .content { margin-top: 20px; }
        .signature { margin-top: 40px; text-align: right; }
    </style>
</head>
<body>
    <div class="header">
        <h1>{{ $lettre->nom_complet }}</h1>
        @if ($lettre->adresse)<p>{{ $lettre->adresse }}</p>@endif
        @if ($lettre->telephone)<p>{{ $lettre->telephone }}</p>@endif
        @if ($lettre->email)<p>{{ $lettre->email }}</p>@endif
    </div>

    <div class="company-info">
        <strong>{{ $lettre->entreprise }}</strong><br>
        {{ $lettre->destinataire ?: "À l'attention du service de recrutement" }}
    </div>

    <p class="date">{{ $lettre->ville ? $lettre->ville.', le ' : 'Le ' }}{{ ($lettre->updated_at ?? now())->locale('fr')->translatedFormat('j F Y') }}</p>

    <p><strong>Objet : Candidature au poste de {{ $lettre->poste }}</strong></p>

    <div class="content">
        {!! nl2br(e($lettre->corps)) !!}
    </div>

    <div class="signature">
        <p>{{ $lettre->nom_complet }}</p>
    </div>
</body>
</html>
