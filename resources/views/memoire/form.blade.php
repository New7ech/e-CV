@extends('layouts.app')

@section('title', $memoire ? 'Modifier le mémoire' : 'Mémoire')

@section('content')
    @php
        $field = fn (string $name) => old($name, $values[$name] ?? '');
        $modeleChoisi = $modeles->firstWhere('id', (int) old('modele_id', $values['modele_id'])) ?? $modeles->first();
        $jury = old('jury', $values['jury']);
        $input = 'w-full px-3 py-2 border rounded-lg';
        $label = 'block text-gray-700 font-bold mb-1';
    @endphp

    <header class="mb-6">
        <h1 class="text-3xl font-bold text-gray-800">{{ $memoire ? 'Modifier le mémoire' : 'Mémoire de soutenance' }}</h1>
        <p class="mt-2 text-gray-600">Renseignez la page de garde et le plan des chapitres. Le fichier Word sort au format du modèle choisi (police, marges, interligne, numérotation), prêt à compléter.</p>
    </header>

    @if (auth()->user()->isStaff())
        <div class="mb-6 rounded-lg bg-blue-50 text-blue-900 px-4 py-3">Mémoire pour le client <strong>{{ $client->nom }}</strong></div>
    @elseif ($memoire)
        <div class="mb-6 rounded-lg bg-amber-50 text-amber-900 px-4 py-3">
            Il vous reste {{ $memoire->clientEditsRemaining() }} modification(s) sur {{ \App\Models\Memoire::CLIENT_EDIT_LIMIT }} pour ce mémoire.
        </div>
    @endif

    @include('partials.errors')

    <div class="flex flex-col lg:flex-row gap-8">
        <main class="lg:w-2/3 w-full bg-white rounded-lg shadow-lg p-8">
            <form action="{{ $action }}" method="POST" class="space-y-8">
                @csrf
                @if ($memoire)
                    @method('PUT')
                @endif
                @if ($demande && ! $memoire)
                    <input type="hidden" name="demande" value="{{ $demande->id }}">
                @elseif (! $memoire && auth()->user()->isStaff())
                    <input type="hidden" name="client_id" value="{{ $client->id }}">
                @endif

                <section class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <h2 class="md:col-span-2 text-xl font-bold border-b pb-2">Établissement</h2>
                    <div class="md:col-span-2">
                        <label for="modele_id" class="{{ $label }}">Modèle de mémoire</label>
                        <select id="modele_id" name="modele_id" class="{{ $input }}" required>
                            @foreach ($modeles as $modele)
                                <option value="{{ $modele->id }}" @selected($modeleChoisi?->id === $modele->id)>{{ $modele->nom }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="md:col-span-2">
                        <label for="ufr" class="{{ $label }}">UFR, institut ou école</label>
                        <input type="text" id="ufr" name="ufr" value="{{ $field('ufr') }}" class="{{ $input }}" placeholder="Unité de Formation et de Recherche en Sciences Humaines (UFR/SH)">
                    </div>
                    <div>
                        <label for="departement" class="{{ $label }}">Département</label>
                        <input type="text" id="departement" name="departement" value="{{ $field('departement') }}" class="{{ $input }}" placeholder="Histoire et Archéologie">
                    </div>
                    <div>
                        <label for="numero_ordre" class="{{ $label }}">N° d'ordre (facultatif)</label>
                        <input type="text" id="numero_ordre" name="numero_ordre" value="{{ $field('numero_ordre') }}" class="{{ $input }}">
                    </div>
                    <div>
                        <label for="diplome" class="{{ $label }}">Diplôme</label>
                        <input type="text" id="diplome" name="diplome" value="{{ $field('diplome') }}" class="{{ $input }}" required list="diplomes">
                        <datalist id="diplomes">
                            <option value="Mémoire de Master">
                            <option value="Mémoire de Master professionnel">
                            <option value="Mémoire de fin de cycle">
                            <option value="Mémoire de Licence">
                        </datalist>
                    </div>
                    <div>
                        <label for="annee_academique" class="{{ $label }}">Année académique</label>
                        <input type="text" id="annee_academique" name="annee_academique" value="{{ $field('annee_academique') }}" class="{{ $input }}" required placeholder="2025-2026">
                    </div>
                    <div>
                        <label for="filiere" class="{{ $label }}">Option ou filière</label>
                        <input type="text" id="filiere" name="filiere" value="{{ $field('filiere') }}" class="{{ $input }}">
                    </div>
                    <div>
                        <label for="specialite" class="{{ $label }}">Spécialité (facultatif)</label>
                        <input type="text" id="specialite" name="specialite" value="{{ $field('specialite') }}" class="{{ $input }}">
                    </div>
                </section>

                <section class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <h2 class="md:col-span-2 text-xl font-bold border-b pb-2">Sujet et auteur</h2>
                    <div class="md:col-span-2">
                        <label for="titre" class="{{ $label }}">Titre du mémoire</label>
                        <textarea id="titre" name="titre" rows="2" class="{{ $input }}" required>{{ $field('titre') }}</textarea>
                    </div>
                    <div class="md:col-span-2">
                        <label for="sous_titre" class="{{ $label }}">Sous-titre (facultatif)</label>
                        <input type="text" id="sous_titre" name="sous_titre" value="{{ $field('sous_titre') }}" class="{{ $input }}">
                    </div>
                    <div>
                        <label for="auteur" class="{{ $label }}">Présenté par</label>
                        <input type="text" id="auteur" name="auteur" value="{{ $field('auteur') }}" class="{{ $input }}" required>
                        <p class="mt-1 text-sm text-gray-500">Repris de la fiche : NOM puis prénom(s).</p>
                    </div>
                    <div>
                        <label for="date_soutenance" class="{{ $label }}">Date de soutenance (facultatif)</label>
                        <input type="date" id="date_soutenance" name="date_soutenance" value="{{ $field('date_soutenance') }}" class="{{ $input }}">
                    </div>
                </section>

                <section class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <h2 class="md:col-span-2 text-xl font-bold border-b pb-2">Direction et encadrement</h2>
                    @foreach (['directeur' => 'Directeur de mémoire', 'codirecteur' => 'Codirecteur (facultatif)', 'encadreur' => 'Encadreur ou maître de stage (facultatif)'] as $role => $libelle)
                        <div>
                            <label for="{{ $role }}" class="{{ $label }}">{{ $libelle }}</label>
                            <input type="text" id="{{ $role }}" name="{{ $role }}" value="{{ $field($role) }}" class="{{ $input }}" placeholder="Pr Prénom NOM">
                        </div>
                        <div>
                            <label for="{{ $role }}_grade" class="{{ $label }}">Grade ou fonction</label>
                            <input type="text" id="{{ $role }}_grade" name="{{ $role }}_grade" value="{{ $field($role.'_grade') }}" class="{{ $input }}" placeholder="Maître de Conférences">
                        </div>
                    @endforeach
                </section>

                <section>
                    <h2 class="text-xl font-bold border-b pb-2 mb-4">Jury (facultatif)</h2>
                    <div class="space-y-2">
                        @for ($i = 0; $i < 5; $i++)
                            <div class="grid grid-cols-1 md:grid-cols-[10rem_1fr_1fr] gap-2">
                                <select name="jury[{{ $i }}][role]" class="{{ $input }}" aria-label="Rôle du membre {{ $i + 1 }}">
                                    <option value=""></option>
                                    @foreach (\App\Models\Memoire::ROLES_JURY as $roleJury)
                                        <option value="{{ $roleJury }}" @selected(($jury[$i]['role'] ?? '') === $roleJury)>{{ $roleJury }}</option>
                                    @endforeach
                                </select>
                                <input type="text" name="jury[{{ $i }}][nom]" value="{{ $jury[$i]['nom'] ?? '' }}" class="{{ $input }}" placeholder="Nom" aria-label="Nom du membre {{ $i + 1 }}">
                                <input type="text" name="jury[{{ $i }}][grade]" value="{{ $jury[$i]['grade'] ?? '' }}" class="{{ $input }}" placeholder="Grade, établissement" aria-label="Grade du membre {{ $i + 1 }}">
                            </div>
                        @endfor
                    </div>
                </section>

                <section>
                    <h2 class="text-xl font-bold border-b pb-2 mb-4">Plan des chapitres</h2>
                    @if ($memoire && $memoire->redactionCommencee())
                        <p class="text-gray-700">La rédaction a commencé : les chapitres s'ajoutent, se renomment et se déplacent dans la page <a href="{{ route('memoire.redaction', $memoire) }}" class="text-blue-600 underline">Rédaction</a>.</p>
                    @else
                        <p class="text-sm text-gray-600 mb-2">Un chapitre par ligne. Une ligne qui commence par « - » est une section du chapitre au-dessus. L'introduction, la conclusion, la bibliographie et les annexes sont ajoutées d'office. Ce plan crée les chapitres la première fois que vous ouvrez la rédaction.</p>
                        <textarea id="plan" name="plan" rows="10" class="{{ $input }} font-mono text-sm">{{ $field('plan') }}</textarea>
                    @endif
                </section>

                <div class="text-center">
                    <button type="submit" class="bg-green-600 hover:bg-green-700 text-white font-bold py-3 px-6 rounded-lg text-xl">{{ $memoire ? 'Enregistrer les modifications' : 'Enregistrer le mémoire' }}</button>
                </div>
            </form>
        </main>

        <aside class="lg:w-1/3 w-full space-y-6">
            @if ($memoire)
                <a href="{{ route('memoire.redaction', $memoire) }}" class="block text-center bg-green-600 hover:bg-green-700 text-white font-bold py-3 px-6 rounded-lg">Rédiger les chapitres</a>
                <a href="{{ route('memoire.word', $memoire) }}" class="block text-center bg-gray-800 hover:bg-gray-900 text-white font-bold py-3 px-6 rounded-lg">Télécharger le Word</a>
                <a href="{{ route('memoire.pdf', $memoire) }}" class="block text-center bg-red-700 hover:bg-red-800 text-white font-bold py-3 px-6 rounded-lg">Télécharger le PDF</a>
                <a href="{{ route('memoire.soutenance', $memoire) }}" class="block text-center bg-amber-600 hover:bg-amber-700 text-white font-bold py-3 px-6 rounded-lg" title="Diapositives tirées du mémoire, avec le texte à dire dans les notes">PowerPoint de soutenance</a>
                <a href="{{ route('memoire.bibliographie', $memoire) }}" class="block text-center bg-white border hover:bg-gray-50 text-gray-800 font-bold py-3 px-6 rounded-lg">Bibliographie</a>
            @endif

            <section class="bg-white rounded-lg shadow-lg p-6">
                <h2 class="text-xl font-bold mb-4">Page de garde</h2>
                @if ($modeleChoisi && view()->exists($modeleChoisi->viewName()))
                    @include($modeleChoisi->viewName(), ['p' => array_merge($values, collect(old())->only(array_keys($values))->all()), 'reglages' => $modeleChoisi->reglagesMemoire()])
                    <p class="mt-3 text-sm text-gray-500">Aperçu des informations enregistrées. Le fichier Word reprend la même disposition.</p>
                @else
                    <p class="text-gray-500">Aucun modèle de mémoire disponible.</p>
                @endif
            </section>

            @if ($modeleChoisi)
                @php($r = $modeleChoisi->reglagesMemoire())
                <section class="bg-white rounded-lg shadow-lg p-6 text-sm text-gray-700 space-y-1">
                    <h2 class="text-xl font-bold mb-3">Format du modèle</h2>
                    <p>{{ $r['police'] }} {{ $r['taille_police'] }}, interligne {{ str_replace('.', ',', (string) $r['interligne']) }}</p>
                    <p>Marges : haut {{ $r['marge_haut'] }} cm, bas {{ $r['marge_bas'] }} cm, gauche {{ $r['marge_gauche'] }} cm, droite {{ $r['marge_droite'] }} cm</p>
                    <p>Titres : {{ \App\Models\Modele::NUMEROTATIONS[$r['numerotation']] ?? $r['numerotation'] }}</p>
                    <p>Citations : {{ $r['citations'] }}</p>
                </section>
            @endif
        </aside>
    </div>
@endsection
