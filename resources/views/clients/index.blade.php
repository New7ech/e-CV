@extends('layouts.app')

@section('title', 'Clients')

@section('content')
    <header class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-3xl font-bold text-gray-800">Clients</h1>
            <p class="mt-2 text-gray-600">Tous les clients, inscrits en ligne ou servis au comptoir.</p>
        </div>
        <a href="{{ route('clients.create') }}" class="bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded">Nouveau client au comptoir</a>
    </header>

    <form method="GET" action="{{ route('clients.index') }}" class="mb-6 flex gap-3">
        <input type="search" name="q" value="{{ $search }}" placeholder="Rechercher par nom, téléphone ou e-mail" class="flex-1 px-4 py-2 border rounded-lg">
        <button type="submit" class="bg-gray-800 hover:bg-gray-900 text-white font-bold py-2 px-4 rounded">Rechercher</button>
    </form>

    <div class="bg-white rounded-lg shadow-lg overflow-x-auto">
        <table class="w-full text-left">
            <thead class="bg-gray-50 text-gray-600 text-sm">
                <tr>
                    <th class="px-4 py-3">Nom</th>
                    <th class="px-4 py-3">Téléphone</th>
                    <th class="px-4 py-3">E-mail</th>
                    <th class="px-4 py-3">Compte en ligne</th>
                    <th class="px-4 py-3">Documents</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($clients as $client)
                    <tr class="border-t hover:bg-gray-50">
                        <td class="px-4 py-3 font-semibold"><a href="{{ route('clients.show', $client) }}" class="text-blue-600 hover:underline">{{ $client->nom }}</a></td>
                        <td class="px-4 py-3">{{ $client->telephone ?: '—' }}</td>
                        <td class="px-4 py-3">{{ $client->email ?: '—' }}</td>
                        <td class="px-4 py-3">{{ $client->hasAccount() ? 'Oui' : 'Non (comptoir)' }}</td>
                        <td class="px-4 py-3">{{ $client->cvs_count }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-8 text-center text-gray-500">Aucun client trouvé.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $clients->links() }}</div>

    @if ($cvsSansClient->isNotEmpty())
        <section class="mt-10 bg-white rounded-lg shadow-lg p-6">
            <h2 class="text-xl font-bold mb-2">CV créés avant les comptes</h2>
            <p class="text-gray-600 mb-4 text-sm">Ces CV ne sont rattachés à aucun client. Seul le secrétariat les voit.</p>
            <ul class="divide-y">
                @foreach ($cvsSansClient as $cv)
                    <li class="py-2 flex justify-between gap-4">
                        <span>{{ $cv->prenom }} {{ $cv->nom }} · {{ $cv->created_at->format('d/m/Y') }}</span>
                        <a href="{{ route('cv.pdf', ['cv' => $cv, 'template' => $cv->template]) }}" target="_blank" class="text-blue-600 hover:underline">PDF</a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
@endsection
