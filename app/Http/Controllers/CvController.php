<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesParcours;
use App\Models\Client;
use App\Models\Cv;
use App\Models\Demande;
use App\Models\Historique;
use App\Models\Modele;
use App\Support\CvRubriques;
use App\Support\Photo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class CvController extends Controller
{
    use HandlesParcours;

    public function create(Request $request)
    {
        $user = $request->user();
        $demande = $this->demandeFrom($request);
        $modeles = Modele::actifs()->ofType(Modele::TYPE_CV)->ordered()->get();

        if ($demande) {
            if ($demande->cv) {
                return redirect()->route('cv.edit', $demande->cv);
            }
            $client = $demande->client;
            $modele = $demande->modele;
        } else {
            // Le secrétariat crée un CV pour un client précis (depuis sa fiche).
            $client = $user->isStaff() ? Client::find($request->integer('client')) : $user->ownClient();

            if (! $client) {
                return redirect()->route('clients.index')
                    ->with('status', 'Choisissez d\'abord le client pour qui créer le CV.');
            }

            $vue = $request->route('template') ?? $request->query('template');
            $modele = $vue
                ? $modeles->firstWhere('vue', $vue) ?? abort(404, "Le modèle demandé n'existe pas.")
                : $modeles->firstWhere('vue', 'modern') ?? $modeles->first();
        }

        $client->load('experiences', 'educations', 'skills', 'user');

        return view('cv.form', [
            'cv' => null,
            'client' => $client,
            'demande' => $demande,
            'modeles' => $modeles,
            'modeleId' => $modele?->id,
            'values' => $client->cvDefaults(),
            'ficheVide' => ! $client->hasParcours(),
            'action' => route('cv.store'),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $user = $request->user();
        $demande = $this->demandeFrom($request);

        if ($demande && $demande->cv_id) {
            return redirect()->route('cv.edit', $demande->cv_id);
        }

        $client = $demande ? $demande->client : $this->clientFor($request);
        $modele = $this->modeleFrom($request, $data);

        $cv = DB::transaction(function () use ($request, $data, $user, $client, $modele, $demande) {
            $cv = new Cv($this->cvFields($data));
            $cv->template = $modele->vue;
            $cv->modele_id = $modele->id;
            $cv->client_id = $client->id;
            $cv->created_by = $user->id;
            $cv->photo = $request->hasFile('photo') ? Photo::enregistrer($request->file('photo')) : null;
            $this->fillRubriques($request, $cv, $data);
            $cv->save();

            $this->saveParcours($cv, $data);

            if ($request->boolean('garder_dans_fiche')) {
                $this->completeFiche($client, $data);
            }

            Historique::log($user, 'cv.cree', 'CV créé (modèle « '.$modele->nom.' »)', $client, $cv);

            if ($demande) {
                $demande->cv_id = $cv->id;
                $demande->markStarted();
                $demande->save();
            }

            return $cv;
        });

        if ($demande) {
            return redirect()->route('demandes.show', $demande)->with('status', 'CV enregistré.');
        }

        return redirect()->route('cv.pdf', ['cv' => $cv, 'template' => $cv->template]);
    }

    public function edit(Request $request, Cv $cv)
    {
        $this->authorize('update', $cv);

        $cv->load('experiences', 'educations', 'skills', 'client', 'demande');

        return view('cv.form', [
            'cv' => $cv,
            'client' => $cv->client,
            'demande' => $cv->demande,
            'modeles' => Modele::actifs()->ofType(Modele::TYPE_CV)->ordered()->get()
                ->when($cv->modele && ! $cv->modele->actif, fn ($list) => $list->push($cv->modele)),
            'modeleId' => $cv->modele_id ?? Modele::ofType(Modele::TYPE_CV)->where('vue', $cv->template)->value('id'),
            'values' => [
                'prenom' => $cv->prenom,
                'nom' => $cv->nom,
                'email' => $cv->email,
                'telephone' => (string) $cv->telephone,
                'adresse' => (string) $cv->adresse,
                'objectif' => (string) $cv->objectif,
                'titre' => (string) $cv->titre,
                'langues' => (string) $cv->langues,
                'interets' => (string) $cv->interets,
                'experiences' => $cv->experiences->map->only(['poste', 'entreprise', 'periode', 'description'])->values()->all(),
                'educations' => $cv->educations->map->only(['diplome', 'etablissement', 'dates'])->values()->all(),
                'skills' => $cv->skills->map->only(['nom', 'niveau'])->values()->all(),
                'rubriques' => (array) $cv->rubriques,
                'actives' => $cv->rubriquesCochees(),
            ],
            'ficheVide' => false,
            'action' => route('cv.update', $cv),
        ]);
    }

    public function update(Request $request, Cv $cv)
    {
        $this->authorize('update', $cv);

        $data = $this->validated($request, $cv);
        $user = $request->user();
        $modele = $this->modeleFrom($request, $data, $cv);

        DB::transaction(function () use ($request, $data, $user, $cv, $modele) {
            $cv->fill($this->cvFields($data));
            $cv->template = $modele->vue;
            $cv->modele_id = $modele->id;
            $this->fillRubriques($request, $cv, $data);

            if ($request->hasFile('photo')) {
                if ($cv->photo) {
                    Storage::disk('public')->delete($cv->photo);
                }
                $cv->photo = Photo::enregistrer($request->file('photo'));
            } elseif ($request->boolean('retirer_photo') && $cv->photo) {
                Storage::disk('public')->delete($cv->photo);
                $cv->photo = null;
            }

            if (! $user->isStaff()) {
                $cv->client_edits_count = (int) $cv->client_edits_count + 1;
            }

            $cv->save();

            $cv->experiences()->delete();
            $cv->educations()->delete();
            $cv->skills()->delete();
            $this->saveParcours($cv, $data);

            $details = $user->isStaff()
                ? 'CV modifié'
                : 'CV modifié par le client (modification '.$cv->client_edits_count.' sur '.Cv::CLIENT_EDIT_LIMIT.')';
            Historique::log($user, 'cv.modifie', $details, $cv->client, $cv);
        });

        $message = $user->isStaff()
            ? 'CV enregistré.'
            : 'CV enregistré. Il vous reste '.$cv->clientEditsRemaining().' modification(s).';

        if ($cv->demande) {
            return redirect()->route('demandes.show', $cv->demande)->with('status', $message);
        }

        return redirect()->route($user->isStaff() && $cv->client_id ? 'clients.show' : 'dashboard', $user->isStaff() && $cv->client_id ? $cv->client_id : [])
            ->with('status', $message);
    }

    /**
     * Les rubriques facultatives et celles cochées pour paraître sur le CV. Le formulaire envoie
     * « rubriques_choisies » : sans lui (ancien formulaire), le choix enregistré est gardé.
     */
    private function fillRubriques(Request $request, Cv $cv, array $data): void
    {
        if (! $request->has('rubriques_choisies')) {
            return;
        }
        $cv->rubriques = CvRubriques::nettoyer($data['rubriques'] ?? []) ?: null;
        $cv->rubriques_actives = array_values(array_intersect(array_keys(CvRubriques::toutes()), $data['actives'] ?? []));
    }

    /**
     * Les champs simples du CV (la photo et le modèle sont traités à part).
     */
    private function cvFields(array $data): array
    {
        return array_intersect_key($data, array_flip(['prenom', 'nom', 'titre', 'email', 'telephone', 'adresse', 'objectif', 'langues', 'interets']))
            + ['titre' => null, 'telephone' => null, 'adresse' => null, 'objectif' => null, 'langues' => null, 'interets' => null];
    }

    private function validated(Request $request, ?Cv $cv = null): array
    {
        $vues = Modele::ofType(Modele::TYPE_CV)
            ->where(fn ($q) => $q->where('actif', true)->when($cv?->modele_id, fn ($q) => $q->orWhere('id', $cv->modele_id)))
            ->pluck('vue')
            ->all();

        return $request->validate([
            'prenom' => 'required|string|max:255',
            'nom' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'telephone' => 'nullable|string|max:30',
            'adresse' => 'nullable|string|max:255',
            'objectif' => 'nullable|string|max:5000',
            'titre' => 'nullable|string|max:120',
            'langues' => 'nullable|string|max:1000',
            'interets' => 'nullable|string|max:1000',
            'photo' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:8192|dimensions:max_width=8000,max_height=8000',
            'modele_id' => ['nullable', 'integer', Rule::exists('modeles', 'id')->where('type_document', Modele::TYPE_CV)],
            'template' => ['required_without:modele_id', 'nullable', 'string', Rule::in($vues)],
            'actives' => ['nullable', 'array'],
            'actives.*' => ['string', Rule::in(array_keys(CvRubriques::toutes()))],
            'rubriques' => ['nullable', 'array'],
            'rubriques.*' => ['nullable'],
            'rubriques.*.*.titre' => ['nullable', 'string', 'max:255'],
            'rubriques.*.*.lieu' => ['nullable', 'string', 'max:255'],
            'rubriques.*.*.date' => ['nullable', 'string', 'max:100'],
            'rubriques.*.*.details' => ['nullable', 'string', 'max:3000'],
            'rubriques.infos.*' => ['nullable', 'string', 'max:150'],
            'rubriques.logiciels' => ['nullable', 'string', 'max:1000'],
            'rubriques.qualites' => ['nullable', 'string', 'max:1000'],
        ] + $this->parcoursRules(), [
            'photo.max' => 'La photo ne doit pas dépasser 8 Mo.',
            'photo.dimensions' => 'La photo est trop grande : 8000 pixels de côté au plus.',
        ]);
    }

    /**
     * Le modèle choisi : par son numéro (galerie) ou par sa mise en page (ancien lien).
     * Un modèle désactivé n'est accepté que s'il est déjà celui du CV.
     */
    private function modeleFrom(Request $request, array $data, ?Cv $cv = null): Modele
    {
        $query = Modele::ofType(Modele::TYPE_CV)
            ->where(fn ($q) => $q->where('actif', true)->when($cv?->modele_id, fn ($q) => $q->orWhere('id', $cv->modele_id)));

        $modele = filled($data['modele_id'] ?? null)
            ? $query->whereKey($data['modele_id'])->first()
            : $query->where('vue', $data['template'])->orderBy('ordre')->first();

        if (! $modele) {
            back()->withInput()->withErrors(['modele_id' => 'Ce modèle n\'est pas disponible.'])->throwResponse();
        }

        return $modele;
    }

    /**
     * La demande dont on rédige le CV, si le formulaire vient d'une demande.
     */
    private function demandeFrom(Request $request): ?Demande
    {
        $id = $request->integer('demande');

        if (! $id) {
            return null;
        }

        $demande = Demande::with('client', 'modele', 'cv')->findOrFail($id);
        abort_unless($demande->type_document === Modele::TYPE_CV, 404);
        $this->authorize('write', $demande);

        return $demande;
    }

    /**
     * La fiche client à qui appartient le nouveau CV.
     * - Client : toujours sa propre fiche, quoi que contienne le formulaire.
     * - Secrétariat : le client choisi sur sa fiche (client_id obligatoire).
     */
    private function clientFor(Request $request): Client
    {
        $user = $request->user();

        if ($user->isStaff()) {
            $data = $request->validate([
                'client_id' => 'required|integer|exists:clients,id',
            ], [
                'client_id.required' => 'Choisissez d\'abord le client pour qui créer le CV.',
            ]);

            return Client::findOrFail($data['client_id']);
        }

        return $user->ownClient();
    }

    private function saveParcours(Cv $cv, array $data): void
    {
        $parcours = $this->parcoursFrom($data);

        foreach ($parcours['experiences'] as $experience) {
            $cv->experiences()->create($experience);
        }

        foreach ($parcours['educations'] as $education) {
            $cv->educations()->create($education);
        }

        foreach ($parcours['skills'] as $skill) {
            $cv->skills()->create($skill);
        }
    }

    /**
     * « Garder ces informations dans ma fiche » : on complète seulement ce qui
     * est vide dans la fiche, sans jamais écraser ce qui y est déjà.
     */
    private function completeFiche(Client $client, array $data): void
    {
        foreach (['prenom' => 'prenom', 'nom' => 'nom_famille', 'titre' => 'titre', 'email' => 'email', 'telephone' => 'telephone', 'adresse' => 'adresse', 'objectif' => 'objectif'] as $from => $to) {
            if (blank($client->{$to}) && filled($data[$from] ?? null)) {
                $client->{$to} = $data[$from];
            }
        }

        if ($client->isDirty()) {
            $client->save();
        }

        if (! $client->hasParcours()) {
            $client->replaceParcours($this->parcoursFrom($data));
        }
    }
}
