@extends('layouts.app')

@section('title', 'Tarifs')

@section('content')
    <h1 class="text-3xl font-bold text-gray-800 mb-2">Tarifs</h1>
    <p class="text-gray-600 mb-6">Le prix de chaque document, en francs CFA. Laissez vide tant que le prix n'est pas fixé (le client paie alors au comptoir) ; mettez 0 pour un document gratuit.</p>

    @include('partials.errors')

    <form method="POST" action="{{ route('admin.tarifs.update') }}" class="bg-white rounded-lg shadow-lg p-6 max-w-3xl">
        @csrf
        @method('PUT')

        <div class="overflow-x-auto">
            <table class="w-full text-left">
                <thead>
                    <tr class="border-b">
                        <th class="py-2 pr-4">Document</th>
                        @foreach (\App\Models\Demande::MODES as $mode => $label)
                            <th class="py-2 pr-4">{{ $mode === \App\Models\Demande::MODE_CLIENT ? 'Le client rédige' : 'Le secrétariat rédige' }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach (\App\Models\Modele::TYPES as $type => $typeLabel)
                        <tr class="border-b">
                            <td class="py-3 pr-4 font-semibold">{{ $typeLabel }}</td>
                            @foreach (array_keys(\App\Models\Demande::MODES) as $mode)
                                <td class="py-3 pr-4">
                                    <label class="flex items-center gap-2">
                                        <input type="number" min="0" step="1" inputmode="numeric"
                                               name="tarifs[{{ $type }}][{{ $mode }}]"
                                               value="{{ old("tarifs.$type.$mode", $tarifs->get("$type.$mode")?->montant) }}"
                                               aria-label="{{ $typeLabel }}, {{ $mode === \App\Models\Demande::MODE_CLIENT ? 'le client rédige' : 'le secrétariat rédige' }}"
                                               class="w-32 px-3 py-2 border rounded-lg">
                                        <span class="text-sm text-gray-500">FCFA</span>
                                    </label>
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <p class="mt-4 text-sm text-gray-600">Un nouveau prix s'applique aux demandes pas encore payées. Ce qui a déjà été payé ne change pas.</p>

        <button type="submit" class="mt-4 bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded">Enregistrer les tarifs</button>
    </form>
@endsection
