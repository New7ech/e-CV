@extends('layouts.app')

@section('title', $cv ? 'Modifier le CV' : 'Créer un CV')

@push('head')
    <script src="https://unpkg.com/alpinejs@3" defer></script>
@endpush

@php
    $liste = function (string $name, array $fromDb, array $vide) {
        $rows = old($name, $fromDb);
        return count($rows ?? []) ? array_values($rows) : [$vide];
    };
    $etat = [
        'prenom' => old('prenom', $values['prenom']),
        'nom' => old('nom', $values['nom']),
        'email' => old('email', $values['email']),
        'telephone' => old('telephone', $values['telephone']),
        'adresse' => old('adresse', $values['adresse']),
        'titre' => old('titre', $values['titre'] ?? ''),
        'objectif' => old('objectif', $values['objectif']),
        'photoPreview' => null,
        'experiences' => $liste('experiences', $values['experiences'], ['poste' => '', 'entreprise' => '', 'periode' => '', 'description' => '']),
        'educations' => $liste('educations', $values['educations'], ['diplome' => '', 'etablissement' => '', 'dates' => '']),
        'skills' => $liste('skills', $values['skills'], ['nom' => '', 'niveau' => '']),
        // Rubriques cochées et contenu des rubriques facultatives (stages, certifications…).
        'actives' => array_values(old('actives', old('rubriques_choisies') ? [] : ($values['actives'] ?? array_keys(\App\Support\CvRubriques::HABITUELLES)))),
        'rubriques' => (function () use ($values) {
            $saisies = old('rubriques', $values['rubriques'] ?? []);
            $r = [];
            foreach (array_keys(\App\Support\CvRubriques::LISTES) as $cle) {
                $r[$cle] = array_values($saisies[$cle] ?? []) ?: [['titre' => '', 'lieu' => '', 'date' => '', 'details' => '']];
            }
            $r['infos'] = array_merge(array_fill_keys(array_keys(\App\Support\CvRubriques::INFOS), ''), (array) ($saisies['infos'] ?? []));
            $r['logiciels'] = (string) ($saisies['logiciels'] ?? '');
            $r['qualites'] = (string) ($saisies['qualites'] ?? '');

            return $r;
        })(),
    ];
@endphp

@section('content')
    <div x-data="@js($etat)" class="grid grid-cols-1 xl:grid-cols-2 gap-8">
        <div>
            <header class="mb-6">
                <h1 class="text-3xl font-bold text-gray-800">{{ $cv ? 'Modifier le CV' : 'Créer un CV' }}</h1>
                <p class="mt-2 text-gray-600">
                    @if ($cv)
                        Vos changements remplacent la version actuelle.
                    @else
                        Les informations de la fiche sont déjà reprises : complétez et vérifiez.
                    @endif
                </p>
            </header>

            @if (auth()->user()->isStaff())
                <div class="mb-6 rounded-lg bg-blue-50 text-blue-900 px-4 py-3">
                    CV pour le client <strong>{{ $client->nom }}</strong>{{ $client->telephone ? ' ('.$client->telephone.')' : '' }}
                </div>
            @elseif ($cv)
                <div class="mb-6 rounded-lg bg-amber-50 text-amber-900 px-4 py-3">
                    Il vous reste {{ $cv->clientEditsRemaining() }} modification(s) sur {{ \App\Models\Cv::CLIENT_EDIT_LIMIT }} pour ce CV. Enregistrer compte pour une modification.
                </div>
            @endif

            @include('partials.errors')

            <form action="{{ $action }}" method="POST" enctype="multipart/form-data" id="cv-form">
                @csrf
                @if ($cv)
                    @method('PUT')
                @endif
                @if ($demande && ! $cv)
                    <input type="hidden" name="demande" value="{{ $demande->id }}">
                @elseif (! $cv && auth()->user()->isStaff())
                    <input type="hidden" name="client_id" value="{{ $client->id }}">
                @endif

                <section class="mb-8 bg-white rounded-lg shadow-lg p-6">
                    <h2 class="text-2xl font-bold border-b pb-2 mb-4">Modèle</h2>
                    <select name="modele_id" class="w-full px-4 py-2 border rounded-lg">
                        @foreach ($modeles as $modele)
                            <option value="{{ $modele->id }}" @selected((int) old('modele_id', $modeleId) === $modele->id)>{{ $modele->nom }}</option>
                        @endforeach
                    </select>
                    <p class="mt-2 text-sm text-gray-600"><a href="{{ route('modeles.index') }}" target="_blank" class="text-blue-600 hover:underline">Voir les modèles en aperçu</a></p>
                </section>

                @include('cv.rubriques', ['partie' => 'choix'])

                <section class="mb-8 bg-white rounded-lg shadow-lg p-6">
                    <h2 class="text-2xl font-bold border-b pb-2 mb-4">Identité et coordonnées</h2>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label for="prenom" class="block text-gray-700 font-bold mb-1">Prénom</label>
                            <input type="text" id="prenom" name="prenom" class="w-full px-3 py-2 border rounded-lg" x-model="prenom" required>
                        </div>
                        <div>
                            <label for="nom" class="block text-gray-700 font-bold mb-1">Nom</label>
                            <input type="text" id="nom" name="nom" class="w-full px-3 py-2 border rounded-lg" x-model="nom" required>
                        </div>
                        <div class="md:col-span-2">
                            <label for="titre" class="block text-gray-700 font-bold mb-1">Poste recherché ou métier</label>
                            <input type="text" id="titre" name="titre" maxlength="120" class="w-full px-3 py-2 border rounded-lg" x-model="titre" placeholder="Assistante comptable">
                        </div>
                        <div>
                            <label for="email" class="block text-gray-700 font-bold mb-1">E-mail</label>
                            <input type="email" id="email" name="email" class="w-full px-3 py-2 border rounded-lg" x-model="email" required>
                        </div>
                        <div>
                            <label for="telephone" class="block text-gray-700 font-bold mb-1">Téléphone</label>
                            <input type="tel" id="telephone" name="telephone" class="w-full px-3 py-2 border rounded-lg" x-model="telephone">
                        </div>
                        <div class="md:col-span-2">
                            <label for="adresse" class="block text-gray-700 font-bold mb-1">Adresse</label>
                            <input type="text" id="adresse" name="adresse" class="w-full px-3 py-2 border rounded-lg" x-model="adresse">
                        </div>
                        <div class="md:col-span-2">
                            <label for="photo" class="block text-gray-700 font-bold mb-1">Photo</label>
                            <input type="file" id="photo" name="photo" accept="image/*" class="w-full" @change="photoPreview = $event.target.files[0] ? URL.createObjectURL($event.target.files[0]) : null">
                            @if ($cv?->photo)
                                <p class="mt-2 text-sm text-gray-600">Une photo est déjà enregistrée ; elle est gardée si vous n'en choisissez pas d'autre.</p>
                                <label class="mt-1 inline-flex items-center gap-2 text-sm"><input type="checkbox" name="retirer_photo" value="1"> Retirer la photo</label>
                            @endif
                        </div>
                        <div class="md:col-span-2" data-aide-bloc x-show="actives.includes('profil')" x-cloak>
                            <label for="objectif" class="block text-gray-700 font-bold mb-1">Objectif / résumé</label>
                            <textarea id="objectif" name="objectif" rows="4" class="w-full px-3 py-2 border rounded-lg" x-model="objectif"></textarea>
                            @include('partials.aide-bouton', ['aide' => 'profil', 'libelle' => 'Proposer un profil'])
                            <p class="mt-1 text-sm text-gray-600">Écrit à partir du métier, des expériences, des formations et des compétences : remplissez-les d'abord.</p>
                        </div>
                        <div x-show="actives.includes('langues')" x-cloak>
                            <label for="langues" class="block text-gray-700 font-bold mb-1">Langues</label>
                            <textarea id="langues" name="langues" rows="3" class="w-full px-3 py-2 border rounded-lg" placeholder="Français : courant&#10;Anglais : intermédiaire&#10;Mooré : langue maternelle">{{ old('langues', $values['langues'] ?? '') }}</textarea>
                            <p class="mt-1 text-sm text-gray-600">Une langue par ligne, sous la forme « Langue : niveau ».</p>
                        </div>
                        <div x-show="actives.includes('interets')" x-cloak>
                            <label for="interets" class="block text-gray-700 font-bold mb-1">Centres d'intérêt</label>
                            <textarea id="interets" name="interets" rows="3" class="w-full px-3 py-2 border rounded-lg" placeholder="Lecture&#10;Football">{{ old('interets', $values['interets'] ?? '') }}</textarea>
                            <p class="mt-1 text-sm text-gray-600">Un par ligne.</p>
                        </div>
                    </div>
                </section>

                @include('partials.parcours-fields', ['choixRubriques' => true])

                @include('cv.rubriques', ['partie' => 'champs'])

                @unless ($cv)
                    <label class="mb-6 flex items-start gap-3">
                        <input type="checkbox" name="garder_dans_fiche" value="1" class="mt-1" @checked(old('garder_dans_fiche', $ficheVide))>
                        <span>
                            <span class="font-semibold">Garder ces informations dans la fiche</span>
                            <span class="block text-sm text-gray-600">Complète seulement ce qui est vide dans la fiche, sans rien écraser.</span>
                        </span>
                    </label>
                @endunless

                <div class="text-center mt-4">
                    <button type="submit" class="bg-green-600 hover:bg-green-700 text-white font-bold py-3 px-6 rounded-lg text-xl">
                        {{ $cv ? 'Enregistrer les modifications' : 'Enregistrer le CV' }}
                    </button>
                </div>
            </form>
        </div>

        <aside class="bg-white rounded-lg shadow-lg p-8 xl:sticky xl:top-4 self-start">
            <h2 class="text-sm uppercase tracking-wide text-gray-400 mb-6">Aperçu du contenu</h2>
            <header class="text-center mb-6">
                <img x-show="photoPreview" :src="photoPreview" class="w-32 h-32 rounded-full object-cover mx-auto mb-4" alt="">
                <h1 class="text-3xl font-bold" x-text="prenom + ' ' + nom"></h1>
                <p class="text-lg text-gray-700" x-show="titre" x-text="titre"></p>
                <p class="text-gray-600" x-text="[email, telephone, adresse].filter(Boolean).join(' | ')"></p>
            </header>

            <section class="mb-6" x-show="objectif && actives.includes('profil')">
                <h3 class="text-xl font-bold border-b-2 border-gray-300 pb-1 mb-2">Objectif</h3>
                <p x-text="objectif"></p>
            </section>

            <section class="mb-6" x-show="actives.includes('experiences') && experiences.some(e => e.poste || e.entreprise)">
                <h3 class="text-xl font-bold border-b-2 border-gray-300 pb-1 mb-2">Expériences professionnelles</h3>
                <template x-for="(exp, i) in experiences" :key="'e' + i">
                    <div class="mb-3">
                        <div class="flex justify-between gap-4">
                            <h4 class="font-semibold" x-text="exp.poste"></h4>
                            <p class="text-gray-600" x-text="exp.periode"></p>
                        </div>
                        <p class="text-gray-700" x-text="exp.entreprise"></p>
                        <p class="mt-1 whitespace-pre-line" x-text="exp.description"></p>
                    </div>
                </template>
            </section>

            <section class="mb-6" x-show="actives.includes('formation') && educations.some(e => e.diplome || e.etablissement)">
                <h3 class="text-xl font-bold border-b-2 border-gray-300 pb-1 mb-2">Formation</h3>
                <template x-for="(edu, i) in educations" :key="'f' + i">
                    <div class="mb-3">
                        <div class="flex justify-between gap-4">
                            <h4 class="font-semibold" x-text="edu.diplome"></h4>
                            <p class="text-gray-600" x-text="edu.dates"></p>
                        </div>
                        <p class="text-gray-700" x-text="edu.etablissement"></p>
                    </div>
                </template>
            </section>

            @foreach (\App\Support\CvRubriques::LISTES as $cle => $rubrique)
                <section class="mb-6" x-show="actives.includes('{{ $cle }}') && rubriques.{{ $cle }}.some(e => e.titre)">
                    <h3 class="text-xl font-bold border-b-2 border-gray-300 pb-1 mb-2">{{ $rubrique['titre'] }}</h3>
                    <template x-for="(el, i) in rubriques.{{ $cle }}" :key="'p{{ $cle }}' + i">
                        <div class="mb-2" x-show="el.titre">
                            <div class="flex justify-between gap-4">
                                <h4 class="font-semibold" x-text="el.titre"></h4>
                                <p class="text-gray-600" x-text="el.date"></p>
                            </div>
                            <p class="text-gray-700" x-text="el.lieu"></p>
                            <p class="mt-1 whitespace-pre-line" x-text="el.details"></p>
                        </div>
                    </template>
                </section>
            @endforeach

            <section x-show="actives.includes('competences') && skills.some(s => s.nom)">
                <h3 class="text-xl font-bold border-b-2 border-gray-300 pb-1 mb-2">Compétences</h3>
                <div class="flex flex-wrap gap-2">
                    <template x-for="(skill, i) in skills" :key="'c' + i">
                        <span x-show="skill.nom" class="bg-gray-200 rounded-full px-3 py-1 text-sm"><span x-text="skill.nom"></span><span x-show="skill.niveau" x-text="' : ' + skill.niveau"></span></span>
                    </template>
                </div>
            </section>
            <p class="mt-8 text-xs text-gray-400">La mise en page finale est celle du modèle choisi, visible dans le PDF.</p>
        </aside>
    </div>
    @include('partials.aide-redaction', ['civilite' => $client?->civilite])
@endsection
