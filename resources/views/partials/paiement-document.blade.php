{{-- État du paiement d'un document, dans une liste. Variables : $document, $type (cv, lettre, memoire). --}}
@php($payee = (bool) $document->demande?->estPayee())
@if ($payee)
    <span class="text-xs font-semibold rounded px-2 py-1 bg-green-100 text-green-800">Payé</span>
@elseif ($document->demande)
    <a href="{{ route('demandes.show', $document->demande) }}#paiement" class="text-xs font-semibold rounded px-2 py-1 bg-amber-100 text-amber-800 hover:underline">
        {{ auth()->user()->isStaff() ? 'Non payé' : 'Payer' }}
    </a>
@else
    <form method="POST" action="{{ route('paiements.document', ['type' => $type, 'id' => $document->id]) }}">
        @csrf
        <button type="submit" class="text-xs font-semibold rounded px-2 py-1 bg-amber-100 text-amber-800 hover:underline">
            {{ auth()->user()->isStaff() ? 'Non payé' : 'Payer' }}
        </button>
    </form>
@endif
