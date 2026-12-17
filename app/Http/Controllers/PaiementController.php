<?php

namespace App\Http\Controllers;

use App\Models\Cv;
use App\Models\Demande;
use App\Models\Lettre;
use App\Models\Memoire;
use App\Models\Paiement;
use App\Paiement\PaiementException;
use App\Paiement\Paiements;
use App\Paiement\PiloteTest;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Paiement d'une demande : en ligne (Orange Money, Moov Money) par le client,
 * ou au comptoir par le secrétariat. Reçu imprimable.
 */
class PaiementController extends Controller
{
    public function __construct(private readonly Paiements $paiements) {}

    /**
     * Un document fait sans demande : on lui en crée une pour pouvoir le payer.
     */
    public function document(Request $request, string $type, int $id)
    {
        $document = match ($type) {
            'cv' => Cv::findOrFail($id),
            'lettre' => Lettre::findOrFail($id),
            'memoire' => Memoire::findOrFail($id),
            default => abort(404),
        };
        $this->authorize('view', $document);

        $demande = Demande::pourDocument($document, $request->user());

        return redirect()->to(route('demandes.show', $demande).'#paiement');
    }

    public function enLigne(Request $request, Demande $demande)
    {
        $this->authorize('payer', $demande);

        $data = $request->validate([
            'moyen' => ['required', Rule::in(Paiement::MOYENS_EN_LIGNE)],
            'telephone' => ['required', 'string', 'max:30'],
        ], ['moyen.required' => 'Choisissez Orange Money ou Moov Money.']);

        $telephone = Paiements::normaliserTelephone($data['telephone']);
        if (! $telephone) {
            return back()->withInput()->withErrors(['telephone' => 'Entrez un numéro du Burkina à 8 chiffres, par exemple 70 12 34 56.']);
        }

        if ($demande->estPayee()) {
            return redirect()->route('demandes.show', $demande)->with('status', 'Cette demande est déjà payée.');
        }

        try {
            [$paiement, $initiation] = $this->paiements->payerEnLigne($demande, $data['moyen'], $telephone, $request->user());
        } catch (PaiementException $e) {
            return redirect()->to(route('demandes.show', $demande).'#paiement')->with('erreur', $e->getMessage());
        }

        if ($initiation->redirection) {
            return redirect()->away($initiation->redirection);
        }

        return redirect()->to(route('demandes.show', $demande).'#paiement')
            ->with('status', $initiation->message ?? 'Validez le paiement sur votre téléphone, puis revenez sur cette page.');
    }

    /**
     * Retour du client après le paiement : on demande au service où il en est.
     */
    public function retour(Request $request, Paiement $paiement)
    {
        $this->authorize('view', $paiement->demande);

        $paiement = $this->paiements->actualiser($paiement);
        $url = route('demandes.show', $paiement->demande).'#paiement';

        return match ($paiement->statut) {
            Paiement::STATUT_REUSSI => redirect()->to($url)->with('status', 'Paiement reçu, merci. Votre reçu est '.$paiement->numero_recu.'.'),
            Paiement::STATUT_ECHOUE => redirect()->to($url)->with('erreur', 'Le paiement n\'a pas abouti. Vous pouvez réessayer, ou payer au comptoir.'),
            default => redirect()->to($url)->with('status', 'Le paiement est en attente de confirmation. Revenez sur cette page dans un instant.'),
        };
    }

    /**
     * Page du pilote de test : on choisit le résultat du paiement.
     */
    public function simulation(Paiement $paiement)
    {
        $this->autoriserSimulation($paiement);

        return view('paiements.simulation', ['paiement' => $paiement->load('demande')]);
    }

    public function simuler(Request $request, Paiement $paiement)
    {
        $this->autoriserSimulation($paiement);

        $data = $request->validate(['resultat' => ['required', Rule::in([Paiement::STATUT_REUSSI, Paiement::STATUT_ECHOUE])]]);

        $this->paiements->appliquer($paiement, $data['resultat'] === Paiement::STATUT_REUSSI
            ? \App\Paiement\Resultat::reussi($paiement->reference, 'TEST-'.$paiement->reference, $paiement->montant)
            : \App\Paiement\Resultat::echoue('Échec simulé avec le pilote de test.'));

        return redirect()->route('paiements.retour', $paiement);
    }

    /**
     * Avis envoyé par le service de paiement lui-même (sans session).
     */
    public function notification(Request $request, string $pilote)
    {
        abort_unless($pilote === $this->paiements->nomDuPilote() && $this->paiements->enLigneDisponible(), 404);

        $resultat = $this->paiements->pilote()->lireNotification($request);
        abort_unless($resultat && $resultat->reference, 403);

        $paiement = Paiement::where('reference', $resultat->reference)->where('pilote', $pilote)->first();
        abort_unless($paiement, 404);

        $this->paiements->appliquer($paiement, $resultat);

        return response()->json(['statut' => $paiement->statut]);
    }

    public function comptoir(Request $request, Demande $demande)
    {
        $this->authorize('encaisser', $demande);

        $data = $request->validate([
            'montant' => ['required', 'integer', 'min:0', 'max:10000000'],
            'reference_externe' => ['nullable', 'string', 'max:100'],
        ]);

        if ($demande->estPayee()) {
            return redirect()->route('demandes.show', $demande)->with('status', 'Cette demande est déjà payée.');
        }

        $paiement = $this->paiements->encaisserAuComptoir($demande, (int) $data['montant'], $data['reference_externe'] ?? null, $request->user());

        return redirect()->to(route('demandes.show', $demande).'#paiement')
            ->with('status', 'Paiement enregistré : '.$paiement->montantFormate().', reçu '.$paiement->numero_recu.'.');
    }

    public function annuler(Request $request, Paiement $paiement)
    {
        abort_unless($request->user()->isAdmin(), 403);
        abort_unless($paiement->estReussi(), 422, 'Seul un paiement reçu peut être annulé.');

        $data = $request->validate(['motif' => ['required', 'string', 'max:500']], ['motif.required' => 'Dites pourquoi le paiement est annulé.']);

        $this->paiements->annuler($paiement, $data['motif'], $request->user());

        return redirect()->to(route('demandes.show', $paiement->demande).'#paiement')->with('status', 'Paiement '.$paiement->numero_recu.' annulé.');
    }

    public function recu(Paiement $paiement)
    {
        $this->authorize('view', $paiement->demande);
        abort_unless($paiement->estReussi() || $paiement->statut === Paiement::STATUT_ANNULE, 404);

        $paiement->load('demande.client', 'demande.modele', 'encaissePar');

        return Pdf::loadView('paiements.recu', ['paiement' => $paiement])
            ->setPaper([0, 0, 420, 595])
            ->stream('recu-'.$paiement->numero_recu.'.pdf');
    }

    private function autoriserSimulation(Paiement $paiement): void
    {
        $pilote = $this->paiements->pilote();
        abort_unless($pilote instanceof PiloteTest && $pilote->disponible() && $paiement->pilote === 'test', 404);
        $this->authorize('payer', $paiement->demande);
        abort_unless($paiement->estEnAttente(), 410, 'Ce paiement est déjà traité.');
    }
}
