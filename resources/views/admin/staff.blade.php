@extends('layouts.app')

@section('title', 'Comptes du secrétariat')

@section('content')
    <h1 class="text-3xl font-bold text-gray-800 mb-6">Comptes du secrétariat</h1>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
        <div class="bg-white rounded-lg shadow-lg p-6">
            <h2 class="text-xl font-bold mb-4">Comptes actuels</h2>
            <ul class="divide-y">
                @foreach ($staff as $member)
                    <li class="py-3 flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <p class="font-semibold">{{ $member->name }}</p>
                            <p class="text-sm text-gray-500">{{ $member->email }} · {{ $member->roleLabel() }}</p>
                        </div>
                        @if ($member->role === \App\Models\User::ROLE_SECRETARIAT)
                            <form method="POST" action="{{ route('admin.staff.destroy', $member) }}" onsubmit="return confirm('Supprimer ce compte du secrétariat ?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="text-red-600 hover:text-red-800 text-sm font-semibold">Supprimer</button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>

        <div class="bg-white rounded-lg shadow-lg p-6">
            <h2 class="text-xl font-bold mb-4">Ajouter une personne au secrétariat</h2>

            @if ($errors->any())
                <div class="mb-4 rounded-lg bg-red-100 text-red-800 px-4 py-3 text-sm">
                    <ul class="list-disc list-inside">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="POST" action="{{ route('admin.staff.store') }}" class="space-y-4">
                @csrf
                <div>
                    <label for="name" class="block text-gray-700 font-bold mb-2">Nom complet</label>
                    <input id="name" type="text" name="name" value="{{ old('name') }}" required class="w-full px-4 py-2 border rounded-lg">
                </div>
                <div>
                    <label for="email" class="block text-gray-700 font-bold mb-2">Adresse e-mail</label>
                    <input id="email" type="email" name="email" value="{{ old('email') }}" required class="w-full px-4 py-2 border rounded-lg">
                </div>
                <div>
                    <label for="telephone" class="block text-gray-700 font-bold mb-2">Téléphone <span class="font-normal text-gray-500">(facultatif)</span></label>
                    <input id="telephone" type="tel" name="telephone" value="{{ old('telephone') }}" class="w-full px-4 py-2 border rounded-lg">
                </div>
                <div>
                    <label for="password" class="block text-gray-700 font-bold mb-2">Mot de passe provisoire</label>
                    <input id="password" type="password" name="password" required autocomplete="new-password" class="w-full px-4 py-2 border rounded-lg">
                </div>
                <div>
                    <label for="password_confirmation" class="block text-gray-700 font-bold mb-2">Retapez le mot de passe</label>
                    <input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password" class="w-full px-4 py-2 border rounded-lg">
                </div>
                <button type="submit" class="bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded">Créer le compte</button>
            </form>
        </div>
    </div>
@endsection
