@php($lien = 'block py-2 md:py-0 text-gray-700 hover:text-blue-600 font-semibold')
<nav class="bg-white shadow">
    <div class="container mx-auto px-4 py-3">
        {{-- Sur un petit écran, les liens se replient sous un bouton « Menu » (sans JavaScript). --}}
        <details class="group md:hidden">
            <summary class="flex items-center justify-between cursor-pointer list-none">
                <a href="{{ url('/') }}" class="text-xl font-bold text-gray-800">e-CV</a>
                <span class="rounded border px-3 py-1 text-sm font-semibold text-gray-700">
                    <span class="group-open:hidden">Menu</span><span class="hidden group-open:inline">Fermer</span>
                </span>
            </summary>
            <div class="mt-3 border-t pt-2 text-sm">
                @include('layouts.nav-liens')
            </div>
        </details>

        <div class="hidden md:flex flex-wrap items-center justify-between gap-3">
            <a href="{{ url('/') }}" class="text-xl font-bold text-gray-800">e-CV</a>
            <div class="flex flex-wrap items-center gap-4 text-sm">
                @include('layouts.nav-liens')
            </div>
        </div>
    </div>
</nav>
