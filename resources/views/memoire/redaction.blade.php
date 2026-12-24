@extends('layouts.app')

@section('title', 'Rédaction du mémoire')

@push('head')
    <link href="https://cdn.jsdelivr.net/npm/quill@2.0.3/dist/quill.snow.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/quill@2.0.3/dist/quill.js"></script>
    <script src="https://unpkg.com/alpinejs@3" defer></script>
    <style>
        [x-cloak] { display: none !important; }
        .redaction .ql-container { font-family: '{{ $reglages['police'] }}', 'Times New Roman', serif; font-size: 16px; border: 0; }
        .redaction .ql-editor { min-height: 60vh; line-height: 1.6; padding: 1.5rem 2rem; counter-reset: sec ssec; }
        .redaction .ql-editor p { text-align: justify; }
        .redaction .ql-editor h2 { counter-increment: sec; counter-reset: ssec; font-size: 1.2em; font-weight: 700; margin: .8em 0 .3em; }
        .redaction .ql-editor h3 { counter-increment: ssec; font-size: 1.05em; font-weight: 700; font-style: italic; margin: .6em 0 .3em; }
        .redaction.numerote .ql-editor h2::before { content: var(--chapitre) "." counter(sec) ". "; }
        .redaction.numerote .ql-editor h3::before { content: var(--chapitre) "." counter(sec) "." counter(ssec) ". "; }
        .redaction .ql-editor blockquote { border-left: 4px solid #d1d5db; padding-left: 1rem; font-style: italic; }
        .redaction .ql-editor table { margin: .5em 0; }
        .redaction .ql-editor table td { border: 1px solid #6b7280; padding: 4px 6px; min-width: 3rem; }
        .redaction .ql-editor img { display: inline-block; max-width: 100%; }
        .redaction .ql-editor .ql-legende-tableau, .redaction .ql-editor .ql-legende-figure { text-align: center; font-style: italic; color: #374151; }
        .redaction .ql-editor .ql-legende-tableau::before { content: "Tableau … : "; font-weight: 600; }
        .redaction .ql-editor .ql-legende-figure::before { content: "Figure … : "; font-weight: 600; }
        .redaction .ql-editor.ql-blank::before { font-style: normal; color: #9ca3af; left: 2rem; right: 2rem; }
        .outil { padding: .25rem .5rem; border-radius: .375rem; font-size: .875rem; }
        .outil:hover { background: #f3f4f6; }
        .outil.actif { background: #dbeafe; color: #1e40af; }
    </style>
@endpush

@section('content')
    @php
        $estClient = auth()->user()->isClient();
        $numeroDe = fn ($p) => $numeros[$p->id] ?? null;
        $chapitreLabel = fn (int $n) => 'Chapitre '.($reglages['numerotation'] === 'decimal' ? $n : \App\Support\MemoireWord::romain($n));
        $groupes = [
            'Pièces liminaires' => $parties->filter->isLiminaire(),
            'Corps du mémoire' => $parties->filter(fn ($p) => in_array($p->type, ['introduction', 'chapitre', 'conclusion'], true)),
            'Fin du mémoire' => $parties->where('type', 'annexes'),
        ];
        $numeroCourant = $partie->isChapitre() ? $numeroDe($partie) : null;
        $config = [
            'partieId' => $partie->id,
            'version' => $partie->version,
            'titre' => (string) $partie->titre,
            'contenu' => ['ops' => $partie->ops()],
            'mots' => $partie->mots,
            'enregistreA' => $partie->version > 0 ? $partie->updated_at->format('d/m/Y H:i') : null,
            'consigne' => \App\Models\MemoirePartie::CONSIGNES[$partie->type] ?? '',
            'peutRediger' => $peutRediger,
            'peutCommenter' => $peutCommenter,
            'estClient' => $estClient,
            'csrf' => csrf_token(),
            'urlSauver' => route('memoire.parties.update', [$memoire, $partie]),
            'urlImages' => route('memoire.images.store', $memoire),
            'urlCommentaires' => route('memoire.commentaires.store', $memoire),
            'prefixeImages' => \Illuminate\Support\Str::beforeLast(route('memoire.image', [$memoire, str_repeat('a', 40).'.png'], false), str_repeat('a', 40)),
            'commentaires' => $commentaires,
        ];
    @endphp

    <div x-data="redaction(@js($config))">
        <header class="mb-4 flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="text-sm text-gray-500">Rédaction du mémoire</p>
                <h1 class="text-2xl font-bold text-gray-800">{{ $memoire->titre }}</h1>
                <p class="text-sm text-gray-600">{{ $memoire->auteur }} · {{ $memoire->modele?->nom ?? 'Modèle supprimé' }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                @can('update', $memoire)
                    <a href="{{ route('memoire.edit', $memoire) }}" @click.prevent="aller($el.href)" class="bg-white border hover:bg-gray-50 text-gray-800 font-semibold py-2 px-4 rounded-lg">Page de garde</a>
                @endcan
                <a href="{{ route('memoire.word', $memoire) }}" @click.prevent="aller($el.href)" class="bg-gray-800 hover:bg-gray-900 text-white font-semibold py-2 px-4 rounded-lg">Télécharger le Word</a>
                <a href="{{ route('memoire.pdf', $memoire) }}" @click.prevent="aller($el.href)" class="bg-red-700 hover:bg-red-800 text-white font-semibold py-2 px-4 rounded-lg" title="La conversion prend quelques secondes">PDF</a>
                <a href="{{ route('memoire.soutenance', $memoire) }}" @click.prevent="aller($el.href)" class="bg-amber-600 hover:bg-amber-700 text-white font-semibold py-2 px-4 rounded-lg" title="Diapositives tirées du mémoire, avec le texte à dire dans les notes (environ 30 secondes avec l'IA)">PowerPoint de soutenance</a>
            </div>
        </header>

        @if (auth()->user()->isStaff())
            <div class="mb-4 rounded-lg bg-blue-50 text-blue-900 px-4 py-3">Mémoire du client <strong>{{ $memoire->client->nom }}</strong>. Le secrétariat rédige sans limite de modifications.</div>
        @elseif ($peutRediger)
            <div class="mb-4 rounded-lg bg-green-50 text-green-900 px-4 py-3 flex flex-wrap items-center justify-between gap-3">
                <span>@if ($memoire->redaction_client_ecrit)Modification {{ $memoire->client_edits_count }} sur {{ \App\Models\Memoire::CLIENT_EDIT_LIMIT }} en cours.@else Modification ouverte : elle ne comptera qu'à votre premier changement (il vous en reste {{ $memoire->clientEditsRemaining() }}).@endif Votre texte s'enregistre tout seul ; la modification se ferme après {{ \App\Models\Memoire::SESSION_CLIENT_MINUTES / 60 }} heures sans écrire.</span>
                <form method="POST" action="{{ route('memoire.redaction.terminer', $memoire) }}" @submit.prevent="soumettre($event)">
                    @csrf
                    @method('DELETE')
                    <input type="hidden" name="partie" value="{{ $partie->id }}">
                    <button class="bg-green-700 hover:bg-green-800 text-white font-semibold py-1.5 px-3 rounded">J'ai terminé</button>
                </form>
            </div>
        @elseif ($peutCommencer)
            <div class="mb-4 rounded-lg bg-amber-50 text-amber-900 px-4 py-3 flex flex-wrap items-center justify-between gap-3">
                <span>Lecture seule. Pour écrire, ouvrez une modification : il vous en reste {{ $memoire->clientEditsRemaining() }} sur {{ \App\Models\Memoire::CLIENT_EDIT_LIMIT }}. Elle ne compte qu'à votre premier changement, et reste ouverte tant que vous écrivez.</span>
                <form method="POST" action="{{ route('memoire.redaction.commencer', $memoire) }}">
                    @csrf
                    <input type="hidden" name="partie" value="{{ $partie->id }}">
                    <button class="bg-amber-600 hover:bg-amber-700 text-white font-semibold py-1.5 px-3 rounded">Commencer une modification</button>
                </form>
            </div>
        @else
            <div class="mb-4 rounded-lg bg-gray-200 text-gray-800 px-4 py-3">
                {{ $memoire->isDelivered() ? 'Ce mémoire est livré : il ne se modifie plus.' : 'Vous avez utilisé vos '.\App\Models\Memoire::CLIENT_EDIT_LIMIT.' modifications. Le secrétariat peut encore corriger le mémoire pour vous.' }}
            </div>
        @endif

        @include('partials.errors')

        @if (session('references_a_saisir'))
            <details class="mb-4 rounded-lg bg-amber-50 text-amber-900 px-4 py-3">
                <summary class="font-semibold cursor-pointer">{{ count(session('references_a_saisir')) }} référence(s) de la bibliographie à saisir à la main</summary>
                <ul class="mt-2 list-disc pl-6 text-sm space-y-1">
                    @foreach (session('references_a_saisir') as $ligne)
                        <li>{{ $ligne }}</li>
                    @endforeach
                </ul>
            </details>
        @endif

        @if ($peutRediger && auth()->user()->isStaff())
            <details class="mb-4 rounded-lg border border-indigo-200 bg-indigo-50 px-4 py-3" @if ($parties->sum('mots') === 0) open @endif>
                <summary class="font-semibold text-indigo-900 cursor-pointer">Reprendre le mémoire Word de l'étudiant</summary>
                <form method="POST" action="{{ route('memoire.importer', $memoire) }}" enctype="multipart/form-data" class="mt-3 flex flex-wrap items-center gap-3"
                      onsubmit="return confirm('Le texte des parties actuelles sera remplacé par celui du fichier Word. Continuer ?')">
                    @csrf
                    <input type="file" name="fichier" accept=".docx" required class="text-sm">
                    <button class="bg-indigo-600 hover:bg-indigo-700 text-white font-semibold py-1.5 px-4 rounded">Importer et remettre au format</button>
                </form>
                <p class="mt-2 text-sm text-indigo-900">Le texte, les titres, les tableaux, les images et la bibliographie sont repris ; e-CV refait la page de garde, le sommaire, la numérotation des titres et les listes des tableaux et figures selon le format de l'établissement.</p>
            </details>
        @endif

        <div class="flex flex-col xl:flex-row gap-6">
            {{-- Les parties du mémoire --}}
            <nav class="xl:w-64 w-full shrink-0 bg-white rounded-lg shadow p-4 space-y-4 text-sm self-start">
                @foreach ($groupes as $groupe => $liste)
                    <div>
                        <h2 class="font-bold text-gray-500 uppercase text-xs mb-1">{{ $groupe }}</h2>
                        <ul class="space-y-0.5">
                            @foreach ($liste as $p)
                                <li>
                                    <a href="{{ route('memoire.redaction', ['memoire' => $memoire, 'partie' => $p->id]) }}" @click.prevent="aller($el.href)"
                                       class="flex items-center justify-between gap-2 rounded px-2 py-1 {{ $p->id === $partie->id ? 'bg-blue-100 text-blue-900 font-semibold' : 'hover:bg-gray-100' }}">
                                        <span class="truncate">{{ $p->isChapitre() ? $chapitreLabel($numeroDe($p)).' : '.$p->titre : $p->libelle() }}</span>
                                        <span class="flex items-center gap-1 shrink-0">
                                            <span x-show="ouverts({{ $p->id }}) > 0" x-text="ouverts({{ $p->id }})" class="rounded-full bg-amber-500 text-white text-xs px-1.5" title="Commentaires à traiter"></span>
                                            <span class="text-xs text-gray-400" @if ($p->id === $partie->id) x-text="mots + ' mots'" @endif>{{ $p->mots }} mots</span>
                                        </span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                        @if ($groupe === 'Fin du mémoire')
                            <a href="{{ route('memoire.bibliographie', $memoire) }}" @click.prevent="aller($el.href)"
                               class="mt-0.5 flex items-center justify-between gap-2 rounded px-2 py-1 hover:bg-gray-100">
                                <span>Bibliographie</span>
                                <span class="text-xs text-gray-400">{{ $memoire->references_count ?? $memoire->references()->count() }} réf.</span>
                            </a>
                        @endif
                    </div>
                @endforeach

                @if ($peutRediger)
                    <form method="POST" action="{{ route('memoire.parties.store', $memoire) }}" @submit.prevent="soumettre($event)" class="border-t pt-3 space-y-2">
                        @csrf
                        <label for="nouveau-chapitre" class="block font-semibold text-gray-700">Ajouter un chapitre</label>
                        <input id="nouveau-chapitre" name="titre" required maxlength="500" class="w-full px-2 py-1 border rounded" placeholder="Titre du chapitre">
                        <button class="w-full bg-blue-600 hover:bg-blue-700 text-white font-semibold py-1.5 rounded">Ajouter</button>
                    </form>
                @endif
            </nav>

            {{-- L'éditeur --}}
            <main class="flex-1 min-w-0 space-y-3">
                <div class="bg-white rounded-lg shadow">
                    <div class="px-6 pt-5 pb-3 border-b">
                        @if ($partie->isChapitre())
                            <p class="text-sm font-semibold text-gray-500">{{ $chapitreLabel($numeroCourant) }}</p>
                            <input type="text" x-model="titre" @input="modifie()" :readonly="!peutRediger || bloque" maxlength="500"
                                   class="w-full text-2xl font-bold text-gray-800 border-0 border-b border-transparent focus:border-blue-400 focus:ring-0 px-0" aria-label="Titre du chapitre">
                        @else
                            <h2 class="text-2xl font-bold text-gray-800">{{ $partie->libelle() }}</h2>
                        @endif
                        <p class="mt-1 text-sm" :class="etat === 'erreur' ? 'text-red-700 font-semibold' : 'text-gray-500'" x-text="message" aria-live="polite"></p>
                        <p x-show="sauvegardeLocale" x-cloak class="mt-2 rounded bg-amber-50 text-amber-900 text-sm px-3 py-2">
                            Du texte non enregistré a été retrouvé sur cet ordinateur.
                            <button type="button" class="underline font-semibold" @click="recuperer()">Le remettre</button>
                            <button type="button" class="underline ml-2" @click="oublierSauvegardeLocale()">L'ignorer</button>
                        </p>
                    </div>

                    @if ($peutRediger)
                        <div class="sticky top-0 z-10 bg-white border-b px-3 py-2 flex flex-wrap items-center gap-1" x-show="!bloque">
                            <button type="button" class="outil" :class="{ actif: !formats.header }" @mousedown.prevent="ligne('header', false)" title="Paragraphe de texte">Texte</button>
                            <button type="button" class="outil" :class="{ actif: formats.header === 2 }" @mousedown.prevent="ligne('header', 2)" title="Titre de section, numéroté 1.1.">Section</button>
                            <button type="button" class="outil" :class="{ actif: formats.header === 3 }" @mousedown.prevent="ligne('header', 3)" title="Titre de sous-section, numéroté 1.1.1.">Sous-section</button>
                            <span class="mx-1 h-5 border-l"></span>
                            <button type="button" class="outil font-bold" :class="{ actif: formats.bold }" @mousedown.prevent="texte('bold')" title="Gras">G</button>
                            <button type="button" class="outil italic" :class="{ actif: formats.italic }" @mousedown.prevent="texte('italic')" title="Italique">I</button>
                            <button type="button" class="outil underline" :class="{ actif: formats.underline }" @mousedown.prevent="texte('underline')" title="Souligné">S</button>
                            <button type="button" class="outil" :class="{ actif: formats.script === 'super' }" @mousedown.prevent="texte('script', 'super')" title="Exposant">x²</button>
                            <span class="mx-1 h-5 border-l"></span>
                            <button type="button" class="outil" :class="{ actif: formats.list === 'bullet' }" @mousedown.prevent="ligne('list', 'bullet')" title="Liste à puces">• Liste</button>
                            <button type="button" class="outil" :class="{ actif: formats.list === 'ordered' }" @mousedown.prevent="ligne('list', 'ordered')" title="Liste numérotée">1. Liste</button>
                            <button type="button" class="outil" :class="{ actif: formats.align === 'center' }" @mousedown.prevent="ligne('align', 'center')" title="Centrer">Centrer</button>
                            <button type="button" class="outil" :class="{ actif: formats.blockquote }" @mousedown.prevent="ligne('blockquote', true)" title="Citation en retrait">Citation</button>
                            <button type="button" class="outil" :class="{ actif: formats.legende === 'tableau' }" @mousedown.prevent="ligne('legende', 'tableau')" title="Légende d'un tableau, à placer au-dessus du tableau : numérotée dans le Word et reprise dans la liste des tableaux">Légende tableau</button>
                            <button type="button" class="outil" :class="{ actif: formats.legende === 'figure' }" @mousedown.prevent="ligne('legende', 'figure')" title="Légende d'une figure ou d'une image, à placer sous l'image : numérotée dans le Word et reprise dans la liste des figures">Légende figure</button>
                            <span class="mx-1 h-5 border-l"></span>
                            <button type="button" class="outil" @mousedown.prevent="choisirImage()" title="Ajouter une image JPG ou PNG">Image</button>
                            <input type="file" accept="image/png,image/jpeg" class="hidden" x-ref="fichier" @change="envoyerImages(null, $event.target.files); $event.target.value = ''">
                            <div class="relative" @click.outside="menuTableau = false">
                                <button type="button" class="outil" :class="{ actif: formats.table }" @mousedown.prevent="menuTableau = !menuTableau" title="Tableau">Tableau ▾</button>
                                <div x-show="menuTableau" x-cloak class="absolute left-0 mt-1 w-60 bg-white border rounded-lg shadow-lg p-3 space-y-2 text-sm">
                                    <template x-if="!formats.table">
                                        <div class="space-y-2">
                                            <div class="flex items-center gap-2">
                                                <input type="number" min="1" max="30" x-model.number="lignesTableau" class="w-16 px-2 py-1 border rounded" aria-label="Lignes">
                                                <span>lignes ×</span>
                                                <input type="number" min="1" max="10" x-model.number="colonnesTableau" class="w-16 px-2 py-1 border rounded" aria-label="Colonnes">
                                            </div>
                                            <button type="button" class="w-full bg-blue-600 text-white rounded py-1" @mousedown.prevent="insererTableau()">Insérer le tableau</button>
                                        </div>
                                    </template>
                                    <template x-if="formats.table">
                                        <div class="grid grid-cols-2 gap-1">
                                            <button type="button" class="outil text-left" @mousedown.prevent="tableau('insertRowBelow')">+ Ligne</button>
                                            <button type="button" class="outil text-left" @mousedown.prevent="tableau('insertColumnRight')">+ Colonne</button>
                                            <button type="button" class="outil text-left" @mousedown.prevent="tableau('deleteRow')">− Ligne</button>
                                            <button type="button" class="outil text-left" @mousedown.prevent="tableau('deleteColumn')">− Colonne</button>
                                            <button type="button" class="outil text-left col-span-2 text-red-700" @mousedown.prevent="tableau('deleteTable')">Supprimer le tableau</button>
                                        </div>
                                    </template>
                                </div>
                            </div>
                            <span class="mx-1 h-5 border-l"></span>
                            <button type="button" class="outil" @mousedown.prevent="annuler()" title="Annuler (Ctrl+Z)">↶</button>
                            <button type="button" class="outil" @mousedown.prevent="retablir()" title="Rétablir (Ctrl+Maj+Z)">↷</button>
                        </div>
                    @endif

                    <div class="redaction {{ $partie->isChapitre() ? 'numerote' : '' }}" @if ($partie->isChapitre()) style="--chapitre: '{{ $numeroCourant }}'" @endif>
                        <div x-ref="editeur"></div>
                    </div>
                </div>

                @if ($partie->isChapitre() && $peutRediger)
                    <div class="flex flex-wrap gap-2 text-sm">
                        @foreach (['haut' => 'Monter le chapitre', 'bas' => 'Descendre le chapitre'] as $sens => $libelle)
                            <form method="POST" action="{{ route('memoire.parties.deplacer', [$memoire, $partie]) }}" @submit.prevent="soumettre($event)">
                                @csrf
                                <input type="hidden" name="sens" value="{{ $sens }}">
                                <button class="bg-white border hover:bg-gray-50 rounded px-3 py-1.5">{{ $libelle }}</button>
                            </form>
                        @endforeach
                        <form method="POST" action="{{ route('memoire.parties.destroy', [$memoire, $partie]) }}" @submit.prevent="soumettre($event, 'Supprimer ce chapitre et tout son texte ? Cette action est définitive.')">
                            @csrf
                            @method('DELETE')
                            <button class="bg-white border border-red-200 text-red-700 hover:bg-red-50 rounded px-3 py-1.5">Supprimer le chapitre</button>
                        </form>
                    </div>
                @endif
                <p class="text-sm text-gray-500">Les titres « Section » et « Sous-section » se numérotent tout seuls et forment le sommaire du fichier Word. Les légendes de tableaux et de figures se numérotent de même dans tout le mémoire et forment leurs listes.</p>
            </main>

            {{-- Commentaires de relecture --}}
            <aside class="xl:w-80 w-full shrink-0 space-y-3">
                <section class="bg-white rounded-lg shadow p-4">
                    <h2 class="font-bold text-lg mb-2">Commentaires de relecture</h2>

                    @if ($peutCommenter)
                        <form @submit.prevent="commenter()" class="space-y-2 mb-4">
                            <template x-if="extrait">
                                <div class="text-sm bg-yellow-50 border-l-4 border-yellow-400 px-2 py-1">
                                    <span class="italic" x-text="'« ' + extrait + ' »'"></span>
                                    <button type="button" class="ml-1 underline text-gray-600" @click="extrait = ''">retirer</button>
                                </div>
                            </template>
                            <textarea x-model="nouveauCommentaire" @focus="citerSelection()" rows="3" maxlength="2000" required class="w-full px-2 py-1 border rounded text-sm" placeholder="Votre remarque. Sélectionnez d'abord un passage pour le citer."></textarea>
                            <button class="w-full bg-amber-600 hover:bg-amber-700 text-white font-semibold py-1.5 rounded text-sm" :disabled="envoiCommentaire">Ajouter le commentaire</button>
                        </form>
                    @endif

                    <template x-if="commentairesPartie().length === 0">
                        <p class="text-sm text-gray-500">Aucun commentaire sur cette partie.</p>
                    </template>
                    <ul class="space-y-3">
                        <template x-for="c in commentairesPartie()" :key="c.id">
                            <li class="border rounded p-2 text-sm" :class="c.resolu ? 'opacity-60' : 'border-amber-300'">
                                <template x-if="c.extrait">
                                    <button type="button" class="block text-left italic bg-yellow-50 px-1 mb-1 w-full hover:underline" @click="trouver(c)" x-text="'« ' + c.extrait + ' »'" title="Retrouver le passage"></button>
                                </template>
                                <p class="whitespace-pre-line" x-text="c.texte"></p>
                                <p class="mt-1 text-xs text-gray-500" x-text="c.auteur + ', ' + c.date + (c.resolu ? ' · traité' + (c.resolu_par ? ' par ' + c.resolu_par : '') : '')"></p>
                                <div class="mt-1 flex gap-3 text-xs">
                                    <button type="button" class="underline" @click="resoudre(c, !c.resolu)" x-text="c.resolu ? 'Rouvrir' : 'Marquer comme traité'"></button>
                                    @if ($peutCommenter)
                                        <button type="button" class="underline text-red-700" @click="supprimerCommentaire(c)">Supprimer</button>
                                    @endif
                                </div>
                            </li>
                        </template>
                    </ul>
                </section>
            </aside>
        </div>
    </div>

    <script>
        function redaction(config) {
            // L'éditeur reste hors d'Alpine : Alpine ne doit pas l'observer.
            let quill = null;
            let minuteur = null;
            let minuteurLocal = null;
            let derniereSelection = null;
            let attente = Promise.resolve(true);
            const cleLocale = 'e-cv-memoire-partie-' + config.partieId;

            const entetes = (json) => Object.assign({
                'X-CSRF-TOKEN': config.csrf,
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            }, json ? { 'Content-Type': 'application/json' } : {});

            const premiereErreur = async (reponse, defaut) => {
                try {
                    const d = await reponse.json();
                    return Object.values(d.errors || {}).flat()[0] || d.message || defaut;
                } catch (e) {
                    return defaut;
                }
            };

            return {
                peutRediger: config.peutRediger,
                titre: config.titre,
                version: config.version,
                mots: config.mots,
                etat: 'enregistre',
                message: config.enregistreA ? 'Dernier enregistrement le ' + config.enregistreA : '',
                sale: false,
                enCours: false,
                relancer: false,
                bloque: false,
                formats: {},
                menuTableau: false,
                lignesTableau: 3,
                colonnesTableau: 3,
                commentaires: config.commentaires,
                nouveauCommentaire: '',
                extrait: '',
                envoiCommentaire: false,
                sauvegardeLocale: null,

                init() {
                    const Delta = Quill.import('delta');

                    // Légendes de tableaux et de figures : une ligne marquée par une classe.
                    const Parchment = Quill.import('parchment');
                    Quill.register(new Parchment.ClassAttributor('legende', 'ql-legende', {
                        scope: Parchment.Scope.BLOCK,
                        whitelist: ['tableau', 'figure'],
                    }), true);

                    quill = new Quill(this.$refs.editeur, {
                        theme: 'snow',
                        readOnly: !this.peutRediger,
                        placeholder: this.peutRediger ? config.consigne : '',
                        formats: ['bold', 'italic', 'underline', 'script', 'header', 'list', 'align', 'blockquote', 'image', 'table', 'legende'],
                        modules: {
                            toolbar: false,
                            table: true,
                            uploader: {
                                mimetypes: ['image/png', 'image/jpeg'],
                                handler: (range, fichiers) => this.envoyerImages(range, fichiers),
                            },
                        },
                    });

                    // Une image collée d'ailleurs n'est pas gardée : on passe par le bouton Image.
                    quill.clipboard.addMatcher('IMG', (noeud, delta) => {
                        const src = noeud.getAttribute('src') || '';
                        return src.startsWith(config.prefixeImages) ? delta : new Delta();
                    });

                    quill.setContents(config.contenu, 'silent');
                    quill.history.clear();

                    quill.on('text-change', (delta, ancien, source) => {
                        if (source === 'user') {
                            this.modifie();
                        }
                    });
                    quill.on('editor-change', () => {
                        const zone = quill.getSelection();
                        if (zone) {
                            derniereSelection = zone;
                            this.formats = quill.getFormat(zone);
                        }
                    });

                    this.chercherSauvegardeLocale();

                    window.addEventListener('beforeunload', (e) => {
                        if (this.sale && !this.bloque) {
                            e.preventDefault();
                            e.returnValue = '';
                        }
                    });
                    document.addEventListener('visibilitychange', () => {
                        if (document.visibilityState === 'hidden') {
                            this.sauver(true);
                        }
                    });
                },

                // ---- Enregistrement automatique ----

                modifie() {
                    if (!this.peutRediger || this.bloque) {
                        return;
                    }
                    this.sale = true;
                    this.etat = 'modifie';
                    this.message = 'Modifications en cours…';
                    clearTimeout(minuteurLocal);
                    minuteurLocal = setTimeout(() => this.garderLocalement(), 400);
                    clearTimeout(minuteur);
                    minuteur = setTimeout(() => this.sauver(), 1500);
                },

                sauver(enQuittant = false) {
                    if (!this.peutRediger || this.bloque || !this.sale) {
                        return this.enCours ? attente : Promise.resolve(!this.sale);
                    }
                    if (this.enCours) {
                        this.relancer = true;
                        return attente;
                    }

                    clearTimeout(minuteur);
                    this.enCours = true;
                    this.sale = false;
                    this.etat = 'enregistrement';
                    this.message = 'Enregistrement…';

                    const corps = JSON.stringify({ version: this.version, titre: this.titre, contenu: quill.getContents() });

                    attente = (async () => {
                        try {
                            const reponse = await fetch(config.urlSauver, {
                                method: 'PUT',
                                headers: entetes(true),
                                body: corps,
                                keepalive: enQuittant && corps.length < 60000,
                            });

                            if (reponse.ok) {
                                const d = await reponse.json();
                                this.version = d.version;
                                this.mots = d.mots;
                                this.etat = 'enregistre';
                                this.message = 'Enregistré à ' + d.enregistre_a;
                                if (!this.sale) {
                                    localStorage.removeItem(cleLocale);
                                }
                            } else if ([403, 409, 419].includes(reponse.status)) {
                                this.sale = true;
                                this.bloquer(reponse.status === 409
                                    ? await premiereErreur(reponse, '')
                                    : reponse.status === 419
                                        ? 'Votre connexion a expiré. Votre texte est gardé sur cet ordinateur : rechargez la page pour le remettre.'
                                        : (config.estClient
                                            ? 'Votre modification est fermée. Votre texte est gardé sur cet ordinateur : rechargez la page et ouvrez une modification pour le remettre.'
                                            : 'Vous ne pouvez plus modifier ce mémoire. Rechargez la page.'));
                            } else if (reponse.status === 422) {
                                this.sale = true;
                                this.etat = 'erreur';
                                this.message = await premiereErreur(reponse, 'Le texte n\'a pas pu être enregistré.');
                            } else {
                                throw new Error('Réponse ' + reponse.status);
                            }
                        } catch (e) {
                            this.sale = true;
                            this.etat = 'erreur';
                            this.message = 'Pas de connexion : nouvel essai dans quelques secondes. Votre texte est gardé sur cet ordinateur.';
                            clearTimeout(minuteur);
                            minuteur = setTimeout(() => this.sauver(), 5000);
                        } finally {
                            this.enCours = false;
                        }

                        if (this.relancer) {
                            this.relancer = false;
                            if (this.sale && this.etat !== 'erreur') {
                                return this.sauver();
                            }
                        }

                        return !this.sale;
                    })();

                    return attente;
                },

                bloquer(message) {
                    this.bloque = true;
                    this.etat = 'erreur';
                    this.message = message;
                    quill.disable();
                },

                async aller(adresse) {
                    if (await this.sauver() || this.bloque || confirm('Le texte n\'est pas encore enregistré. Quitter quand même ?')) {
                        this.sale = false;
                        window.location = adresse;
                    }
                },

                async soumettre(evenement, question = null) {
                    if (question && !confirm(question)) {
                        return;
                    }
                    await this.sauver();
                    this.sale = false;
                    evenement.target.submit();
                },

                // ---- Copie de secours sur l'ordinateur ----

                garderLocalement() {
                    try {
                        localStorage.setItem(cleLocale, JSON.stringify({
                            version: this.version, titre: this.titre, contenu: quill.getContents(),
                        }));
                    } catch (e) {
                        // Stockage plein ou interdit : l'enregistrement en ligne reste la règle.
                    }
                },

                chercherSauvegardeLocale() {
                    try {
                        const copie = JSON.parse(localStorage.getItem(cleLocale) || 'null');
                        const identique = copie && copie.titre === this.titre
                            && JSON.stringify(copie.contenu.ops) === JSON.stringify(quill.getContents().ops);
                        if (copie && copie.version === this.version && this.peutRediger && !identique) {
                            this.sauvegardeLocale = copie;
                        } else if (copie) {
                            localStorage.removeItem(cleLocale);
                        }
                    } catch (e) {
                        localStorage.removeItem(cleLocale);
                    }
                },

                recuperer() {
                    quill.setContents(this.sauvegardeLocale.contenu, 'user');
                    this.titre = this.sauvegardeLocale.titre;
                    this.sauvegardeLocale = null;
                    this.modifie();
                },

                oublierSauvegardeLocale() {
                    localStorage.removeItem(cleLocale);
                    this.sauvegardeLocale = null;
                },

                // ---- Mise en forme ----

                zone() {
                    return quill.getSelection(true) || derniereSelection || { index: quill.getLength() - 1, length: 0 };
                },

                texte(nom, valeur = true) {
                    const zone = this.zone();
                    const actuel = quill.getFormat(zone)[nom];
                    quill.formatText(zone.index, zone.length, nom, actuel === valeur ? false : valeur, 'user');
                    if (zone.length === 0) {
                        quill.format(nom, actuel === valeur ? false : valeur, 'user');
                    }
                    this.formats = quill.getFormat(zone);
                },

                ligne(nom, valeur) {
                    const zone = this.zone();
                    const actuel = quill.getFormat(zone)[nom];
                    const applique = valeur !== false && actuel !== valeur;
                    // Une légende est une ligne simple : ni titre, ni liste, ni citation, et inversement.
                    const exclusifs = nom === 'legende' ? ['header', 'list', 'blockquote'] : (['header', 'list', 'blockquote'].includes(nom) ? ['legende'] : []);
                    if (applique) {
                        exclusifs.forEach((autre) => quill.formatLine(zone.index, zone.length, autre, false, 'user'));
                    }
                    quill.formatLine(zone.index, zone.length, nom, applique ? valeur : false, 'user');
                    this.formats = quill.getFormat(zone);
                },

                annuler() {
                    quill.history.undo();
                },

                retablir() {
                    quill.history.redo();
                },

                insererTableau() {
                    const lignes = Math.min(30, Math.max(1, parseInt(this.lignesTableau, 10) || 1));
                    const colonnes = Math.min(10, Math.max(1, parseInt(this.colonnesTableau, 10) || 1));
                    quill.setSelection(this.zone(), 'silent');
                    quill.getModule('table').insertTable(lignes, colonnes);
                    this.menuTableau = false;
                },

                tableau(action) {
                    quill.setSelection(this.zone(), 'silent');
                    quill.getModule('table')[action]();
                    this.formats = quill.getFormat(this.zone());
                    if (action === 'deleteTable') {
                        this.menuTableau = false;
                    }
                },

                choisirImage() {
                    derniereSelection = this.zone();
                    this.$refs.fichier.click();
                },

                async envoyerImages(zone, fichiers) {
                    let index = (zone || derniereSelection || { index: quill.getLength() - 1 }).index;

                    for (const fichier of Array.from(fichiers || [])) {
                        const donnees = new FormData();
                        donnees.append('image', fichier);
                        this.message = 'Envoi de l\'image…';

                        try {
                            const reponse = await fetch(config.urlImages, { method: 'POST', headers: entetes(false), body: donnees });
                            if (!reponse.ok) {
                                this.etat = 'erreur';
                                this.message = await premiereErreur(reponse, 'L\'image n\'a pas pu être ajoutée.');
                                return;
                            }
                            const d = await reponse.json();
                            quill.insertEmbed(index, 'image', d.url, 'user');
                            index += 1;
                            quill.setSelection(index, 0, 'silent');
                        } catch (e) {
                            this.etat = 'erreur';
                            this.message = 'Pas de connexion : l\'image n\'a pas pu être ajoutée.';
                            return;
                        }
                    }
                },

                // ---- Commentaires ----

                commentairesPartie() {
                    return this.commentaires
                        .filter((c) => c.partie_id === config.partieId)
                        .sort((a, b) => (a.resolu - b.resolu) || (a.id - b.id));
                },

                ouverts(partieId) {
                    return this.commentaires.filter((c) => c.partie_id === partieId && !c.resolu).length;
                },

                citerSelection() {
                    if (!this.extrait && derniereSelection && derniereSelection.length > 0) {
                        this.extrait = quill.getText(derniereSelection.index, derniereSelection.length).trim().slice(0, 500);
                    }
                },

                async commenter() {
                    if (!this.nouveauCommentaire.trim()) {
                        return;
                    }
                    this.envoiCommentaire = true;
                    try {
                        const reponse = await fetch(config.urlCommentaires, {
                            method: 'POST',
                            headers: entetes(true),
                            body: JSON.stringify({ partie_id: config.partieId, extrait: this.extrait, texte: this.nouveauCommentaire }),
                        });
                        if (!reponse.ok) {
                            alert(await premiereErreur(reponse, 'Le commentaire n\'a pas pu être ajouté.'));
                            return;
                        }
                        this.commentaires.push(await reponse.json());
                        this.nouveauCommentaire = '';
                        this.extrait = '';
                    } catch (e) {
                        alert('Pas de connexion : le commentaire n\'a pas pu être ajouté.');
                    } finally {
                        this.envoiCommentaire = false;
                    }
                },

                async resoudre(commentaire, resolu) {
                    const reponse = await fetch(config.urlCommentaires + '/' + commentaire.id, {
                        method: 'PATCH',
                        headers: entetes(true),
                        body: JSON.stringify({ resolu: resolu }),
                    });
                    if (reponse.ok) {
                        const d = await reponse.json();
                        this.commentaires = this.commentaires.map((c) => (c.id === d.id ? d : c));
                    }
                },

                async supprimerCommentaire(commentaire) {
                    if (!confirm('Supprimer ce commentaire ?')) {
                        return;
                    }
                    const reponse = await fetch(config.urlCommentaires + '/' + commentaire.id, { method: 'DELETE', headers: entetes(false) });
                    if (reponse.ok) {
                        this.commentaires = this.commentaires.filter((c) => c.id !== commentaire.id);
                    }
                },

                trouver(commentaire) {
                    const position = quill.getText().indexOf(commentaire.extrait);
                    if (position >= 0) {
                        quill.setSelection(position, commentaire.extrait.length, 'silent');
                    }
                },
            };
        }
    </script>
@endsection
