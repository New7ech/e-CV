@hasSection('verre')
    @php($lien = 'block py-2 md:py-0 text-slate-600 hover:text-indigo-600 font-medium transition-colors')
    @php($nav = 'sticky top-0 z-30 border-b border-white/60 bg-white/40 backdrop-blur-xl backdrop-saturate-150 shadow-[0_4px_30px_rgba(31,38,135,0.08)]')
    @php($marque = 'text-xl font-bold tracking-tight text-slate-900')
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
                <span class="rounded border px-3 py-1 text-sm font-semibold @hasSection('verre') border-white/70 bg-white/40 text-slate-700 @else text-gray-700 @endif">
                    <span class="group-open:hidden">Menu</span><span class="hidden group-open:inline">Fermer</span>
                </span>
            </summary>
            <div class="mt-3 border-t pt-2 text-sm @hasSection('verre') border-white/60 @endif">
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
