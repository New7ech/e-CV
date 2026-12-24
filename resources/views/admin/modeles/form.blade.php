@extends('layouts.app')

@section('title', $modele->exists ? 'Modifier le modèle' : 'Ajouter un modèle')

@push('head')
    <script src="https://unpkg.com/alpinejs@3" defer></script>
@endpush

@section('content')
    <header class="mb-6">
        <h1 class="text-3xl font-bold text-gray-800">{{ $modele->exists ? 'Modifier le modèle « '.$modele->nom.' »' : 'Ajouter un modèle' }}</h1>
    </header>

    @include('partials.errors')

    <form method="POST" enctype="multipart/form-data"
          action="{{ $modele->exists ? route('admin.modeles.update', $modele) : route('admin.modeles.store') }}"
          class="max-w-2xl bg-white rounded-lg shadow-lg p-6 space-y-4"
          x-data="modeleForm({ type: @js(old('type_document', $modele->type_document)), vue: @js(old('vue', $modele->vue)), vues: @js($vues), theme: @js($theme), exemples: @js($exemples) })">
        @csrf
        @if ($modele->exists)
            @method('PUT')
        @endif

        <div>
            <label for="nom" class="block font-bold mb-1">Nom affiché aux clients</label>
            <input id="nom" name="nom" type="text" value="{{ old('nom', $modele->nom) }}" required class="w-full px-3 py-2 border rounded-lg">
        </div>

        <div>
            <label for="type_document" class="block font-bold mb-1">Type de document</label>
            <select id="type_document" name="type_document" x-model="type" class="w-full px-3 py-2 border rounded-lg">
                @foreach ($types as $key => $label)
                    <option value="{{ $key }}">{{ $label }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="vue" class="block font-bold mb-1">Mise en page</label>
            <select id="vue" name="vue" x-model="vue" class="w-full px-3 py-2 border rounded-lg">
                <template x-for="v in (vues[type] || [])" :key="v">
                    <option :value="v" x-text="v === 'reglable' ? 'Réglable (couleurs et structure au choix)' : v" :selected="v === vue"></option>
                </template>
            </select>
            <p class="mt-1 text-sm text-gray-600">Choisissez « Réglable » pour créer un nouveau modèle sans code : vous réglez la structure, les couleurs et le style ci-dessous. Les autres mises en page sont fixes ; plusieurs modèles peuvent les partager avec un autre nom.</p>
        </div>

        @include('admin.modeles.reglable')

        @php($reglages = old('reglages', $modele->exists && $modele->type_document === \App\Models\Modele::TYPE_MEMOIRE ? $modele->reglagesMemoire() : \App\Models\Modele::REGLAGES_MEMOIRE_DEFAUT))
        <fieldset x-show="type === 'memoire'" class="border rounded-lg p-4 space-y-4">
            <legend class="font-bold px-2">Format du mémoire</legend>
            <p class="text-sm text-gray-600">L'en-tête de la page de garde et les règles de présentation de cet établissement ou de cette filière.</p>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                @foreach (['ministere' => 'Ministère', 'universite' => 'Établissement', 'pays' => 'Pays', 'devise' => 'Devise'] as $cle => $libelle)
                    <div class="{{ in_array($cle, ['ministere', 'universite']) ? 'sm:col-span-2' : '' }}">
                        <label for="reglages_{{ $cle }}" class="block font-semibold mb-1">{{ $libelle }}</label>
                        <input id="reglages_{{ $cle }}" name="reglages[{{ $cle }}]" type="text" value="{{ $reglages[$cle] ?? '' }}" class="w-full px-3 py-2 border rounded-lg">
                    </div>
                @endforeach
                <div>
                    <label for="reglages_police" class="block font-semibold mb-1">Police</label>
                    <input id="reglages_police" name="reglages[police]" type="text" value="{{ $reglages['police'] ?? '' }}" class="w-full px-3 py-2 border rounded-lg">
                </div>
                <div>
                    <label for="reglages_taille_police" class="block font-semibold mb-1">Taille (points)</label>
                    <input id="reglages_taille_police" name="reglages[taille_police]" type="number" step="0.5" min="8" max="16" value="{{ $reglages['taille_police'] ?? '' }}" class="w-full px-3 py-2 border rounded-lg">
                </div>
                <div>
                    <label for="reglages_interligne" class="block font-semibold mb-1">Interligne</label>
                    <input id="reglages_interligne" name="reglages[interligne]" type="number" step="0.05" min="1" max="3" value="{{ $reglages['interligne'] ?? '' }}" class="w-full px-3 py-2 border rounded-lg">
                </div>
                <div>
                    <label for="reglages_numerotation" class="block font-semibold mb-1">Numérotation des titres</label>
                    <select id="reglages_numerotation" name="reglages[numerotation]" class="w-full px-3 py-2 border rounded-lg">
                        @foreach (\App\Models\Modele::NUMEROTATIONS as $cle => $libelle)
                            <option value="{{ $cle }}" @selected(($reglages['numerotation'] ?? '') === $cle)>{{ $libelle }}</option>
                        @endforeach
                    </select>
                </div>
                @foreach (['marge_haut' => 'Marge du haut (cm)', 'marge_bas' => 'Marge du bas (cm)', 'marge_gauche' => 'Marge de gauche (cm)', 'marge_droite' => 'Marge de droite (cm)'] as $cle => $libelle)
                    <div>
                        <label for="reglages_{{ $cle }}" class="block font-semibold mb-1">{{ $libelle }}</label>
                        <input id="reglages_{{ $cle }}" name="reglages[{{ $cle }}]" type="number" step="0.1" min="1" max="5" value="{{ $reglages[$cle] ?? '' }}" class="w-full px-3 py-2 border rounded-lg">
                    </div>
                @endforeach
                <div class="sm:col-span-2">
                    <label for="reglages_citations" class="block font-semibold mb-1">Style des citations</label>
                    <input id="reglages_citations" name="reglages[citations]" type="text" value="{{ $reglages['citations'] ?? '' }}" class="w-full px-3 py-2 border rounded-lg" placeholder="APA (7e édition)">
                </div>
            </div>
        </fieldset>

        <div>
            <label for="description" class="block font-bold mb-1">Description</label>
            <textarea id="description" name="description" rows="3" class="w-full px-3 py-2 border rounded-lg">{{ old('description', $modele->description) }}</textarea>
        </div>

        <div>
            <label for="apercu" class="block font-bold mb-1">Image d'aperçu</label>
            @if ($modele->apercuUrl())
                <img src="{{ $modele->apercuUrl() }}" alt="" class="w-32 border rounded mb-2">
            @endif
            <input id="apercu" name="apercu" type="file" accept="image/png,image/jpeg,image/webp" class="w-full">
            <p class="mt-1 text-sm text-gray-600">PNG, JPG ou WebP, 2 Mo au plus. Une image en hauteur (format page) rend le mieux.</p>
            <p x-show="vue === 'reglable' && type !== 'memoire'" class="mt-1 text-sm text-gray-600">Facultatif pour un modèle réglable : sans image, la vignette dessinée ci-dessus sert d'aperçu dans la galerie.</p>
        </div>

        <div class="grid grid-cols-2 gap-4">
            <div>
                <label for="ordre" class="block font-bold mb-1">Ordre dans la galerie</label>
                <input id="ordre" name="ordre" type="number" min="0" value="{{ old('ordre', $modele->ordre) }}" class="w-full px-3 py-2 border rounded-lg">
            </div>
            <label class="flex items-center gap-2 font-bold mt-6">
                <input type="hidden" name="actif" value="0">
                <input type="checkbox" name="actif" value="1" @checked(old('actif', $modele->actif))> Actif (proposé aux clients)
            </label>
        </div>

        <div class="flex gap-3 pt-2">
            <button type="submit" class="bg-green-600 hover:bg-green-700 text-white font-bold py-2 px-6 rounded-lg">Enregistrer</button>
            <a href="{{ route('admin.modeles.index') }}" class="py-2 px-6 text-gray-700 hover:underline">Annuler</a>
        </div>
    </form>
@endsection
