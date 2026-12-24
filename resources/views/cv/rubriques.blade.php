{{-- Rubriques du CV : la liste à cocher (partie « choix ») ou les champs des nouvelles rubriques (partie « champs »). Inclus dans cv/form. --}}
@php($catalogue = \App\Support\CvRubriques::class)
@if ($partie === 'choix')
    <section class="mb-8 bg-white rounded-lg shadow-lg p-6">
        <h2 class="text-2xl font-bold border-b pb-2 mb-2">Rubriques à afficher</h2>
        <p class="text-sm text-gray-600 mb-4">Cochez les rubriques qui doivent paraître sur le CV ; une rubrique décochée n'y paraît pas, même si elle est remplie. Une rubrique cochée mais vide n'apparaît pas non plus.</p>
        <input type="hidden" name="rubriques_choisies" value="1">

        <p class="font-semibold mb-2">Rubriques habituelles</p>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-1 mb-4">
            @foreach ($catalogue::HABITUELLES as $cle => $titre)
                <label class="inline-flex items-center gap-2"><input type="checkbox" name="actives[]" value="{{ $cle }}" x-model="actives"> {{ $titre }}</label>
            @endforeach
        </div>

        <p class="font-semibold mb-1">Autres rubriques</p>
        <p class="text-sm text-gray-600 mb-2">Elles paraissent avec les modèles réglables (Prune et lin, Grenat arrondi, Forêt et bleu, et ceux créés par l'administrateur). Cochez-en une pour la remplir plus bas.</p>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-1">
            @foreach (array_map(fn ($r) => $r['titre'], $catalogue::LISTES) + $catalogue::COURTES as $cle => $titre)
                <label class="inline-flex items-center gap-2"><input type="checkbox" name="actives[]" value="{{ $cle }}" x-model="actives"> {{ $titre }}</label>
            @endforeach
        </div>
    </section>
@else
    {{-- Informations personnelles, logiciels, qualités --}}
    <section x-show="actives.includes('infos')" x-cloak class="mb-8 bg-white rounded-lg shadow-lg p-6">
        <h2 class="text-2xl font-bold border-b pb-2 mb-4">Informations personnelles</h2>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            @foreach ($catalogue::INFOS as $cle => $libelle)
                <div>
                    <label for="infos_{{ $cle }}" class="block text-gray-700 font-bold mb-1">{{ $libelle }}</label>
                    <input type="text" id="infos_{{ $cle }}" name="rubriques[infos][{{ $cle }}]" maxlength="150" x-model="rubriques.infos.{{ $cle }}" class="w-full px-3 py-2 border rounded-lg"
                           placeholder="{{ ['naissance' => '12 mars 1998 à Koudougou', 'nationalite' => 'Burkinabè', 'situation' => 'Célibataire', 'permis' => 'B'][$cle] }}">
                </div>
            @endforeach
        </div>
    </section>

    <section x-show="actives.includes('logiciels') || actives.includes('qualites')" x-cloak class="mb-8 bg-white rounded-lg shadow-lg p-6">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div x-show="actives.includes('logiciels')">
                <label for="rub_logiciels" class="block text-gray-700 font-bold mb-1">Logiciels et informatique</label>
                <textarea id="rub_logiciels" name="rubriques[logiciels]" rows="4" x-model="rubriques.logiciels" class="w-full px-3 py-2 border rounded-lg" placeholder="Word : avancé&#10;Excel : intermédiaire&#10;SAGE Comptabilité"></textarea>
                <p class="mt-1 text-sm text-gray-600">Un par ligne, avec le niveau après « : » si vous voulez.</p>
            </div>
            <div x-show="actives.includes('qualites')">
                <label for="rub_qualites" class="block text-gray-700 font-bold mb-1">Qualités</label>
                <textarea id="rub_qualites" name="rubriques[qualites]" rows="4" x-model="rubriques.qualites" class="w-full px-3 py-2 border rounded-lg" placeholder="Rigueur&#10;Ponctualité&#10;Esprit d'équipe"></textarea>
                <p class="mt-1 text-sm text-gray-600">Une par ligne.</p>
            </div>
        </div>
    </section>

    {{-- Rubriques en liste --}}
    @foreach ($catalogue::LISTES as $cle => $rubrique)
        <section x-show="actives.includes('{{ $cle }}')" x-cloak class="mb-8 bg-white rounded-lg shadow-lg p-6">
            <h2 class="text-2xl font-bold border-b pb-2 mb-4">{{ $rubrique['titre'] }}</h2>
            <template x-for="(el, i) in rubriques.{{ $cle }}" :key="'{{ $cle }}' + i">
                <div class="border rounded-lg p-4 mb-4 grid grid-cols-1 md:grid-cols-2 gap-3">
                    @foreach ($rubrique['champs'] as $champ => $libelle)
                        @continue($libelle === null)
                        <label class="block {{ in_array($champ, ['titre', 'details'], true) ? 'md:col-span-2' : '' }}">
                            <span class="block text-gray-700 font-semibold mb-1 text-sm">{{ $libelle }}</span>
                            @if ($champ === 'details')
                                <textarea rows="3" :name="'rubriques[{{ $cle }}][' + i + '][{{ $champ }}]'" x-model="el.{{ $champ }}" class="w-full px-3 py-2 border rounded-lg"></textarea>
                            @else
                                <input type="text" :name="'rubriques[{{ $cle }}][' + i + '][{{ $champ }}]'" x-model="el.{{ $champ }}" class="w-full px-3 py-2 border rounded-lg">
                            @endif
                        </label>
                    @endforeach
                    <div class="md:col-span-2 text-right">
                        <button type="button" @click="rubriques.{{ $cle }}.splice(i, 1)" class="text-red-600 hover:underline text-sm">Retirer<span class="sr-only"> cette ligne ({{ $rubrique['titre'] }})</span></button>
                    </div>
                </div>
            </template>
            <button type="button" @click="rubriques.{{ $cle }}.push({ titre: '', lieu: '', date: '', details: '' })" class="text-blue-600 hover:underline font-semibold">+ Ajouter<span class="sr-only"> une ligne ({{ $rubrique['titre'] }})</span></button>
        </section>
    @endforeach
@endif
