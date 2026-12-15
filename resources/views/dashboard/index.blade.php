@extends('layouts.app')

@section('title', 'Mes documents')

@section('content')
    <header class="mb-8 flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-3xl font-bold text-gray-800">Mes documents</h1>
            <p class="mt-2 text-gray-600">Vos demandes et vos documents, que vous seul et le secrétariat de Techné pouvez voir.</p>
        </div>
        <div class="flex flex-wrap gap-3">
            <a href="{{ route('modeles.index') }}" class="bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded">Nouvelle demande</a>
            <a href="{{ route('fiche.edit') }}" class="bg-gray-200 hover:bg-gray-300 text-gray-800 font-bold py-2 px-4 rounded">Ma fiche</a>
        </div>
    </header>

    @if (! $client || (! $client->prenom && ! $client->nom_famille))
        <div class="mb-6 rounded-lg bg-amber-50 text-amber-900 px-4 py-3">
            Complétez <a href="{{ route('fiche.edit') }}" class="font-semibold underline">votre fiche</a> une fois : vos informations seront reprises dans tous vos documents.
        </div>
    @endif

    <div class="space-y-6">
        @include('partials.demandes-list')
        @include('partials.documents')
    </div>
@endsection
