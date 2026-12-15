<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Historique;
use App\Models\Modele;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * L'administrateur gère la liste des modèles : nom, type de document,
 * mise en page, image d'aperçu, actif ou non, ordre dans la galerie.
 */
class ModeleController extends Controller
{
    public function index()
    {
        $modeles = Modele::query()
            ->withCount(['cvs', 'lettres', 'demandes'])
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

    private function formData(Modele $modele): array
    {
        return [
            'modele' => $modele,
            'types' => Modele::TYPES,
            'vues' => collect(Modele::TYPES)->keys()->mapWithKeys(fn ($type) => [$type => Modele::availableViews($type)])->all(),
        ];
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
        ]);

        if ($request->hasFile('apercu')) {
            $this->deleteUploadedApercu($modele);
            $modele->apercu = $request->file('apercu')->store('modeles', 'public');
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

    private function deleteUploadedApercu(Modele $modele): void
    {
        if ($modele->apercu && ! Str::startsWith($modele->apercu, 'images/')) {
            Storage::disk('public')->delete($modele->apercu);
        }
    }
}
