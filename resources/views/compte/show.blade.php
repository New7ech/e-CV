@extends('layouts.app')

@section('title', 'Mon compte')

@section('content')
    <h1 class="text-3xl font-bold text-gray-800 mb-6">Mon compte</h1>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 max-w-5xl">
        <section class="bg-white rounded-lg shadow-lg p-6">
            <h2 class="text-xl font-bold mb-4">Mes informations</h2>
            <dl class="space-y-2">
                <div><dt class="text-sm text-gray-500">Nom</dt><dd>{{ $user->name }}</dd></div>
                <div><dt class="text-sm text-gray-500">E-mail</dt><dd class="break-all">{{ $user->email }}</dd></div>
                @if ($user->telephone)
                    <div><dt class="text-sm text-gray-500">Téléphone</dt><dd>{{ $user->telephone }}</dd></div>
                @endif
            </dl>
            <p class="mt-4 text-sm text-gray-600">
                @if ($user->isClient())
                    Votre état civil et votre parcours se modifient dans <a class="text-blue-600 hover:underline" href="{{ route('fiche.edit') }}">Ma fiche</a>.
                @endif
                <a class="text-blue-600 hover:underline" href="{{ route('donnees') }}">Ce que nous faisons de vos données</a>.
            </p>
        </section>

        <section class="bg-white rounded-lg shadow-lg p-6">
            <h2 class="text-xl font-bold mb-2">Changer mon mot de passe</h2>
            <form method="POST" action="{{ route('compte.motdepasse') }}" class="mt-4 space-y-3">
                @csrf
                @method('PUT')
                @foreach (['current_password' => ['Mot de passe actuel', 'current-password'], 'password' => ['Nouveau mot de passe (8 caractères au moins)', 'new-password'], 'password_confirmation' => ['Retapez le nouveau mot de passe', 'new-password']] as $champ => [$libelle, $aide])
                    <label class="block">
                        <span class="text-sm font-semibold">{{ $libelle }}</span>
                        <input type="password" name="{{ $champ }}" required autocomplete="{{ $aide }}" class="mt-1 w-full px-3 py-2 border rounded-lg">
                    </label>
                    @error($champ, 'motdepasse')
                        <p class="text-sm text-red-700">{{ $message }}</p>
                    @enderror
                @endforeach
                <button type="submit" class="w-full sm:w-auto bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded">Changer le mot de passe</button>
            </form>
        </section>

        @if ($user->isClient())
            <section class="bg-white rounded-lg shadow-lg p-6 border border-red-200">
                <h2 class="text-xl font-bold mb-2 text-red-700">Supprimer mon compte</h2>
                <p class="text-gray-700">Ceci efface votre compte, votre fiche, vos CV, lettres et mémoires, et leur historique. On ne peut pas revenir en arrière.</p>
                <p class="mt-2 text-sm text-gray-600">Les paiements déjà faits restent dans la comptabilité de Techné (date, montant, numéro de reçu), sans votre nom ni votre numéro de téléphone.</p>
                <p class="mt-2 text-sm text-gray-600">Téléchargez d'abord les documents que vous voulez garder.</p>

                <form method="POST" action="{{ route('compte.destroy') }}" class="mt-4 space-y-3"
                      onsubmit="return confirm('Supprimer définitivement votre compte et vos documents ?')">
                    @csrf
                    @method('DELETE')
                    <label class="block">
                        <span class="text-sm font-semibold">Votre mot de passe, pour confirmer</span>
                        <input type="password" name="password" required autocomplete="current-password" class="mt-1 w-full px-3 py-2 border rounded-lg">
                    </label>
                    @error('password', 'suppression')
                        <p class="text-sm text-red-700">{{ $message }}</p>
                    @enderror
                    <button type="submit" class="w-full sm:w-auto bg-red-600 hover:bg-red-700 text-white font-bold py-2 px-4 rounded">Supprimer mon compte</button>
                </form>
            </section>
        @endif
    </div>
@endsection
