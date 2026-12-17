<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Demande;
use App\Models\Historique;
use App\Models\Modele;
use App\Notifications\Avertir;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Les demandes : le client choisit un type de document et un modèle, dit
 * s'il rédige lui-même ou s'il confie le travail au secrétariat, puis
 * chacun suit l'état au même endroit.
 */
class DemandeController extends Controller
{
    /**
     * Liste des demandes : toutes pour le secrétariat (avec filtre d'état),
     * les siennes pour le client.
     */
    public function index(Request $request)
    {
        $user = $request->user();
        $statut = $request->string('statut')->value();

        $query = Demande::query()->with('client', 'modele')->latest('updated_at');

        if ($user->isStaff()) {
            if (array_key_exists($statut, Demande::STATUTS)) {
                $query->where('statut', $statut);
            }
        } else {
            $query->where('client_id', $user->ownClient()->id);
            $statut = '';
        }

        return view('demandes.index', [
            'demandes' => $query->paginate(25)->withQueryString(),
            'statut' => $statut,
            'compteurs' => $user->isStaff()
                ? Demande::query()->selectRaw('statut, count(*) as total')->groupBy('statut')->pluck('total', 'statut')
                : collect(),
        ]);
    }

    public function create(Request $request)
    {
        $type = $request->string('type')->value();
        if (! array_key_exists($type, Modele::TYPES)) {
            $type = Modele::TYPE_CV;
        }

        $client = $this->clientFor($request, $request->integer('client'));
        if (! $client) {
            return redirect()->route('clients.index')
                ->with('status', 'Choisissez d\'abord le client pour qui faire la demande.');
        }

        return view('demandes.create', [
            'client' => $client,
            'types' => Modele::TYPES,
            'type' => $type,
            'modeles' => Modele::actifs()->ofType($type)->ordered()->get(),
            'modeleChoisi' => $request->integer('modele') ?: null,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'type_document' => ['required', Rule::in(array_keys(Modele::TYPES))],
            'modele_id' => [
                'required',
                Rule::exists('modeles', 'id')
                    ->where('type_document', $request->input('type_document'))
                    ->where('actif', true),
            ],
            'mode' => ['required', Rule::in(array_keys(Demande::MODES))],
            'consignes' => ['nullable', 'string', 'max:5000'],
            'client_id' => ['nullable', 'integer'],
        ], [
            'modele_id.required' => 'Choisissez un modèle.',
            'modele_id.exists' => 'Ce modèle n\'est pas disponible.',
        ]);

        $user = $request->user();
        $client = $this->clientFor($request, (int) ($data['client_id'] ?? 0));
        abort_unless($client, 422, 'Client introuvable.');

        $demande = new Demande($data);
        $demande->client_id = $client->id;
        $demande->statut = Demande::STATUT_BROUILLON;
        $demande->created_by = $user->id;
        $demande->save();

        Historique::log(
            $user,
            'demande.creee',
            'Demande créée : '.$demande->typeLabel().', modèle « '.$demande->modele->nom.' », '.mb_strtolower($demande->modeLabel()),
            $client,
            $demande
        );

        Avertir::nouvelleDemande($demande, $user);

        // Celui qui rédige passe directement à la rédaction.
        if ($user->can('write', $demande)) {
            return redirect($this->writeUrl($demande));
        }

        return redirect()->route('demandes.show', $demande)
            ->with('status', 'Votre demande est envoyée au secrétariat de Techné. Vous suivez son avancement ici.');
    }

    public function show(Request $request, Demande $demande)
    {
        $this->authorize('view', $demande);

        $demande->load('client', 'modele', 'cv', 'lettre', 'memoire', 'creator');

        $historique = Historique::query()
            ->with('user')
            ->where(function ($q) use ($demande) {
                $q->whereMorphedTo('sujet', $demande);
                if ($demande->cv_id) {
                    $q->orWhere(fn ($q) => $q->where('sujet_type', $demande->cv->getMorphClass())->where('sujet_id', $demande->cv_id));
                }
                if ($demande->lettre_id) {
                    $q->orWhere(fn ($q) => $q->where('sujet_type', $demande->lettre->getMorphClass())->where('sujet_id', $demande->lettre_id));
                }
                if ($demande->memoire_id) {
                    $q->orWhere(fn ($q) => $q->where('sujet_type', $demande->memoire->getMorphClass())->where('sujet_id', $demande->memoire_id));
                }
            })
            ->latest('created_at')
            ->latest('id')
            ->get();

        return view('demandes.show', [
            'demande' => $demande,
            'historique' => $historique,
            'transitions' => $request->user()->isStaff() ? Demande::STATUTS : $demande->clientTransitions(),
            'writeUrl' => $request->user()->can('write', $demande) ? $this->writeUrl($demande) : null,
        ]);
    }

    public function updateStatus(Request $request, Demande $demande)
    {
        $data = $request->validate([
            'statut' => ['required', Rule::in(array_keys(Demande::STATUTS))],
            'commentaire' => ['nullable', 'string', 'max:2000'],
        ]);

        $this->authorize('changeStatus', [$demande, $data['statut']]);

        $avant = $demande->statutLabel();
        $change = $demande->statut !== $data['statut'];
        $demande->statut = $data['statut'];
        $demande->save();

        Historique::log(
            $request->user(),
            'demande.statut',
            'État : '.$avant.' → '.$demande->statutLabel().(filled($data['commentaire'] ?? null) ? '. Commentaire : '.$data['commentaire'] : ''),
            $demande->client,
            $demande
        );

        if ($change) {
            Avertir::changementEtat($demande, $request->user(), $data['commentaire'] ?? null);
        }

        return redirect()->route('demandes.show', $demande)->with('status', 'État mis à jour : '.$demande->statutLabel().'.');
    }

    /**
     * Où aller pour rédiger ou reprendre le document de la demande.
     */
    private function writeUrl(Demande $demande): string
    {
        $document = $demande->document();

        if ($demande->type_document === Modele::TYPE_LETTRE) {
            return $document
                ? route('letter.edit', $document)
                : route('letter.create', ['demande' => $demande->id]);
        }

        if ($demande->type_document === Modele::TYPE_MEMOIRE) {
            return $document
                ? route('memoire.edit', $document)
                : route('memoire.create', ['demande' => $demande->id]);
        }

        return $document
            ? route('cv.edit', $document)
            : route('cv.create', ['demande' => $demande->id]);
    }

    /**
     * Le client concerné : le sien pour un client, celui choisi pour le secrétariat.
     */
    private function clientFor(Request $request, int $clientId): ?Client
    {
        $user = $request->user();

        if ($user->isStaff()) {
            return $clientId ? Client::find($clientId) : null;
        }

        return $user->ownClient();
    }
}
