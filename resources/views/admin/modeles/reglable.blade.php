{{-- Réglages d'un modèle de CV ou de lettre « réglable », avec la vignette en direct. Inclus dans admin/modeles/form. --}}
@php($choix = \App\Support\CvTheme::CHOIX)
<fieldset x-show="vue === 'reglable' && type !== 'memoire'" x-cloak class="border rounded-lg p-4">
    <legend class="font-bold px-2">Réglages du modèle</legend>

    <div class="flex flex-col sm:flex-row gap-6">
        <div class="flex-1 space-y-4 min-w-0">
            {{-- CV --}}
            <template x-if="type === 'cv'">
                <div class="space-y-4">
                    <div>
                        <p class="font-semibold mb-1">Partir d'un exemple</p>
                        <div class="flex flex-wrap gap-2">
                            <template x-for="(ex, cle) in exemples" :key="cle">
                                <button type="button" @click="appliquer(ex.reglages)" class="px-3 py-1 rounded-full border text-sm hover:bg-gray-100" x-text="ex.nom"></button>
                            </template>
                        </div>
                    </div>

                    <div>
                        <p class="font-semibold mb-1">Structure</p>
                        <div class="flex flex-wrap gap-x-4 gap-y-1">
                            @foreach ($choix['colonne'] as $valeur => $libelle)
                                <label class="inline-flex items-center gap-1"><input type="radio" name="theme[colonne]" value="{{ $valeur }}" x-model="theme.colonne"> {{ $libelle }}</label>
                            @endforeach
                        </div>
                        <div class="flex flex-wrap gap-x-4 gap-y-1 mt-1">
                            <label class="inline-flex items-center gap-1"><input type="hidden" name="theme[bandeau]" value="0"><input type="checkbox" name="theme[bandeau]" value="1" x-model="theme.bandeau"> Bandeau en haut (nom et métier)</label>
                            <label class="inline-flex items-center gap-1"><input type="hidden" name="theme[arrondi]" value="0"><input type="checkbox" name="theme[arrondi]" value="1" x-model="theme.arrondi"> Colonne aux coins arrondis</label>
                        </div>
                    </div>

                    <div class="grid grid-cols-3 gap-3">
                        @foreach (['couleur_colonne' => 'Colonne', 'couleur_bandeau' => 'Bandeau', 'couleur_accent' => 'Titres'] as $cle => $libelle)
                            <label class="block text-sm" @if ($cle === 'couleur_bandeau') x-show="theme.bandeau" @endif>
                                <span class="font-semibold">{{ $libelle }}</span>
                                <input type="color" name="theme[{{ $cle }}]" x-model="theme.{{ $cle }}" class="block w-full h-10 border rounded cursor-pointer">
                            </label>
                        @endforeach
                    </div>
                    <p class="text-sm text-gray-600 -mt-2">Le texte passe en blanc ou en noir selon la couleur du fond, pour rester lisible.</p>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        @foreach (['photo' => 'Photo', 'titres' => 'Titres des parties', 'niveaux' => 'Niveaux (compétences, langues)', 'police_titres' => 'Police des titres'] as $cle => $libelle)
                            <label class="block text-sm">
                                <span class="font-semibold">{{ $libelle }}</span>
                                <select name="theme[{{ $cle }}]" x-model="theme.{{ $cle }}" class="block w-full px-2 py-2 border rounded-lg">
                                    @foreach ($choix[$cle] as $valeur => $texte)
                                        <option value="{{ $valeur }}">{{ $texte }}</option>
                                    @endforeach
                                </select>
                            </label>
                        @endforeach
                    </div>
                    <p class="text-sm text-gray-600">Un niveau écrit librement (« avancé », « 4/5 », « 80 % ») devient des points, des étoiles ou une barre ; un niveau que l'application ne comprend pas reste écrit en toutes lettres.</p>
                </div>
            </template>

            {{-- Lettre --}}
            <template x-if="type === 'lettre'">
                <div class="space-y-4">
                    <div class="space-y-1">
                        <label class="flex items-start gap-2"><input type="radio" name="theme[source]" value="cv" x-model="theme.source" class="mt-1">
                            <span><strong>Assortie au CV</strong> : la lettre prend d'elle-même les couleurs et la police du modèle de CV choisi.</span></label>
                        <label class="flex items-start gap-2"><input type="radio" name="theme[source]" value="propre" x-model="theme.source" class="mt-1">
                            <span><strong>Ses propres couleurs</strong>, quel que soit le CV.</span></label>
                    </div>
                    <div x-show="theme.source === 'propre'" class="space-y-3">
                        <div class="grid grid-cols-2 gap-3">
                            <label class="block text-sm"><span class="font-semibold">Couleur principale</span>
                                <input type="color" name="theme[couleur_bandeau]" x-model="theme.couleur_bandeau" class="block w-full h-10 border rounded cursor-pointer"></label>
                            <label class="block text-sm"><span class="font-semibold">Filet et objet</span>
                                <input type="color" name="theme[couleur_accent]" x-model="theme.couleur_accent" class="block w-full h-10 border rounded cursor-pointer"></label>
                        </div>
                        <label class="inline-flex items-center gap-1"><input type="hidden" name="theme[bandeau]" value="0"><input type="checkbox" name="theme[bandeau]" value="1" x-model="theme.bandeau"> Bandeau de couleur en haut</label>
                        <label class="block text-sm"><span class="font-semibold">Police du nom</span>
                            <select name="theme[police_titres]" x-model="theme.police_titres" class="block w-full px-2 py-2 border rounded-lg">
                                @foreach ($choix['police_titres'] as $valeur => $texte)
                                    <option value="{{ $valeur }}">{{ $texte }}</option>
                                @endforeach
                            </select></label>
                    </div>
                </div>
            </template>

            <button type="submit" formaction="{{ route('admin.modeles.exemple') }}" formtarget="_blank" formnovalidate
                    class="border border-blue-600 text-blue-700 hover:bg-blue-50 font-semibold py-2 px-4 rounded-lg">
                Voir l'exemple en PDF
            </button>
            <p class="text-sm text-gray-600">Ouvre un CV ou une lettre d'exemple avec ces réglages, dans un nouvel onglet. Rien n'est enregistré.</p>
        </div>

        <div class="sm:w-48 shrink-0">
            <p class="font-semibold mb-1 text-sm">Aperçu</p>
            <img :src="vignette" alt="Vignette du modèle avec ces réglages" class="w-full border rounded shadow-sm bg-white">
        </div>
    </div>
</fieldset>

<script>
    function modeleForm({ type, vue, vues, theme, exemples }) {
        const diese = (t) => Object.fromEntries(Object.entries(t).map(([k, v]) =>
            [k, k.startsWith('couleur_') ? '#' + String(v).replace('#', '') : (v === '1' || v === '0' ? v === '1' : v)]));
        return {
            type, vue, vues, exemples,
            theme: diese(theme),
            vignette: '',
            minuteur: null,
            init() {
                this.dessiner();
                this.$watch('theme', () => this.dessiner(), { deep: true });
                this.$watch('type', () => this.dessiner());
            },
            appliquer(reglages) {
                Object.assign(this.theme, diese(reglages));
            },
            dessiner() {
                clearTimeout(this.minuteur);
                this.minuteur = setTimeout(() => {
                    const p = new URLSearchParams({ type: this.type });
                    for (const [k, v] of Object.entries(this.theme)) {
                        p.append('theme[' + k + ']', typeof v === 'boolean' ? (v ? '1' : '0') : String(v));
                    }
                    this.vignette = @js(route('admin.modeles.vignette')) + '?' + p.toString();
                }, 200);
            },
        };
    }
</script>
