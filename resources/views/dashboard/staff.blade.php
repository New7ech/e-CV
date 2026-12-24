@extends('layouts.app')

@section('title', 'Tableau de bord')

@php
    $couleurs = ['cv' => '#1E3A8A', 'lettre' => '#D97706', 'memoire' => '#0F766E'];
    $libelles = ['cv' => 'CV', 'lettre' => 'Lettres', 'memoire' => 'Mémoires'];
    $maxJour = max(1, collect($jours)->map(fn ($j) => $j['cv'] + $j['lettre'] + $j['memoire'])->max());
    $evolution = $moisPrecedent > 0 ? (int) round(($documentsMois - $moisPrecedent) * 100 / $moisPrecedent) : null;
    $nomClient = fn ($c) => $c ? (trim(($c->prenom ?? '').' '.($c->nom_famille ?? '')) ?: ($c->nom ?? 'Client')) : 'Client';

    // Anneau de répartition du mois (dégradé conique).
    $anneau = [];
    $cumul = 0;
    foreach ($ceMois as $cle => $n) {
        if ($documentsMois > 0 && $n > 0) {
            $part = $n * 100 / $documentsMois;
            $anneau[] = $couleurs[$cle].' '.$cumul.'% '.($cumul + $part).'%';
            $cumul += $part;
        }
    }
    $anneau = $anneau ? implode(', ', $anneau) : '#E5E7EB 0% 100%';
    $heure = (int) now()->format('H');
@endphp

@section('content')
    {{-- En-tête --}}
    <header class="mb-8 rounded-2xl bg-gradient-to-r from-slate-900 via-blue-950 to-slate-900 px-6 py-7 text-white shadow-lg md:px-8">
        <div class="flex flex-wrap items-center justify-between gap-6">
            <div>
                <p class="text-sm font-medium uppercase tracking-widest text-amber-400">{{ now()->locale('fr')->translatedFormat('l j F Y') }}</p>
                <h1 class="mt-1 text-3xl font-bold">{{ $heure < 18 ? 'Bonjour' : 'Bonsoir' }}, {{ auth()->user()->name }}</h1>
                <p class="mt-1 text-slate-300">Voici l'activité du secrétariat ce mois-ci.</p>
            </div>
            <div class="flex flex-wrap gap-3">
                <a href="{{ route('clients.create') }}" class="rounded-lg bg-amber-500 px-5 py-2.5 font-semibold text-slate-900 shadow hover:bg-amber-400">+ Nouveau client</a>
                <a href="{{ route('clients.index') }}" class="rounded-lg bg-white/10 px-5 py-2.5 font-semibold text-white ring-1 ring-white/20 hover:bg-white/20">Clients</a>
                <a href="{{ route('demandes.index') }}" class="rounded-lg bg-white/10 px-5 py-2.5 font-semibold text-white ring-1 ring-white/20 hover:bg-white/20">Demandes</a>
            </div>
        </div>
    </header>

    {{-- Chiffres clés --}}
    <section class="mb-8 grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
        <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-gray-100">
            <div class="flex items-center justify-between">
                <p class="text-sm font-medium text-gray-500">Documents ce mois</p>
                <span class="flex h-10 w-10 items-center justify-center rounded-full bg-blue-50 text-xl">📄</span>
            </div>
            <p class="mt-3 text-4xl font-bold text-slate-900">{{ $documentsMois }}</p>
            <p class="mt-1 text-sm {{ $evolution === null ? 'text-gray-500' : ($evolution >= 0 ? 'text-green-600' : 'text-red-600') }}">
                @if ($evolution === null)
                    Premier mois d'activité
                @else
                    {{ $evolution >= 0 ? '▲' : '▼' }} {{ abs($evolution) }} % par rapport au mois dernier
                @endif
            </p>
        </div>

        <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-gray-100">
            <div class="flex items-center justify-between">
                <p class="text-sm font-medium text-gray-500">Encaissé ce mois</p>
                <span class="flex h-10 w-10 items-center justify-center rounded-full bg-green-50 text-xl">💰</span>
            </div>
            <p class="mt-3 text-3xl font-bold text-slate-900">{{ number_format($encaisse, 0, ',', ' ') }} <span class="text-lg font-semibold text-gray-500">FCFA</span></p>
            <p class="mt-1 text-sm text-gray-500">{{ $paiementsMois }} paiement{{ $paiementsMois > 1 ? 's' : '' }} reçu{{ $paiementsMois > 1 ? 's' : '' }}</p>
        </div>

        <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-gray-100">
            <div class="flex items-center justify-between">
                <p class="text-sm font-medium text-gray-500">Demandes à traiter</p>
                <span class="flex h-10 w-10 items-center justify-center rounded-full bg-amber-50 text-xl">⏳</span>
            </div>
            <p class="mt-3 text-4xl font-bold {{ $aTraiter > 0 ? 'text-amber-600' : 'text-slate-900' }}">{{ $aTraiter }}</p>
            <p class="mt-1 text-sm text-gray-500">En cours ou à relire</p>
        </div>

        <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-gray-100">
            <div class="flex items-center justify-between">
                <p class="text-sm font-medium text-gray-500">Clients</p>
                <span class="flex h-10 w-10 items-center justify-center rounded-full bg-teal-50 text-xl">👥</span>
            </div>
            <p class="mt-3 text-4xl font-bold text-slate-900">{{ $clients }}</p>
            <p class="mt-1 text-sm text-gray-500">+{{ $nouveauxClients }} ce mois</p>
        </div>
    </section>

    {{-- Graphiques --}}
    <section class="mb-8 grid gap-5 lg:grid-cols-3">
        <div class="rounded-2xl bg-white p-6 shadow-sm ring-1 ring-gray-100 lg:col-span-2 min-w-0">
            <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-lg font-semibold text-slate-900">Documents produits · 14 derniers jours</h2>
                <div class="flex gap-4 text-sm text-gray-600">
                    @foreach ($libelles as $cle => $libelle)
                        <span class="flex items-center gap-1.5"><span class="h-3 w-3 rounded-sm" style="background: {{ $couleurs[$cle] }}"></span>{{ $libelle }}</span>
                    @endforeach
                </div>
            </div>
            <div class="flex h-56 items-end gap-1.5 border-b border-gray-200 sm:gap-2">
                @foreach ($jours as $jour)
                    @php $total = $jour['cv'] + $jour['lettre'] + $jour['memoire']; @endphp
                    <div class="group relative flex h-full flex-1 flex-col justify-end" title="{{ $jour['date']->locale('fr')->translatedFormat('l j F') }} : {{ $total }} document(s)">
                        @if ($total > 0)
                            <span class="mb-1 text-center text-xs font-semibold text-gray-600">{{ $total }}</span>
                        @endif
                        <div class="flex w-full flex-col-reverse overflow-hidden rounded-t-md" style="height: {{ $total * 100 / $maxJour }}%">
                            @foreach (['cv', 'lettre', 'memoire'] as $cle)
                                @if ($jour[$cle] > 0)
                                    <div style="height: {{ $jour[$cle] * 100 / $total }}%; background: {{ $couleurs[$cle] }}" class="w-full border-t border-white/60"></div>
                                @endif
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
            <div class="mt-2 flex gap-1.5 sm:gap-2">
                @foreach ($jours as $i => $jour)
                    <span class="flex-1 text-center text-[11px] {{ $jour['date']->isToday() ? 'font-bold text-slate-900' : 'text-gray-400' }}">
                        {{ $i % 2 === 1 || $jour['date']->isToday() ? $jour['date']->format('d/m') : '' }}
                    </span>
                @endforeach
            </div>
        </div>

        <div class="rounded-2xl bg-white p-6 shadow-sm ring-1 ring-gray-100">
            <h2 class="mb-5 text-lg font-semibold text-slate-900">Répartition du mois</h2>
            <div class="flex flex-col items-center">
                <div class="relative h-44 w-44 rounded-full" style="background: conic-gradient({{ $anneau }})">
                    <div class="absolute inset-6 flex flex-col items-center justify-center rounded-full bg-white">
                        <span class="text-3xl font-bold text-slate-900">{{ $documentsMois }}</span>
                        <span class="text-xs text-gray-500">documents</span>
                    </div>
                </div>
                <ul class="mt-6 w-full space-y-2.5">
                    @foreach ($ceMois as $cle => $n)
                        <li class="flex items-center justify-between text-sm">
                            <span class="flex items-center gap-2 text-gray-700"><span class="h-3 w-3 rounded-full" style="background: {{ $couleurs[$cle] }}"></span>{{ $libelles[$cle] }}</span>
                            <span class="font-semibold text-slate-900">{{ $n }} <span class="font-normal text-gray-400">· {{ $documentsMois ? round($n * 100 / $documentsMois) : 0 }} %</span></span>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    </section>

    {{-- Listes --}}
    <section class="grid gap-5 lg:grid-cols-3">
        <div class="rounded-2xl bg-white p-6 shadow-sm ring-1 ring-gray-100 lg:col-span-2 min-w-0">
            <div class="mb-4 flex items-center justify-between">
                <h2 class="text-lg font-semibold text-slate-900">Demandes à traiter</h2>
                <a href="{{ route('demandes.index') }}" class="text-sm font-semibold text-blue-700 hover:underline">Tout voir →</a>
            </div>
            @forelse ($demandes as $demande)
                <a href="{{ route('demandes.show', $demande) }}" class="flex items-center justify-between gap-4 border-t border-gray-100 py-3 first:border-t-0 hover:bg-gray-50">
                    <div class="flex min-w-0 items-center gap-3">
                        <span class="flex h-10 w-10 flex-none items-center justify-center rounded-full bg-slate-100 font-semibold text-slate-700">
                            {{ mb_strtoupper(mb_substr($nomClient($demande->client), 0, 1)) }}
                        </span>
                        <div class="min-w-0">
                            <p class="truncate font-medium text-slate-900">{{ $nomClient($demande->client) }}</p>
                            <p class="truncate text-sm text-gray-500">{{ $demande->typeLabel() }} · {{ $demande->updated_at->locale('fr')->diffForHumans() }}</p>
                        </div>
                    </div>
                    <span class="flex-none rounded-full px-3 py-1 text-xs font-semibold {{ $demande->statutCouleur() }}">{{ $demande->statutLabel() }}</span>
                </a>
            @empty
                <p class="rounded-lg bg-green-50 px-4 py-6 text-center text-green-800">Aucune demande en attente. Tout est à jour ✔</p>
            @endforelse
        </div>

        <div class="min-w-0 space-y-5">
            <div class="rounded-2xl bg-white p-6 shadow-sm ring-1 ring-gray-100">
                <h2 class="mb-4 text-lg font-semibold text-slate-900">Activité récente</h2>
                <ol class="space-y-4">
                    @forelse ($activite as $entree)
                        <li class="flex gap-3">
                            <span class="mt-1.5 h-2.5 w-2.5 flex-none rounded-full bg-amber-500"></span>
                            <div class="min-w-0 text-sm">
                                <p class="text-slate-800">{{ \Illuminate\Support\Str::limit($entree->details ?: $entree->action, 80) }}</p>
                                <p class="text-gray-400">{{ $entree->auteur() }} · {{ $entree->created_at->locale('fr')->diffForHumans() }}</p>
                            </div>
                        </li>
                    @empty
                        <li class="text-sm text-gray-500">Les actions du secrétariat apparaîtront ici.</li>
                    @endforelse
                </ol>
            </div>

            <div class="rounded-2xl bg-slate-900 p-6 text-white shadow-sm">
                <h2 class="mb-4 text-lg font-semibold">État du système</h2>
                <ul class="space-y-3 text-sm">
                    <li class="flex items-center justify-between">
                        <span class="text-slate-300">Rédaction par l'IA</span>
                        @if ($iaActive)
                            <span class="flex items-center gap-2 font-semibold text-green-400"><span class="h-2 w-2 rounded-full bg-green-400"></span>Active</span>
                        @else
                            <span class="flex items-center gap-2 font-semibold text-amber-400"><span class="h-2 w-2 rounded-full bg-amber-400"></span>Non configurée</span>
                        @endif
                    </li>
                    <li class="flex items-center justify-between">
                        <span class="text-slate-300">Documents produits au total</span>
                        <span class="font-semibold">{{ $totalDocuments }}</span>
                    </li>
                    <li class="flex items-center justify-between">
                        <span class="text-slate-300">Assistance</span>
                        <span class="font-semibold text-amber-400">Techné</span>
                    </li>
                </ul>
            </div>
        </div>
    </section>
@endsection
