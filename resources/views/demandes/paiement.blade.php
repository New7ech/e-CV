{{-- Paiement d'une demande : état, paiement en ligne (client), encaissement au comptoir (secrétariat), reçus. --}}
@php($tarif = $demande->tarif())
@php($reussi = $demande->paiementReussi())
@php($enLigne = app(\App\Paiement\Paiements::class)->enLigneDisponible())

<section id="paiement" class="bg-white rounded-lg shadow-lg p-6">
    <h2 class="text-xl font-bold mb-2">Paiement</h2>

    @if ($reussi)
        <p class="text-green-800 font-semibold">Payé : {{ $reussi->montantFormate() }}</p>
        <p class="text-sm text-gray-600">{{ $reussi->moyenLabel() }}, le {{ $reussi->paye_le->format('d/m/Y à H:i') }}.</p>
        <a href="{{ route('paiements.recu', $reussi) }}" target="_blank"
           class="mt-3 inline-block bg-gray-800 hover:bg-gray-900 text-white font-bold py-2 px-4 rounded">Reçu {{ $reussi->numero_recu }}</a>
    @elseif ($tarif === 0)
        <p class="text-green-800 font-semibold">Ce document est gratuit.</p>
    @else
        <p class="text-gray-800">Prix : <span class="font-semibold">{{ \App\Models\Tarif::formater($tarif) }}</span></p>
        @unless ($user->isStaff())
            <p class="mt-1 text-sm text-gray-600">Avant paiement, vous voyez un aperçu marqué « non payé ». Le document complet se télécharge dès que le paiement est reçu.</p>
        @endunless

        @can('payer', $demande)
            @if ($enLigne && $tarif)
                <form method="POST" action="{{ route('paiements.store', $demande) }}" class="mt-4 space-y-3">
                    @csrf
                    <fieldset>
                        <legend class="text-sm font-semibold mb-1">Payer en ligne avec</legend>
                        <div class="flex flex-wrap gap-4">
                            @foreach (\App\Models\Paiement::MOYENS_EN_LIGNE as $moyen)
                                <label class="flex items-center gap-2">
                                    <input type="radio" name="moyen" value="{{ $moyen }}" @checked(old('moyen', \App\Models\Paiement::MOYEN_ORANGE) === $moyen)>
                                    {{ \App\Models\Paiement::MOYENS[$moyen] }}
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                    <label class="block">
                        <span class="text-sm font-semibold">Numéro qui paie</span>
                        <input type="tel" name="telephone" inputmode="tel" autocomplete="tel" value="{{ old('telephone', $user->telephone) }}"
                               placeholder="70 12 34 56" class="mt-1 w-full px-3 py-2 border rounded-lg">
                    </label>
                    <button type="submit" class="w-full bg-orange-500 hover:bg-orange-600 text-white font-bold py-2 px-4 rounded">
                        Payer {{ \App\Models\Tarif::formater($tarif) }}
                    </button>
                </form>
                <p class="mt-3 text-sm text-gray-600">Vous pouvez aussi payer au comptoir de Techné.</p>
            @else
                <p class="mt-3 text-sm text-gray-600">Le paiement se fait au comptoir de Techné. Le secrétariat l'enregistre, et le document complet devient disponible ici.</p>
            @endif
        @endcan

        @can('encaisser', $demande)
            <form method="POST" action="{{ route('paiements.comptoir', $demande) }}" class="mt-4 space-y-3 border-t pt-4">
                @csrf
                <h3 class="font-semibold">Encaisser au comptoir</h3>
                <label class="block">
                    <span class="text-sm">Montant reçu (FCFA)</span>
                    <input type="number" name="montant" min="0" step="1" required value="{{ old('montant', $tarif) }}" class="mt-1 w-full px-3 py-2 border rounded-lg">
                </label>
                <label class="block">
                    <span class="text-sm">Référence (ticket de caisse, facultatif)</span>
                    <input type="text" name="reference_externe" maxlength="100" value="{{ old('reference_externe') }}" class="mt-1 w-full px-3 py-2 border rounded-lg">
                </label>
                <button type="submit" class="w-full bg-green-700 hover:bg-green-800 text-white font-bold py-2 px-4 rounded"
                        onclick="return confirm('Enregistrer ce paiement au comptoir ?')">Marquer comme payé</button>
            </form>
        @endcan
    @endif

    @php($autres = $demande->paiements->reject(fn ($p) => $reussi && $p->is($reussi)))
    @if ($autres->isNotEmpty() || ($reussi && $user->isAdmin()))
        <details class="mt-4 text-sm">
            <summary class="cursor-pointer text-gray-700">Historique des paiements</summary>
            <ul class="mt-2 space-y-2">
                @foreach ($demande->paiements as $paiement)
                    <li class="border rounded p-2">
                        {{ $paiement->created_at->format('d/m/Y H:i') }} · {{ $paiement->moyenLabel() }} · {{ $paiement->montantFormate() }} ·
                        <span class="font-semibold">{{ $paiement->statutLabel() }}</span>
                        @if ($paiement->motif) <span class="block text-gray-500">{{ $paiement->motif }}</span> @endif
                        @if ($paiement->statut === \App\Models\Paiement::STATUT_ANNULE && $paiement->numero_recu)
                            <a class="text-blue-600 hover:underline" target="_blank" href="{{ route('paiements.recu', $paiement) }}">Reçu {{ $paiement->numero_recu }} (annulé)</a>
                        @endif
                        @if ($paiement->estEnAttente() && $paiement->pilote && ! $user->isStaff())
                            <a class="text-blue-600 hover:underline" href="{{ route('paiements.retour', $paiement) }}">Vérifier ce paiement</a>
                        @endif
                        @if ($paiement->estReussi() && $user->isAdmin())
                            <form method="POST" action="{{ route('paiements.annuler', $paiement) }}" class="mt-2 flex flex-wrap gap-2">
                                @csrf
                                <input type="text" name="motif" required maxlength="500" placeholder="Pourquoi annuler ?" class="flex-1 min-w-0 px-2 py-1 border rounded">
                                <button type="submit" class="text-red-600 hover:text-red-800 font-semibold"
                                        onclick="return confirm('Annuler ce paiement ? Le document repasse en aperçu pour le client.')">Annuler le paiement</button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
        </details>
    @endif
</section>
