{{-- CV, lettres et mémoires d'un client. Variables : $cvs, $lettres, $memoires. --}}
<section class="bg-white rounded-lg shadow-lg p-6">
    <h2 class="text-xl font-bold mb-4">CV</h2>
    <div class="space-y-3">
        @forelse ($cvs as $cv)
            <div class="flex flex-wrap items-center justify-between gap-4 p-4 border rounded-lg">
                <div>
                    <h3 class="font-bold">CV {{ $cv->prenom }} {{ $cv->nom }}</h3>
                    <p class="text-sm text-gray-500">
                        Créé le {{ $cv->created_at->format('d/m/Y') }} · Modèle {{ $cv->modeleLabel() }} · {{ $cv->views_count ?? 0 }} vue(s)
                        · {{ $cv->isDelivered() ? 'livré' : 'modifications restantes pour le client : '.$cv->clientEditsRemaining() }}
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-4 font-semibold">
                    @include('partials.paiement-document', ['document' => $cv, 'type' => 'cv'])
                    @can('update', $cv)
                        <a href="{{ route('cv.edit', $cv) }}" class="text-gray-700 hover:underline">Modifier</a>
                    @endcan
                    <a href="{{ route('cv.pdf', ['cv' => $cv, 'template' => $cv->template]) }}" target="_blank" class="text-blue-600 hover:underline">{{ \App\Paiement\Acces::complet(auth()->user(), $cv) ? 'PDF' : 'Aperçu PDF' }}</a>
                    @if (\App\Paiement\Acces::complet(auth()->user(), $cv))
                        <a href="{{ route('cv.word', ['cv' => $cv, 'template' => $cv->template]) }}" class="text-blue-600 hover:underline">Word</a>
                    @endif
                </div>
            </div>
        @empty
            <p class="text-gray-500">Aucun CV.</p>
        @endforelse
    </div>
</section>

<section class="bg-white rounded-lg shadow-lg p-6">
    <h2 class="text-xl font-bold mb-4">Lettres de motivation</h2>
    <div class="space-y-3">
        @forelse ($lettres as $lettre)
            <div class="flex flex-wrap items-center justify-between gap-4 p-4 border rounded-lg">
                <div>
                    <h3 class="font-bold">{{ $lettre->resume() }}</h3>
                    <p class="text-sm text-gray-500">
                        Créée le {{ $lettre->created_at->format('d/m/Y') }}
                        @if ($lettre->cv) · accompagne le CV {{ $lettre->cv->prenom }} {{ $lettre->cv->nom }} @endif
                        · {{ $lettre->isDelivered() ? 'livrée' : 'modifications restantes pour le client : '.$lettre->clientEditsRemaining() }}
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-4 font-semibold">
                    @include('partials.paiement-document', ['document' => $lettre, 'type' => 'lettre'])
                    @can('update', $lettre)
                        <a href="{{ route('letter.edit', $lettre) }}" class="text-gray-700 hover:underline">Modifier</a>
                    @endcan
                    <a href="{{ route('letter.pdf', $lettre) }}" target="_blank" class="text-blue-600 hover:underline">{{ \App\Paiement\Acces::complet(auth()->user(), $lettre) ? 'PDF' : 'Aperçu PDF' }}</a>
                    @if (\App\Paiement\Acces::complet(auth()->user(), $lettre))
                        <a href="{{ route('letter.word', $lettre) }}" class="text-blue-600 hover:underline">Word</a>
                    @endif
                </div>
            </div>
        @empty
            <p class="text-gray-500">Aucune lettre.</p>
        @endforelse
    </div>
</section>

<section class="bg-white rounded-lg shadow-lg p-6">
    <h2 class="text-xl font-bold mb-4">Mémoires</h2>
    <div class="space-y-3">
        @forelse ($memoires ?? [] as $memoire)
            <div class="flex flex-wrap items-center justify-between gap-4 p-4 border rounded-lg">
                <div>
                    <h3 class="font-bold">{{ $memoire->titre }}</h3>
                    <p class="text-sm text-gray-500">
                        Créé le {{ $memoire->created_at->format('d/m/Y') }} · {{ $memoire->modele?->nom ?? 'Modèle supprimé' }}
                        · {{ $memoire->isDelivered() ? 'livré' : 'modifications restantes pour le client : '.$memoire->clientEditsRemaining() }}
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-4 font-semibold">
                    @include('partials.paiement-document', ['document' => $memoire, 'type' => 'memoire'])
                    <a href="{{ route('memoire.redaction', $memoire) }}" class="text-green-700 hover:underline">Rédiger</a>
                    @can('update', $memoire)
                        <a href="{{ route('memoire.edit', $memoire) }}" class="text-gray-700 hover:underline">Page de garde</a>
                    @endcan
                    @if (\App\Paiement\Acces::complet(auth()->user(), $memoire))
                        <a href="{{ route('memoire.word', $memoire) }}" class="text-blue-600 hover:underline">Word</a>
                        <a href="{{ route('memoire.pdf', $memoire) }}" class="text-red-700 hover:underline">PDF</a>
                    @else
                        <a href="{{ route('memoire.pdf', $memoire) }}" class="text-red-700 hover:underline">Aperçu PDF</a>
                    @endif
                </div>
            </div>
        @empty
            <p class="text-gray-500">Aucun mémoire.</p>
        @endforelse
    </div>
</section>
