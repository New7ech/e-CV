<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Reçu {{ $paiement->numero_recu }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #222; margin: 0; }
        h1 { font-size: 18px; margin: 0 0 4px; }
        .entete { border-bottom: 2px solid #222; padding-bottom: 8px; margin-bottom: 12px; }
        .muted { color: #666; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        td { padding: 5px 0; border-bottom: 1px solid #ddd; vertical-align: top; }
        td.label { width: 40%; color: #555; }
        .montant { font-size: 16px; font-weight: bold; }
        .annule { color: #b00; font-weight: bold; font-size: 14px; margin: 8px 0; }
        .pied { margin-top: 18px; font-size: 9px; color: #666; }
    </style>
</head>
<body>
    <div class="entete">
        <h1>Techné · e-CV</h1>
        <div class="muted">Ouagadougou, Burkina Faso</div>
    </div>

    <h1>Reçu n° {{ $paiement->numero_recu }}</h1>
    @if ($paiement->statut === \App\Models\Paiement::STATUT_ANNULE)
        <p class="annule">PAIEMENT ANNULÉ{{ $paiement->motif ? ' : '.$paiement->motif : '' }}</p>
    @endif

    <table>
        <tr><td class="label">Date</td><td>{{ $paiement->paye_le?->format('d/m/Y à H:i') }}</td></tr>
        <tr><td class="label">Client</td><td>{{ $paiement->demande->client->nom }}</td></tr>
        <tr><td class="label">Document</td><td>{{ $paiement->demande->typeLabel() }} · demande #{{ $paiement->demande_id }}@if ($paiement->demande->modele) · modèle « {{ $paiement->demande->modele->nom }} »@endif</td></tr>
        <tr><td class="label">Formule</td><td>{{ $paiement->demande->modeLabel() }}</td></tr>
        <tr><td class="label">Moyen de paiement</td><td>{{ $paiement->moyenLabel() }}@if ($paiement->telephone) · {{ $paiement->telephone }}@endif</td></tr>
        @if ($paiement->reference_externe)
            <tr><td class="label">Référence</td><td>{{ $paiement->reference_externe }}</td></tr>
        @endif
        @if ($paiement->encaissePar)
            <tr><td class="label">Encaissé par</td><td>{{ $paiement->encaissePar->name }}</td></tr>
        @endif
        <tr><td class="label">Montant payé</td><td class="montant">{{ $paiement->montantFormate() }}</td></tr>
    </table>

    <p class="pied">Reçu établi par e-CV. Référence interne : {{ $paiement->reference }}.</p>
</body>
</html>
