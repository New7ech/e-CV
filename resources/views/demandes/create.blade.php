@extends('layouts.app')

@section('title', 'Nouvelle demande')

@section('content')
    <header class="mb-6">
        <h1 class="text-3xl font-bold text-gray-800">Nouvelle demande</h1>
        @if (auth()->user()->isStaff())
            <p class="mt-2 text-gray-600">Pour le client <a class="text-blue-600 hover:underline" href="{{ route('clients.show', $client) }}">{{ $client->nom }}</a>{{ $client->telephone ? ' ('.$client->telephone.')' : '' }}.</p>
        @else
            <p class="mt-2 text-gray-600">Choisissez le type de document, le modèle, puis qui le rédige.</p>
        @endif
    </header>

    @include('partials.errors')

    @include('modeles.tabs', ['url' => fn ($key) => route('demandes.create', array_filter(['type' => $key, 'client' => auth()->user()->isStaff() ? $client->id : null]))])

    <form method="POST" action="{{ route('demandes.store') }}" class="space-y-8">
        @csrf
        <input type="hidden" name="type_document" value="{{ $type }}">
        @if (auth()->user()->isStaff())
            <input type="hidden" name="client_id" value="{{ $client->id }}">
        @endif

        <section>
            <h2 class="text-xl font-bold mb-4">1. Le modèle</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
                @forelse ($modeles as $modele)
                    @include('partials.modele-card', ['modele' => $modele, 'radio' => 'modele_id', 'checked' => $modeleChoisi ?? ($modeles->count() === 1 ? $modele->id : null)])
                @empty
                    <p class="text-gray-500">Aucun modèle disponible pour ce type de document pour l'instant.</p>
                @endforelse
            </div>
        </section>

        <section class="bg-white rounded-lg shadow-lg p-6 max-w-3xl">
            <h2 class="text-xl font-bold mb-4">2. Qui rédige ?</h2>
            @php($modeParDefaut = old('mode', auth()->user()->isStaff() ? \App\Models\Demande::MODE_SECRETARIAT : \App\Models\Demande::MODE_CLIENT))
            <div class="space-y-3">
                <label class="flex items-start gap-3 cursor-pointer">
                    <input type="radio" name="mode" value="{{ \App\Models\Demande::MODE_CLIENT }}" @checked($modeParDefaut === \App\Models\Demande::MODE_CLIENT) class="mt-1">
                    <span>
                        <span class="font-semibold">{{ auth()->user()->isStaff() ? 'Le client rédige lui-même' : 'Je rédige moi-même' }}</span>
                        <span class="block text-sm text-gray-600">Les informations de la fiche sont reprises automatiquement ; il reste à compléter et vérifier.</span>
                    </span>
                </label>
                <label class="flex items-start gap-3 cursor-pointer">
                    <input type="radio" name="mode" value="{{ \App\Models\Demande::MODE_SECRETARIAT }}" @checked($modeParDefaut === \App\Models\Demande::MODE_SECRETARIAT) class="mt-1">
                    <span>
                        <span class="font-semibold">{{ auth()->user()->isStaff() ? 'Le secrétariat rédige' : 'Je confie la rédaction au secrétariat de Techné' }}</span>
                        <span class="block text-sm text-gray-600">Le secrétariat rédige à partir de la fiche, puis la demande passe « À relire » pour validation.</span>
                    </span>
                </label>
            </div>

            <label for="consignes" class="block font-semibold mt-6 mb-2">Consignes (facultatif)</label>
            <textarea id="consignes" name="consignes" rows="4" class="w-full px-4 py-2 border rounded-lg" placeholder="Par exemple : poste visé, entreprise, délai, points à mettre en avant…">{{ old('consignes') }}</textarea>

            @unless (auth()->user()->isStaff())
                <p class="mt-4 text-sm text-gray-600">Pensez à compléter <a href="{{ route('fiche.edit') }}" class="text-blue-600 hover:underline">votre fiche</a> : elle sert pour tous vos documents.</p>
            @endunless

            <button type="submit" class="mt-6 bg-green-600 hover:bg-green-700 text-white font-bold py-3 px-6 rounded-lg">Valider la demande</button>
        </section>
    </form>
@endsection
