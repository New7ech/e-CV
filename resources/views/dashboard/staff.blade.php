@extends('layouts.app')

@section('title', 'Tableau de bord')
@section('verre', '1')
@section('body_class', 'tdb min-h-screen text-slate-800 antialiased')

@push('head')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Geist:wght@400;500;600;700&family=Geist+Mono:wght@400;500&display=swap" rel="stylesheet">
    <style>
        .tdb {
            font-family: 'Geist', 'Inter', ui-sans-serif, system-ui, sans-serif; font-feature-settings: "liga", "tnum";
            background:
                radial-gradient(at 8% 12%, #c7d2fe 0, transparent 42%),
                radial-gradient(at 92% 6%, #fbcfe8 0, transparent 40%),
                radial-gradient(at 85% 85%, #bae6fd 0, transparent 45%),
                radial-gradient(at 4% 92%, #ddd6fe 0, transparent 42%),
                radial-gradient(at 50% 50%, #e0f2fe 0, transparent 60%),
                #f5f3ff;
            background-attachment: fixed;
        }
        .tdb .mono { font-family: 'Geist Mono', ui-monospace, SFMono-Regular, Menlo, monospace; }
        /* Formes de couleur vives, fixes, qui passent derrière le verre */
        .bulles { position: fixed; inset: 0; z-index: -1; pointer-events: none; overflow: hidden; }
        .bulles span { position: absolute; border-radius: 9999px; filter: blur(42px); opacity: .75; }
        .bulles .b1 { width: 460px; height: 460px; left: -120px; top: 120px; background: radial-gradient(circle at 30% 30%, #818cf8, #6366f1 60%, transparent 70%); animation: flotte 16s ease-in-out infinite alternate; }
        .bulles .b2 { width: 420px; height: 420px; left: 34%; top: 260px; background: radial-gradient(circle at 30% 30%, #f9a8d4, #ec4899 60%, transparent 70%); animation: flotte 20s ease-in-out infinite alternate-reverse; }
        .bulles .b3 { width: 380px; height: 380px; right: -80px; top: 80px; background: radial-gradient(circle at 30% 30%, #67e8f9, #06b6d4 60%, transparent 70%); animation: flotte 18s ease-in-out infinite alternate; }
        .bulles .b4 { width: 400px; height: 400px; right: 12%; bottom: -120px; background: radial-gradient(circle at 30% 30%, #d8b4fe, #a855f7 60%, transparent 70%); animation: flotte 22s ease-in-out infinite alternate-reverse; }
        .bulles .b5 { width: 300px; height: 300px; left: 10%; bottom: -60px; background: radial-gradient(circle at 30% 30%, #fde68a, #f59e0b 60%, transparent 70%); animation: flotte 19s ease-in-out infinite alternate; }
        @keyframes flotte { from { transform: translate(0, 0) scale(1); } to { transform: translate(50px, -40px) scale(1.1); } }
        .verre {
            position: relative; isolation: isolate;
            background: linear-gradient(135deg, rgba(255,255,255,.42) 0%, rgba(255,255,255,.14) 100%);
            border: 1.5px solid rgba(255,255,255,.7);
            backdrop-filter: blur(18px) saturate(180%); -webkit-backdrop-filter: blur(18px) saturate(180%);
            box-shadow: 0 12px 40px -10px rgba(49,46,129,.28), inset 0 1px 1px rgba(255,255,255,.95), inset 0 -1px 1px rgba(255,255,255,.25);
        }
        /* Reflet de lumière en haut à gauche, comme sur une plaque de verre */
        .verre::before {
            content: ""; position: absolute; inset: 0; z-index: -1; border-radius: inherit; pointer-events: none;
            background: linear-gradient(120deg, rgba(255,255,255,.55) 0%, rgba(255,255,255,.08) 28%, transparent 45%);
        }
        .verre-survol { transition: transform .25s, box-shadow .25s; }
        .verre-survol:hover { transform: translateY(-3px); box-shadow: 0 20px 50px -10px rgba(79,70,229,.35), inset 0 1px 1px rgba(255,255,255,.95); }
        .degrade { background: linear-gradient(90deg, #4f46e5 0%, #9333ea 50%, #db2777 100%); -webkit-background-clip: text; background-clip: text; color: transparent; }
        @keyframes pouls { 0%,100% { box-shadow: 0 0 0 0 rgba(16,185,129,.5); } 50% { box-shadow: 0 0 0 6px rgba(16,185,129,0); } }
        .pouls { animation: pouls 2s ease-in-out infinite; }
        @keyframes trace { from { stroke-dashoffset: var(--long); } to { stroke-dashoffset: 0; } }
        .trace { stroke-dasharray: var(--long); animation: trace 1.4s cubic-bezier(.2,.7,.2,1) both; }
        @keyframes monte { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }
        .monte { animation: monte .6s cubic-bezier(.2,.7,.2,1) both; }
        @media (prefers-reduced-motion: reduce) { .pouls, .trace, .monte, .bulles span { animation: none !important; } }
    </style>
@endpush

@php
    $couleurs = ['cv' => '#3B82F6', 'lettre' => '#F59E0B', 'memoire' => '#A855F7'];
    $libelles = ['cv' => 'CV', 'lettre' => 'Lettres', 'memoire' => 'Mémoires'];
    $evolution = $moisPrecedent > 0 ? (int) round(($documentsMois - $moisPrecedent) * 100 / $moisPrecedent) : null;
    $nomClient = fn ($c) => $c ? (trim(($c->prenom ?? '').' '.($c->nom_famille ?? '')) ?: ($c->nom ?? 'Client')) : 'Client';
    $heure = (int) now()->format('H');
    $totaux = array_map(fn ($j) => $j['cv'] + $j['lettre'] + $j['memoire'], $jours);

    // Courbe lissée (SVG) à partir d'une série de valeurs.
    $courbe = function (array $valeurs, float $l, float $h, float $marge = 6) {
        $n = count($valeurs);
        $max = max(1, max($valeurs));
        $pts = [];
        foreach ($valeurs as $i => $v) {
            $pts[] = [$n > 1 ? $i * $l / ($n - 1) : 0, $marge + ($h - 2 * $marge) * (1 - $v / $max)];
        }
        $d = 'M'.round($pts[0][0], 1).','.round($pts[0][1], 1);
        for ($i = 1; $i < $n; $i++) {
            [$x0, $y0] = $pts[$i - 1];
            [$x1, $y1] = $pts[$i];
            $cx = ($x0 + $x1) / 2;
            $d .= ' C'.round($cx, 1).','.round($y0, 1).' '.round($cx, 1).','.round($y1, 1).' '.round($x1, 1).','.round($y1, 1);
        }

        return ['ligne' => $d, 'aire' => $d.' L'.$l.','.$h.' L0,'.$h.' Z', 'points' => $pts];
    };
    $grand = $courbe($totaux, 640, 220, 18);
    $sparkDocs = $courbe($totaux, 120, 36, 4);
    $sparkCaisse = $courbe($encaissementsJours, 120, 36, 4);
    $sparkClients = $courbe($clientsJours, 120, 36, 4);

    // Anneau : segments en pointillés sur un cercle de circonférence 100.
    $segments = [];
    $decalage = 0;
    foreach ($ceMois as $cle => $n) {
        if ($documentsMois > 0 && $n > 0) {
            $part = $n * 100 / $documentsMois;
            $segments[] = ['couleur' => $couleurs[$cle], 'part' => max(0.1, $part - 1.2), 'decalage' => -$decalage];
            $decalage += $part;
        }
    }
    $pastilles = [
        'brouillon' => 'bg-slate-500/10 text-slate-600 ring-slate-400/30',
        'en_cours' => 'bg-blue-500/10 text-blue-700 ring-blue-500/25',
        'a_relire' => 'bg-amber-500/15 text-amber-700 ring-amber-500/30',
        'termine' => 'bg-emerald-500/10 text-emerald-700 ring-emerald-500/25',
        'livre' => 'bg-emerald-500/10 text-emerald-700 ring-emerald-500/25',
    ];
@endphp

@section('content')
    <div class="bulles" aria-hidden="true"><span class="b1"></span><span class="b2"></span><span class="b3"></span><span class="b4"></span><span class="b5"></span></div>
    {{-- En-tête --}}
    <header class="monte mb-10 flex flex-wrap items-end justify-between gap-6 pt-2">
        <div>
            <div class="mono mb-4 inline-flex items-center gap-2 rounded-full verre px-3 py-1 text-[11px] uppercase tracking-[0.18em] text-slate-600">
                <span class="pouls h-1.5 w-1.5 rounded-full bg-emerald-400"></span>
                Secrétariat · en direct
            </div>
            <h1 class="text-4xl font-semibold tracking-[-0.04em] md:text-5xl">
                <span class="text-slate-700">{{ $heure < 18 ? 'Bonjour' : 'Bonsoir' }},</span>
                <span class="degrade">{{ auth()->user()->name }}</span>
            </h1>
            <p class="mono mt-3 text-sm font-medium text-slate-600">{{ now()->locale('fr')->translatedFormat('l j F Y') }} · {{ now()->format('H:i') }}</p>
        </div>
        <div class="flex flex-wrap gap-2.5">
            <a href="{{ route('clients.create') }}" class="inline-flex items-center gap-2 rounded-full bg-gradient-to-r from-indigo-500 via-violet-500 to-fuchsia-500 px-5 py-2.5 text-sm font-semibold text-white shadow-[0_10px_30px_-8px_rgba(124,58,237,.6)] transition hover:brightness-110">
                <span class="text-base leading-none">+</span> Nouveau client
            </a>
            <a href="{{ route('clients.index') }}" class="verre rounded-full px-5 py-2.5 text-sm font-medium text-slate-700 transition hover:text-indigo-600">Clients</a>
            <a href="{{ route('demandes.index') }}" class="verre rounded-full px-5 py-2.5 text-sm font-medium text-slate-700 transition hover:text-indigo-600">Demandes</a>
        </div>
    </header>

    {{-- Chiffres clés --}}
    <section class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @php
            $cartes = [
                ['libelle' => 'Documents ce mois', 'valeur' => $documentsMois, 'suffixe' => '', 'spark' => $sparkDocs, 'couleur' => '#3B82F6',
                    'note' => $evolution === null ? 'Premier mois' : ($evolution >= 0 ? '+' : '−').abs($evolution).' % vs mois dernier', 'ton' => $evolution === null ? 'neutre' : ($evolution >= 0 ? 'bon' : 'mauvais')],
                ['libelle' => 'Encaissé ce mois', 'valeur' => $encaisse, 'suffixe' => 'FCFA', 'spark' => $sparkCaisse, 'couleur' => '#10B981',
                    'note' => $paiementsMois.' paiement'.($paiementsMois > 1 ? 's' : ''), 'ton' => 'neutre'],
                ['libelle' => 'Demandes à traiter', 'valeur' => $aTraiter, 'suffixe' => '', 'spark' => null, 'couleur' => '#F59E0B',
                    'note' => $aTraiter > 0 ? 'En cours ou à relire' : 'Tout est à jour', 'ton' => $aTraiter > 0 ? 'alerte' : 'bon'],
                ['libelle' => 'Clients', 'valeur' => $clients, 'suffixe' => '', 'spark' => $sparkClients, 'couleur' => '#A855F7',
                    'note' => '+'.$nouveauxClients.' ce mois', 'ton' => 'neutre'],
            ];
            $tons = ['bon' => 'text-emerald-700 bg-emerald-500/10', 'mauvais' => 'text-rose-700 bg-rose-500/10', 'alerte' => 'text-amber-700 bg-amber-500/15', 'neutre' => 'text-slate-700 bg-white/70'];
        @endphp
        @foreach ($cartes as $i => $c)
            <div class="verre verre-survol monte relative overflow-hidden rounded-2xl p-5" style="animation-delay: {{ 80 + $i * 70 }}ms">
                <p class="mono text-[11px] uppercase tracking-[0.16em] text-slate-600">{{ $c['libelle'] }}</p>
                <div class="mt-4 flex items-end justify-between gap-3">
                    <p class="{{ $c['valeur'] >= 10000 ? 'text-[2rem]' : 'text-[2.6rem]' }} whitespace-nowrap font-semibold leading-none tracking-[-0.04em] text-slate-900">
                        <span data-compteur="{{ $c['valeur'] }}">{{ number_format($c['valeur'], 0, ',', ' ') }}</span>
                        @if ($c['suffixe'])<span class="mono ml-1 text-sm font-normal tracking-normal text-slate-500">{{ $c['suffixe'] }}</span>@endif
                    </p>
                    @if ($c['spark'])
                        <svg viewBox="0 0 120 36" class="h-9 w-[96px] flex-none overflow-visible sm:w-[120px]" aria-hidden="true">
                            <defs>
                                <linearGradient id="sp{{ $i }}" x1="0" y1="0" x2="0" y2="1">
                                    <stop offset="0" stop-color="{{ $c['couleur'] }}" stop-opacity=".35"/><stop offset="1" stop-color="{{ $c['couleur'] }}" stop-opacity="0"/>
                                </linearGradient>
                            </defs>
                            <path d="{{ $c['spark']['aire'] }}" fill="url(#sp{{ $i }})"/>
                            <path d="{{ $c['spark']['ligne'] }}" fill="none" stroke="{{ $c['couleur'] }}" stroke-width="1.6" stroke-linecap="round" class="trace" style="--long: 400"/>
                        </svg>
                    @else
                        <div class="flex h-9 items-end gap-1" aria-hidden="true">
                            @for ($k = 0; $k < 8; $k++)
                                <span class="w-1.5 rounded-full {{ $k < min(8, $aTraiter) ? 'bg-amber-400' : 'bg-slate-900/10' }}" style="height: {{ 30 + ($k % 3) * 25 }}%"></span>
                            @endfor
                        </div>
                    @endif
                </div>
                <span class="mono mt-4 inline-block rounded-md px-2 py-0.5 text-[11px] {{ $tons[$c['ton']] }}">{{ $c['note'] }}</span>
            </div>
        @endforeach
    </section>

    {{-- Graphiques --}}
    <section class="mb-6 grid gap-4 lg:grid-cols-3">
        <div class="verre monte min-w-0 rounded-2xl p-6 lg:col-span-2" style="animation-delay: 360ms">
            <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
                <div>
                    <p class="mono text-[11px] uppercase tracking-[0.16em] text-slate-600">Production · 14 jours</p>
                    <p class="mt-2 text-2xl font-semibold tracking-tight text-slate-900">{{ array_sum($totaux) }} <span class="text-base font-normal text-slate-500">documents</span></p>
                </div>
                <div class="mono flex flex-wrap gap-4 text-xs text-slate-600">
                    @foreach ($libelles as $cle => $libelle)
                        <span class="flex items-center gap-2"><span class="h-2 w-2 rounded-full" style="background: {{ $couleurs[$cle] }}; box-shadow: 0 0 10px {{ $couleurs[$cle] }}"></span>{{ $libelle }} <span class="text-slate-600">{{ array_sum(array_column($jours, $cle)) }}</span></span>
                    @endforeach
                </div>
            </div>

            <div class="relative">
                <svg viewBox="0 0 640 220" preserveAspectRatio="none" class="h-56 w-full overflow-visible" aria-label="Documents produits par jour">
                    <defs>
                        <linearGradient id="aire" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0" stop-color="#6366F1" stop-opacity=".30"/><stop offset=".7" stop-color="#EC4899" stop-opacity=".06"/><stop offset="1" stop-color="#EC4899" stop-opacity="0"/>
                        </linearGradient>
                        <linearGradient id="trait" x1="0" y1="0" x2="1" y2="0">
                            <stop offset="0" stop-color="#3B82F6"/><stop offset=".55" stop-color="#8B5CF6"/><stop offset="1" stop-color="#EC4899"/>
                        </linearGradient>
                    </defs>
                    @for ($k = 1; $k <= 3; $k++)
                        <line x1="0" x2="640" y1="{{ $k * 55 }}" y2="{{ $k * 55 }}" stroke="rgba(15,23,42,.10)" stroke-dasharray="3 5" vector-effect="non-scaling-stroke"/>
                    @endfor
                    <path d="{{ $grand['aire'] }}" fill="url(#aire)"/>
                    <path d="{{ $grand['ligne'] }}" fill="none" stroke="url(#trait)" stroke-width="2.2" stroke-linecap="round" vector-effect="non-scaling-stroke" class="trace" style="--long: 1400"/>
                </svg>
                {{-- Points et valeurs (en HTML pour rester ronds quand le graphique s'étire) --}}
                <div class="pointer-events-none absolute inset-0">
                    @foreach ($grand['points'] as $i => [$px, $py])
                        <div class="group pointer-events-auto absolute -translate-x-1/2 -translate-y-1/2" style="left: {{ $px / 6.4 }}%; top: {{ $py / 2.2 }}%">
                            <span class="block h-2.5 w-2.5 rounded-full border-2 border-white shadow {{ $jours[$i]['date']->isToday() ? 'bg-fuchsia-500 ring-4 ring-fuchsia-400/30' : 'bg-indigo-500' }}"></span>
                            <div class="mono pointer-events-none absolute bottom-4 left-1/2 hidden -translate-x-1/2 whitespace-nowrap rounded-lg border border-white bg-white/95 px-3 py-2 text-[11px] text-slate-600 shadow-xl group-hover:block">
                                <p class="mb-1 text-slate-400">{{ $jours[$i]['date']->locale('fr')->translatedFormat('D j M') }}</p>
                                @foreach ($libelles as $cle => $libelle)
                                    <p><span style="color: {{ $couleurs[$cle] }}">●</span> {{ $libelle }} <span class="text-slate-900">{{ $jours[$i][$cle] }}</span></p>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
            <div class="mono mt-3 flex justify-between text-[10px] text-slate-600">
                @foreach ($jours as $i => $jour)
                    <span class="{{ $jour['date']->isToday() ? 'font-semibold text-slate-800' : '' }} {{ $i % 2 === 1 && ! $jour['date']->isToday() ? 'hidden sm:inline' : '' }}">{{ $jour['date']->isToday() ? 'Auj.' : $jour['date']->format('d/m') }}</span>
                @endforeach
            </div>
        </div>

        <div class="verre monte rounded-2xl p-6" style="animation-delay: 420ms">
            <p class="mono text-[11px] uppercase tracking-[0.16em] text-slate-600">Répartition du mois</p>
            <div class="relative mx-auto mt-6 h-48 w-48">
                <svg viewBox="0 0 42 42" class="h-full w-full -rotate-90" aria-hidden="true">
                    <circle cx="21" cy="21" r="15.915" fill="none" stroke="rgba(15,23,42,.07)" stroke-width="3.2"/>
                    @foreach ($segments as $seg)
                        <circle cx="21" cy="21" r="15.915" fill="none" stroke="{{ $seg['couleur'] }}" stroke-width="3.2" stroke-linecap="round"
                                stroke-dasharray="{{ round($seg['part'], 2) }} {{ round(100 - $seg['part'], 2) }}" stroke-dashoffset="{{ round($seg['decalage'], 2) }}"
/>
                    @endforeach
                </svg>
                <div class="absolute inset-0 flex flex-col items-center justify-center">
                    <span class="text-4xl font-semibold tracking-[-0.04em] text-slate-900" data-compteur="{{ $documentsMois }}">{{ $documentsMois }}</span>
                    <span class="mono text-[10px] uppercase tracking-[0.2em] text-slate-500">documents</span>
                </div>
            </div>
            <ul class="mt-7 space-y-3">
                @foreach ($ceMois as $cle => $n)
                    @php($pct = $documentsMois ? round($n * 100 / $documentsMois) : 0)
                    <li>
                        <div class="mb-1.5 flex items-center justify-between text-sm">
                            <span class="text-slate-700">{{ $libelles[$cle] }}</span>
                            <span class="mono text-xs text-slate-500"><span class="text-slate-900">{{ $n }}</span> · {{ $pct }} %</span>
                        </div>
                        <div class="h-1.5 overflow-hidden rounded-full bg-slate-900/5">
                            <div class="h-full rounded-full" style="width: {{ $pct }}%; background: {{ $couleurs[$cle] }}; box-shadow: 0 0 10px {{ $couleurs[$cle] }}66"></div>
                        </div>
                    </li>
                @endforeach
            </ul>
        </div>
    </section>

    {{-- Listes --}}
    <section class="grid gap-4 lg:grid-cols-3">
        <div class="verre monte min-w-0 rounded-2xl p-6 lg:col-span-2" style="animation-delay: 480ms">
            <div class="mb-3 flex items-center justify-between">
                <p class="mono text-[11px] uppercase tracking-[0.16em] text-slate-600">Demandes à traiter</p>
                <a href="{{ route('demandes.index') }}" class="mono text-xs text-indigo-600 transition hover:text-indigo-800">Tout voir →</a>
            </div>
            @forelse ($demandes as $demande)
                @php($nom = $nomClient($demande->client))
                <a href="{{ route('demandes.show', $demande) }}" class="-mx-3 flex items-center justify-between gap-4 rounded-xl px-3 py-3 transition hover:bg-white/50">
                    <div class="flex min-w-0 items-center gap-3.5">
                        <span class="relative flex h-10 w-10 flex-none items-center justify-center rounded-full p-[1.5px]" style="background: conic-gradient(from 210deg, #6366F1, #A855F7, #EC4899, #38BDF8, #6366F1)">
                            <span class="flex h-full w-full items-center justify-center rounded-full bg-white text-sm font-semibold text-slate-800">{{ mb_strtoupper(mb_substr($nom, 0, 1)) }}</span>
                        </span>
                        <div class="min-w-0">
                            <p class="truncate font-medium text-slate-900">{{ $nom }}</p>
                            <p class="mono truncate text-xs text-slate-500">{{ $demande->typeLabel() }} · {{ $demande->updated_at->locale('fr')->diffForHumans() }}</p>
                        </div>
                    </div>
                    <span class="mono flex-none rounded-full px-2.5 py-1 text-[11px] ring-1 {{ $pastilles[$demande->statut] ?? $pastilles['brouillon'] }}">{{ $demande->statutLabel() }}</span>
                </a>
            @empty
                <div class="rounded-xl border border-dashed border-emerald-500/30 bg-emerald-500/5 px-4 py-8 text-center text-sm text-emerald-700">Aucune demande en attente. Tout est à jour.</div>
            @endforelse
        </div>

        <div class="min-w-0 space-y-4">
            <div class="verre monte rounded-2xl p-6" style="animation-delay: 540ms">
                <p class="mono mb-5 text-[11px] uppercase tracking-[0.16em] text-slate-600">Activité récente</p>
                <ol class="relative space-y-5 before:absolute before:bottom-1 before:left-[5px] before:top-1 before:w-px before:bg-gradient-to-b before:from-indigo-400/60 before:via-fuchsia-400/40 before:to-transparent">
                    @forelse ($activite as $entree)
                        <li class="relative pl-6">
                            <span class="absolute left-0 top-1.5 h-[11px] w-[11px] rounded-full border-2 border-white bg-indigo-500 shadow-[0_0_10px_rgba(99,102,241,.6)]"></span>
                            <p class="text-sm leading-snug text-slate-800">{{ \Illuminate\Support\Str::limit($entree->details ?: $entree->action, 80) }}</p>
                            <p class="mono mt-1 text-[11px] text-slate-500">{{ $entree->auteur() }} · {{ $entree->created_at->locale('fr')->diffForHumans() }}</p>
                        </li>
                    @empty
                        <li class="pl-6 text-sm text-slate-500">Les actions du secrétariat apparaîtront ici.</li>
                    @endforelse
                </ol>
            </div>

            <div class="verre monte overflow-hidden rounded-2xl" style="animation-delay: 600ms">
                <div class="flex items-center gap-1.5 border-b border-white/70 px-4 py-2.5">
                    <span class="h-2.5 w-2.5 rounded-full bg-rose-400"></span><span class="h-2.5 w-2.5 rounded-full bg-amber-400"></span><span class="h-2.5 w-2.5 rounded-full bg-emerald-400"></span>
                    <span class="mono ml-2 text-[11px] text-slate-500">e-cv · état du système</span>
                </div>
                <div class="mono space-y-2.5 p-4 text-[12.5px]">
                    <p class="flex justify-between"><span class="text-slate-500">ia.redaction</span>
                        @if ($iaActive)
                            <span class="flex items-center gap-2 text-emerald-700"><span class="pouls h-1.5 w-1.5 rounded-full bg-emerald-500"></span>active</span>
                        @else
                            <span class="flex items-center gap-2 text-amber-700"><span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>non configurée</span>
                        @endif
                    </p>
                    <p class="flex justify-between"><span class="text-slate-500">documents.total</span><span class="text-slate-900">{{ $totalDocuments }}</span></p>
                    <p class="flex justify-between"><span class="text-slate-500">assistance</span><span class="text-indigo-600">Techné</span></p>
                    <p class="text-slate-400">$ <span class="inline-block h-3.5 w-1.5 translate-y-0.5 animate-pulse bg-indigo-400"></span></p>
                </div>
            </div>
        </div>
    </section>

    <script>
        // Les chiffres défilent jusqu'à leur valeur à l'ouverture.
        (() => {
            if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
            const format = n => Math.round(n).toLocaleString('fr-FR').replace(/\u202f|\u00a0/g, ' ');
            document.querySelectorAll('[data-compteur]').forEach(el => {
                const fin = Number(el.dataset.compteur) || 0;
                const debut = performance.now();
                const pas = t => {
                    const p = Math.min(1, (t - debut) / 1100);
                    el.textContent = format(fin * (1 - Math.pow(1 - p, 3)));
                    if (p < 1) requestAnimationFrame(pas);
                };
                requestAnimationFrame(pas);
            });
        })();
    </script>
@endsection
