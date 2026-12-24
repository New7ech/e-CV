@extends('layouts.app')

@section('title', 'PowerPoint de soutenance')

@push('head')
    <script src="https://unpkg.com/alpinejs@3" defer></script>
    <style>[x-cloak] { display: none !important; }</style>
@endpush

@section('content')
    <header class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="text-sm text-gray-500">PowerPoint de soutenance</p>
            <h1 class="text-2xl font-bold text-gray-800">{{ $memoire->titre }}</h1>
            <p class="text-sm text-gray-600">{{ $memoire->auteur }}</p>
        </div>
        <a href="{{ route('memoire.redaction', $memoire) }}" class="rounded-lg border bg-white px-4 py-2 font-semibold text-gray-800 hover:bg-gray-50">Retour à la rédaction</a>
    </header>

    @if ($errors->any())
        <div class="mb-6 rounded-lg bg-red-100 px-4 py-3 text-red-800">
            @foreach ($errors->all() as $message)
                <p>{{ $message }}</p>
            @endforeach
        </div>
    @endif

    @if (! $redige)
        <div class="mb-6 rounded-lg bg-amber-50 px-4 py-3 text-amber-900">
            Le mémoire est encore vide. Rédigez-le ou importez le Word de l'étudiant depuis la <a class="underline" href="{{ route('memoire.redaction', $memoire) }}">rédaction</a> : la présentation est tirée de son contenu.
        </div>
    @elseif (! $paye)
        <div class="mb-6 rounded-lg bg-amber-50 px-4 py-3 text-amber-900">La présentation de soutenance est disponible une fois le mémoire payé.</div>
    @endif

    <form method="POST" action="{{ route('memoire.soutenance.generer', $memoire) }}" enctype="multipart/form-data"
          x-data="soutenance('{{ old('mode', $modeleEnregistre ? 'modele' : 'zero') }}')"
          @submit="envoyer()" class="grid gap-6 lg:grid-cols-3">
        @csrf
        <input type="hidden" name="jeton" x-ref="jeton">

        <div class="space-y-6 lg:col-span-2">
            {{-- 1. Point de départ --}}
            <section class="rounded-2xl bg-white p-6 shadow-sm ring-1 ring-gray-100">
                <h2 class="mb-4 text-lg font-semibold text-gray-900">1. Point de départ</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="cursor-pointer rounded-xl border-2 p-4" :class="mode === 'zero' ? 'border-amber-500 bg-amber-50' : 'border-gray-200'">
                        <input type="radio" name="mode" value="zero" x-model="mode" class="sr-only">
                        <p class="font-semibold text-gray-900">À partir de zéro</p>
                        <p class="mt-1 text-sm text-gray-600">e-CV crée la présentation avec un design choisi au hasard : deux étudiants n'auront jamais la même.</p>
                    </label>
                    <label class="cursor-pointer rounded-xl border-2 p-4" :class="mode === 'modele' ? 'border-amber-500 bg-amber-50' : 'border-gray-200'">
                        <input type="radio" name="mode" value="modele" x-model="mode" class="sr-only">
                        <p class="font-semibold text-gray-900">À partir d'un PowerPoint existant</p>
                        <p class="mt-1 text-sm text-gray-600">Le PowerPoint d'un camarade sert de modèle : son design est gardé, tout son texte est remplacé par celui de ce mémoire.</p>
                    </label>
                </div>

                <div x-show="mode === 'modele'" x-cloak class="mt-5 space-y-4">
                    @unless ($iaActive)
                        <p class="rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">Cette option demande la rédaction par l'IA, qui n'est pas encore configurée sur cette installation.</p>
                    @endunless
                    <div>
                        <label for="modele" class="mb-1 block font-medium text-gray-800">PowerPoint modèle (.pptx)</label>
                        <input id="modele" type="file" name="modele" accept=".pptx" class="block w-full rounded-lg border p-2 text-sm">
                        @if ($modeleEnregistre)
                            <p class="mt-1 text-sm text-green-700">Un modèle est déjà enregistré pour ce mémoire : il sera réutilisé si vous n'en choisissez pas un autre.</p>
                        @endif
                    </div>
                    <div>
                        <label for="rapport" class="mb-1 block font-medium text-gray-800">Rapport du camarade (.docx, facultatif)</label>
                        <input id="rapport" type="file" name="rapport" accept=".docx" class="block w-full rounded-lg border p-2 text-sm">
                        <p class="mt-1 text-sm text-gray-500">Il montre à l'IA comment un rapport a été résumé en diapositives. Son contenu n'est jamais repris.</p>
                        @if ($rapportEnregistre)
                            <p class="mt-1 text-sm text-green-700">Un rapport d'exemple est déjà enregistré.</p>
                        @endif
                    </div>
                </div>
            </section>

            {{-- 2. Réglages --}}
            <section class="rounded-2xl bg-white p-6 shadow-sm ring-1 ring-gray-100">
                <h2 class="mb-4 text-lg font-semibold text-gray-900">2. Réglages</h2>
                <label for="duree" class="mb-1 block font-medium text-gray-800">Durée de la présentation</label>
                <select id="duree" name="duree" class="mb-4 w-full rounded-lg border p-2 sm:w-64">
                    @foreach ([10, 15, 20, 30] as $d)
                        <option value="{{ $d }}" @selected((int) old('duree', 15) === $d)>{{ $d }} minutes</option>
                    @endforeach
                </select>
                <label for="consignes" class="mb-1 block font-medium text-gray-800">Consignes particulières (facultatif)</label>
                <textarea id="consignes" name="consignes" rows="3" maxlength="1500" class="w-full rounded-lg border p-2" placeholder="Ex. : pas plus de 15 diapositives, insister sur les résultats, une diapositive pour les recommandations…">{{ old('consignes') }}</textarea>
            </section>

            <button type="submit" :disabled="envoi || {{ $paye && $redige ? 'false' : 'true' }}"
                    class="w-full rounded-xl bg-amber-600 py-4 text-lg font-bold text-white shadow hover:bg-amber-700 disabled:cursor-not-allowed disabled:opacity-60">
                <span x-show="! envoi">Créer le PowerPoint de soutenance</span>
                <span x-show="envoi" x-cloak>Préparation en cours… (1 à 3 minutes, ne fermez pas la page)</span>
            </button>
            <p x-show="pret" x-cloak class="rounded-lg bg-green-100 px-4 py-3 text-green-800">Le PowerPoint est prêt : il se trouve dans vos téléchargements. Vous pouvez en créer une autre version, elle sera différente.</p>
        </div>

        {{-- Aide --}}
        <aside class="space-y-4">
            <div class="rounded-2xl bg-slate-900 p-6 text-sm text-slate-200">
                <h2 class="mb-3 text-base font-semibold text-white">Ce que contient le fichier</h2>
                <ul class="list-disc space-y-2 pl-5">
                    <li>Couverture, plan, introduction, chapitres, conclusion, remerciements.</li>
                    <li><strong class="text-amber-400">Des notes sous chaque diapositive</strong> : le texte à dire et la durée conseillée, pour que l'étudiant prépare son oral.</li>
                    <li>Un texte rédigé à partir du seul mémoire, dans un style naturel, sans formules toutes faites.</li>
                    <li>Un résultat différent à chaque génération : relancez si la première version ne plaît pas.</li>
                </ul>
            </div>
            <div class="rounded-2xl bg-white p-6 text-sm text-gray-700 shadow-sm ring-1 ring-gray-100">
                <h2 class="mb-3 text-base font-semibold text-gray-900">Avec un modèle</h2>
                <ul class="list-disc space-y-2 pl-5">
                    <li>Gardés : thème, couleurs, formes, logos, images de décor, transitions.</li>
                    <li>Retirés : textes, photos, graphiques et notes du camarade, et son nom dans les propriétés du fichier.</li>
                    <li>Les animations restent sur les diapositives dont la structure n'a pas changé.</li>
                    <li>Relisez toujours le fichier dans PowerPoint avant de le remettre.</li>
                </ul>
            </div>
        </aside>
    </form>
    <script>
        function soutenance(mode) {
            return {
                mode, envoi: false, pret: false, jeton: '',
                envoyer() {
                    this.jeton = Math.random().toString(36).slice(2) + Date.now().toString(36);
                    this.$refs.jeton.value = this.jeton;
                    this.envoi = true;
                    this.pret = false;
                    const minuteur = setInterval(() => {
                        if (document.cookie.split('; ').includes('soutenance_prete=' + this.jeton)) {
                            clearInterval(minuteur);
                            this.envoi = false;
                            this.pret = true;
                        }
                    }, 1000);
                },
            };
        }
    </script>
@endsection
