<section class="bg-white rounded-lg shadow-lg p-6">
    <h2 class="text-xl font-bold mb-4">Demandes</h2>
    <div class="space-y-3">
        @forelse ($demandes as $demande)
            <a href="{{ route('demandes.show', $demande) }}" class="flex flex-wrap items-center justify-between gap-4 p-4 border rounded-lg hover:bg-gray-50">
                <div>
                    <h3 class="font-bold">#{{ $demande->id }} · {{ $demande->typeLabel() }} · {{ $demande->modele?->nom ?? 'modèle supprimé' }}</h3>
                    <p class="text-sm text-gray-500">{{ $demande->modeLabel() }} · mise à jour le {{ $demande->updated_at->format('d/m/Y H:i') }}</p>
                </div>
                @include('partials.statut')
            </a>
        @empty
            <p class="text-gray-500">Aucune demande.</p>
        @endforelse
    </div>
</section>
