@extends('layouts.app')

@section('title', 'Mes documents')

@section('content')
    <header class="mb-8 flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-3xl font-bold text-gray-800">Mes documents</h1>
            <p class="mt-2 text-gray-600">Vos CV, que vous seul et le secrétariat de Techné pouvez voir.</p>
        </div>
        <div class="flex gap-3">
            <a href="{{ route('cv.create') }}" class="bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded">Nouveau CV</a>
            <a href="{{ route('letter.create') }}" class="bg-gray-200 hover:bg-gray-300 text-gray-800 font-bold py-2 px-4 rounded">Lettre de motivation</a>
        </div>
    </header>

    <div class="bg-white rounded-lg shadow-lg p-6">
        <div class="space-y-4">
            @forelse ($cvs as $cv)
                <div class="flex flex-wrap items-center justify-between gap-4 p-4 border rounded-lg hover:bg-gray-50">
                    <div>
                        <h3 class="font-bold text-lg">CV {{ $cv->prenom }} {{ $cv->nom }}</h3>
                        <p class="text-sm text-gray-500">Créé le {{ $cv->created_at->format('d/m/Y') }} · Modèle {{ ucfirst($cv->template) }} · {{ $cv->views_count }} vue(s)</p>
                    </div>
                    <a href="{{ route('cv.pdf', ['cv' => $cv, 'template' => $cv->template]) }}" target="_blank" class="text-blue-500 hover:text-blue-700 font-semibold">Télécharger le PDF</a>
                </div>
            @empty
                <p class="text-center text-gray-500 py-8">Vous n'avez pas encore de document.</p>
                <div class="text-center">
                    <a href="{{ route('cv.create') }}" class="bg-blue-500 hover:bg-blue-700 text-white font-bold py-3 px-6 rounded-lg">Créer mon premier CV</a>
                </div>
            @endforelse
        </div>
    </div>
@endsection
