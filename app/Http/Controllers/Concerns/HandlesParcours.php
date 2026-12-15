<?php

namespace App\Http\Controllers\Concerns;

/**
 * Règles et nettoyage des listes saisies dans les formulaires :
 * expériences, formations et compétences.
 */
trait HandlesParcours
{
    protected function parcoursRules(): array
    {
        return [
            'experiences' => 'nullable|array|max:30',
            'experiences.*.poste' => 'nullable|string|max:255',
            'experiences.*.entreprise' => 'nullable|string|max:255',
            'experiences.*.periode' => 'nullable|string|max:255',
            'experiences.*.description' => 'nullable|string|max:5000',
            'educations' => 'nullable|array|max:30',
            'educations.*.diplome' => 'nullable|string|max:255',
            'educations.*.etablissement' => 'nullable|string|max:255',
            'educations.*.dates' => 'nullable|string|max:255',
            'skills' => 'nullable|array|max:50',
            'skills.*.nom' => 'nullable|string|max:255',
            'skills.*.niveau' => 'nullable|string|max:255',
        ];
    }

    /**
     * Les trois listes, sans les lignes laissées vides, et seulement
     * avec les champs attendus.
     */
    protected function parcoursFrom(array $data): array
    {
        $fields = [
            'experiences' => ['poste', 'entreprise', 'periode', 'description'],
            'educations' => ['diplome', 'etablissement', 'dates'],
            'skills' => ['nom', 'niveau'],
        ];

        $result = [];

        foreach ($fields as $list => $keys) {
            $result[$list] = $this->filledRows(array_map(
                fn ($row) => is_array($row) ? array_intersect_key($row, array_flip($keys)) : $row,
                $data[$list] ?? []
            ));
        }

        return $result;
    }

    /**
     * Garde seulement les lignes qui ont au moins une valeur non vide.
     */
    protected function filledRows(array $rows): array
    {
        return array_values(array_filter($rows, function ($row) {
            return is_array($row) && collect($row)->contains(fn ($value) => filled($value));
        }));
    }
}
