<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Demande;
use App\Models\Historique;
use App\Models\Modele;
use App\Models\Tarif;
use Illuminate\Http\Request;

/**
 * Les prix par type de document et par formule, fixés par l'administrateur.
 */
class TarifController extends Controller
{
    public function index()
    {
        return view('admin.tarifs', [
            'tarifs' => Tarif::all()->keyBy(fn (Tarif $t) => $t->type_document.'.'.$t->mode),
        ]);
    }

    public function update(Request $request)
    {
        $regles = [];
        foreach (array_keys(Modele::TYPES) as $type) {
            foreach (array_keys(Demande::MODES) as $mode) {
                $regles["tarifs.$type.$mode"] = ['nullable', 'integer', 'min:0', 'max:10000000'];
            }
        }
        $data = $request->validate($regles, [
            'tarifs.*.*.integer' => 'Entrez un montant en francs CFA, sans espace ni virgule.',
            'tarifs.*.*.min' => 'Le montant ne peut pas être négatif.',
        ]);

        $changes = [];
        foreach (array_keys(Modele::TYPES) as $type) {
            foreach (array_keys(Demande::MODES) as $mode) {
                $montant = $data['tarifs'][$type][$mode] ?? null;
                $avant = Tarif::montantPour($type, $mode);

                if ($montant === null || $montant === '') {
                    Tarif::where(['type_document' => $type, 'mode' => $mode])->delete();
                    $montant = null;
                } else {
                    Tarif::updateOrCreate(['type_document' => $type, 'mode' => $mode], ['montant' => (int) $montant]);
                    $montant = (int) $montant;
                }

                if ($avant !== $montant) {
                    $changes[] = Modele::TYPES[$type].' ('.($mode === Demande::MODE_CLIENT ? 'client' : 'secrétariat').') : '.Tarif::formater($avant).' → '.Tarif::formater($montant);
                }
            }
        }

        if ($changes) {
            Historique::log($request->user(), 'tarifs.modifies', implode(' ; ', $changes));
        }

        return redirect()->route('admin.tarifs.index')->with('status', $changes ? 'Tarifs enregistrés.' : 'Aucun tarif n\'a changé.');
    }
}
