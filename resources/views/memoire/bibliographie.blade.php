@extends('layouts.app')

@section('title', 'Bibliographie du mémoire')

@push('head')
    <script src="https://unpkg.com/alpinejs@3" defer></script>
    <style>[x-cloak] { display: none !important; }</style>
@endpush

@section('content')
    @php
        $champs = \App\Models\MemoireReference::CHAMPS;
        $valeur = fn (string $champ) => old($champ, $enCours?->{$champ} instanceof \Carbon\CarbonInterface ? $enCours->{$champ}->format('Y-m-d') : $enCours?->{$champ});
        $typeChoisi = old('type', $enCours?->type ?? 'ouvrage');
    @endphp

    <header class="mb-4 flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="text-sm text-gray-500">Bibliographie du mémoire</p>
            <h1 class="text-2xl font-bold text-gray-800">{{ $memoire->titre }}</h1>
            <p class="text-sm text-gray-600">{{ $memoire->auteur }} · Style {{ $style->nom() }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('memoire.redaction', $memoire) }}" class="bg-white border hover:bg-gray-50 text-gray-800 font-semibold py-2 px-4 rounded-lg">Retour à la rédaction</a>
            <a href="{{ route('memoire.word', $memoire) }}" class="bg-gray-800 hover:bg-gray-900 text-white font-semibold py-2 px-4 rounded-lg">Word</a>
            <a href="{{ route('memoire.pdf', $memoire) }}" class="bg-red-700 hover:bg-red-800 text-white font-semibold py-2 px-4 rounded-lg">PDF</a>
            <a href="{{ route('memoire.soutenance', $memoire) }}" class="bg-amber-600 hover:bg-amber-700 text-white font-semibold py-2 px-4 rounded-lg">Soutenance</a>
        </div>
    </header>

    @if (! $peutRediger)
        <div class="mb-4 rounded-lg bg-amber-50 text-amber-900 px-4 py-3">
            @if ($peutCommencer)
                Lecture seule. Pour ajouter ou corriger des références, ouvrez une modification depuis la <a class="underline" href="{{ route('memoire.redaction', $memoire) }}">rédaction</a>.
            @else
                Lecture seule.
            @endif
        </div>
    @endif

    @include('partials.errors')

    <div class="flex flex-col lg:flex-row gap-6">
        <section class="flex-1 min-w-0 bg-white rounded-lg shadow p-6">
            <h2 class="text-lg font-bold text-gray-800 mb-1">{{ $references->count() }} référence(s)</h2>
            <p class="text-sm text-gray-600 mb-4">
                @if ($style->estIeee())
                    Numérotées dans l'ordre de la liste : mettez-les dans l'ordre où vous les citez. Dans le texte, citez par le numéro entre crochets.
                @else
                    Classées par ordre alphabétique des auteurs, comme le demande le style APA. Dans le texte, citez par l'auteur et l'année.
                @endif
            </p>

            @forelse ($references as $i => $reference)
                <article class="border-t py-3 flex gap-3 {{ $enCours?->id === $reference->id ? 'bg-blue-50 -mx-3 px-3 rounded' : '' }}">
                    @if ($style->estIeee())
                        <span class="text-gray-500 shrink-0">[{{ $i + 1 }}]</span>
                    @endif
                    <div class="flex-1 min-w-0">
                        <p class="break-words" style="{{ $style->estIeee() ? '' : 'padding-left: 2em; text-indent: -2em;' }}">{!! \App\Support\Bibliographie::html($style->entree($reference)) !!}</p>
                        <p class="text-xs text-gray-500 mt-1">{{ \App\Models\MemoireReference::TYPES[$reference->type] ?? $reference->type }} · Citer dans le texte : <span class="font-mono">{{ $style->citation($reference, $i + 1) }}</span></p>
                    </div>
                    @if ($peutRediger)
                        <div class="shrink-0 flex flex-col items-end gap-1 text-sm">
                            <a href="{{ route('memoire.bibliographie', ['memoire' => $memoire, 'reference' => $reference->id]) }}#formulaire" class="text-blue-600 hover:underline">Modifier</a>
                            @if ($style->estIeee())
                                <span class="flex gap-1">
                                    @foreach (['haut' => '↑', 'bas' => '↓'] as $sens => $fleche)
                                        <form method="POST" action="{{ route('memoire.references.deplacer', [$memoire, $reference]) }}">
                                            @csrf
                                            <input type="hidden" name="sens" value="{{ $sens }}">
                                            <button class="px-1.5 rounded hover:bg-gray-100" title="{{ $sens === 'haut' ? 'Monter' : 'Descendre' }}">{{ $fleche }}</button>
                                        </form>
                                    @endforeach
                                </span>
                            @endif
                            <form method="POST" action="{{ route('memoire.references.destroy', [$memoire, $reference]) }}" onsubmit="return confirm('Supprimer cette référence ?')">
                                @csrf
                                @method('DELETE')
                                <button class="text-red-600 hover:underline">Supprimer</button>
                            </form>
                        </div>
                    @endif
                </article>
            @empty
                <p class="text-gray-500 border-t pt-4">Aucune référence pour l'instant. Le Word garde la consigne à la place de la bibliographie.</p>
            @endforelse
        </section>

        @if ($peutRediger)
            <section id="formulaire" class="lg:w-96 w-full shrink-0 bg-white rounded-lg shadow p-6 self-start" x-data="{ type: @js($typeChoisi), champs: @js(array_map('array_keys', $champs)) }">
                <h2 class="text-lg font-bold text-gray-800 mb-3">{{ $enCours ? 'Modifier la référence' : 'Ajouter une référence' }}</h2>
                <form method="POST" action="{{ $enCours ? route('memoire.references.update', [$memoire, $enCours]) : route('memoire.references.store', $memoire) }}" class="space-y-3 text-sm">
                    @csrf
                    @if ($enCours)
                        @method('PUT')
                    @endif

                    <div>
                        <label for="type" class="block font-semibold text-gray-700 mb-1">Type de document</label>
                        <select id="type" name="type" x-model="type" class="w-full px-2 py-1.5 border rounded">
                            @foreach (\App\Models\MemoireReference::TYPES as $cle => $libelle)
                                <option value="{{ $cle }}" @selected($typeChoisi === $cle)>{{ $libelle }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="auteurs" class="block font-semibold text-gray-700 mb-1">Auteurs</label>
                        <textarea id="auteurs" name="auteurs" rows="3" required class="w-full px-2 py-1.5 border rounded" placeholder="SAWADOGO, Issa&#10;OUÉDRAOGO, Awa">{{ $valeur('auteurs') }}</textarea>
                        <p class="text-xs text-gray-500 mt-1">Un auteur par ligne : NOM, Prénom. Pour un organisme, son nom seul.</p>
                    </div>

                    <div class="flex gap-3">
                        <div class="w-28">
                            <label for="annee" class="block font-semibold text-gray-700 mb-1">Année</label>
                            <input id="annee" name="annee" maxlength="30" value="{{ $valeur('annee') }}" class="w-full px-2 py-1.5 border rounded" placeholder="2024">
                        </div>
                        <p class="text-xs text-gray-500 self-end pb-1">Vide si le document n'est pas daté.</p>
                    </div>

                    <div>
                        <label for="titre" class="block font-semibold text-gray-700 mb-1">Titre</label>
                        <textarea id="titre" name="titre" rows="2" required maxlength="1000" class="w-full px-2 py-1.5 border rounded">{{ $valeur('titre') }}</textarea>
                    </div>

                    @php
                        $libelles = [];
                        foreach ($champs as $type => $liste) {
                            foreach ($liste as $champ => $libelle) {
                                $libelles[$champ][$type] = $libelle;
                            }
                        }
                    @endphp
                    @foreach ($libelles as $champ => $parType)
                        <div x-show="champs[type].includes(@js($champ))" x-cloak>
                            <label for="{{ $champ }}" class="block font-semibold text-gray-700 mb-1">
                                @foreach ($parType as $type => $libelle)
                                    <span x-show="type === @js($type)">{{ $libelle }}</span>
                                @endforeach
                            </label>
                            <input id="{{ $champ }}" name="{{ $champ }}" type="{{ $champ === 'consulte_le' ? 'date' : 'text' }}" value="{{ $valeur($champ) }}" class="w-full px-2 py-1.5 border rounded" :disabled="! champs[type].includes(@js($champ))">
                        </div>
                    @endforeach

                    <div class="flex gap-2 pt-1">
                        <button class="flex-1 bg-blue-600 hover:bg-blue-700 text-white font-semibold py-2 rounded">{{ $enCours ? 'Enregistrer' : 'Ajouter' }}</button>
                        @if ($enCours)
                            <a href="{{ route('memoire.bibliographie', $memoire) }}" class="px-3 py-2 border rounded hover:bg-gray-50">Annuler</a>
                        @endif
                    </div>
                </form>
            </section>
        @endif
    </div>
@endsection
