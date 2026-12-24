<?php

namespace App\Http\Controllers;

use App\Ia\Claude;
use App\Ia\IaIndisponible;
use App\Models\Client;
use App\Models\Demande;
use App\Models\Historique;
use App\Models\Memoire;
use App\Models\Modele;
use App\Paiement\Acces;
use App\Soutenance\PlanSoutenance;
use App\Soutenance\SoutenancePptx;
use App\Support\MemoireWord;
use App\Support\WordEnPdf;
use App\Support\WordEnPdfException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Mémoire : on saisit la page de garde et le plan des chapitres, puis on
 * rédige en ligne (MemoireRedactionController) et on télécharge le fichier
 * Word au format du modèle choisi. Les informations connues viennent de la
 * fiche client.
 */
class MemoireController extends Controller
{
    public function create(Request $request)
    {
        $user = $request->user();
        $demande = $this->demandeFrom($request);

        if ($demande) {
            if ($demande->memoire) {
                return redirect()->route('memoire.edit', $demande->memoire);
            }
            $client = $demande->client;
            $modeleId = $demande->modele_id;
        } else {
            $client = $user->isStaff() ? Client::find($request->integer('client')) : $user->ownClient();
            $modeleId = null;

            if (! $client) {
                return redirect()->route('clients.index')
                    ->with('status', 'Choisissez d\'abord le client pour qui préparer le mémoire.');
            }
        }

        $modeles = Modele::actifs()->ofType(Modele::TYPE_MEMOIRE)->ordered()->get();

        return view('memoire.form', [
            'memoire' => null,
            'client' => $client,
            'demande' => $demande,
            'modeles' => $modeles,
            'values' => [
                'modele_id' => $modeleId ?? $modeles->first()?->id,
                'titre' => '',
                'sous_titre' => '',
                'auteur' => $client->auteurPourMemoire(),
                'diplome' => 'Mémoire de Master',
                'ufr' => '',
                'departement' => '',
                'filiere' => '',
                'specialite' => '',
                'numero_ordre' => '',
                'directeur' => '',
                'directeur_grade' => '',
                'codirecteur' => '',
                'codirecteur_grade' => '',
                'encadreur' => '',
                'encadreur_grade' => '',
                'date_soutenance' => '',
                'annee_academique' => Memoire::anneeAcademiqueCourante(),
                'jury' => [],
                'plan' => Memoire::PLAN_PAR_DEFAUT,
            ],
            'action' => route('memoire.store'),
        ]);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        $demande = $this->demandeFrom($request);

        if ($demande && $demande->memoire_id) {
            return redirect()->route('memoire.edit', $demande->memoire_id);
        }

        $client = $demande ? $demande->client : $this->clientFor($request);
        $data = $this->validated($request);

        $memoire = DB::transaction(function () use ($data, $user, $client, $demande) {
            $memoire = new Memoire($data);
            $memoire->client_id = $client->id;
            $this->applyModele($memoire, $data['modele_id']);
            $memoire->created_by = $user->id;
            $memoire->save();

            Historique::log($user, 'memoire.cree', 'Mémoire créé : « '.$memoire->titre.' »', $client, $memoire);

            if ($demande) {
                $demande->memoire_id = $memoire->id;
                $demande->markStarted();
                $demande->save();
            }

            return $memoire;
        });

        $message = 'Mémoire enregistré. Vous pouvez rédiger les chapitres ou télécharger le fichier Word.';

        if ($demande) {
            return redirect()->route('demandes.show', $demande)->with('status', $message);
        }

        return redirect()->route('memoire.redaction', $memoire)->with('status', $message);
    }

    public function edit(Memoire $memoire)
    {
        $this->authorize('update', $memoire);

        $memoire->load('client', 'demande', 'modele');

        $values = $memoire->only([
            'modele_id', 'titre', 'sous_titre', 'auteur', 'diplome', 'ufr', 'departement', 'filiere',
            'specialite', 'numero_ordre', 'directeur', 'directeur_grade', 'codirecteur', 'codirecteur_grade',
            'encadreur', 'encadreur_grade', 'annee_academique', 'plan',
        ]);
        $values['date_soutenance'] = $memoire->date_soutenance?->format('Y-m-d') ?? '';
        $values['jury'] = $memoire->membresJury();

        return view('memoire.form', [
            'memoire' => $memoire,
            'client' => $memoire->client,
            'demande' => $memoire->demande,
            'modeles' => Modele::actifs()->ofType(Modele::TYPE_MEMOIRE)->ordered()->get()
                ->when($memoire->modele && ! $memoire->modele->actif, fn ($list) => $list->push($memoire->modele)),
            'values' => $values,
            'action' => route('memoire.update', $memoire),
        ]);
    }

    public function update(Request $request, Memoire $memoire)
    {
        $this->authorize('update', $memoire);

        $user = $request->user();
        $data = $this->validated($request, $memoire);

        // Une fois la rédaction commencée, les chapitres se gèrent dans la page Rédaction.
        if ($memoire->redactionCommencee()) {
            unset($data['plan']);
        }

        // Pendant une modification ouverte pour la rédaction, rien ne compte en plus.
        $compte = ! $user->isStaff() && ! $memoire->sessionClientActive();

        DB::transaction(function () use ($data, $user, $memoire, $compte) {
            $memoire->fill($data);
            $this->applyModele($memoire, $data['modele_id']);

            if ($compte) {
                $memoire->client_edits_count = (int) $memoire->client_edits_count + 1;
            }

            $memoire->save();

            // Pendant une modification ouverte, elle compte (une fois) au premier changement.
            if (! $user->isStaff() && ! $compte) {
                $memoire->noterEcritureClient();
                $memoire->save();
            }

            $details = ! $compte
                ? 'Mémoire modifié'
                : 'Mémoire modifié par le client (modification '.$memoire->client_edits_count.' sur '.Memoire::CLIENT_EDIT_LIMIT.')';
            Historique::log($user, 'memoire.modifie', $details, $memoire->client, $memoire);
        });

        $message = ! $compte
            ? 'Mémoire enregistré.'
            : 'Mémoire enregistré. Il vous reste '.$memoire->clientEditsRemaining().' modification(s).';

        if ($memoire->demande) {
            return redirect()->route('demandes.show', $memoire->demande)->with('status', $message);
        }

        return redirect()->route($user->isStaff() ? 'clients.show' : 'dashboard', $user->isStaff() ? $memoire->client_id : [])
            ->with('status', $message);
    }

    /**
     * Le fichier Word du mémoire : page de garde, pièces liminaires, chapitres, table des matières.
     */
    public function word(Memoire $memoire)
    {
        $this->authorize('view', $memoire);

        // Le Word se modifie : une mention « non payé » s'y enlèverait. Avant
        // paiement, le client n'a donc que l'aperçu PDF.
        if (! Acces::complet(request()->user(), $memoire)) {
            return back()->with('erreur', 'Le fichier Word est disponible une fois le mémoire payé. En attendant, vous pouvez voir l\'aperçu PDF.');
        }

        $memoire->load('modele');
        $path = (new MemoireWord($memoire))->saveTemporary();

        return response()->download($path, $memoire->nomFichier(), [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ])->deleteFileAfterSend();
    }

    /**
     * La présentation PowerPoint de la soutenance, tirée du mémoire rédigé :
     * couverture, plan, chapitres, conclusion, remerciements, avec le texte à
     * dire dans les notes. L'IA rédige les diapositives à partir du mémoire
     * seul ; sans elle, les titres et premières phrases du mémoire servent.
     */
    public function soutenance(Memoire $memoire)
    {
        $this->authorize('view', $memoire);

        if (! Acces::complet(request()->user(), $memoire)) {
            return back()->with('erreur', 'La présentation de soutenance est disponible une fois le mémoire payé.');
        }

        $memoire->load('modele', 'parties');
        if (! $memoire->parties->contains(fn ($p) => in_array($p->type, ['introduction', 'chapitre', 'conclusion'], true) && ! $p->estVide())) {
            return back()->with('erreur', 'Rédigez ou importez d\'abord le mémoire : la présentation est tirée de son contenu.');
        }

        @set_time_limit(180);
        $plan = new PlanSoutenance($memoire);
        $avecIa = false;
        if (Claude::disponible()) {
            try {
                $diapos = $plan->avecIa();
                $avecIa = true;
            } catch (IaIndisponible $e) {
                report($e);
            }
        }
        $diapos ??= $plan->sansIa();

        $path = (new SoutenancePptx($diapos, trim($memoire->auteur.' · '.$memoire->titre, ' ·')))->saveTemporary();
        $nom = 'soutenance-'.(\Illuminate\Support\Str::slug($memoire->auteur) ?: 'memoire').'.pptx';

        return response()->download($path, $nom, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'X-Soutenance-Ia' => $avecIa ? 'oui' : 'non',
        ])->deleteFileAfterSend();
    }

    /**
     * Le même mémoire en PDF : le fichier Word converti par LibreOffice, avec
     * le sommaire, la table des matières et les listes déjà remplis.
     */
    public function pdf(Memoire $memoire, WordEnPdf $convertisseur)
    {
        $this->authorize('view', $memoire);

        $memoire->load('modele');
        $apercu = ! Acces::complet(request()->user(), $memoire);
        $docx = (new MemoireWord($memoire, apercu: $apercu))->saveTemporary();

        try {
            $pdf = $convertisseur->convertir($docx);
        } catch (WordEnPdfException $e) {
            return back()->with('erreur', $e->installation
                ? 'L\'export PDF n\'est pas encore installé sur ce serveur : téléchargez le Word en attendant.'
                : 'La conversion en PDF n\'a pas abouti. Réessayez dans un instant, ou téléchargez le Word.');
        } finally {
            @unlink($docx);
        }

        $nom = preg_replace('/\.docx$/i', $apercu ? '-apercu.pdf' : '.pdf', $memoire->nomFichier());

        return response()->download($pdf, $nom, [
            'Content-Type' => 'application/pdf',
        ])->deleteFileAfterSend();
    }

    private function validated(Request $request, ?Memoire $memoire = null): array
    {
        $data = $request->validate([
            'modele_id' => [
                'required',
                Rule::exists('modeles', 'id')
                    ->where('type_document', Modele::TYPE_MEMOIRE)
                    ->where(fn ($q) => $q->where('actif', true)->when($memoire?->modele_id, fn ($q) => $q->orWhere('id', $memoire->modele_id))),
            ],
            'titre' => ['required', 'string', 'max:500'],
            'sous_titre' => ['nullable', 'string', 'max:500'],
            'auteur' => ['required', 'string', 'max:255'],
            'diplome' => ['required', 'string', 'max:255'],
            'ufr' => ['nullable', 'string', 'max:255'],
            'departement' => ['nullable', 'string', 'max:255'],
            'filiere' => ['nullable', 'string', 'max:255'],
            'specialite' => ['nullable', 'string', 'max:255'],
            'numero_ordre' => ['nullable', 'string', 'max:50'],
            'directeur' => ['nullable', 'string', 'max:255'],
            'directeur_grade' => ['nullable', 'string', 'max:255'],
            'codirecteur' => ['nullable', 'string', 'max:255'],
            'codirecteur_grade' => ['nullable', 'string', 'max:255'],
            'encadreur' => ['nullable', 'string', 'max:255'],
            'encadreur_grade' => ['nullable', 'string', 'max:255'],
            'date_soutenance' => ['nullable', 'date'],
            'annee_academique' => ['required', 'regex:/^\d{4}\s*-\s*\d{4}$/'],
            'jury' => ['nullable', 'array', 'max:8'],
            'jury.*.role' => ['nullable', 'string', 'max:50'],
            'jury.*.nom' => ['nullable', 'string', 'max:255'],
            'jury.*.grade' => ['nullable', 'string', 'max:255'],
            'plan' => ['nullable', 'string', 'max:5000'],
        ], [
            'modele_id.required' => 'Choisissez un modèle de mémoire.',
            'titre.required' => 'Indiquez le titre du mémoire.',
            'annee_academique.regex' => 'L\'année académique s\'écrit comme 2025-2026.',
        ]);

        $data['annee_academique'] = preg_replace('/\s+/', '', $data['annee_academique']);
        $data['jury'] = collect($data['jury'] ?? [])
            ->filter(fn ($membre) => filled($membre['nom'] ?? null))
            ->map(fn ($membre) => [
                'role' => (string) ($membre['role'] ?? ''),
                'nom' => (string) $membre['nom'],
                'grade' => (string) ($membre['grade'] ?? ''),
            ])
            ->values()
            ->all();

        return $data;
    }

    private function applyModele(Memoire $memoire, int|string $modeleId): void
    {
        $modele = Modele::findOrFail($modeleId);
        $memoire->modele_id = $modele->id;
        $memoire->template = $modele->vue;
    }

    private function demandeFrom(Request $request): ?Demande
    {
        $id = $request->integer('demande');

        if (! $id) {
            return null;
        }

        $demande = Demande::with('client', 'modele', 'memoire')->findOrFail($id);
        abort_unless($demande->type_document === Modele::TYPE_MEMOIRE, 404);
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
                'client_id.required' => 'Choisissez d\'abord le client pour qui préparer le mémoire.',
            ]);

            return Client::findOrFail($data['client_id']);
        }

        return $user->ownClient();
    }
}
