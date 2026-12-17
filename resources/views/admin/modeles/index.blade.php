@extends('layouts.app')

@section('title', 'Modèles')

@section('content')
    <header class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-3xl font-bold text-gray-800">Modèles</h1>
            <p class="mt-2 text-gray-600">Les modèles proposés aux clients dans la galerie. Un modèle inactif n'est plus proposé, mais les documents déjà faits avec lui restent intacts.</p>
        </div>
        <a href="{{ route('admin.modeles.create') }}" class="bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded">Ajouter un modèle</a>
    </header>

    @include('partials.errors')

    @foreach (\App\Models\Modele::TYPES as $type => $label)
        <section class="mb-8 bg-white rounded-lg shadow-lg p-6">
            <h2 class="text-xl font-bold mb-4">{{ $label }}</h2>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="text-gray-600">
                        <tr>
                            <th class="py-2 pr-4">Aperçu</th>
                            <th class="py-2 pr-4">Nom</th>
                            <th class="py-2 pr-4">Mise en page</th>
                            <th class="py-2 pr-4">Ordre</th>
                            <th class="py-2 pr-4">Utilisé</th>
                            <th class="py-2 pr-4">État</th>
                            <th class="py-2"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($modeles[$type] ?? [] as $modele)
                            <tr class="border-t align-middle">
                                <td class="py-2 pr-4">
                                    @if ($modele->apercuUrl())
                                        <img src="{{ $modele->apercuUrl() }}" alt="" class="w-12 h-16 object-cover object-top border rounded">
                                    @else
                                        <span class="text-gray-400">—</span>
                                    @endif
                                </td>
                                <td class="py-2 pr-4 font-semibold">{{ $modele->nom }}</td>
                                <td class="py-2 pr-4 text-gray-600">{{ $modele->vue }}</td>
                                <td class="py-2 pr-4">{{ $modele->ordre }}</td>
                                <td class="py-2 pr-4">{{ $modele->cvs_count + $modele->lettres_count + $modele->memoires_count }} document(s)</td>
                                <td class="py-2 pr-4">
                                    <span class="rounded-full px-3 py-1 text-xs font-semibold {{ $modele->actif ? 'bg-green-100 text-green-800' : 'bg-gray-200 text-gray-600' }}">{{ $modele->actif ? 'Actif' : 'Inactif' }}</span>
                                </td>
                                <td class="py-2 text-right whitespace-nowrap">
                                    <a href="{{ route('admin.modeles.edit', $modele) }}" class="text-blue-600 hover:underline font-semibold">Modifier</a>
                                    @if ($modele->cvs_count + $modele->lettres_count + $modele->memoires_count + $modele->demandes_count === 0)
                                        <form method="POST" action="{{ route('admin.modeles.destroy', $modele) }}" class="inline" onsubmit="return confirm('Supprimer ce modèle ?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="ml-3 text-red-600 hover:underline font-semibold">Supprimer</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="py-4 text-gray-500">Aucun modèle.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @endforeach
@endsection
