<section class="bg-white rounded-lg shadow-lg p-6">
    <h2 class="text-xl font-bold mb-4">Historique</h2>
    @if ($historique->isEmpty())
        <p class="text-gray-500 text-sm">Rien pour l'instant.</p>
    @else
        <ul class="space-y-2 text-sm">
            @foreach ($historique as $entree)
                <li class="border-l-4 border-gray-200 pl-3">
                    <span class="text-gray-500">{{ $entree->created_at?->format('d/m/Y H:i') }}</span>
                    · <span class="font-semibold">{{ $entree->auteur() }}</span>
                    <div class="text-gray-800">{{ $entree->details }}</div>
                </li>
            @endforeach
        </ul>
    @endif
</section>
