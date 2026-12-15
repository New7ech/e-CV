@extends('layouts.app')

@section('title', $lettre ? 'Modifier la lettre' : 'Lettre de motivation')

@section('content')
    <header class="mb-6">
        <h1 class="text-3xl font-bold text-gray-800">{{ $lettre ? 'Modifier la lettre de motivation' : 'Lettre de motivation' }}</h1>
        <p class="mt-2 text-gray-600">Les coordonnées viennent de la fiche et du CV choisi. La lettre est enregistrée : vous pourrez la reprendre plus tard.</p>
    </header>

    @if (auth()->user()->isStaff())
        <div class="mb-6 rounded-lg bg-blue-50 text-blue-900 px-4 py-3">Lettre pour le client <strong>{{ $client->nom }}</strong></div>
    @elseif ($lettre)
        <div class="mb-6 rounded-lg bg-amber-50 text-amber-900 px-4 py-3">
            Il vous reste {{ $lettre->clientEditsRemaining() }} modification(s) sur {{ \App\Models\Lettre::CLIENT_EDIT_LIMIT }} pour cette lettre.
        </div>
    @endif

    @include('partials.errors')

    <div class="flex flex-col lg:flex-row gap-8">
        <main class="lg:w-2/3 w-full bg-white rounded-lg shadow-lg p-8">
            <form action="{{ $action }}" method="POST">
                @csrf
                @if ($lettre)
                    @method('PUT')
                @endif
                @if ($demande && ! $lettre)
                    <input type="hidden" name="demande" value="{{ $demande->id }}">
                @elseif (! $lettre && auth()->user()->isStaff())
                    <input type="hidden" name="client_id" value="{{ $client->id }}">
                @endif

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-6">
                    <div>
                        <label for="modele_id" class="block text-gray-700 font-bold mb-1">Modèle</label>
                        <select id="modele_id" name="modele_id" class="w-full px-3 py-2 border rounded-lg" required>
                            @foreach ($modeles as $modele)
                                <option value="{{ $modele->id }}" @selected((int) old('modele_id', $values['modele_id']) === $modele->id)>{{ $modele->nom }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="cv_id" class="block text-gray-700 font-bold mb-1">CV qu'elle accompagne</label>
                        <select id="cv_id" name="cv_id" class="w-full px-3 py-2 border rounded-lg">
                            <option value="">Aucun</option>
                            @foreach ($cvs as $cvOption)
                                <option value="{{ $cvOption->id }}" @selected((int) old('cv_id', $values['cv_id']) === $cvOption->id)>CV {{ $cvOption->prenom }} {{ $cvOption->nom }} ({{ $cvOption->created_at->format('d/m/Y') }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="nom_complet" class="block text-gray-700 font-bold mb-1">Nom complet</label>
                        <input type="text" id="nom_complet" name="nom_complet" value="{{ old('nom_complet', $values['nom_complet']) }}" class="w-full px-3 py-2 border rounded-lg" required>
                    </div>
                    <div>
                        <label for="email" class="block text-gray-700 font-bold mb-1">E-mail</label>
                        <input type="email" id="email" name="email" value="{{ old('email', $values['email']) }}" class="w-full px-3 py-2 border rounded-lg">
                    </div>
                    <div>
                        <label for="telephone" class="block text-gray-700 font-bold mb-1">Téléphone</label>
                        <input type="tel" id="telephone" name="telephone" value="{{ old('telephone', $values['telephone']) }}" class="w-full px-3 py-2 border rounded-lg">
                    </div>
                    <div>
                        <label for="adresse" class="block text-gray-700 font-bold mb-1">Adresse</label>
                        <input type="text" id="adresse" name="adresse" value="{{ old('adresse', $values['adresse']) }}" class="w-full px-3 py-2 border rounded-lg">
                    </div>
                    <div>
                        <label for="ville" class="block text-gray-700 font-bold mb-1">Ville (pour la date)</label>
                        <input type="text" id="ville" name="ville" value="{{ old('ville', $values['ville']) }}" class="w-full px-3 py-2 border rounded-lg" placeholder="Ouagadougou">
                    </div>
                    <div></div>
                    <div>
                        <label for="entreprise" class="block text-gray-700 font-bold mb-1">Entreprise</label>
                        <input type="text" id="entreprise" name="entreprise" value="{{ old('entreprise', $values['entreprise']) }}" class="w-full px-3 py-2 border rounded-lg" required>
                    </div>
                    <div>
                        <label for="poste" class="block text-gray-700 font-bold mb-1">Poste visé</label>
                        <input type="text" id="poste" name="poste" value="{{ old('poste', $values['poste']) }}" class="w-full px-3 py-2 border rounded-lg" required>
                    </div>
                    <div class="md:col-span-2">
                        <label for="destinataire" class="block text-gray-700 font-bold mb-1">Destinataire (facultatif)</label>
                        <input type="text" id="destinataire" name="destinataire" value="{{ old('destinataire', $values['destinataire']) }}" class="w-full px-3 py-2 border rounded-lg" placeholder="À l'attention du service de recrutement">
                    </div>
                </div>
                <div>
                    <label for="corps" class="block text-gray-700 font-bold mb-1">Texte de la lettre</label>
                    <textarea id="corps" name="corps" rows="14" class="w-full px-3 py-2 border rounded-lg" required>{{ old('corps', $values['corps']) }}</textarea>
                </div>
                <div class="text-center mt-8">
                    <button type="submit" class="bg-green-600 hover:bg-green-700 text-white font-bold py-3 px-6 rounded-lg text-xl">{{ $lettre ? 'Enregistrer les modifications' : 'Enregistrer la lettre' }}</button>
                </div>
            </form>
        </main>

        <aside class="lg:w-1/3 w-full bg-white rounded-lg shadow-lg p-8">
            <h2 class="text-2xl font-bold border-b pb-2 mb-4">Conseils de rédaction</h2>
            <div class="space-y-4 text-gray-700">
                <p><strong>Soyez concis :</strong> une lettre claire va droit au but.</p>
                <p><strong>Personnalisez :</strong> adaptez la lettre à chaque entreprise et remplacez tous les passages entre crochets.</p>
                <p><strong>Mettez en avant vos réussites :</strong> donnez des exemples concrets, chiffrés si possible.</p>
                <p><strong>Relisez-vous :</strong> une faute d'orthographe peut coûter cher.</p>
            </div>
        </aside>
    </div>
@endsection
