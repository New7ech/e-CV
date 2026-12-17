<?php

namespace App\Http\Controllers;

use App\Models\Historique;
use App\Models\Memoire;
use App\Models\MemoireCommentaire;
use App\Models\MemoirePartie;
use App\Models\User;
use App\Support\Delta;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Mémoire, deuxième palier : la rédaction par chapitres dans un éditeur en
 * ligne, avec enregistrement automatique, images, tableaux et commentaires
 * du secrétariat pour la relecture.
 */
class MemoireRedactionController extends Controller
{
    /** Dossier des images d'un mémoire, sur le disque privé. */
    private const DOSSIER_IMAGES = 'memoires/%d';

    public function show(Request $request, Memoire $memoire)
    {
        $this->authorize('view', $memoire);

        $memoire->preparerRedaction();
        $memoire->load('client', 'demande', 'modele', 'parties', 'commentaires.user', 'commentaires.resoluPar');

        $parties = $memoire->partiesOrdonnees();
        $partie = $parties->firstWhere('id', $request->integer('partie'))
            ?? $parties->firstWhere('type', 'introduction')
            ?? $parties->first();

        $user = $request->user();

        return view('memoire.redaction', [
            'memoire' => $memoire,
            'parties' => $parties,
            'partie' => $partie,
            'numeros' => $this->numerosChapitres($memoire),
            'commentaires' => $memoire->commentaires->sortBy('created_at')->map->pourEditeur()->values(),
            'peutRediger' => $user->can('rediger', $memoire),
            'peutCommencer' => $user->can('commencerRedaction', $memoire),
            'peutCommenter' => $user->can('commenter', $memoire),
            'reglages' => $memoire->reglages(),
        ]);
    }

    /**
     * Le client ouvre une modification : elle compte une fois sur ses 3, et
     * reste ouverte tant qu'il écrit.
     */
    public function commencer(Request $request, Memoire $memoire)
    {
        $this->authorize('commencerRedaction', $memoire);

        if (! $memoire->sessionClientActive()) {
            // Une nouvelle modification : elle comptera au premier changement.
            $memoire->redaction_client_ecrit = false;
        }
        $memoire->prolongerSessionClient();
        $memoire->save();

        return redirect()->route('memoire.redaction', ['memoire' => $memoire, 'partie' => $request->integer('partie') ?: null])
            ->with('status', 'Vous pouvez rédiger. Votre texte s\'enregistre tout seul. La modification ne compte qu\'à partir du premier changement.');
    }

    public function terminer(Request $request, Memoire $memoire)
    {
        $this->authorize('commencerRedaction', $memoire);

        $ecrit = $memoire->sessionClientActive() && $memoire->redaction_client_ecrit;
        $memoire->redaction_client_jusqua = null;
        $memoire->save();

        $status = $ecrit
            ? 'Modification terminée. Il vous reste '.$memoire->clientEditsRemaining().' modification(s).'
            : 'Modification fermée sans changement : elle n\'est pas comptée. Il vous reste '.$memoire->clientEditsRemaining().' modification(s).';

        return redirect()->route('memoire.redaction', ['memoire' => $memoire, 'partie' => $request->integer('partie') ?: null])
            ->with('status', $status);
    }

    /**
     * Enregistrement automatique d'une partie.
     */
    public function sauver(Request $request, Memoire $memoire, MemoirePartie $partie)
    {
        $this->authorize('rediger', $memoire);

        $data = $request->validate([
            'version' => ['required', 'integer', 'min:0'],
            'titre' => ['nullable', 'string', 'max:500'],
            'contenu' => ['required', 'array'],
            'contenu.ops' => ['present', 'array'],
        ]);

        $ops = Delta::nettoyer($data['contenu']['ops'], fn (string $url) => $this->estImageDe($memoire, $url));
        $user = $request->user();

        $resultat = DB::transaction(function () use ($partie, $data, $ops, $user) {
            $partie = MemoirePartie::lockForUpdate()->findOrFail($partie->id);

            if ($partie->version !== (int) $data['version']) {
                return null;
            }

            $partie->setOps($ops);
            if ($partie->isChapitre()) {
                $partie->titre = trim((string) ($data['titre'] ?? '')) ?: 'Chapitre à nommer';
            }
            $partie->version++;
            $partie->updated_by = $user->id;
            $partie->save();

            return $partie;
        });

        if ($resultat === null) {
            return response()->json([
                'message' => 'Cette partie vient d\'être modifiée par quelqu\'un d\'autre. Rechargez la page pour voir la dernière version ; vos dernières frappes ne sont pas enregistrées.',
            ], 409);
        }

        if (! $user->isStaff()) {
            $this->noterEcritureClient($user, $memoire);
        }
        $memoire->updated_at = now();
        $memoire->save();

        $this->noterRedaction($user, $memoire, $resultat);

        return response()->json([
            'version' => $resultat->version,
            'mots' => $resultat->mots,
            'enregistre_a' => $resultat->updated_at->format('H:i'),
        ]);
    }

    public function ajouterChapitre(Request $request, Memoire $memoire)
    {
        $this->authorize('rediger', $memoire);

        $data = $request->validate([
            'titre' => ['required', 'string', 'max:500'],
        ], [
            'titre.required' => 'Donnez un titre au nouveau chapitre.',
        ]);

        $partie = new MemoirePartie([
            'type' => MemoirePartie::TYPE_CHAPITRE,
            'titre' => trim($data['titre']),
            'ordre' => (int) $memoire->parties()->where('type', MemoirePartie::TYPE_CHAPITRE)->max('ordre') + 1,
        ]);
        $partie->setOps([['insert' => "\n"]]);
        $memoire->parties()->save($partie);
        $this->apresChangementDePlan($request, $memoire);

        Historique::log($request->user(), 'memoire.chapitre', 'Chapitre ajouté : « '.$partie->titre.' »', $memoire->client, $memoire);

        return redirect()->route('memoire.redaction', ['memoire' => $memoire, 'partie' => $partie->id])
            ->with('status', 'Chapitre ajouté.');
    }

    public function deplacer(Request $request, Memoire $memoire, MemoirePartie $partie)
    {
        $this->authorize('rediger', $memoire);
        abort_unless($partie->isChapitre(), 404);

        $sens = $request->validate(['sens' => ['required', Rule::in(['haut', 'bas'])]])['sens'];

        DB::transaction(function () use ($memoire, $partie, $sens) {
            $chapitres = $memoire->parties()->where('type', MemoirePartie::TYPE_CHAPITRE)
                ->orderBy('ordre')->orderBy('id')->lockForUpdate()->get()->values();

            // On renumérote d'abord 1, 2, 3… pour que l'échange soit toujours net.
            $position = $chapitres->search(fn ($c) => $c->id === $partie->id);
            $voisin = $sens === 'haut' ? $position - 1 : $position + 1;

            if ($voisin >= 0 && $voisin < $chapitres->count()) {
                $ordre = $chapitres->all();
                [$ordre[$position], $ordre[$voisin]] = [$ordre[$voisin], $ordre[$position]];
                $chapitres = collect($ordre);
            }

            $chapitres->values()->each(function (MemoirePartie $chapitre, int $i) {
                if ($chapitre->ordre !== $i + 1) {
                    $chapitre->ordre = $i + 1;
                    $chapitre->save();
                }
            });
        });
        $this->apresChangementDePlan($request, $memoire);

        return redirect()->route('memoire.redaction', ['memoire' => $memoire, 'partie' => $partie->id]);
    }

    public function supprimer(Request $request, Memoire $memoire, MemoirePartie $partie)
    {
        $this->authorize('rediger', $memoire);
        abort_unless($partie->isChapitre(), 404);

        $titre = $partie->titre;
        $partie->delete();
        $this->apresChangementDePlan($request, $memoire);

        Historique::log($request->user(), 'memoire.chapitre', 'Chapitre supprimé : « '.$titre.' »', $memoire->client, $memoire);

        return redirect()->route('memoire.redaction', $memoire)->with('status', 'Chapitre « '.$titre.' » supprimé.');
    }

    /**
     * Une image ajoutée dans le texte. Elle est gardée sur le disque privé et
     * ne s'affiche qu'à ceux qui peuvent voir le mémoire.
     */
    public function ajouterImage(Request $request, Memoire $memoire)
    {
        $this->authorize('rediger', $memoire);

        $request->validate([
            'image' => ['required', 'file', 'mimes:jpg,jpeg,png', 'max:5120'],
        ], [
            'image.mimes' => 'L\'image doit être un fichier JPG ou PNG.',
            'image.max' => 'L\'image ne doit pas dépasser 5 Mo.',
        ]);

        $fichier = $request->file('image');
        $extension = $fichier->getMimeType() === 'image/png' ? 'png' : 'jpg';
        $nom = Str::random(40).'.'.$extension;
        $fichier->storeAs(sprintf(self::DOSSIER_IMAGES, $memoire->id), $nom, 'local');

        if ($request->user()->isClient()) {
            $this->noterEcritureClient($request->user(), $memoire);
            $memoire->save();
        }

        return response()->json(['url' => route('memoire.image', [$memoire, $nom], false)], 201);
    }

    public function image(Memoire $memoire, string $fichier)
    {
        $this->authorize('view', $memoire);

        $chemin = sprintf(self::DOSSIER_IMAGES, $memoire->id).'/'.$fichier;
        abort_unless(Storage::disk('local')->exists($chemin), 404);

        return Storage::disk('local')->response($chemin, null, [
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Chemin d'une image de ce mémoire sur le disque, d'après son adresse dans le texte.
     */
    public static function cheminImage(Memoire $memoire, string $url): ?string
    {
        $exemple = str_repeat('a', 40).'.png';
        $prefixe = Str::beforeLast(route('memoire.image', [$memoire, $exemple], false), $exemple);
        $motif = '#^'.preg_quote($prefixe, '#').'([A-Za-z0-9]{40}\.(?:png|jpg))$#';

        if (! preg_match($motif, $url, $m)) {
            return null;
        }

        $chemin = sprintf(self::DOSSIER_IMAGES, $memoire->id).'/'.$m[1];

        return Storage::disk('local')->exists($chemin) ? Storage::disk('local')->path($chemin) : null;
    }

    private function estImageDe(Memoire $memoire, string $url): bool
    {
        return self::cheminImage($memoire, $url) !== null;
    }

    // ------------------------------------------------------------------
    // Commentaires du secrétariat
    // ------------------------------------------------------------------

    public function commenter(Request $request, Memoire $memoire)
    {
        $this->authorize('commenter', $memoire);

        $data = $request->validate([
            'partie_id' => ['required', 'integer', Rule::exists('memoire_parties', 'id')->where('memoire_id', $memoire->id)],
            'extrait' => ['nullable', 'string', 'max:500'],
            'texte' => ['required', 'string', 'max:2000'],
        ], [
            'texte.required' => 'Écrivez le commentaire.',
        ]);

        $commentaire = new MemoireCommentaire([
            'extrait' => filled($data['extrait'] ?? null) ? trim($data['extrait']) : null,
            'texte' => trim($data['texte']),
        ]);
        $commentaire->memoire()->associate($memoire);
        $commentaire->partie_id = $data['partie_id'];
        $commentaire->user()->associate($request->user());
        $commentaire->save();

        $partie = $memoire->parties()->find($data['partie_id']);
        Historique::log($request->user(), 'memoire.commentaire',
            'Commentaire de relecture sur « '.$partie->libelle($this->numerosChapitres($memoire)[$partie->id] ?? null).' »',
            $memoire->client, $memoire);

        return response()->json($commentaire->load('user')->pourEditeur(), 201);
    }

    public function resoudre(Request $request, Memoire $memoire, MemoireCommentaire $commentaire)
    {
        $this->authorize('view', $memoire);

        $resolu = $request->validate(['resolu' => ['required', 'boolean']])['resolu'];

        $commentaire->resolu_at = $resolu ? now() : null;
        $commentaire->resolu_par = $resolu ? $request->user()->id : null;
        $commentaire->save();

        return response()->json($commentaire->load('user', 'resoluPar')->pourEditeur());
    }

    public function supprimerCommentaire(Memoire $memoire, MemoireCommentaire $commentaire)
    {
        $this->authorize('commenter', $memoire);

        $commentaire->delete();

        return response()->noContent();
    }

    // ------------------------------------------------------------------

    /**
     * Numéro de chaque chapitre, par identifiant de partie.
     *
     * @return array<int, int>
     */
    private function numerosChapitres(Memoire $memoire): array
    {
        return $memoire->parties()->where('type', MemoirePartie::TYPE_CHAPITRE)
            ->orderBy('ordre')->orderBy('id')->pluck('id')
            ->values()->mapWithKeys(fn ($id, $i) => [$id => $i + 1])->all();
    }

    private function apresChangementDePlan(Request $request, Memoire $memoire): void
    {
        if ($request->user()->isClient()) {
            $this->noterEcritureClient($request->user(), $memoire);
        }
        $memoire->updated_at = now();
        $memoire->save();
    }

    /**
     * Note la rédaction dans l'historique, au plus une fois par demi-heure
     * pour une même personne et une même partie.
     */
    /**
     * Compte la modification du client à son premier changement, et le note.
     */
    private function noterEcritureClient(User $user, Memoire $memoire): void
    {
        if ($memoire->noterEcritureClient()) {
            Historique::log($user, 'memoire.redaction',
                'Le client utilise la modification '.$memoire->client_edits_count.' sur '.Memoire::CLIENT_EDIT_LIMIT.' du mémoire',
                $memoire->client, $memoire);
        }
    }

    private function noterRedaction(User $user, Memoire $memoire, MemoirePartie $partie): void
    {
        $details = 'Rédaction : « '.$partie->libelle($this->numerosChapitres($memoire)[$partie->id] ?? null).' »';

        $recent = Historique::where('action', 'memoire.redaction')
            ->where('user_id', $user->id)
            ->where('sujet_type', $memoire->getMorphClass())
            ->where('sujet_id', $memoire->id)
            ->where('details', $details)
            ->where('created_at', '>=', now()->subMinutes(30))
            ->exists();

        if (! $recent) {
            Historique::log($user, 'memoire.redaction', $details, $memoire->client, $memoire);
        }
    }
}
