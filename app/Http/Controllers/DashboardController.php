<?php

namespace App\Http\Controllers;

use App\Ia\Claude;
use App\Models\Client;
use App\Models\Cv;
use App\Models\Demande;
use App\Models\Historique;
use App\Models\Lettre;
use App\Models\Memoire;
use App\Models\Paiement;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class DashboardController extends Controller
{
    private const JOURS_GRAPHIQUE = 14;

    /**
     * Le secrétariat et l'administrateur arrivent sur le tableau de bord,
     * le client sur « Mes documents » : ses demandes, ses CV et ses lettres.
     */
    public function index(Request $request)
    {
        $user = $request->user();

        if ($user->isStaff()) {
            return $this->tableauDeBord();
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

    /**
     * Tableau de bord du secrétariat : chiffres du mois, activité des
     * deux dernières semaines, demandes à traiter et dernières actions.
     */
    private function tableauDeBord()
    {
        $debutMois = now()->startOfMonth();
        $debutMoisPrecedent = now()->subMonthNoOverflow()->startOfMonth();
        $types = ['cv' => Cv::class, 'lettre' => Lettre::class, 'memoire' => Memoire::class];

        $ceMois = [];
        $moisPrecedent = 0;
        foreach ($types as $cle => $modele) {
            $ceMois[$cle] = $modele::where('created_at', '>=', $debutMois)->count();
            $moisPrecedent += $modele::whereBetween('created_at', [$debutMoisPrecedent, $debutMois])->count();
        }

        // Documents créés par jour et par type, sur les 14 derniers jours.
        $debut = now()->subDays(self::JOURS_GRAPHIQUE - 1)->startOfDay();
        $jours = [];
        for ($i = 0; $i < self::JOURS_GRAPHIQUE; $i++) {
            $jour = $debut->copy()->addDays($i);
            $jours[$jour->toDateString()] = ['date' => $jour, 'cv' => 0, 'lettre' => 0, 'memoire' => 0];
        }
        foreach ($types as $cle => $modele) {
            foreach ($modele::where('created_at', '>=', $debut)->pluck('created_at') as $date) {
                $j = Carbon::parse($date)->toDateString();
                if (isset($jours[$j])) {
                    $jours[$j][$cle]++;
                }
            }
        }

        // Courbes miniatures : encaissements et nouveaux clients par jour.
        $encaissementsJours = array_fill_keys(array_keys($jours), 0);
        foreach (Paiement::where('statut', Paiement::STATUT_REUSSI)->where('paye_le', '>=', $debut)->get(['paye_le', 'montant']) as $p) {
            $j = Carbon::parse($p->paye_le)->toDateString();
            if (isset($encaissementsJours[$j])) {
                $encaissementsJours[$j] += (int) $p->montant;
            }
        }
        $clientsJours = array_fill_keys(array_keys($jours), 0);
        foreach (Client::where('created_at', '>=', $debut)->pluck('created_at') as $date) {
            $j = Carbon::parse($date)->toDateString();
            if (isset($clientsJours[$j])) {
                $clientsJours[$j]++;
            }
        }

        $encaisse = (int) Paiement::where('statut', Paiement::STATUT_REUSSI)->where('paye_le', '>=', $debutMois)->sum('montant');

        return view('dashboard.staff', [
            'clients' => Client::count(),
            'nouveauxClients' => Client::where('created_at', '>=', $debutMois)->count(),
            'ceMois' => $ceMois,
            'documentsMois' => array_sum($ceMois),
            'moisPrecedent' => $moisPrecedent,
            'aTraiter' => Demande::whereIn('statut', [Demande::STATUT_EN_COURS, Demande::STATUT_A_RELIRE])->count(),
            'demandes' => Demande::with('client', 'modele')
                ->whereIn('statut', [Demande::STATUT_EN_COURS, Demande::STATUT_A_RELIRE, Demande::STATUT_BROUILLON])
                ->latest('updated_at')->take(6)->get(),
            'encaisse' => $encaisse,
            'paiementsMois' => Paiement::where('statut', Paiement::STATUT_REUSSI)->where('paye_le', '>=', $debutMois)->count(),
            'jours' => array_values($jours),
            'encaissementsJours' => array_values($encaissementsJours),
            'clientsJours' => array_values($clientsJours),
            'activite' => Historique::with('user', 'client')->latest('created_at')->take(8)->get(),
            'totalDocuments' => Cv::count() + Lettre::count() + Memoire::count(),
            'iaActive' => Claude::disponible(),
        ]);
    }
}
