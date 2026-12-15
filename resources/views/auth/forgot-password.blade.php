@extends('layouts.guest')

@section('title', 'Mot de passe oublié')

@section('content')
    <h1 class="text-2xl font-bold text-gray-800 mb-4">Mot de passe oublié</h1>
    <p class="text-gray-600 mb-6">Indiquez l'adresse e-mail de votre compte : nous vous envoyons un lien pour choisir un nouveau mot de passe.</p>

    <form method="POST" action="{{ route('password.email') }}" class="space-y-4">
        @csrf
        <div>
            <label for="email" class="block text-gray-700 font-bold mb-2">Adresse e-mail</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus class="w-full px-4 py-2 border rounded-lg">
        </div>
        <button type="submit" class="w-full bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded">Envoyer le lien</button>
    </form>

    <p class="mt-6 text-sm text-center"><a href="{{ route('login') }}" class="text-blue-600 hover:underline">Retour à la connexion</a></p>
@endsection
