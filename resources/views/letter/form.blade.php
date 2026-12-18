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
                        <input type="text" id="destinataire" name="destinataire" value="{{ old('destinataire', $values['destinataire']) }}" class="w-full px-3 py-2 border rounded-lg" placeholder="Monsieur le Directeur des Ressources Humaines">
                        <p class="mt-1 text-sm text-gray-600">S'il commence par « Monsieur » ou « Madame », la lettre s'adresse à lui directement.</p>
                    </div>
                    <div class="md:col-span-2">
                        <label for="offre" class="block text-gray-700 font-bold mb-1">Texte de l'offre d'emploi (conseillé)</label>
                        <textarea id="offre" name="offre" rows="5" class="w-full px-3 py-2 border rounded-lg" placeholder="Collez ici l'annonce : missions, profil recherché, exigences…">{{ old('offre', $values['offre'] ?? '') }}</textarea>
                        <p class="mt-1 text-sm text-gray-600">La lettre reprend les exigences de l'offre et montre comment le candidat y répond, avec son vrai parcours.</p>
                    </div>
                </div>

                <div class="mb-3 rounded-lg border border-indigo-200 bg-indigo-50 p-4">
                    <div class="flex flex-wrap items-center gap-3">
                        <button type="button" id="bouton-rediger" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-2 px-4 rounded-lg disabled:opacity-60"
                                data-url="{{ route('letter.rediger') }}" data-client="{{ $client->id }}">
                            Rédiger la lettre à partir du CV
                        </button>
                        <span id="etat-redaction" class="text-sm text-indigo-900">
                            {{ $iaDisponible ? 'Rédaction par l\'IA, à partir du CV choisi, du poste et de l\'offre.' : 'Brouillon construit à partir du CV choisi (IA non configurée).' }}
                        </span>
                    </div>
                    <p class="mt-2 text-xs text-indigo-900">Rien n'est inventé : la lettre n'utilise que les informations du CV. Relisez-la toujours avant d'enregistrer.</p>
                </div>

                <div>
                    <label for="corps" class="block text-gray-700 font-bold mb-1">Texte de la lettre</label>
                    <textarea id="corps" name="corps" rows="16" class="w-full px-3 py-2 border rounded-lg" required placeholder="Cliquez sur « Rédiger la lettre à partir du CV », puis relisez et ajustez.">{{ old('corps', $values['corps']) }}</textarea>
                    <p class="mt-1 text-sm text-gray-600">Commencez par la formule d'appel (« Madame, Monsieur, ») et terminez par la formule de politesse. L'en-tête, la date, l'objet et la signature sont ajoutés par la mise en page.</p>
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
                <p><strong>Personnalisez :</strong> collez l'offre d'emploi : la lettre reprendra ce que l'employeur demande.</p>
                <p><strong>Mettez en avant vos réussites :</strong> donnez des exemples concrets, chiffrés si possible.</p>
                <p><strong>Relisez-vous :</strong> une faute d'orthographe peut coûter cher.</p>
            </div>
        </aside>
    </div>
    <script>
        (function () {
            const bouton = document.getElementById('bouton-rediger');
            const etat = document.getElementById('etat-redaction');
            const corps = document.getElementById('corps');
            if (!bouton) return;

            bouton.addEventListener('click', async function () {
                const valeur = (id) => (document.getElementById(id)?.value || '').trim();
                if (!valeur('poste') || !valeur('entreprise')) {
                    etat.textContent = 'Indiquez d\'abord le poste visé et l\'entreprise.';
                    return;
                }
                if (corps.value.trim() !== '' && !confirm('Remplacer le texte actuel de la lettre ?')) return;

                bouton.disabled = true;
                const ancien = bouton.textContent;
                bouton.textContent = 'Rédaction en cours…';
                etat.textContent = 'Patientez quelques secondes.';

                try {
                    const reponse = await fetch(bouton.dataset.url, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                        body: JSON.stringify({
                            client_id: bouton.dataset.client,
                            cv_id: valeur('cv_id') || null,
                            poste: valeur('poste'),
                            entreprise: valeur('entreprise'),
                            destinataire: valeur('destinataire'),
                            offre: valeur('offre'),
                        }),
                    });
                    const donnees = await reponse.json();
                    if (!reponse.ok) {
                        etat.textContent = donnees.message || 'La rédaction a échoué. Réessayez.';
                        return;
                    }
                    corps.value = donnees.corps;
                    etat.textContent = donnees.source === 'ia'
                        ? 'Lettre rédigée. Relisez-la et ajustez avant d\'enregistrer.'
                        : (donnees.message || 'Brouillon prêt : relisez-le et complétez-le.');
                } catch (e) {
                    etat.textContent = 'Pas de réponse : vérifiez la connexion internet et réessayez.';
                } finally {
                    bouton.disabled = false;
                    bouton.textContent = ancien;
                }
            });
        })();
    </script>
@endsection
