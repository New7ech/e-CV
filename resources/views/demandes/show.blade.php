@extends('layouts.app')

@section('title', 'Demande #'.$demande->id)

@section('content')
    @php($user = auth()->user())
    @php($document = $demande->document())

    <header class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-3xl font-bold text-gray-800">Demande #{{ $demande->id }} · {{ $demande->typeLabel() }}</h1>
            <p class="mt-2 text-gray-600">
                @if ($user->isStaff())
                    Client : <a class="text-blue-600 hover:underline" href="{{ route('clients.show', $demande->client) }}">{{ $demande->client->nom }}</a> ·
                @endif
                Modèle « {{ $demande->modele?->nom ?? 'supprimé' }} » · {{ $demande->modeLabel() }} · créée le {{ $demande->created_at->format('d/m/Y') }}
            </p>
        </div>
        <div class="text-right">@include('partials.statut')</div>
    </header>

    @include('partials.errors')

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 space-y-6">
            <section class="bg-white rounded-lg shadow-lg p-6">
                <h2 class="text-xl font-bold mb-4">Document</h2>

                @if ($document)
                    @php($estLettre = $demande->type_document === \App\Models\Modele::TYPE_LETTRE)
                    @php($estMemoire = $demande->type_document === \App\Models\Modele::TYPE_MEMOIRE)
                    @php($complet = \App\Paiement\Acces::complet($user, $document))
                    <p class="mb-4">
                        @if ($estLettre)
                            Lettre : {{ $document->resume() }}
                        @elseif ($estMemoire)
                            Mémoire « {{ $document->titre }} »
                        @else
                            CV {{ $document->prenom }} {{ $document->nom }}
                        @endif
                        · mis à jour le {{ $document->updated_at->format('d/m/Y H:i') }}
                    </p>
                    <div class="flex flex-wrap gap-3">
                        @if ($estMemoire)
                            <a class="bg-green-600 hover:bg-green-700 text-white font-bold py-2 px-4 rounded"
                               href="{{ route('memoire.redaction', $document) }}">Rédiger les chapitres</a>
                            @if ($complet)
                                <a class="bg-gray-800 hover:bg-gray-900 text-white font-bold py-2 px-4 rounded"
                                   href="{{ route('memoire.word', $document) }}">Télécharger le Word</a>
                                <a class="bg-red-700 hover:bg-red-800 text-white font-bold py-2 px-4 rounded"
                                   href="{{ route('memoire.pdf', $document) }}">Télécharger le PDF</a>
                            @else
                                <a class="bg-red-700 hover:bg-red-800 text-white font-bold py-2 px-4 rounded"
                                   href="{{ route('memoire.pdf', $document) }}">Voir l'aperçu PDF</a>
                            @endif
                        @else
                            <a target="_blank" class="bg-gray-800 hover:bg-gray-900 text-white font-bold py-2 px-4 rounded"
                               href="{{ $estLettre ? route('letter.pdf', $document) : route('cv.pdf', ['cv' => $document, 'template' => $document->template]) }}">{{ $complet ? 'Voir le PDF' : 'Voir l\'aperçu PDF' }}</a>
                            @if ($complet)
                                <a class="bg-blue-700 hover:bg-blue-800 text-white font-bold py-2 px-4 rounded"
                                   href="{{ $estLettre ? route('letter.word', $document) : route('cv.word', ['cv' => $document, 'template' => $document->template]) }}">Télécharger en Word</a>
                            @endif
                        @endif
                        @can('update', $document)
                            <a class="bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded"
                               href="{{ $estLettre ? route('letter.edit', $document) : ($estMemoire ? route('memoire.edit', $document) : route('cv.edit', $document)) }}">{{ $estMemoire ? 'Page de garde' : 'Modifier' }}</a>
                        @endcan
                        @if ($demande->type_document === \App\Models\Modele::TYPE_CV && ($user->isStaff() || $demande->mode === \App\Models\Demande::MODE_CLIENT))
                            <a class="bg-gray-200 hover:bg-gray-300 text-gray-800 font-bold py-2 px-4 rounded"
                               href="{{ route('letter.create', array_filter(['cv' => $document->id, 'client' => $user->isStaff() ? $demande->client_id : null])) }}">Écrire la lettre qui va avec</a>
                        @endif
                    </div>
                    @unless ($user->isStaff())
                        <p class="mt-3 text-sm text-gray-600">
                            @if ($document->isDelivered())
                                Ce document est livré : il n'est plus modifiable.
                            @else
                                Il vous reste {{ $document->clientEditsRemaining() }} modification(s) sur {{ $document::CLIENT_EDIT_LIMIT }}.
                            @endif
                        </p>
                    @endunless
                @elseif ($writeUrl)
                    <p class="mb-4 text-gray-600">Le document n'est pas encore commencé.</p>
                    <a href="{{ $writeUrl }}" class="bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded">Commencer la rédaction</a>
                @else
                    <p class="text-gray-600">Le secrétariat de Techné va rédiger ce document à partir de votre fiche. Vous le verrez ici dès qu'il sera prêt à relire.</p>
                    <p class="mt-2 text-sm text-gray-600">Pensez à compléter <a class="text-blue-600 hover:underline" href="{{ route('fiche.edit') }}">votre fiche</a>.</p>
                @endif

                @if ($demande->consignes)
                    <div class="mt-6">
                        <h3 class="font-semibold">Consignes</h3>
                        <p class="text-gray-700 whitespace-pre-line">{{ $demande->consignes }}</p>
                    </div>
                @endif
            </section>

            @include('partials.historique')
        </div>

        <aside class="space-y-6">
            @include('demandes.paiement')

            <section class="bg-white rounded-lg shadow-lg p-6">
                <h2 class="text-xl font-bold mb-4">État</h2>

                @if ($user->isStaff())
                    <form method="POST" action="{{ route('demandes.status', $demande) }}" class="space-y-3">
                        @csrf
                        <select name="statut" class="w-full px-3 py-2 border rounded-lg">
                            @foreach ($transitions as $key => $label)
                                <option value="{{ $key }}" @selected($demande->statut === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <textarea name="commentaire" rows="3" class="w-full px-3 py-2 border rounded-lg" placeholder="Commentaire pour le client (facultatif)"></textarea>
                        <button type="submit" class="w-full bg-gray-800 hover:bg-gray-900 text-white font-bold py-2 px-4 rounded">Mettre à jour l'état</button>
                    </form>
                @elseif (count($transitions))
                    <div class="space-y-3">
                        @foreach ($transitions as $key => $label)
                            <form method="POST" action="{{ route('demandes.status', $demande) }}">
                                @csrf
                                <input type="hidden" name="statut" value="{{ $key }}">
                                @if ($key === \App\Models\Demande::STATUT_EN_COURS && $demande->statut === \App\Models\Demande::STATUT_A_RELIRE)
                                    <textarea name="commentaire" rows="2" class="w-full mb-2 px-3 py-2 border rounded-lg" placeholder="Ce qu'il faut corriger (facultatif)"></textarea>
                                @endif
                                <button type="submit" class="w-full bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded">{{ $label }}</button>
                            </form>
                        @endforeach
                    </div>
                @else
                    <p class="text-gray-600 text-sm">
                        @switch($demande->statut)
                            @case(\App\Models\Demande::STATUT_BROUILLON) La demande n'est pas encore commencée. @break
                            @case(\App\Models\Demande::STATUT_EN_COURS) Le document est en cours de rédaction. @break
                            @case(\App\Models\Demande::STATUT_A_RELIRE) Le secrétariat relit votre document. @break
                            @case(\App\Models\Demande::STATUT_TERMINE) Le document est terminé ; le secrétariat vous le remet. @break
                            @case(\App\Models\Demande::STATUT_LIVRE) Le document vous a été livré. @break
                        @endswitch
                    </p>
                @endif

                <ol class="mt-6 space-y-1 text-sm">
                    @foreach (\App\Models\Demande::STATUTS as $key => $label)
                        <li class="{{ $key === $demande->statut ? 'font-bold text-gray-900' : 'text-gray-400' }}">{{ $key === $demande->statut ? '●' : '○' }} {{ $label }}</li>
                    @endforeach
                </ol>
            </section>
        </aside>
    </div>
@endsection
