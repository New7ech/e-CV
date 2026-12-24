{{-- Un bouton d'aide à la rédaction : $aide (profil|taches), $libelle. À placer dans un bloc data-aide-bloc. --}}
<div class="mt-2 flex flex-wrap items-center gap-3 text-sm">
    <button type="button" data-aide="{{ $aide }}" class="bg-indigo-600 hover:bg-indigo-700 text-white font-semibold py-1.5 px-3 rounded-lg disabled:opacity-60">{{ $libelle }}</button>
    <button type="button" data-aide-retour hidden class="text-indigo-700 hover:underline font-semibold">Remettre mon texte</button>
    <span data-aide-etat role="status" class="text-indigo-900"></span>
</div>
