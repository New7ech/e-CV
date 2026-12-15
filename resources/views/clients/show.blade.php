@extends('layouts.app')

@section('title', $client->nom)

@section('content')
    <header class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-3xl font-bold text-gray-800">{{ trim(($client->civilite ? $client->civilite.' ' : '').$client->nom) }}</h1>
            <p class="mt-2 text-gray-600">
                {{ $client->telephone ?: 'Pas de téléphone' }} · {{ $client->email ?: 'Pas d\'e-mail' }} ·
                @if ($client->hasAccount())
                    Compte en ligne : {{ $client->user->email }}
                @else
                    Fiche créée au comptoir{{ $client->creator ? ' par '.$client->creator->name : '' }}
                @endif
            </p>
        </div>
        <div class="flex flex-wrap gap-3">
            <a href="{{ route('modeles.index', ['client' => $client->id]) }}" class="bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded">Nouvelle demande</a>
            <a href="{{ route('clients.fiche.edit', $client) }}" class="bg-gray-200 hover:bg-gray-300 text-gray-800 font-bold py-2 px-4 rounded">Modifier la fiche</a>
        </div>
    </header>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 space-y-6">
            @include('partials.demandes-list')
            @include('partials.documents')
        </div>

        <aside class="space-y-6">
            <section class="bg-white rounded-lg shadow-lg p-6 text-sm">
                <h2 class="text-xl font-bold mb-4">Fiche</h2>
                <dl class="grid grid-cols-3 gap-x-3 gap-y-2">
                    <dt class="text-gray-500">Prénom(s)</dt><dd class="col-span-2">{{ $client->prenom ?: '—' }}</dd>
                    <dt class="text-gray-500">Nom</dt><dd class="col-span-2">{{ $client->nom_famille ?: '—' }}</dd>
                    <dt class="text-gray-500">Naissance</dt><dd class="col-span-2">{{ $client->date_naissance?->format('d/m/Y') ?: '—' }}{{ $client->lieu_naissance ? ' à '.$client->lieu_naissance : '' }}</dd>
                    <dt class="text-gray-500">Nationalité</dt><dd class="col-span-2">{{ $client->nationalite ?: '—' }}</dd>
                    <dt class="text-gray-500">Adresse</dt><dd class="col-span-2">{{ trim(implode(', ', array_filter([$client->adresse, $client->ville]))) ?: '—' }}</dd>
                    <dt class="text-gray-500">Titre</dt><dd class="col-span-2">{{ $client->titre ?: '—' }}</dd>
                    <dt class="text-gray-500">Parcours</dt><dd class="col-span-2">{{ $client->experiences->count() }} expérience(s), {{ $client->educations->count() }} formation(s)</dd>
                </dl>
            </section>

            @include('partials.historique')

            @unless ($client->hasAccount())
                <section class="bg-white rounded-lg shadow-lg p-6">
                    <h2 class="text-xl font-bold mb-2">Rattacher à un compte en ligne</h2>
                    <p class="text-gray-600 mb-4 text-sm">Si ce client a créé son compte sur e-CV, indiquez l'e-mail de son compte : ses documents et ses demandes passeront sur son compte et il les verra depuis chez lui.</p>

                    @error('email')
                        <div class="mb-4 rounded-lg bg-red-100 text-red-800 px-4 py-3 text-sm">{{ $message }}</div>
                    @enderror

                    <form method="POST" action="{{ route('clients.attach', $client) }}" class="flex flex-wrap gap-3">
                        @csrf
                        <input type="email" name="email" value="{{ old('email') }}" required placeholder="E-mail du compte du client" class="flex-1 px-4 py-2 border rounded-lg">
                        <button type="submit" class="bg-gray-800 hover:bg-gray-900 text-white font-bold py-2 px-4 rounded">Rattacher</button>
                    </form>
                </section>
            @endunless
        </aside>
    </div>
@endsection
