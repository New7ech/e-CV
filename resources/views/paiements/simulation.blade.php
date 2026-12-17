@extends('layouts.app')

@section('title', 'Paiement de test')

@section('content')
    <div class="max-w-lg mx-auto bg-white rounded-lg shadow-lg p-6">
        <p class="mb-4 rounded bg-amber-100 text-amber-900 px-3 py-2 text-sm">
            Mode test : aucun argent ne circule. Cette page remplace celle du service Orange Money ou Moov Money
            tant que le vrai service n'est pas branché.
        </p>
        <h1 class="text-2xl font-bold mb-2">{{ $paiement->moyenLabel() }}</h1>
        <p class="text-gray-700">Demande #{{ $paiement->demande_id }} · {{ $paiement->demande->typeLabel() }}</p>
        <p class="text-gray-700">Montant : <span class="font-semibold">{{ $paiement->montantFormate() }}</span></p>
        <p class="text-gray-700">Numéro : {{ $paiement->telephone }}</p>

        <div class="mt-6 grid grid-cols-1 sm:grid-cols-2 gap-3">
            <form method="POST" action="{{ route('paiements.simuler', $paiement) }}">
                @csrf
                <input type="hidden" name="resultat" value="{{ \App\Models\Paiement::STATUT_REUSSI }}">
                <button type="submit" class="w-full bg-green-600 hover:bg-green-700 text-white font-bold py-2 px-4 rounded">Paiement réussi</button>
            </form>
            <form method="POST" action="{{ route('paiements.simuler', $paiement) }}">
                @csrf
                <input type="hidden" name="resultat" value="{{ \App\Models\Paiement::STATUT_ECHOUE }}">
                <button type="submit" class="w-full bg-red-600 hover:bg-red-700 text-white font-bold py-2 px-4 rounded">Paiement échoué</button>
            </form>
        </div>
    </div>
@endsection
