<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Historique;
use App\Models\Modele;
use App\Support\CvTheme;
use App\Support\Exemple;
use App\Support\LettreWord;
use App\Support\Vignette;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * L'administrateur gère la liste des modèles : nom, type de document,
 * mise en page, image d'aperçu, actif ou non, ordre dans la galerie.
 *
 * Un modèle de CV ou de lettre « réglable » se crée ici sans code : structure, couleurs
 * et style (CvTheme), avec une vignette dessinée en direct et un exemple en PDF.
 */
class ModeleController extends Controller
{
    public function index()
    {
        $modeles = Modele::query()
            ->withCount(['cvs', 'lettres', 'memoires', 'demandes'])
            ->orderBy('type_document')
            ->ordered()
            ->get()
            ->groupBy('type_document');

        return view('admin.modeles.index', ['modeles' => $modeles]);
    }

    public function create(Request $request)
    {
        $modele = new Modele([
            'type_document' => array_key_exists($request->string('type')->value(), Modele::TYPES)
                ? $request->string('type')->value()
                : Modele::TYPE_CV,
            'actif' => true,
            'ordre' => 0,
        ]);

        return view('admin.modeles.form', $this->formData($modele));
    }

    public function store(Request $request)
    {
        $modele = new Modele;
        $this->save($request, $modele);

        return redirect()->route('admin.modeles.index')->with('status', 'Modèle « '.$modele->nom.' » ajouté.');
    }

    public function edit(Modele $modele)
    {
        return view('admin.modeles.form', $this->formData($modele));
    }

    public function update(Request $request, Modele $modele)
    {
        $this->save($request, $modele);

        return redirect()->route('admin.modeles.index')->with('status', 'Modèle « '.$modele->nom.' » enregistré.');
    }

    /**
     * Suppression seulement d'un modèle jamais utilisé ; sinon on le désactive.
     */
    public function destroy(Request $request, Modele $modele)
    {
        if ($modele->isUsed()) {
            return back()->withErrors(['modele' => 'Ce modèle est déjà utilisé par des documents : désactivez-le plutôt que de le supprimer.']);
        }

        $this->deleteUploadedApercu($modele);
        $nom = $modele->nom;
        $modele->delete();

        Historique::log($request->user(), 'modele.supprime', 'Modèle « '.$nom.' » supprimé');

        return redirect()->route('admin.modeles.index')->with('status', 'Modèle « '.$nom.' » supprimé.');
    }

    /**
     * Vignette d'un modèle réglable pour les réglages en cours de saisie (aperçu en direct).
     */
    public function vignette(Request $request)
    {
        $type = $request->query('type') === Modele::TYPE_LETTRE ? Modele::TYPE_LETTRE : Modele::TYPE_CV;
        $theme = (array) $request->query('theme', []);
        $png = $type === Modele::TYPE_LETTRE ? Vignette::lettre($this->couleursLettre($theme)) : Vignette::cv($theme);

        return response($png, 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'no-store']);
    }

    /**
     * Le CV ou la lettre d'exemple en PDF, avec les réglages saisis (même pas encore enregistrés).
     */
    public function exemple(Request $request)
    {
        $type = $request->input('type_document') === Modele::TYPE_LETTRE ? Modele::TYPE_LETTRE : Modele::TYPE_CV;
        $theme = (array) $request->input('theme', []);

        if ($type === Modele::TYPE_LETTRE) {
            $lettre = Exemple::lettre()->forceFill(['template' => CvTheme::VUE]);
            $lettre->setRelation('modele', (new Modele)->forceFill(['vue' => CvTheme::VUE, 'reglages' => $this->reglagesLettre($theme) + ['source' => 'propre']]));
            if (($theme['source'] ?? 'cv') === 'cv') {
                // Lettre assortie au CV : montrée avec les couleurs du premier exemple.
                $lettre->setRelation('modele', (new Modele)->forceFill(['vue' => CvTheme::VUE, 'reglages' => ['source' => 'propre'] + CvTheme::EXEMPLES['prune']['reglages']]));
            }
            $pdf = Pdf::loadView('letter.templates.'.CvTheme::VUE, ['lettre' => $lettre]);
        } else {
            $pdf = Pdf::loadView('cv.templates.'.CvTheme::VUE, ['cv' => Exemple::cv(), 'theme' => CvTheme::depuis($theme)]);
        }

        return $pdf->stream('exemple.pdf');
    }

    private function formData(Modele $modele): array
    {
        $theme = $modele->vue === CvTheme::VUE ? (array) $modele->reglages : [];

        return [
            'modele' => $modele,
            'types' => Modele::TYPES,
            'vues' => collect(Modele::TYPES)->keys()->mapWithKeys(fn ($type) => [$type => Modele::availableViews($type)])->all(),
            'theme' => old('theme', array_merge(CvTheme::DEFAUT, ['source' => 'cv'], $theme)),
            'exemples' => CvTheme::EXEMPLES,
        ];
    }

    /**
     * Couleurs d'une lettre réglable : les siennes (« propre »), ou celles du CV joint.
     *
     * @return array<string, mixed>
     */
    private function reglagesLettre(array $saisis): array
    {
        if (($saisis['source'] ?? 'cv') !== 'propre') {
            return ['source' => 'cv'];
        }
        $theme = CvTheme::nettoyer($saisis);
        // Sans bandeau, la lettre prend la couleur de la colonne : c'est la même couleur principale.
        $theme['couleur_colonne'] = $theme['couleur_bandeau'];

        return ['source' => 'propre'] + array_intersect_key($theme, array_flip(['couleur_bandeau', 'couleur_colonne', 'couleur_accent', 'bandeau', 'police_titres']));
    }

    private function couleursLettre(array $saisis): array
    {
        $reglages = $this->reglagesLettre($saisis);

        return LettreWord::depuisTheme(CvTheme::depuis($reglages['source'] === 'propre' ? $reglages : CvTheme::EXEMPLES['prune']['reglages']));
    }

    private function save(Request $request, Modele $modele): void
    {
        $data = $request->validate([
            'nom' => ['required', 'string', 'max:100'],
            'type_document' => ['required', Rule::in(array_keys(Modele::TYPES))],
            'vue' => ['required', 'string', 'max:50'],
            'description' => ['nullable', 'string', 'max:1000'],
            'apercu' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
            'actif' => ['nullable', 'boolean'],
            'ordre' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'reglages' => ['nullable', 'array'],
            'reglages.pays' => ['nullable', 'string', 'max:100'],
            'reglages.devise' => ['nullable', 'string', 'max:150'],
            'reglages.ministere' => ['nullable', 'string', 'max:255'],
            'reglages.universite' => ['nullable', 'string', 'max:255'],
            'reglages.police' => ['nullable', 'string', 'max:60'],
            'reglages.taille_police' => ['nullable', 'numeric', 'between:8,16'],
            'reglages.interligne' => ['nullable', 'numeric', 'between:1,3'],
            'reglages.marge_haut' => ['nullable', 'numeric', 'between:1,5'],
            'reglages.marge_bas' => ['nullable', 'numeric', 'between:1,5'],
            'reglages.marge_gauche' => ['nullable', 'numeric', 'between:1,5'],
            'reglages.marge_droite' => ['nullable', 'numeric', 'between:1,5'],
            'reglages.numerotation' => ['nullable', Rule::in(array_keys(Modele::NUMEROTATIONS))],
            'reglages.citations' => ['nullable', 'string', 'max:100'],
            'theme' => ['nullable', 'array'],
            'theme.*' => ['nullable', 'string', 'max:20'],
        ]);

        if (! in_array($data['vue'], Modele::availableViews($data['type_document']), true)) {
            back()->withInput()->withErrors(['vue' => 'Cette mise en page n\'existe pas pour ce type de document.'])->throwResponse();
        }

        $creating = ! $modele->exists;

        $modele->fill([
            'nom' => $data['nom'],
            'type_document' => $data['type_document'],
            'vue' => $data['vue'],
            'description' => $data['description'] ?? null,
            'actif' => $request->boolean('actif'),
            'ordre' => $data['ordre'] ?? 0,
            'reglages' => match (true) {
                $data['type_document'] === Modele::TYPE_MEMOIRE => $this->reglagesMemoire($data['reglages'] ?? []),
                $data['vue'] === CvTheme::VUE && $data['type_document'] === Modele::TYPE_CV => CvTheme::nettoyer($data['theme'] ?? []),
                $data['vue'] === CvTheme::VUE && $data['type_document'] === Modele::TYPE_LETTRE => $this->reglagesLettre($data['theme'] ?? []),
                default => null,
            },
        ]);

        if ($request->hasFile('apercu')) {
            $this->deleteUploadedApercu($modele);
            $modele->apercu = $request->file('apercu')->store('modeles', 'public');
        } elseif ($modele->vue === CvTheme::VUE && $modele->type_document !== Modele::TYPE_MEMOIRE && (! $modele->apercu || str_starts_with($modele->apercu, 'modeles/auto-'))) {
            // Sans image envoyée, la vignette dessinée d'après les réglages sert d'aperçu ; elle suit leurs changements.
            $this->deleteUploadedApercu($modele);
            $png = $modele->type_document === Modele::TYPE_LETTRE
                ? Vignette::lettre($this->couleursLettre($data['theme'] ?? []))
                : Vignette::cv($modele->reglages);
            $modele->apercu = 'modeles/auto-'.substr(sha1($png), 0, 12).'.png';
            Storage::disk('public')->put($modele->apercu, $png);
        }

        $modele->save();

        Historique::log(
            $request->user(),
            $creating ? 'modele.ajoute' : 'modele.modifie',
            ($creating ? 'Modèle ajouté : ' : 'Modèle modifié : ').$modele->nom.($modele->actif ? '' : ' (inactif)'),
            null,
            $modele
        );
    }

    /**
     * Ne garde que les réglages connus, avec des nombres pour les tailles et marges.
     *
     * @return array<string, mixed>
     */
    private function reglagesMemoire(array $saisis): array
    {
        $reglages = [];

        foreach (Modele::REGLAGES_MEMOIRE_DEFAUT as $cle => $defaut) {
            $valeur = $saisis[$cle] ?? null;

            if ($valeur === null || $valeur === '') {
                $reglages[$cle] = $defaut;

                continue;
            }

            $reglages[$cle] = is_string($defaut) ? trim((string) $valeur) : (float) $valeur;
        }

        return $reglages;
    }

    private function deleteUploadedApercu(Modele $modele): void
    {
        // Deux modèles aux mêmes réglages partagent la même vignette dessinée.
        $partagee = $modele->apercu && Modele::where('apercu', $modele->apercu)->whereKeyNot($modele->getKey())->exists();

        if ($modele->apercu && ! $partagee && ! Str::startsWith($modele->apercu, 'images/')) {
            Storage::disk('public')->delete($modele->apercu);
        }
    }
}
