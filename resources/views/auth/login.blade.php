@extends('layouts.guest')

@section('title', 'Connexion')

@section('content')
    <h1 class="text-2xl font-bold text-gray-800 mb-6">Se connecter</h1>

    <form method="POST" action="{{ route('login') }}" class="space-y-4">
        @csrf
        <div>
            <label for="email" class="block text-gray-700 font-bold mb-2">Adresse e-mail</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username" class="w-full px-4 py-2 border rounded-lg">
        </div>
        <div>
            <label for="password" class="block text-gray-700 font-bold mb-2">Mot de passe</label>
            <input id="password" type="password" name="password" required autocomplete="current-password" class="w-full px-4 py-2 border rounded-lg">
        </div>
        <label class="flex items-center gap-2 text-gray-600">
            <input type="checkbox" name="remember"> Rester connecté sur cet appareil
        </label>
        <button type="submit" class="w-full bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded">Se connecter</button>
    </form>

    <div class="mt-6 flex justify-between text-sm">
        <a href="{{ route('password.request') }}" class="text-blue-600 hover:underline">Mot de passe oublié ?</a>
        <a href="{{ route('register') }}" class="text-blue-600 hover:underline">Créer un compte</a>
    </div>
@endsection
