@extends('layouts.guest')

@section('title', 'Créer un compte')

@section('content')
    <h1 class="text-2xl font-bold text-gray-800 mb-6">Créer mon compte</h1>

    <form method="POST" action="{{ route('register') }}" class="space-y-4">
        @csrf
        <div>
            <label for="name" class="block text-gray-700 font-bold mb-2">Nom complet</label>
            <input id="name" type="text" name="name" value="{{ old('name') }}" required autofocus autocomplete="name" class="w-full px-4 py-2 border rounded-lg">
        </div>
        <div>
            <label for="email" class="block text-gray-700 font-bold mb-2">Adresse e-mail</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" required autocomplete="username" class="w-full px-4 py-2 border rounded-lg">
        </div>
        <div>
            <label for="telephone" class="block text-gray-700 font-bold mb-2">Téléphone <span class="font-normal text-gray-500">(facultatif)</span></label>
            <input id="telephone" type="tel" name="telephone" value="{{ old('telephone') }}" autocomplete="tel" class="w-full px-4 py-2 border rounded-lg">
        </div>
        <div>
            <label for="password" class="block text-gray-700 font-bold mb-2">Mot de passe <span class="font-normal text-gray-500">(8 caractères au moins)</span></label>
            <input id="password" type="password" name="password" required autocomplete="new-password" class="w-full px-4 py-2 border rounded-lg">
        </div>
        <div>
            <label for="password_confirmation" class="block text-gray-700 font-bold mb-2">Retapez le mot de passe</label>
            <input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password" class="w-full px-4 py-2 border rounded-lg">
        </div>
        <button type="submit" class="w-full bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded">Créer mon compte</button>
    </form>

    <p class="mt-6 text-sm text-center">
        Déjà un compte ? <a href="{{ route('login') }}" class="text-blue-600 hover:underline">Se connecter</a>
    </p>
@endsection
