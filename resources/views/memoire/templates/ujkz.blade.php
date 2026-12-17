{{--
    Aperçu HTML de la page de garde « Université Joseph KI-ZERBO ».
    Le fichier Word reprend la même disposition (App\Support\MemoireWord).
    Variables : $p (valeurs de la page de garde), $reglages (mise en forme du modèle).
--}}
@php
    $jury = collect($p['jury'] ?? [])->filter(fn ($m) => filled($m['nom'] ?? null));
    $date = filled($p['date_soutenance'] ?? null) ? \Illuminate\Support\Carbon::parse($p['date_soutenance'])->locale('fr')->translatedFormat('j F Y') : null;
@endphp
<div class="bg-white border shadow-sm mx-auto text-[10px] leading-tight p-5 aspect-[21/29.7] flex flex-col" style="font-family: '{{ $reglages['police'] }}', serif;">
    <div class="grid grid-cols-[62%_38%] text-center font-bold">
        <div class="space-y-0.5">
            <p>{{ mb_strtoupper($reglages['ministere']) }}</p>
            <p class="font-normal">**********</p>
            <p>{{ mb_strtoupper($reglages['universite']) }}</p>
            @if (filled($p['ufr'] ?? null))
                <p class="font-normal">**********</p>
                <p>{{ $p['ufr'] }}</p>
            @endif
            @if (filled($p['departement'] ?? null))
                <p class="font-normal">**********</p>
                <p>{{ preg_match('/^d[ée]partement\b/iu', $p['departement']) ? $p['departement'] : 'Département '.$p['departement'] }}</p>
            @endif
        </div>
        <div class="space-y-0.5">
            <p>{{ mb_strtoupper($reglages['pays']) }}</p>
            <p class="font-normal">**********</p>
            <p class="italic font-normal">{{ $reglages['devise'] }}</p>
        </div>
    </div>

    @if (filled($p['numero_ordre'] ?? null))
        <p class="text-right mt-2">N° d'ordre : {{ $p['numero_ordre'] }}</p>
    @endif

    <div class="text-center mt-6">
        <p class="text-sm font-bold">{{ mb_strtoupper($p['diplome'] ?: 'Mémoire de Master') }}</p>
        @if (filled($p['filiere'] ?? null))<p>Option : {{ $p['filiere'] }}</p>@endif
        @if (filled($p['specialite'] ?? null))<p>Spécialité : {{ $p['specialite'] }}</p>@endif
    </div>

    <div class="border-2 border-black mt-4 p-2 text-center">
        <p class="text-xs font-bold">{{ mb_strtoupper($p['titre'] ?: 'Titre du mémoire') }}</p>
        @if (filled($p['sous_titre'] ?? null))<p class="italic mt-1">{{ $p['sous_titre'] }}</p>@endif
    </div>

    <div class="text-center mt-5">
        <p>{{ $date ? 'Présenté et soutenu publiquement le '.$date.' par :' : 'Présenté par :' }}</p>
        <p class="text-xs font-bold mt-1">{{ $p['auteur'] }}</p>
    </div>

    @php($direction = array_filter([
        'Directeur de mémoire' => [$p['directeur'] ?? null, $p['directeur_grade'] ?? null],
        'Codirecteur' => [$p['codirecteur'] ?? null, $p['codirecteur_grade'] ?? null],
        'Encadreur' => [$p['encadreur'] ?? null, $p['encadreur_grade'] ?? null],
    ], fn ($d) => filled($d[0])))
    @if ($direction)
        <div class="flex justify-around text-center mt-4">
            @foreach ($direction as $role => [$nom, $grade])
                <div><p class="underline">{{ $role }} :</p><p class="font-bold">{{ $nom }}</p>@if ($grade)<p class="italic">{{ $grade }}</p>@endif</div>
            @endforeach
        </div>
    @endif

    @if ($jury->isNotEmpty())
        <div class="mt-3">
            <p class="font-bold underline">Membres du jury :</p>
            @foreach ($jury as $membre)
                <p>{{ filled($membre['role'] ?? null) ? $membre['role'].' : ' : '' }}<strong>{{ $membre['nom'] }}</strong>{{ filled($membre['grade'] ?? null) ? ', '.$membre['grade'] : '' }}</p>
            @endforeach
        </div>
    @endif

    <p class="text-center font-bold mt-auto">Année académique : {{ $p['annee_academique'] }}</p>
</div>
