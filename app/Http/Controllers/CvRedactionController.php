<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesParcours;
use App\Ia\Claude;
use App\Ia\CvRedaction;
use App\Ia\IaIndisponible;
use App\Models\Client;
use App\Models\Cv;
use App\Models\Education;
use App\Models\Experience;
use App\Models\Skill;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Propose un texte pour le formulaire du CV ou de la fiche. Rien n'est lu ni
 * écrit dans la base : tout vient du formulaire, et la personne relit avant
 * d'enregistrer.
 */
class CvRedactionController extends Controller
{
    use HandlesParcours;

    public function profil(Request $request): JsonResponse
    {
        $data = $request->validate([
            'civilite' => ['nullable', Rule::in(Client::CIVILITES)],
            'titre' => 'nullable|string|max:120',
            'objectif' => 'nullable|string|max:5000',
            'langues' => 'nullable|string|max:1000',
        ] + $this->parcoursRules());

        $parcours = $this->parcoursFrom($data);
        $cv = new Cv(array_intersect_key($data, array_flip(['titre', 'objectif', 'langues'])));
        $cv->setRelation('experiences', collect($parcours['experiences'])->map(fn ($e) => new Experience($e)));
        $cv->setRelation('educations', collect($parcours['educations'])->map(fn ($f) => new Education($f)));
        $cv->setRelation('skills', collect($parcours['skills'])->map(fn ($c) => new Skill($c)));

        $redaction = new CvRedaction($cv, $data['civilite'] ?? null);

        if (! $redaction->profilPossible()) {
            return response()->json(['message' => 'Remplissez d\'abord le métier, une expérience, une formation ou une compétence.'], 422);
        }

        return $this->proposer(
            fn () => $redaction->profilAvecIa(),
            fn () => $redaction->profilSansIa(),
            'Voici un profil construit à partir du CV.'
        );
    }

    public function taches(Request $request): JsonResponse
    {
        $data = $request->validate([
            'poste' => 'nullable|string|max:255',
            'entreprise' => 'nullable|string|max:255',
            'description' => 'required|string|max:5000',
        ], [
            'description.required' => 'Notez d\'abord les tâches, même en quelques mots.',
        ]);

        $redaction = new CvRedaction(new Cv);

        return $this->proposer(
            fn () => $redaction->tachesAvecIa((string) ($data['poste'] ?? ''), (string) ($data['entreprise'] ?? ''), $data['description']),
            fn () => $redaction->tachesSansIa($data['description']),
            'Les tâches sont remises au propre, une par ligne, sans être reformulées.'
        );
    }

    private function proposer(callable $avecIa, callable $sansIa, string $explication): JsonResponse
    {
        try {
            return response()->json(['texte' => $avecIa(), 'source' => 'ia', 'message' => 'Texte proposé : relisez-le avant d\'enregistrer.']);
        } catch (IaIndisponible $e) {
            // Sans clé, l'aide sans IA est le fonctionnement normal : pas de message technique.
            $raison = Claude::disponible() ? $e->getMessage() : '';

            return response()->json(['texte' => $sansIa(), 'source' => 'modele', 'message' => trim($raison.' '.$explication)]);
        }
    }
}
