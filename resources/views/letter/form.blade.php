@extends('layouts.app')

@section('title', $lettre ? 'Modifier la lettre' : 'Nouvelle lettre')

@push('head')
    <script src="https://unpkg.com/alpinejs@3" defer></script>
@endpush

@section('content')
    <header class="mb-6">
        <h1 class="text-3xl font-bold text-gray-800">{{ $lettre ? 'Modifier la lettre' : 'Nouvelle lettre' }}</h1>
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

                @php
                    $types = \App\Support\LettreTypes::class;
                    $typeChoisi = old('type', $values['type'] ?? $types::DEFAUT);
                    $infos = old('infos', $values['infos'] ?? []);
                    $exemplesObjet = collect($types::TYPES)->map(fn ($t, $cle) => \App\Ia\LettreRedaction::objetPar($cle, $t['poste'] ? 'comptable' : '', array_map(fn ($c) => $c[1], $t['champs'])))->all();
                    $etat = [
                        'type' => $typeChoisi,
                        'types' => $types::pourFormulaire(),
                        'exemples' => $exemplesObjet,
                        'actives' => array_values(old('actives', old('rubriques_choisies') ? [] : ($values['actives'] ?? $types::cocheesParDefaut($typeChoisi)))),
                    ];
                @endphp
                <div x-data="@js($etat)" x-init="$watch('type', t => actives = [...types[t].cochees])">
                <input type="hidden" name="rubriques_choisies" value="1">

                <div class="mb-6">
                    <label for="type" class="block text-gray-700 font-bold mb-1">Type de lettre</label>
                    <select id="type" name="type" x-model="type" class="w-full px-3 py-2 border rounded-lg">
                        @foreach ($types::TYPES as $cle => $t)
                            <option value="{{ $cle }}" @selected($typeChoisi === $cle)>{{ $t['nom'] }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1 text-sm text-gray-600">Le type change les champs à remplir, l'objet proposé et le brouillon. Toutes les mises en page servent à tous les types.</p>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-6">
                    <div>
                        <label for="modele_id" class="block text-gray-700 font-bold mb-1">Mise en page</label>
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
                </div>

                <h2 class="text-xl font-bold border-b pb-2 mb-4">Expéditeur</h2>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-6">
                    <div>
                        <label for="nom_complet" class="block text-gray-700 font-bold mb-1">Nom complet</label>
                        <input type="text" id="nom_complet" name="nom_complet" value="{{ old('nom_complet', $values['nom_complet']) }}" class="w-full px-3 py-2 border rounded-lg" required>
                    </div>
                    <div x-show="actives.includes('qualite')" x-cloak>
                        <label for="info_qualite" class="block text-gray-700 font-bold mb-1">Qualité (sous le nom)</label>
                        <input type="text" id="info_qualite" name="infos[qualite]" value="{{ $infos['qualite'] ?? '' }}" class="w-full px-3 py-2 border rounded-lg" :placeholder="types[type].qualite">
                    </div>
                    <div x-show="actives.includes('coordonnees')" x-cloak>
                        <label for="email" class="block text-gray-700 font-bold mb-1">E-mail</label>
                        <input type="email" id="email" name="email" value="{{ old('email', $values['email']) }}" class="w-full px-3 py-2 border rounded-lg">
                    </div>
                    <div x-show="actives.includes('coordonnees')" x-cloak>
                        <label for="telephone" class="block text-gray-700 font-bold mb-1">Téléphone</label>
                        <input type="tel" id="telephone" name="telephone" value="{{ old('telephone', $values['telephone']) }}" class="w-full px-3 py-2 border rounded-lg">
                    </div>
                    <div x-show="actives.includes('coordonnees')" x-cloak>
                        <label for="adresse" class="block text-gray-700 font-bold mb-1">Adresse</label>
                        <input type="text" id="adresse" name="adresse" value="{{ old('adresse', $values['adresse']) }}" class="w-full px-3 py-2 border rounded-lg">
                    </div>
                    <div x-show="actives.includes('lieu_date')" x-cloak>
                        <label for="ville" class="block text-gray-700 font-bold mb-1">Ville (pour la date)</label>
                        <input type="text" id="ville" name="ville" value="{{ old('ville', $values['ville']) }}" class="w-full px-3 py-2 border rounded-lg" placeholder="Ouagadougou">
                    </div>
                </div>

                <h2 class="text-xl font-bold border-b pb-2 mb-4">Destinataire et objet</h2>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-6">
                    <div>
                        <label for="entreprise" class="block text-gray-700 font-bold mb-1" x-text="types[type].structure">Entreprise ou structure</label>
                        <input type="text" id="entreprise" name="entreprise" value="{{ old('entreprise', $values['entreprise']) }}" class="w-full px-3 py-2 border rounded-lg" required>
                    </div>
                    <div x-show="types[type].poste" x-cloak>
                        <label for="poste" class="block text-gray-700 font-bold mb-1" x-text="types[type].poste ? types[type].poste[0] + (types[type].poste[1] ? '' : ' (facultatif)') : ''">Poste visé</label>
                        <input type="text" id="poste" name="poste" value="{{ old('poste', $values['poste']) }}" class="w-full px-3 py-2 border rounded-lg" :required="!!(types[type].poste && types[type].poste[1])" :disabled="!types[type].poste">
                    </div>
                    <div class="md:col-span-2">
                        <label for="destinataire" class="block text-gray-700 font-bold mb-1">Destinataire (facultatif)</label>
                        <input type="text" id="destinataire" name="destinataire" value="{{ old('destinataire', $values['destinataire']) }}" class="w-full px-3 py-2 border rounded-lg" placeholder="Monsieur le Directeur des Ressources Humaines">
                        <p class="mt-1 text-sm text-gray-600">S'il commence par « Monsieur » ou « Madame », la lettre s'adresse à lui directement (« Monsieur le Directeur, »).</p>
                    </div>

                    {{-- Champs propres à chaque type ; ceux des autres types sont désactivés, donc pas envoyés. --}}
                    @foreach ($types::TYPES as $cle => $t)
                        @foreach ($t['champs'] as $champ => [$libelle, $exemple])
                            <div x-show="type === '{{ $cle }}'" x-cloak>
                                <label for="info_{{ $cle }}_{{ $champ }}" class="block text-gray-700 font-bold mb-1">{{ $libelle }}</label>
                                <input type="text" id="info_{{ $cle }}_{{ $champ }}" name="infos[{{ $champ }}]" value="{{ $typeChoisi === $cle ? ($infos[$champ] ?? '') : '' }}" placeholder="{{ $exemple }}"
                                       class="w-full px-3 py-2 border rounded-lg" :disabled="type !== '{{ $cle }}'" maxlength="500">
                            </div>
                        @endforeach
                    @endforeach

                    <div class="md:col-span-2" x-show="actives.includes('objet')" x-cloak>
                        <label for="objet" class="block text-gray-700 font-bold mb-1">Objet <span class="font-normal text-gray-600" x-show="type !== 'autre'">(facultatif)</span></label>
                        <input type="text" id="objet" name="objet" value="{{ old('objet', $values['objet'] ?? '') }}" maxlength="255" class="w-full px-3 py-2 border rounded-lg"
                               :required="type === 'autre'" :placeholder="type === 'autre' ? 'Demande d’attestation de travail' : 'Laissé vide : objet proposé, par exemple « ' + exemples[type] + ' »'">
                    </div>
                    <div class="md:col-span-2" x-show="type === 'candidature' || type === 'spontanee'" x-cloak>
                        <label for="offre" class="block text-gray-700 font-bold mb-1">Texte de l'offre d'emploi (conseillé)</label>
                        <textarea id="offre" name="offre" rows="5" class="w-full px-3 py-2 border rounded-lg" placeholder="Collez ici l'annonce : missions, profil recherché, exigences…">{{ old('offre', $values['offre'] ?? '') }}</textarea>
                        <p class="mt-1 text-sm text-gray-600">La lettre reprend les exigences de l'offre et montre comment le candidat y répond, avec son vrai parcours.</p>
                    </div>
                </div>

                <h2 class="text-xl font-bold border-b pb-2 mb-2">Rubriques à afficher</h2>
                <p class="text-sm text-gray-600 mb-3">Cochez ce qui doit paraître sur la lettre. Une rubrique décochée n'y paraît pas, même remplie.</p>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-1 mb-4">
                    @foreach ($types::RUBRIQUES as $cle => $titre)
                        <label class="inline-flex items-center gap-2"><input type="checkbox" name="actives[]" value="{{ $cle }}" x-model="actives"> {{ $titre }}</label>
                    @endforeach
                </div>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
                    <div x-show="actives.includes('references')" x-cloak>
                        <label for="info_references" class="block text-gray-700 font-bold mb-1">Références</label>
                        <textarea id="info_references" name="infos[references]" rows="3" class="w-full px-3 py-2 border rounded-lg" placeholder="V/Réf. : avis de recrutement n° 2026-015&#10;N/Réf. : 012/AJDK/P">{{ $infos['references'] ?? '' }}</textarea>
                        <p class="mt-1 text-xs text-gray-600">Une par ligne.</p>
                    </div>
                    <div x-show="actives.includes('pieces')" x-cloak>
                        <label for="info_pieces" class="block text-gray-700 font-bold mb-1">Pièces jointes</label>
                        <textarea id="info_pieces" name="infos[pieces]" rows="3" class="w-full px-3 py-2 border rounded-lg" placeholder="Curriculum vitae&#10;Copie du diplôme">{{ $infos['pieces'] ?? '' }}</textarea>
                        <p class="mt-1 text-xs text-gray-600">Une par ligne. Vide avec un CV joint : « Curriculum vitae ».</p>
                    </div>
                    <div x-show="actives.includes('copie')" x-cloak>
                        <label for="info_copie" class="block text-gray-700 font-bold mb-1">Copie à</label>
                        <textarea id="info_copie" name="infos[copie]" rows="3" class="w-full px-3 py-2 border rounded-lg" placeholder="Monsieur le Directeur Régional&#10;Intéressé(e)">{{ $infos['copie'] ?? '' }}</textarea>
                        <p class="mt-1 text-xs text-gray-600">Un destinataire par ligne.</p>
                    </div>
                </div>
                </div>

                <div class="mb-3 rounded-lg border border-indigo-200 bg-indigo-50 p-4">
                    <div class="flex flex-wrap items-center gap-3">
                        <button type="button" id="bouton-rediger" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-2 px-4 rounded-lg disabled:opacity-60"
                                data-url="{{ route('letter.rediger') }}" data-client="{{ $client->id }}">
                            Rédiger la lettre
                        </button>
                        <span id="etat-redaction" class="text-sm text-indigo-900">
                            {{ $iaDisponible ? 'Rédaction par l\'IA, selon le type de lettre, les champs remplis et le CV choisi.' : 'Brouillon construit selon le type de lettre et le CV choisi (IA non configurée).' }}
                        </span>
                    </div>
                    <p class="mt-2 text-xs text-indigo-900">Rien n'est inventé : la lettre n'utilise que les champs remplis et le CV. Relisez-la toujours avant d'enregistrer.</p>
                </div>

                <div>
                    <label for="corps" class="block text-gray-700 font-bold mb-1">Texte de la lettre</label>
                    <textarea id="corps" name="corps" rows="16" class="w-full px-3 py-2 border rounded-lg" required placeholder="Cliquez sur « Rédiger la lettre », puis relisez et ajustez.">{{ old('corps', $values['corps']) }}</textarea>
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
                const type = valeur('type');
                const posteRequis = type === 'candidature';
                if (!valeur('entreprise') || (posteRequis && !valeur('poste'))) {
                    etat.textContent = posteRequis ? 'Indiquez d\'abord le poste visé et l\'entreprise.' : 'Indiquez d\'abord la structure à qui vous écrivez.';
                    return;
                }
                if (type === 'autre' && !valeur('objet')) {
                    etat.textContent = 'Indiquez d\'abord l\'objet de la lettre.';
                    return;
                }
                // Les champs du type choisi (les autres sont désactivés).
                const infos = {};
                document.querySelectorAll('input[name^="infos["]:not(:disabled), textarea[name^="infos["]').forEach((champ) => {
                    infos[champ.name.slice(6, -1)] = champ.value.trim();
                });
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
                            type: type,
                            objet: valeur('objet'),
                            infos: infos,
                            poste: document.getElementById('poste').disabled ? '' : valeur('poste'),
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
