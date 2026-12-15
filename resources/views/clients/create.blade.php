@extends('layouts.app')

@section('title', 'Nouveau client')

@section('content')
    <div class="max-w-xl bg-white rounded-lg shadow-lg p-8">
        <h1 class="text-2xl font-bold text-gray-800 mb-2">Nouveau client au comptoir</h1>
        <p class="text-gray-600 mb-6">Le nom complet et le téléphone suffisent. Le client pourra plus tard créer son compte en ligne, et vous rattacherez cette fiche à son compte.</p>

        @if ($errors->any())
            <div class="mb-4 rounded-lg bg-red-100 text-red-800 px-4 py-3 text-sm">
                <ul class="list-disc list-inside">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('clients.store') }}" class="space-y-4">
            @csrf
            <div>
                <label for="nom" class="block text-gray-700 font-bold mb-2">Nom complet</label>
                <input id="nom" type="text" name="nom" value="{{ old('nom') }}" required autofocus class="w-full px-4 py-2 border rounded-lg">
            </div>
            <div>
                <label for="telephone" class="block text-gray-700 font-bold mb-2">Téléphone</label>
                <input id="telephone" type="tel" name="telephone" value="{{ old('telephone') }}" required class="w-full px-4 py-2 border rounded-lg">
            </div>
            <div>
                <label for="email" class="block text-gray-700 font-bold mb-2">E-mail <span class="font-normal text-gray-500">(facultatif)</span></label>
                <input id="email" type="email" name="email" value="{{ old('email') }}" class="w-full px-4 py-2 border rounded-lg">
            </div>
            <button type="submit" class="bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded">Créer la fiche</button>
        </form>
    </div>
@endsection
