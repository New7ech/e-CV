<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesParcours;
use App\Models\Client;
use App\Models\Historique;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * La fiche client : état civil, contacts, formations, expériences et compétences.
 * Le client modifie la sienne (/fiche), le secrétariat celle de n'importe quel client.
 */
class FicheController extends Controller
{
    use HandlesParcours;

    private const LABELS = [
        'civilite' => 'civilité',
        'prenom' => 'prénom',
        'nom_famille' => 'nom',
        'nom' => 'nom complet',
        'date_naissance' => 'date de naissance',
        'lieu_naissance' => 'lieu de naissance',
        'nationalite' => 'nationalité',
        'telephone' => 'téléphone',
        'email' => 'e-mail',
        'adresse' => 'adresse',
        'ville' => 'ville',
        'titre' => 'titre',
        'objectif' => 'profil',
    ];

    public function editOwn(Request $request)
    {
        return $this->form($request->user()->ownClient(), route('fiche.update'));
    }

    public function updateOwn(Request $request)
    {
        $client = $request->user()->ownClient();
        $this->save($request, $client);

        return redirect()->route('dashboard')->with('status', 'Votre fiche est enregistrée.');
    }

    public function edit(Client $client)
    {
        return $this->form($client, route('clients.fiche.update', $client));
    }

    public function update(Request $request, Client $client)
    {
        $this->save($request, $client);

        return redirect()->route('clients.show', $client)->with('status', 'Fiche client enregistrée.');
    }

    private function form(Client $client, string $action)
    {
        $client->load('experiences', 'educations', 'skills', 'user');

        return view('fiche.edit', [
            'client' => $client,
            'action' => $action,
            'parcours' => [
                'experiences' => $client->experiences->map->only(['poste', 'entreprise', 'periode', 'description'])->values(),
                'educations' => $client->educations->map->only(['diplome', 'etablissement', 'dates'])->values(),
                'skills' => $client->skills->map->only(['nom', 'niveau'])->values(),
            ],
        ]);
    }

    private function save(Request $request, Client $client): void
    {
        $data = $request->validate([
            'civilite' => ['nullable', Rule::in(Client::CIVILITES)],
            'prenom' => ['nullable', 'string', 'max:255'],
            'nom_famille' => ['required', 'string', 'max:255'],
            'date_naissance' => ['nullable', 'date', 'before:today'],
            'lieu_naissance' => ['nullable', 'string', 'max:255'],
            'nationalite' => ['nullable', 'string', 'max:255'],
            'telephone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'adresse' => ['nullable', 'string', 'max:255'],
            'ville' => ['nullable', 'string', 'max:255'],
            'titre' => ['nullable', 'string', 'max:255'],
            'objectif' => ['nullable', 'string', 'max:5000'],
        ] + $this->parcoursRules());

        DB::transaction(function () use ($request, $client, $data) {
            $client->fill(collect($data)->except(['experiences', 'educations', 'skills'])->all());
            $client->nom = trim(($data['prenom'] ?? '').' '.$data['nom_famille']);
            $changes = array_map(fn ($key) => self::LABELS[$key] ?? $key, array_keys($client->getDirty()));
            $client->save();

            $client->replaceParcours($this->parcoursFrom($data));

            Historique::log(
                $request->user(),
                'fiche.modifiee',
                'Fiche client modifiée'.($changes ? ' ('.implode(', ', $changes).')' : ''),
                $client,
                $client
            );
        });
    }
}
