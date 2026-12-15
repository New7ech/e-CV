{{-- Carte d'un modèle dans la galerie. Variables : $modele, et $choisir (lien) ou $radio (nom du champ). --}}
<div class="rounded-lg bg-white shadow-lg overflow-hidden flex flex-col">
    @if ($modele->apercuUrl())
        <img src="{{ $modele->apercuUrl() }}" alt="Aperçu du modèle {{ $modele->nom }}" class="w-full h-72 object-cover object-top border-b" loading="lazy">
    @else
        <div class="w-full h-72 flex items-center justify-center bg-gray-100 text-gray-400 border-b text-lg">{{ $modele->nom }}</div>
    @endif
    <div class="p-4 flex-1 flex flex-col">
        <h3 class="text-lg font-bold">{{ $modele->nom }}</h3>
        @if ($modele->description)
            <p class="text-gray-600 text-sm mt-1 flex-1">{{ $modele->description }}</p>
        @endif
        @isset($radio)
            <label class="mt-4 inline-flex items-center gap-2 font-semibold cursor-pointer">
                <input type="radio" name="{{ $radio }}" value="{{ $modele->id }}" @checked((int) old($radio, $checked ?? null) === $modele->id) required>
                Choisir ce modèle
            </label>
        @endisset
        @isset($choisir)
            <a href="{{ $choisir }}" class="mt-4 inline-block text-center bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded">Choisir ce modèle</a>
        @endisset
    </div>
</div>
