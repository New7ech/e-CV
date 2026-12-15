@extends('layouts.app')

@section('title', 'Modèles')

@section('content')
    <header class="mb-6">
        <h1 class="text-3xl font-bold text-gray-800">Choisissez votre modèle</h1>
        <p class="mt-2 text-gray-600">Choisissez d'abord le type de document, puis le modèle qui vous plaît.</p>
    </header>

    @include('modeles.tabs', ['url' => fn ($key) => route('modeles.index', array_filter(['type' => $key, 'client' => $clientId]))])

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
        @forelse ($modeles as $modele)
            @include('partials.modele-card', [
                'modele' => $modele,
                'choisir' => route('demandes.create', array_filter(['type' => $type, 'modele' => $modele->id, 'client' => $clientId])),
            ])
        @empty
            <p class="text-gray-500">Aucun modèle disponible pour ce type de document pour l'instant.</p>
        @endforelse
    </div>
@endsection
