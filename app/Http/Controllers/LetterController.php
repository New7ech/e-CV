<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Demande;
use App\Models\Historique;
use App\Models\Lettre;
use App\Models\Modele;
use App\Paiement\Acces;
use App\Support\Filigrane;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Lettre de motivation : enregistrée, liée au client et au CV qu'elle
 * accompagne, modifiable après coup, et téléchargeable en PDF.
 */
class LetterController extends Controller
{
    public const CORPS_PAR_DEFAUT = "Madame, Monsieur,\n\n"
        ."C'est avec un grand intérêt que je vous présente ma candidature pour le poste de [Poste visé]. "
        ."Ayant une solide expérience en [Votre domaine], je suis convaincu(e) que mes compétences correspondent à vos besoins.\n\n"
        ."Au cours de mes expériences précédentes chez [Ancienne entreprise], j'ai eu l'occasion de [mentionner une réalisation clé]. "
        ."Je suis particulièrement attiré(e) par [aspect de l'entreprise] et je suis persuadé(e) de pouvoir contribuer à votre réussite.\n\n"
        ."Je me tiens à votre disposition pour un entretien afin de vous exposer plus en détail ma motivation.\n\n"
        ."Dans l'attente de votre retour, je vous prie d'agréer, Madame, Monsieur, l'expression de mes salutations distinguées.";

    public function create(Request $request)
    {
        $user = $request->user();
        $demande = $this->demandeFrom($request);

        if ($demande) {
            if ($demande->lettre) {
                return redirect()->route('letter.edit', $demande->lettre);
            }
            $client = $demande->client;
            $modeleId = $demande->modele_id;
        } else {
            $client = $user->isStaff() ? Client::find($request->integer('client')) : $user->ownClient();
            $modeleId = null;

            if (! $client) {
                return redirect()->route('clients.index')
                    ->with('status', 'Choisissez d\'abord le client pour qui écrire la lettre.');
            }
        }

        $modeles = Modele::actifs()->ofType(Modele::TYPE_LETTRE)->ordered()->get();
        $cvs = $client->cvs()->latest()->get();
        $cv = $cvs->firstWhere('id', $request->integer('cv')) ?? $cvs->first();

        return view('letter.form', [
            'lettre' => null,
            'client' => $client,
            'demande' => $demande,
            'modeles' => $modeles,
            'cvs' => $cvs,
            'values' => [
                'modele_id' => $modeleId ?? $modeles->first()?->id,
                'cv_id' => $cv?->id,
                'nom_complet' => $cv ? trim($cv->prenom.' '.$cv->nom) : $client->nom,
                'email' => $cv?->email ?: ($client->email ?: $client->user?->email),
                'telephone' => $cv?->telephone ?: $client->telephone,
                'adresse' => $client->adresse ?: $cv?->adresse,
                'ville' => $client->ville,
                'entreprise' => '',
                'destinataire' => '',
                'poste' => '',
                'corps' => self::CORPS_PAR_DEFAUT,
            ],
            'action' => route('letter.store'),
        ]);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        $demande = $this->demandeFrom($request);

        if ($demande && $demande->lettre_id) {
            return redirect()->route('letter.edit', $demande->lettre_id);
        }

        $client = $demande ? $demande->client : $this->clientFor($request);
        $data = $this->validated($request, $client);

        $lettre = DB::transaction(function () use ($data, $user, $client, $demande) {
            $lettre = new Lettre($data);
            $lettre->client_id = $client->id;
            $lettre->cv_id = $data['cv_id'] ?? null;
            $this->applyModele($lettre, $data['modele_id']);
            $lettre->created_by = $user->id;
            $lettre->save();

            Historique::log($user, 'lettre.creee', 'Lettre de motivation créée ('.$lettre->entreprise.', '.$lettre->poste.')', $client, $lettre);

            if ($demande) {
                $demande->lettre_id = $lettre->id;
                $demande->markStarted();
                $demande->save();
            }

            return $lettre;
        });

        if ($demande) {
            return redirect()->route('demandes.show', $demande)->with('status', 'Lettre enregistrée.');
        }

        return redirect()->route('letter.pdf', $lettre);
    }

    public function edit(Lettre $lettre)
    {
        $this->authorize('update', $lettre);

        $lettre->load('client', 'demande');

        return view('letter.form', [
            'lettre' => $lettre,
            'client' => $lettre->client,
            'demande' => $lettre->demande,
            'modeles' => Modele::actifs()->ofType(Modele::TYPE_LETTRE)->ordered()->get()
                ->when($lettre->modele && ! $lettre->modele->actif, fn ($list) => $list->push($lettre->modele)),
            'cvs' => $lettre->client->cvs()->latest()->get(),
            'values' => $lettre->only(['modele_id', 'cv_id', 'nom_complet', 'email', 'telephone', 'adresse', 'ville', 'entreprise', 'destinataire', 'poste', 'corps']),
            'action' => route('letter.update', $lettre),
        ]);
    }

    public function update(Request $request, Lettre $lettre)
    {
        $this->authorize('update', $lettre);

        $user = $request->user();
        $data = $this->validated($request, $lettre->client, $lettre);

        DB::transaction(function () use ($data, $user, $lettre) {
            $lettre->fill($data);
            $lettre->cv_id = $data['cv_id'] ?? null;
            $this->applyModele($lettre, $data['modele_id']);

            if (! $user->isStaff()) {
                $lettre->client_edits_count = (int) $lettre->client_edits_count + 1;
            }

            $lettre->save();

            $details = $user->isStaff()
                ? 'Lettre de motivation modifiée'
                : 'Lettre modifiée par le client (modification '.$lettre->client_edits_count.' sur '.Lettre::CLIENT_EDIT_LIMIT.')';
            Historique::log($user, 'lettre.modifiee', $details, $lettre->client, $lettre);
        });

        $message = $user->isStaff()
            ? 'Lettre enregistrée.'
            : 'Lettre enregistrée. Il vous reste '.$lettre->clientEditsRemaining().' modification(s).';

        if ($lettre->demande) {
            return redirect()->route('demandes.show', $lettre->demande)->with('status', $message);
        }

        return redirect()->route($user->isStaff() ? 'clients.show' : 'dashboard', $user->isStaff() ? $lettre->client_id : [])
            ->with('status', $message);
    }

    public function pdf(Lettre $lettre)
    {
        $this->authorize('view', $lettre);

        $view = Modele::viewNameFor(Modele::TYPE_LETTRE, $lettre->template);
        if (! view()->exists($view)) {
            $view = Modele::viewNameFor(Modele::TYPE_LETTRE, 'classique');
        }

        $pdf = Pdf::loadView($view, ['lettre' => $lettre]);

        // Avant paiement, le client voit un aperçu marqué « non payé ».
        if (! Acces::complet(request()->user(), $lettre)) {
            return Filigrane::appliquer($pdf)->stream('lettre-apercu.pdf');
        }

        return $pdf->stream('lettre-de-motivation.pdf');
    }

    private function validated(Request $request, Client $client, ?Lettre $lettre = null): array
    {
        return $request->validate([
            'modele_id' => [
                'required',
                Rule::exists('modeles', 'id')
                    ->where('type_document', Modele::TYPE_LETTRE)
                    ->where(fn ($q) => $q->where('actif', true)->when($lettre?->modele_id, fn ($q) => $q->orWhere('id', $lettre->modele_id))),
            ],
            'cv_id' => ['nullable', 'integer', Rule::exists('cvs', 'id')->where('client_id', $client->id)],
            'nom_complet' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'telephone' => ['nullable', 'string', 'max:30'],
            'adresse' => ['nullable', 'string', 'max:255'],
            'ville' => ['nullable', 'string', 'max:255'],
            'entreprise' => ['required', 'string', 'max:255'],
            'destinataire' => ['nullable', 'string', 'max:255'],
            'poste' => ['required', 'string', 'max:255'],
            'corps' => ['required', 'string', 'max:10000'],
        ], [
            'modele_id.required' => 'Choisissez un modèle de lettre.',
            'cv_id.exists' => 'Ce CV n\'appartient pas à ce client.',
        ]);
    }

    private function applyModele(Lettre $lettre, int|string $modeleId): void
    {
        $modele = Modele::findOrFail($modeleId);
        $lettre->modele_id = $modele->id;
        $lettre->template = $modele->vue;
    }

    private function demandeFrom(Request $request): ?Demande
    {
        $id = $request->integer('demande');

        if (! $id) {
            return null;
        }

        $demande = Demande::with('client', 'modele', 'lettre')->findOrFail($id);
        abort_unless($demande->type_document === Modele::TYPE_LETTRE, 404);
        $this->authorize('write', $demande);

        return $demande;
    }

    private function clientFor(Request $request): Client
    {
        $user = $request->user();

        if ($user->isStaff()) {
            $data = $request->validate([
                'client_id' => 'required|integer|exists:clients,id',
            ], [
                'client_id.required' => 'Choisissez d\'abord le client pour qui écrire la lettre.',
            ]);

            return Client::findOrFail($data['client_id']);
        }

        return $user->ownClient();
    }
}
