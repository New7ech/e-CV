@extends('layouts.app')

@section('title', 'Fiche de '.$client->nom)

@push('head')
    <script src="https://unpkg.com/alpinejs@3" defer></script>
@endpush

@php
    $liste = function (string $name, $fromDb, array $vide) {
        $rows = old($name, $fromDb instanceof \Illuminate\Support\Collection ? $fromDb->all() : $fromDb);
        return count($rows ?? []) ? array_values($rows) : [$vide];
    };
@endphp

@section('content')
    <header class="mb-6">
        <h1 class="text-3xl font-bold text-gray-800">{{ auth()->user()->isStaff() ? 'Fiche de '.$client->nom : 'Ma fiche' }}</h1>
        <p class="mt-2 text-gray-600">Saisies une seule fois, ces informations sont reprises automatiquement dans le CV, la lettre de motivation et, plus tard, la page de garde du mémoire.</p>
    </header>

    @include('partials.errors')

    <form method="POST" action="{{ $action }}" class="max-w-4xl"
          x-data="{
              experiences: @js($liste('experiences', $parcours['experiences'], ['poste' => '', 'entreprise' => '', 'periode' => '', 'description' => ''])),
              educations: @js($liste('educations', $parcours['educations'], ['diplome' => '', 'etablissement' => '', 'dates' => ''])),
              skills: @js($liste('skills', $parcours['skills'], ['nom' => '', 'niveau' => ''])),
          }">
        @csrf
        @method('PUT')

        <section class="mb-8 bg-white rounded-lg shadow-lg p-6">
            <h2 class="text-2xl font-bold border-b pb-2 mb-4">État civil</h2>
            @if (! $client->prenom && ! $client->nom_famille)
                <p class="mb-4 text-sm text-gray-600">Nom enregistré : <strong>{{ $client->nom }}</strong>. Séparez le prénom et le nom ci-dessous.</p>
            @endif
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label for="civilite" class="block text-gray-700 font-bold mb-1">Civilité</label>
                    <select id="civilite" name="civilite" class="w-full px-3 py-2 border rounded-lg">
                        <option value="">—</option>
                        @foreach (\App\Models\Client::CIVILITES as $civilite)
                            <option value="{{ $civilite }}" @selected(old('civilite', $client->civilite) === $civilite)>{{ $civilite }}</option>
                        @endforeach
                    </select>
                </div>
                <div></div>
                <div>
                    <label for="prenom" class="block text-gray-700 font-bold mb-1">Prénom(s)</label>
                    <input id="prenom" name="prenom" type="text" value="{{ old('prenom', $client->prenom) }}" class="w-full px-3 py-2 border rounded-lg">
                </div>
                <div>
                    <label for="nom_famille" class="block text-gray-700 font-bold mb-1">Nom de famille</label>
                    <input id="nom_famille" name="nom_famille" type="text" value="{{ old('nom_famille', $client->nom_famille ?? ($client->prenom ? '' : $client->nom)) }}" required class="w-full px-3 py-2 border rounded-lg">
                </div>
                <div>
                    <label for="date_naissance" class="block text-gray-700 font-bold mb-1">Date de naissance</label>
                    <input id="date_naissance" name="date_naissance" type="date" value="{{ old('date_naissance', $client->date_naissance?->format('Y-m-d')) }}" class="w-full px-3 py-2 border rounded-lg">
                </div>
                <div>
                    <label for="lieu_naissance" class="block text-gray-700 font-bold mb-1">Lieu de naissance</label>
                    <input id="lieu_naissance" name="lieu_naissance" type="text" value="{{ old('lieu_naissance', $client->lieu_naissance) }}" class="w-full px-3 py-2 border rounded-lg">
                </div>
                <div>
                    <label for="nationalite" class="block text-gray-700 font-bold mb-1">Nationalité</label>
                    <input id="nationalite" name="nationalite" type="text" value="{{ old('nationalite', $client->nationalite) }}" class="w-full px-3 py-2 border rounded-lg">
                </div>
            </div>
        </section>

        <section class="mb-8 bg-white rounded-lg shadow-lg p-6">
            <h2 class="text-2xl font-bold border-b pb-2 mb-4">Contacts</h2>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label for="telephone" class="block text-gray-700 font-bold mb-1">Téléphone</label>
                    <input id="telephone" name="telephone" type="tel" value="{{ old('telephone', $client->telephone) }}" class="w-full px-3 py-2 border rounded-lg">
                </div>
                <div>
                    <label for="email" class="block text-gray-700 font-bold mb-1">E-mail</label>
                    <input id="email" name="email" type="email" value="{{ old('email', $client->email) }}" class="w-full px-3 py-2 border rounded-lg">
                </div>
                <div>
                    <label for="adresse" class="block text-gray-700 font-bold mb-1">Adresse</label>
                    <input id="adresse" name="adresse" type="text" value="{{ old('adresse', $client->adresse) }}" class="w-full px-3 py-2 border rounded-lg" placeholder="Secteur, quartier, rue">
                </div>
                <div>
                    <label for="ville" class="block text-gray-700 font-bold mb-1">Ville</label>
                    <input id="ville" name="ville" type="text" value="{{ old('ville', $client->ville) }}" class="w-full px-3 py-2 border rounded-lg" placeholder="Ouagadougou">
                </div>
            </div>
        </section>

        <section class="mb-8 bg-white rounded-lg shadow-lg p-6">
            <h2 class="text-2xl font-bold border-b pb-2 mb-4">Profil</h2>
            <label for="titre" class="block text-gray-700 font-bold mb-1">Titre ou métier</label>
            <input id="titre" name="titre" type="text" value="{{ old('titre', $client->titre) }}" class="w-full px-3 py-2 border rounded-lg mb-4" placeholder="Comptable, technicien réseau…">
            <div data-aide-bloc>
            <label for="objectif" class="block text-gray-700 font-bold mb-1">Résumé / objectif</label>
            <textarea id="objectif" name="objectif" rows="4" class="w-full px-3 py-2 border rounded-lg">{{ old('objectif', $client->objectif) }}</textarea>
            @include('partials.aide-bouton', ['aide' => 'profil', 'libelle' => 'Proposer un profil'])
            </div>
        </section>

        @include('partials.parcours-fields')

        <div class="flex gap-3">
            <button type="submit" class="bg-green-600 hover:bg-green-700 text-white font-bold py-3 px-6 rounded-lg">Enregistrer la fiche</button>
            <a href="{{ auth()->user()->isStaff() ? route('clients.show', $client) : route('dashboard') }}" class="py-3 px-6 text-gray-700 hover:underline">Annuler</a>
        </div>
    </form>
    @include('partials.aide-redaction', ['civilite' => null])
@endsection
