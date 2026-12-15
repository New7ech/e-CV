@extends('layouts.app')

@section('title', 'Demandes')

@section('content')
    <header class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-3xl font-bold text-gray-800">{{ auth()->user()->isStaff() ? 'Demandes' : 'Mes demandes' }}</h1>
            <p class="mt-2 text-gray-600">L'état de chaque demande, visible par le client et par le secrétariat.</p>
        </div>
        @unless (auth()->user()->isStaff())
            <a href="{{ route('demandes.create') }}" class="bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded">Nouvelle demande</a>
        @endunless
    </header>

    @if (auth()->user()->isStaff())
        <nav class="mb-6 flex flex-wrap gap-2 text-sm">
            <a href="{{ route('demandes.index') }}" class="px-3 py-1 rounded-full font-semibold {{ $statut === '' ? 'bg-blue-600 text-white' : 'bg-white text-gray-700' }}">Toutes ({{ $compteurs->sum() }})</a>
            @foreach (\App\Models\Demande::STATUTS as $key => $label)
                <a href="{{ route('demandes.index', ['statut' => $key]) }}" class="px-3 py-1 rounded-full font-semibold {{ $statut === $key ? 'bg-blue-600 text-white' : 'bg-white text-gray-700' }}">{{ $label }} ({{ $compteurs[$key] ?? 0 }})</a>
            @endforeach
        </nav>
    @endif

    <div class="bg-white rounded-lg shadow-lg overflow-x-auto">
        <table class="w-full text-left text-sm">
            <thead class="bg-gray-50 text-gray-600">
                <tr>
                    <th class="px-4 py-3">N°</th>
                    @if (auth()->user()->isStaff())<th class="px-4 py-3">Client</th>@endif
                    <th class="px-4 py-3">Document</th>
                    <th class="px-4 py-3">Qui rédige</th>
                    <th class="px-4 py-3">État</th>
                    <th class="px-4 py-3">Mise à jour</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($demandes as $demande)
                    <tr class="border-t hover:bg-gray-50">
                        <td class="px-4 py-3"><a class="text-blue-600 font-semibold hover:underline" href="{{ route('demandes.show', $demande) }}">#{{ $demande->id }}</a></td>
                        @if (auth()->user()->isStaff())
                            <td class="px-4 py-3"><a class="hover:underline" href="{{ route('clients.show', $demande->client) }}">{{ $demande->client->nom }}</a></td>
                        @endif
                        <td class="px-4 py-3">{{ $demande->typeLabel() }} · {{ $demande->modele?->nom ?? 'modèle supprimé' }}</td>
                        <td class="px-4 py-3">{{ $demande->mode === \App\Models\Demande::MODE_SECRETARIAT ? 'Secrétariat' : 'Client' }}</td>
                        <td class="px-4 py-3">@include('partials.statut')</td>
                        <td class="px-4 py-3 text-gray-500">{{ $demande->updated_at->format('d/m/Y H:i') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-8 text-center text-gray-500">Aucune demande.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $demandes->links() }}</div>
@endsection
