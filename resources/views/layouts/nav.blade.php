@hasSection('sombre')
    @php($lien = 'block py-2 md:py-0 text-zinc-400 hover:text-white font-medium transition-colors')
    @php($nav = 'sticky top-0 z-30 border-b border-white/10 bg-[#0A0A0B]/70 backdrop-blur-xl text-white')
    @php($marque = 'text-xl font-bold tracking-tight text-white')
@else
    @php($lien = 'block py-2 md:py-0 text-gray-700 hover:text-blue-600 font-semibold')
    @php($nav = 'bg-white shadow')
    @php($marque = 'text-xl font-bold text-gray-800')
@endif
<nav class="{{ $nav }}">
    <div class="container mx-auto px-4 py-3">
        {{-- Sur un petit écran, les liens se replient sous un bouton « Menu » (sans JavaScript). --}}
        <details class="group md:hidden">
            <summary class="flex items-center justify-between cursor-pointer list-none">
                <a href="{{ url('/') }}" class="{{ $marque }}">e-CV</a>
                <span class="rounded border px-3 py-1 text-sm font-semibold @hasSection('sombre') border-white/15 text-zinc-300 @else text-gray-700 @endif">
                    <span class="group-open:hidden">Menu</span><span class="hidden group-open:inline">Fermer</span>
                </span>
            </summary>
            <div class="mt-3 border-t pt-2 text-sm @hasSection('sombre') border-white/10 @endif">
                @include('layouts.nav-liens')
            </div>
        </details>

        <div class="hidden md:flex flex-wrap items-center justify-between gap-3">
            <a href="{{ url('/') }}" class="{{ $marque }}">e-CV</a>
            <div class="flex flex-wrap items-center gap-4 text-sm">
                @include('layouts.nav-liens')
            </div>
        </div>
    </div>
</nav>
