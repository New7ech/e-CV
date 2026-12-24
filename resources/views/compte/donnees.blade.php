@extends('layouts.app')

@section('title', 'Données personnelles')

@section('content')
    <article class="bg-white rounded-lg shadow-lg p-6 max-w-3xl mx-auto space-y-5 text-gray-800">
        <h1 class="text-3xl font-bold">Vos données personnelles</h1>
        <p>e-CV est le service de Techné, à Ouagadougou, pour rédiger des CV, des lettres de motivation et des mémoires. Cette page dit ce que nous gardons sur vous, pourquoi, et comment le supprimer.</p>

        <section>
            <h2 class="text-xl font-bold mb-2">Ce que nous gardons</h2>
            <ul class="list-disc pl-6 space-y-1">
                <li><strong>Votre compte :</strong> nom, adresse e-mail, téléphone et mot de passe (gardé chiffré, personne ne peut le lire).</li>
                <li><strong>Votre fiche :</strong> état civil, adresse, parcours, expériences et compétences que vous ou le secrétariat y écrivez.</li>
                <li><strong>Vos documents :</strong> CV, lettres, mémoires, leurs images et leurs références.</li>
                <li><strong>Le suivi :</strong> l'état de vos demandes et l'historique des modifications.</li>
                <li><strong>Vos paiements :</strong> montant, date, moyen de paiement, numéro de téléphone utilisé pour payer en ligne, numéro de reçu. Nous ne voyons jamais votre code Orange Money ou Moov Money.</li>
            </ul>
        </section>

        <section>
            <h2 class="text-xl font-bold mb-2">Pourquoi</h2>
            <p>Seulement pour préparer vos documents, vous tenir au courant de leur avancement par e-mail, et tenir la comptabilité de Techné. Nous ne vendons pas vos données et ne les donnons à personne d'autre que les services cités ci-dessous.</p>
        </section>

        <section>
            <h2 class="text-xl font-bold mb-2">Qui les voit</h2>
            <p>Vous, et les personnes du secrétariat de Techné qui préparent vos documents. Pour un paiement en ligne, le service de paiement reçoit le montant et le numéro qui paie.</p>
            @if (\App\Ia\Claude::disponible())
                <p class="mt-2">Quand vous demandez une aide à la rédaction, les informations utiles au texte (parcours, formations, compétences, offre d'emploi) sont envoyées à Anthropic, le service d'intelligence artificielle qui l'écrit. Nous n'y ajoutons ni votre nom, ni vos contacts, ni votre photo.</p>
            @endif
        </section>

        <section>
            <h2 class="text-xl font-bold mb-2">Combien de temps</h2>
            <p>Tant que votre compte existe. Quand vous le supprimez, vos documents, votre fiche et leur historique sont effacés. Les paiements restent dans la comptabilité, sans votre nom ni votre numéro.</p>
        </section>

        <section>
            <h2 class="text-xl font-bold mb-2">Vos droits</h2>
            <ul class="list-disc pl-6 space-y-1">
                <li>Voir et corriger vos informations : dans <strong>Ma fiche</strong> et <strong>Mon compte</strong>.</li>
                <li>Tout supprimer : <strong>Mon compte › Supprimer mon compte</strong>.</li>
                @if ($contact)
                    <li>Pour toute autre question, écrivez à <a class="text-blue-600 hover:underline" href="mailto:{{ $contact }}">{{ $contact }}</a> ou passez au comptoir de Techné.</li>
                @else
                    <li>Pour toute autre question, passez au comptoir de Techné.</li>
                @endif
            </ul>
        </section>

        @auth
            <p><a class="text-blue-600 hover:underline font-semibold" href="{{ route('compte.show') }}">Aller à Mon compte</a></p>
        @endauth
    </article>
@endsection
