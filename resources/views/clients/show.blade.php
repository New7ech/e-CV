@extends('layouts.app')

@section('title', $client->nom)

@section('content')
    <header class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-3xl font-bold text-gray-800">{{ $client->nom }}</h1>
            <p class="mt-2 text-gray-600">
                {{ $client->telephone ?: 'Pas de téléphone' }} · {{ $client->email ?: 'Pas d\'e-mail' }} ·
                @if ($client->hasAccount())
                    Compte en ligne : {{ $client->user->email }}
                @else
                    Fiche créée au comptoir{{ $client->creator ? ' par '.$client->creator->name : '' }}
                @endif
            </p>
        </div>
        <a href="{{ route('cv.create', ['client' => $client->id]) }}" class="bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded">Nouveau CV pour ce client</a>
    </header>

    <div class="bg-white rounded-lg shadow-lg p-6">
        <h2 class="text-xl font-bold mb-4">Documents</h2>
        <div class="space-y-3">
            @forelse ($cvs as $cv)
                <div class="flex flex-wrap items-center justify-between gap-4 p-4 border rounded-lg">
                    <div>
                        <h3 class="font-bold">CV {{ $cv->prenom }} {{ $cv->nom }}</h3>
                        <p class="text-sm text-gray-500">Créé le {{ $cv->created_at->format('d/m/Y') }} · Modèle {{ ucfirst($cv->template) }} · {{ $cv->views_count }} vue(s) · Modifications restantes pour le client : {{ $cv->clientEditsRemaining() }}</p>
                    </div>
                    <a href="{{ route('cv.pdf', ['cv' => $cv, 'template' => $cv->template]) }}" target="_blank" class="text-blue-600 hover:underline font-semibold">PDF</a>
                </div>
            @empty
                <p class="text-gray-500">Aucun document pour ce client.</p>
            @endforelse
        </div>
    </div>

    @unless ($client->hasAccount())
        <section class="mt-8 max-w-xl bg-white rounded-lg shadow-lg p-6">
            <h2 class="text-xl font-bold mb-2">Rattacher à un compte en ligne</h2>
            <p class="text-gray-600 mb-4 text-sm">Si ce client a créé son compte sur e-CV, indiquez l'e-mail de son compte : ses documents passeront sur son compte et il les verra depuis chez lui.</p>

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
@endsection
