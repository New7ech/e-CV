<?php

namespace App\Http\Controllers;

use App\Ia\Claude;
use App\Ia\IaIndisponible;
use App\Ia\LettreRedaction;
use App\Models\Client;
use App\Models\Cv;
use App\Models\Demande;
use App\Models\Historique;
use App\Models\Lettre;
use App\Models\Modele;
use App\Paiement\Acces;
use App\Support\Filigrane;
use App\Support\CvTheme;
use App\Support\LettreTypes;
use App\Support\LettreWord;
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
    /**
     * Un passage resté entre crochets (« [Poste visé] ») trahit une lettre inachevée.
     */
    public const TROU = '/\[[^\]\n]{2,80}\]/u';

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
                'modele_id' => $modeleId ?? $this->lettreAssortie($modeles, $cv)?->id,
                'cv_id' => $cv?->id,
                'nom_complet' => $cv ? trim($cv->prenom.' '.$cv->nom) : $client->nom,
                'email' => $cv?->email ?: ($client->email ?: $client->user?->email),
                'telephone' => $cv?->telephone ?: $client->telephone,
                'adresse' => $client->adresse ?: $cv?->adresse,
                'ville' => $client->ville,
                'entreprise' => '',
                'destinataire' => '',
                'poste' => '',
                'offre' => '',
                'corps' => '',
                'type' => LettreTypes::existe($request->query('type')) ? $request->query('type') : LettreTypes::DEFAUT,
                'objet' => '',
                'infos' => [],
                'actives' => null,
            ],
            'iaDisponible' => Claude::disponible(),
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

        $lettre = DB::transaction(function () use ($request, $data, $user, $client, $demande) {
            $lettre = new Lettre($this->champs($data));
            $this->preparer($request, $lettre, $data);
            $lettre->client_id = $client->id;
            $lettre->cv_id = $data['cv_id'] ?? null;
            $this->applyModele($lettre, $data['modele_id']);
            $lettre->created_by = $user->id;
            $lettre->save();

            Historique::log($user, 'lettre.creee', 'Lettre créée ('.$lettre->resume().')', $client, $lettre);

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
            'values' => $lettre->only(['modele_id', 'cv_id', 'nom_complet', 'email', 'telephone', 'adresse', 'ville', 'entreprise', 'destinataire', 'poste', 'offre', 'corps', 'type', 'objet'])
                + ['infos' => (array) $lettre->infos, 'actives' => $lettre->rubriquesCochees()],
            'iaDisponible' => Claude::disponible(),
            'action' => route('letter.update', $lettre),
        ]);
    }

    public function update(Request $request, Lettre $lettre)
    {
        $this->authorize('update', $lettre);

        $user = $request->user();
        $data = $this->validated($request, $lettre->client, $lettre);

        DB::transaction(function () use ($request, $data, $user, $lettre) {
            $lettre->fill($this->champs($data));
            $this->preparer($request, $lettre, $data);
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

    /**
     * Rédige le texte de la lettre à partir du CV, du poste, de l'entreprise et de l'offre.
     * Renvoie du JSON ; rien n'est enregistré : la personne relit puis enregistre.
     */
    public function rediger(Request $request)
    {
        $data = $request->validate([
            'client_id' => ['required', 'integer', 'exists:clients,id'],
            'cv_id' => ['nullable', 'integer'],
            'type' => ['nullable', Rule::in(array_keys(LettreTypes::TYPES))],
            'poste' => [Rule::requiredIf(fn () => (LettreTypes::de($request->input('type'))['poste'][1] ?? false)), 'nullable', 'string', 'max:255'],
            'entreprise' => ['required', 'string', 'max:255'],
            'destinataire' => ['nullable', 'string', 'max:255'],
            'offre' => ['nullable', 'string', 'max:10000'],
            'objet' => ['nullable', 'string', 'max:255'],
            'infos' => ['nullable', 'array'],
            'infos.*' => ['nullable', 'string', 'max:500'],
        ], [
            'poste.required' => 'Indiquez d\'abord le poste visé.',
            'entreprise.required' => 'Indiquez d\'abord la structure à qui vous écrivez.',
        ]);

        $user = $request->user();
        $client = Client::findOrFail($data['client_id']);
        abort_unless($user->isStaff() || ($user->isClient() && $user->client?->id === $client->id), 403);

        $cv = ! empty($data['cv_id'])
            ? Cv::with('experiences', 'educations', 'skills')->where('client_id', $client->id)->find($data['cv_id'])
            : null;

        $redaction = new LettreRedaction($data + ['civilite' => $client->civilite, 'cv_joint' => $cv !== null], $cv);

        try {
            return response()->json(['corps' => $redaction->redigerAvecIa(), 'source' => 'ia']);
        } catch (IaIndisponible $e) {
            return response()->json([
                'corps' => $redaction->brouillonSansIa(),
                'source' => 'modele',
                'message' => $e->getMessage().' Voici un brouillon construit à partir du CV : relisez-le et complétez-le.',
            ]);
        }
    }

    /**
     * La lettre proposée d'office avec le CV : celle de la même couleur pour un modèle livré,
     * la lettre réglable « assortie au CV » pour un modèle réglable ; sinon la première de la liste.
     */
    private function lettreAssortie($modeles, ?Cv $cv): ?Modele
    {
        $assortie = $cv?->template === CvTheme::VUE
            ? $modeles->first(fn ($m) => $m->vue === CvTheme::VUE && (($m->reglages['source'] ?? 'cv') === 'cv'))
            : $modeles->firstWhere('vue', LettreWord::CV_ASSORTIS[$cv?->template] ?? null);

        return $assortie ?? $modeles->first();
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

    /**
     * La lettre en Word. Comme pour le CV, elle n'est donnée au client qu'une fois payée.
     */
    public function word(Request $request, Lettre $lettre)
    {
        $this->authorize('view', $lettre);

        if (! Acces::complet($request->user(), $lettre)) {
            return back()->with('erreur', 'Le fichier Word est disponible une fois la lettre payée. En attendant, vous pouvez voir l\'aperçu PDF.');
        }

        $nom = 'Lettre '.str_replace(['/', '\\'], '-', $lettre->nom_complet).'.docx';

        return response()->download((new LettreWord($lettre))->enregistrerTemporaire(), $nom, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ])->deleteFileAfterSend();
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
            'type' => ['nullable', Rule::in(array_keys(LettreTypes::TYPES))],
            'poste' => [Rule::requiredIf(fn () => (LettreTypes::de($request->input('type'))['poste'][1] ?? false)), 'nullable', 'string', 'max:255'],
            'objet' => [Rule::requiredIf(fn () => $request->input('type') === 'autre'), 'nullable', 'string', 'max:255'],
            'infos' => ['nullable', 'array'],
            'infos.*' => ['nullable', 'string', 'max:2000'],
            'actives' => ['nullable', 'array'],
            'actives.*' => ['string', Rule::in(array_keys(LettreTypes::RUBRIQUES))],
            'offre' => ['nullable', 'string', 'max:10000'],
            'corps' => ['required', 'string', 'max:10000', function ($attribut, $valeur, $echec) {
                if (preg_match(self::TROU, (string) $valeur, $m)) {
                    $echec('La lettre contient encore un passage à compléter : '.$m[0].'. Remplacez-le avant d\'enregistrer.');
                }
            }],
        ], [
            'modele_id.required' => 'Choisissez un modèle de lettre.',
            'cv_id.exists' => 'Ce CV n\'appartient pas à ce client.',
            'objet.required' => 'Indiquez l\'objet de la lettre.',
            'poste.required' => 'Indiquez le poste visé.',
        ]);
    }

    /**
     * Type, champs propres au type et rubriques cochées. Les champs d'un autre type sont écartés ;
     * sans « rubriques_choisies » (ancien formulaire), le choix enregistré est gardé.
     */
    private function preparer(Request $request, Lettre $lettre, array $data): void
    {
        $lettre->type = $data['type'] ?? $lettre->type ?? LettreTypes::DEFAUT;
        $permis = array_merge(array_keys(LettreTypes::de($lettre->type)['champs']), ['qualite', 'references', 'pieces', 'copie']);
        $infos = array_filter(array_map(fn ($v) => trim((string) $v), array_intersect_key((array) ($data['infos'] ?? []), array_flip($permis))), fn ($v) => $v !== '');
        if ($request->has('infos')) {
            $lettre->infos = $infos ?: null;
        }
        if ($request->has('rubriques_choisies')) {
            $lettre->rubriques_actives = array_values(array_intersect(array_keys(LettreTypes::RUBRIQUES), $data['actives'] ?? []));
        }
    }

    /** Les champs simples de la lettre (le type, les infos et les rubriques sont traités à part). */
    private function champs(array $data): array
    {
        return array_intersect_key($data, array_flip(['nom_complet', 'email', 'telephone', 'adresse', 'ville', 'entreprise', 'destinataire', 'poste', 'objet', 'offre', 'corps']))
            + ['poste' => null, 'objet' => null];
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
