<?php

namespace App\Http\Controllers;

use App\Models\Historique;
use App\Models\Memoire;
use App\Models\MemoireReference;
use App\Support\Bibliographie;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Mémoire, troisième palier : la bibliographie. Les références se saisissent
 * champ par champ et se mettent en forme toutes seules selon le style de
 * citation du modèle (APA ou IEEE). Mêmes droits que la rédaction : le
 * secrétariat sans limite, le client pendant une modification ouverte.
 */
class MemoireBibliographieController extends Controller
{
    public function index(Request $request, Memoire $memoire)
    {
        $this->authorize('view', $memoire);

        $memoire->load('client', 'demande', 'modele', 'references');
        $style = Bibliographie::pourModele($memoire->reglages()['citations']);
        $references = $style->trier($memoire->references);
        $user = $request->user();
        $peutRediger = $user->can('rediger', $memoire);

        $enCours = $peutRediger && $request->filled('reference')
            ? $memoire->references->firstWhere('id', $request->integer('reference'))
            : null;

        return view('memoire.bibliographie', [
            'memoire' => $memoire,
            'style' => $style,
            'references' => $references,
            'enCours' => $enCours,
            'peutRediger' => $peutRediger,
            'peutCommencer' => $user->can('commencerRedaction', $memoire),
        ]);
    }

    public function store(Request $request, Memoire $memoire)
    {
        $this->authorize('rediger', $memoire);

        $reference = new MemoireReference($this->valider($request));
        $reference->ordre = (int) $memoire->references()->max('ordre') + 1;
        $reference->updated_by = $request->user()->id;
        $memoire->references()->save($reference);

        $this->apresChangement($request, $memoire, 'Référence ajoutée : « '.$reference->titre.' »');

        return redirect()->route('memoire.bibliographie', $memoire)->with('status', 'Référence ajoutée.');
    }

    public function update(Request $request, Memoire $memoire, MemoireReference $reference)
    {
        $this->authorize('rediger', $memoire);

        $reference->fill($this->valider($request));
        $reference->updated_by = $request->user()->id;
        $reference->save();

        $this->apresChangement($request, $memoire, 'Référence modifiée : « '.$reference->titre.' »');

        return redirect()->route('memoire.bibliographie', $memoire)->with('status', 'Référence modifiée.');
    }

    public function destroy(Request $request, Memoire $memoire, MemoireReference $reference)
    {
        $this->authorize('rediger', $memoire);

        $titre = $reference->titre;
        $reference->delete();

        $this->apresChangement($request, $memoire, 'Référence supprimée : « '.$titre.' »');

        return redirect()->route('memoire.bibliographie', $memoire)->with('status', 'Référence supprimée.');
    }

    /**
     * Monte ou descend une référence (style IEEE, où l'ordre donne les numéros).
     */
    public function deplacer(Request $request, Memoire $memoire, MemoireReference $reference)
    {
        $this->authorize('rediger', $memoire);

        $sens = $request->validate(['sens' => ['required', Rule::in(['haut', 'bas'])]])['sens'];

        DB::transaction(function () use ($memoire, $reference, $sens) {
            $liste = $memoire->references()->orderBy('ordre')->orderBy('id')->lockForUpdate()->get()->values()->all();
            $position = collect($liste)->search(fn ($r) => $r->id === $reference->id);
            $voisin = $sens === 'haut' ? $position - 1 : $position + 1;

            if ($voisin >= 0 && $voisin < count($liste)) {
                [$liste[$position], $liste[$voisin]] = [$liste[$voisin], $liste[$position]];
            }

            foreach ($liste as $i => $r) {
                if ($r->ordre !== $i + 1) {
                    $r->ordre = $i + 1;
                    $r->save();
                }
            }
        });

        $this->apresChangement($request, $memoire, null);

        return redirect()->route('memoire.bibliographie', $memoire);
    }

    /**
     * Les champs utiles au type choisi ; les autres sont vidés.
     *
     * @return array<string, mixed>
     */
    private function valider(Request $request): array
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(MemoireReference::TYPES))],
            'auteurs' => ['required', 'string', 'max:5000'],
            'annee' => ['nullable', 'string', 'max:30'],
            'titre' => ['required', 'string', 'max:1000'],
            'source' => ['nullable', 'string', 'max:500'],
            'directeurs' => ['nullable', 'string', 'max:500'],
            'edition' => ['nullable', 'string', 'max:50'],
            'volume' => ['nullable', 'string', 'max:30'],
            'numero' => ['nullable', 'string', 'max:50'],
            'pages' => ['nullable', 'string', 'max:30'],
            'editeur' => ['nullable', 'string', 'max:300'],
            'lieu' => ['nullable', 'string', 'max:150'],
            'url' => ['nullable', 'string', 'max:1000'],
            'consulte_le' => ['nullable', 'date'],
        ], [
            'auteurs.required' => 'Indiquez au moins un auteur (ou l\'organisme auteur).',
            'titre.required' => 'Indiquez le titre.',
        ], [
            'consulte_le' => 'date de consultation',
        ]);

        $utiles = array_keys(MemoireReference::CHAMPS[$data['type']]);
        foreach (['source', 'directeurs', 'edition', 'volume', 'numero', 'pages', 'editeur', 'lieu', 'url', 'consulte_le'] as $champ) {
            if (! in_array($champ, $utiles, true)) {
                $data[$champ] = null;
            }
        }

        $data['auteurs'] = implode("\n", array_filter(array_map('trim', preg_split('/\R/u', $data['auteurs']))));

        return $data;
    }

    private function apresChangement(Request $request, Memoire $memoire, ?string $details): void
    {
        $user = $request->user();

        if (! $user->isStaff() && $memoire->noterEcritureClient()) {
            Historique::log($user, 'memoire.redaction',
                'Le client utilise la modification '.$memoire->client_edits_count.' sur '.Memoire::CLIENT_EDIT_LIMIT.' du mémoire',
                $memoire->client, $memoire);
        }
        $memoire->updated_at = now();
        $memoire->save();

        if ($details !== null) {
            Historique::log($user, 'memoire.bibliographie', $details, $memoire->client, $memoire);
        }
    }
}
