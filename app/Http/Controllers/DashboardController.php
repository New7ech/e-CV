<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class DashboardController extends Controller
{
    /**
     * Le secrétariat et l'administrateur arrivent sur la liste des clients,
     * le client sur « Mes documents ».
     */
    public function index(Request $request)
    {
        $user = $request->user();

        if ($user->isStaff()) {
            return redirect()->route('clients.index');
        }

        $cvs = $user->client
            ? $user->client->cvs()->withCount('views')->latest()->get()
            : collect();

        return view('dashboard.index', ['cvs' => $cvs]);
    }
}
