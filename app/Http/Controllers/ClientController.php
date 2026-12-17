<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Cv;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Espace du secrétariat : liste et recherche des clients, fiche client,
 * fiche créée au comptoir sans e-mail, rattachement à un compte en ligne.
 */
class ClientController extends Controller
{
    public function index(Request $request)
    {
        $search = $request->string('q')->trim()->value();

        $clients = Client::query()
            ->search($search)
            ->with('user')
            ->withCount('cvs')
            ->latest()
            ->paginate(25)
            ->withQueryString();

        // CV créés avant l'arrivée des comptes, rattachés à aucun client.
        $cvsSansClient = $search === ''
            ? Cv::whereNull('client_id')->latest()->get()
            : collect();

        return view('clients.index', [
            'clients' => $clients,
            'search' => $search,
            'cvsSansClient' => $cvsSansClient,
        ]);
    }

    public function create()
    {
        return view('clients.create');
    }

    /**
     * Fiche d'un client venu au comptoir : nom complet et téléphone suffisent.
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'nom' => ['required', 'string', 'max:255'],
            'telephone' => ['required', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
        ]);

        $client = new Client($data);
        $client->created_by = $request->user()->id;
        $client->save();

        return redirect()->route('clients.show', $client)
            ->with('status', 'Fiche client créée.');
    }

    public function show(Client $client)
    {
        $client->load('user', 'creator', 'experiences', 'educations');

        return view('clients.show', [
            'client' => $client,
            'cvs' => $client->cvs()->with('modele', 'demande')->withCount('views')->latest()->get(),
            'lettres' => $client->lettres()->with('demande', 'cv')->latest()->get(),
            'memoires' => $client->memoires()->with('demande', 'modele')->latest()->get(),
            'demandes' => $client->demandes()->with('modele')->latest('updated_at')->get(),
            'historique' => $client->historiques()->with('user')->latest('created_at')->latest('id')->limit(30)->get(),
        ]);
    }

    /**
     * Rattache une fiche créée au comptoir au compte en ligne du client.
     * Ses documents passent sur la fiche de son compte, et la fiche du comptoir
     * disparaît pour qu'il n'y ait qu'une seule fiche par personne.
     */
    public function attach(Request $request, Client $client)
    {
        if ($client->hasAccount()) {
            return back()->withErrors(['email' => 'Cette fiche est déjà liée à un compte.']);
        }

        $data = $request->validate([
            'email' => ['required', 'email'],
        ]);

        $user = User::where('email', $data['email'])->first();

        if (! $user || ! $user->isClient()) {
            return back()->withInput()
                ->withErrors(['email' => 'Aucun compte client avec cette adresse e-mail.']);
        }

        $target = DB::transaction(function () use ($client, $user) {
            $accountClient = $user->client;

            if (! $accountClient) {
                $client->user()->associate($user);
                $client->email = $client->email ?: $user->email;
                $client->save();

                return $client;
            }

            $client->cvs()->update(['client_id' => $accountClient->id]);
            $client->lettres()->update(['client_id' => $accountClient->id]);
            $client->memoires()->update(['client_id' => $accountClient->id]);
            $client->demandes()->update(['client_id' => $accountClient->id]);
            $client->historiques()->update(['client_id' => $accountClient->id]);

            // La fiche du compte garde son parcours ; s'il est vide, on reprend celui du comptoir.
            if (! $accountClient->hasParcours()) {
                $client->experiences()->update(['client_id' => $accountClient->id]);
                $client->educations()->update(['client_id' => $accountClient->id]);
                $client->skills()->update(['client_id' => $accountClient->id]);
            }

            foreach (['civilite', 'prenom', 'nom_famille', 'date_naissance', 'lieu_naissance', 'nationalite', 'adresse', 'ville', 'titre', 'objectif'] as $field) {
                if (blank($accountClient->{$field}) && filled($client->{$field})) {
                    $accountClient->{$field} = $client->{$field};
                }
            }

            if (! $accountClient->telephone && $client->telephone) {
                $accountClient->telephone = $client->telephone;
            }

            if ($accountClient->isDirty()) {
                $accountClient->save();
            }

            $client->delete();

            return $accountClient;
        });

        return redirect()->route('clients.show', $target)
            ->with('status', 'Fiche rattachée au compte de '.$user->email.'.');
    }
}
