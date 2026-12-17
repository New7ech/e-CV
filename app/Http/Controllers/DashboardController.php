<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class DashboardController extends Controller
{
    /**
     * Le secrétariat et l'administrateur arrivent sur la liste des clients,
     * le client sur « Mes documents » : ses demandes, ses CV et ses lettres.
     */
    public function index(Request $request)
    {
        $user = $request->user();

        if ($user->isStaff()) {
            return redirect()->route('clients.index');
        }

        $client = $user->client;

        return view('dashboard.index', [
            'client' => $client,
            'demandes' => $client ? $client->demandes()->with('modele')->latest('updated_at')->get() : collect(),
            'cvs' => $client ? $client->cvs()->with('modele', 'demande')->withCount('views')->latest()->get() : collect(),
            'lettres' => $client ? $client->lettres()->with('demande', 'cv')->latest()->get() : collect(),
            'memoires' => $client ? $client->memoires()->with('demande', 'modele')->latest()->get() : collect(),
        ]);
    }
}
