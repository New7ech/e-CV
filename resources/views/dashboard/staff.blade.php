@extends('layouts.app')

@section('title', 'Tableau de bord')
@section('sombre', '1')
@section('body_class', 'tdb min-h-screen bg-[#0A0A0B] text-zinc-100 antialiased')

@push('head')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Geist:wght@400;500;600;700&family=Geist+Mono:wght@400;500&display=swap" rel="stylesheet">
    <style>
        .tdb { font-family: 'Geist', 'Inter', ui-sans-serif, system-ui, sans-serif; font-feature-settings: "liga", "tnum"; }
        .tdb .mono { font-family: 'Geist Mono', ui-monospace, SFMono-Regular, Menlo, monospace; }
        /* Grille de fond et halos de lumière */
        .tdb::before {
            content: ""; position: fixed; inset: 0; z-index: -2; pointer-events: none;
            background-image: linear-gradient(rgba(255,255,255,.045) 1px, transparent 1px), linear-gradient(90deg, rgba(255,255,255,.045) 1px, transparent 1px);
            background-size: 56px 56px;
            mask-image: radial-gradient(ellipse 80% 60% at 50% 0%, #000 30%, transparent 80%);
            -webkit-mask-image: radial-gradient(ellipse 80% 60% at 50% 0%, #000 30%, transparent 80%);
        }
        .tdb::after {
            content: ""; position: fixed; z-index: -1; pointer-events: none; left: 50%; top: -260px; width: 1100px; height: 520px; transform: translateX(-50%);
            background: radial-gradient(closest-side, rgba(34,211,238,.22), transparent 70%) -260px 40px / 620px 420px no-repeat,
                        radial-gradient(closest-side, rgba(167,139,250,.22), transparent 70%) 260px 0 / 620px 420px no-repeat,
                        radial-gradient(closest-side, rgba(251,191,36,.12), transparent 70%) 520px 120px / 520px 360px no-repeat;
            filter: blur(20px);
        }
        .verre { background: linear-gradient(180deg, rgba(255,255,255,.055), rgba(255,255,255,.02)); border: 1px solid rgba(255,255,255,.09); backdrop-filter: blur(16px); -webkit-backdrop-filter: blur(16px); box-shadow: inset 0 1px 0 rgba(255,255,255,.06), 0 20px 40px -24px rgba(0,0,0,.8); }
        .verre-survol { transition: border-color .25s, transform .25s, box-shadow .25s; }
        .verre-survol:hover { border-color: rgba(255,255,255,.18); transform: translateY(-2px); box-shadow: inset 0 1px 0 rgba(255,255,255,.08), 0 24px 48px -20px rgba(34,211,238,.18); }
        .degrade { background: linear-gradient(90deg, #fff 0%, #a5f3fc 45%, #c4b5fd 100%); -webkit-background-clip: text; background-clip: text; color: transparent; }
        @keyframes pouls { 0%,100% { box-shadow: 0 0 0 0 rgba(52,211,153,.55); } 50% { box-shadow: 0 0 0 6px rgba(52,211,153,0); } }
        .pouls { animation: pouls 2s ease-in-out infinite; }
        @keyframes trace { from { stroke-dashoffset: var(--long); } to { stroke-dashoffset: 0; } }
        .trace { stroke-dasharray: var(--long); animation: trace 1.4s cubic-bezier(.2,.7,.2,1) both; }
        @keyframes monte { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }
        .monte { animation: monte .6s cubic-bezier(.2,.7,.2,1) both; }
        @media (prefers-reduced-motion: reduce) { .pouls, .trace, .monte { animation: none !important; } }
    </style>
@endpush

@php
    $couleurs = ['cv' => '#22D3EE', 'lettre' => '#FBBF24', 'memoire' => '#A78BFA'];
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
        'brouillon' => 'bg-zinc-500/15 text-zinc-300 ring-zinc-400/20',
        'en_cours' => 'bg-cyan-400/10 text-cyan-300 ring-cyan-400/25',
        'a_relire' => 'bg-amber-400/10 text-amber-300 ring-amber-400/25',
        'termine' => 'bg-emerald-400/10 text-emerald-300 ring-emerald-400/25',
        'livre' => 'bg-emerald-400/10 text-emerald-300 ring-emerald-400/25',
    ];
@endphp

@section('content')
    {{-- En-tête --}}
    <header class="monte mb-10 flex flex-wrap items-end justify-between gap-6 pt-2">
        <div>
            <div class="mono mb-4 inline-flex items-center gap-2 rounded-full border border-white/10 bg-white/[0.03] px-3 py-1 text-[11px] uppercase tracking-[0.18em] text-zinc-400">
                <span class="pouls h-1.5 w-1.5 rounded-full bg-emerald-400"></span>
                Secrétariat · en direct
            </div>
            <h1 class="text-4xl font-semibold tracking-[-0.04em] md:text-5xl">
                <span class="text-zinc-400">{{ $heure < 18 ? 'Bonjour' : 'Bonsoir' }},</span>
                <span class="degrade">{{ auth()->user()->name }}</span>
            </h1>
            <p class="mono mt-3 text-sm text-zinc-500">{{ now()->locale('fr')->translatedFormat('l j F Y') }} · {{ now()->format('H:i') }}</p>
        </div>
        <div class="flex flex-wrap gap-2.5">
            <a href="{{ route('clients.create') }}" class="inline-flex items-center gap-2 rounded-full bg-white px-5 py-2.5 text-sm font-semibold text-black shadow-[0_0_0_1px_rgba(255,255,255,.2),0_8px_30px_-8px_rgba(165,243,252,.5)] transition hover:bg-zinc-200">
                <span class="text-base leading-none">+</span> Nouveau client
            </a>
            <a href="{{ route('clients.index') }}" class="verre rounded-full px-5 py-2.5 text-sm font-medium text-zinc-200 transition hover:text-white">Clients</a>
            <a href="{{ route('demandes.index') }}" class="verre rounded-full px-5 py-2.5 text-sm font-medium text-zinc-200 transition hover:text-white">Demandes</a>
        </div>
    </header>

    {{-- Chiffres clés --}}
    <section class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @php
            $cartes = [
                ['libelle' => 'Documents ce mois', 'valeur' => $documentsMois, 'suffixe' => '', 'spark' => $sparkDocs, 'couleur' => '#22D3EE',
                    'note' => $evolution === null ? 'Premier mois' : ($evolution >= 0 ? '+' : '−').abs($evolution).' % vs mois dernier', 'ton' => $evolution === null ? 'neutre' : ($evolution >= 0 ? 'bon' : 'mauvais')],
                ['libelle' => 'Encaissé ce mois', 'valeur' => $encaisse, 'suffixe' => 'FCFA', 'spark' => $sparkCaisse, 'couleur' => '#34D399',
                    'note' => $paiementsMois.' paiement'.($paiementsMois > 1 ? 's' : ''), 'ton' => 'neutre'],
                ['libelle' => 'Demandes à traiter', 'valeur' => $aTraiter, 'suffixe' => '', 'spark' => null, 'couleur' => '#FBBF24',
                    'note' => $aTraiter > 0 ? 'En cours ou à relire' : 'Tout est à jour', 'ton' => $aTraiter > 0 ? 'alerte' : 'bon'],
                ['libelle' => 'Clients', 'valeur' => $clients, 'suffixe' => '', 'spark' => $sparkClients, 'couleur' => '#A78BFA',
                    'note' => '+'.$nouveauxClients.' ce mois', 'ton' => 'neutre'],
            ];
            $tons = ['bon' => 'text-emerald-300 bg-emerald-400/10', 'mauvais' => 'text-rose-300 bg-rose-400/10', 'alerte' => 'text-amber-300 bg-amber-400/10', 'neutre' => 'text-zinc-400 bg-white/5'];
        @endphp
        @foreach ($cartes as $i => $c)
            <div class="verre verre-survol monte relative overflow-hidden rounded-2xl p-5" style="animation-delay: {{ 80 + $i * 70 }}ms">
                <div class="absolute -right-10 -top-10 h-28 w-28 rounded-full opacity-25 blur-2xl" style="background: {{ $c['couleur'] }}"></div>
                <p class="mono text-[11px] uppercase tracking-[0.16em] text-zinc-500">{{ $c['libelle'] }}</p>
                <div class="mt-4 flex items-end justify-between gap-3">
                    <p class="{{ $c['valeur'] >= 10000 ? 'text-[2rem]' : 'text-[2.6rem]' }} whitespace-nowrap font-semibold leading-none tracking-[-0.04em] text-white">
                        <span data-compteur="{{ $c['valeur'] }}">{{ number_format($c['valeur'], 0, ',', ' ') }}</span>
                        @if ($c['suffixe'])<span class="mono ml-1 text-sm font-normal tracking-normal text-zinc-500">{{ $c['suffixe'] }}</span>@endif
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
                                <span class="w-1.5 rounded-full {{ $k < min(8, $aTraiter) ? 'bg-amber-300/80' : 'bg-white/10' }}" style="height: {{ 30 + ($k % 3) * 25 }}%"></span>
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
                    <p class="mono text-[11px] uppercase tracking-[0.16em] text-zinc-500">Production · 14 jours</p>
                    <p class="mt-2 text-2xl font-semibold tracking-tight text-white">{{ array_sum($totaux) }} <span class="text-base font-normal text-zinc-500">documents</span></p>
                </div>
                <div class="mono flex flex-wrap gap-4 text-xs text-zinc-400">
                    @foreach ($libelles as $cle => $libelle)
                        <span class="flex items-center gap-2"><span class="h-2 w-2 rounded-full" style="background: {{ $couleurs[$cle] }}; box-shadow: 0 0 10px {{ $couleurs[$cle] }}"></span>{{ $libelle }} <span class="text-zinc-600">{{ array_sum(array_column($jours, $cle)) }}</span></span>
                    @endforeach
                </div>
            </div>

            <div class="relative">
                <svg viewBox="0 0 640 220" preserveAspectRatio="none" class="h-56 w-full overflow-visible" aria-label="Documents produits par jour">
                    <defs>
                        <linearGradient id="aire" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0" stop-color="#22D3EE" stop-opacity=".28"/><stop offset=".7" stop-color="#A78BFA" stop-opacity=".05"/><stop offset="1" stop-color="#A78BFA" stop-opacity="0"/>
                        </linearGradient>
                        <linearGradient id="trait" x1="0" y1="0" x2="1" y2="0">
                            <stop offset="0" stop-color="#22D3EE"/><stop offset=".6" stop-color="#A78BFA"/><stop offset="1" stop-color="#FBBF24"/>
                        </linearGradient>
                    </defs>
                    @for ($k = 1; $k <= 3; $k++)
                        <line x1="0" x2="640" y1="{{ $k * 55 }}" y2="{{ $k * 55 }}" stroke="rgba(255,255,255,.06)" stroke-dasharray="3 5" vector-effect="non-scaling-stroke"/>
                    @endfor
                    <path d="{{ $grand['aire'] }}" fill="url(#aire)"/>
                    <path d="{{ $grand['ligne'] }}" fill="none" stroke="url(#trait)" stroke-width="2.2" stroke-linecap="round" vector-effect="non-scaling-stroke" class="trace" style="--long: 1400"/>
                </svg>
                {{-- Points et valeurs (en HTML pour rester ronds quand le graphique s'étire) --}}
                <div class="pointer-events-none absolute inset-0">
                    @foreach ($grand['points'] as $i => [$px, $py])
                        <div class="group pointer-events-auto absolute -translate-x-1/2 -translate-y-1/2" style="left: {{ $px / 6.4 }}%; top: {{ $py / 2.2 }}%">
                            <span class="block h-2.5 w-2.5 rounded-full border-2 border-[#0A0A0B] {{ $jours[$i]['date']->isToday() ? 'bg-white ring-4 ring-cyan-400/30' : 'bg-cyan-300' }}"></span>
                            <div class="mono pointer-events-none absolute bottom-4 left-1/2 hidden -translate-x-1/2 whitespace-nowrap rounded-lg border border-white/10 bg-zinc-900/95 px-3 py-2 text-[11px] text-zinc-300 shadow-xl group-hover:block">
                                <p class="mb-1 text-zinc-500">{{ $jours[$i]['date']->locale('fr')->translatedFormat('D j M') }}</p>
                                @foreach ($libelles as $cle => $libelle)
                                    <p><span style="color: {{ $couleurs[$cle] }}">●</span> {{ $libelle }} <span class="text-white">{{ $jours[$i][$cle] }}</span></p>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
            <div class="mono mt-3 flex justify-between text-[10px] text-zinc-600">
                @foreach ($jours as $i => $jour)
                    <span class="{{ $jour['date']->isToday() ? 'text-zinc-200' : '' }} {{ $i % 2 === 1 && ! $jour['date']->isToday() ? 'hidden sm:inline' : '' }}">{{ $jour['date']->isToday() ? 'Auj.' : $jour['date']->format('d/m') }}</span>
                @endforeach
            </div>
        </div>

        <div class="verre monte rounded-2xl p-6" style="animation-delay: 420ms">
            <p class="mono text-[11px] uppercase tracking-[0.16em] text-zinc-500">Répartition du mois</p>
            <div class="relative mx-auto mt-6 h-48 w-48">
                <svg viewBox="0 0 42 42" class="h-full w-full -rotate-90" aria-hidden="true">
                    <circle cx="21" cy="21" r="15.915" fill="none" stroke="rgba(255,255,255,.06)" stroke-width="3.2"/>
                    @foreach ($segments as $seg)
                        <circle cx="21" cy="21" r="15.915" fill="none" stroke="{{ $seg['couleur'] }}" stroke-width="3.2" stroke-linecap="round"
                                stroke-dasharray="{{ round($seg['part'], 2) }} {{ round(100 - $seg['part'], 2) }}" stroke-dashoffset="{{ round($seg['decalage'], 2) }}"
/>
                    @endforeach
                </svg>
                <div class="absolute inset-0 flex flex-col items-center justify-center">
                    <span class="text-4xl font-semibold tracking-[-0.04em] text-white" data-compteur="{{ $documentsMois }}">{{ $documentsMois }}</span>
                    <span class="mono text-[10px] uppercase tracking-[0.2em] text-zinc-500">documents</span>
                </div>
            </div>
            <ul class="mt-7 space-y-3">
                @foreach ($ceMois as $cle => $n)
                    @php($pct = $documentsMois ? round($n * 100 / $documentsMois) : 0)
                    <li>
                        <div class="mb-1.5 flex items-center justify-between text-sm">
                            <span class="text-zinc-300">{{ $libelles[$cle] }}</span>
                            <span class="mono text-xs text-zinc-500"><span class="text-white">{{ $n }}</span> · {{ $pct }} %</span>
                        </div>
                        <div class="h-1 overflow-hidden rounded-full bg-white/5">
                            <div class="h-full rounded-full" style="width: {{ $pct }}%; background: {{ $couleurs[$cle] }}; box-shadow: 0 0 12px {{ $couleurs[$cle] }}"></div>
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
                <p class="mono text-[11px] uppercase tracking-[0.16em] text-zinc-500">Demandes à traiter</p>
                <a href="{{ route('demandes.index') }}" class="mono text-xs text-zinc-400 transition hover:text-white">Tout voir →</a>
            </div>
            @forelse ($demandes as $demande)
                @php($nom = $nomClient($demande->client))
                <a href="{{ route('demandes.show', $demande) }}" class="-mx-3 flex items-center justify-between gap-4 rounded-xl px-3 py-3 transition hover:bg-white/[0.04]">
                    <div class="flex min-w-0 items-center gap-3.5">
                        <span class="relative flex h-10 w-10 flex-none items-center justify-center rounded-full p-[1.5px]" style="background: conic-gradient(from 210deg, #22D3EE, #A78BFA, #FBBF24, #22D3EE)">
                            <span class="flex h-full w-full items-center justify-center rounded-full bg-[#111113] text-sm font-semibold text-white">{{ mb_strtoupper(mb_substr($nom, 0, 1)) }}</span>
                        </span>
                        <div class="min-w-0">
                            <p class="truncate font-medium text-zinc-100">{{ $nom }}</p>
                            <p class="mono truncate text-xs text-zinc-500">{{ $demande->typeLabel() }} · {{ $demande->updated_at->locale('fr')->diffForHumans() }}</p>
                        </div>
                    </div>
                    <span class="mono flex-none rounded-full px-2.5 py-1 text-[11px] ring-1 {{ $pastilles[$demande->statut] ?? $pastilles['brouillon'] }}">{{ $demande->statutLabel() }}</span>
                </a>
            @empty
                <div class="rounded-xl border border-dashed border-emerald-400/25 bg-emerald-400/5 px-4 py-8 text-center text-sm text-emerald-300">Aucune demande en attente. Tout est à jour.</div>
            @endforelse
        </div>

        <div class="min-w-0 space-y-4">
            <div class="verre monte rounded-2xl p-6" style="animation-delay: 540ms">
                <p class="mono mb-5 text-[11px] uppercase tracking-[0.16em] text-zinc-500">Activité récente</p>
                <ol class="relative space-y-5 before:absolute before:bottom-1 before:left-[5px] before:top-1 before:w-px before:bg-gradient-to-b before:from-cyan-400/50 before:via-violet-400/30 before:to-transparent">
                    @forelse ($activite as $entree)
                        <li class="relative pl-6">
                            <span class="absolute left-0 top-1.5 h-[11px] w-[11px] rounded-full border-2 border-[#0A0A0B] bg-cyan-300 shadow-[0_0_10px_#22D3EE]"></span>
                            <p class="text-sm leading-snug text-zinc-200">{{ \Illuminate\Support\Str::limit($entree->details ?: $entree->action, 80) }}</p>
                            <p class="mono mt-1 text-[11px] text-zinc-500">{{ $entree->auteur() }} · {{ $entree->created_at->locale('fr')->diffForHumans() }}</p>
                        </li>
                    @empty
                        <li class="pl-6 text-sm text-zinc-500">Les actions du secrétariat apparaîtront ici.</li>
                    @endforelse
                </ol>
            </div>

            <div class="monte overflow-hidden rounded-2xl border border-white/10 bg-black/60" style="animation-delay: 600ms">
                <div class="flex items-center gap-1.5 border-b border-white/10 px-4 py-2.5">
                    <span class="h-2.5 w-2.5 rounded-full bg-white/15"></span><span class="h-2.5 w-2.5 rounded-full bg-white/15"></span><span class="h-2.5 w-2.5 rounded-full bg-white/15"></span>
                    <span class="mono ml-2 text-[11px] text-zinc-500">e-cv · état du système</span>
                </div>
                <div class="mono space-y-2.5 p-4 text-[12.5px]">
                    <p class="flex justify-between"><span class="text-zinc-500">ia.redaction</span>
                        @if ($iaActive)
                            <span class="flex items-center gap-2 text-emerald-300"><span class="pouls h-1.5 w-1.5 rounded-full bg-emerald-400"></span>active</span>
                        @else
                            <span class="flex items-center gap-2 text-amber-300"><span class="h-1.5 w-1.5 rounded-full bg-amber-400"></span>non configurée</span>
                        @endif
                    </p>
                    <p class="flex justify-between"><span class="text-zinc-500">documents.total</span><span class="text-white">{{ $totalDocuments }}</span></p>
                    <p class="flex justify-between"><span class="text-zinc-500">assistance</span><span class="text-cyan-300">Techné</span></p>
                    <p class="text-zinc-600">$ <span class="inline-block h-3.5 w-1.5 translate-y-0.5 animate-pulse bg-zinc-400"></span></p>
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
