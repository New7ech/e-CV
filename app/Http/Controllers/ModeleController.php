<?php

namespace App\Http\Controllers;

use App\Models\Modele;
use Illuminate\Http\Request;

/**
 * La galerie : les modèles actifs, en aperçu, pour chaque type de document.
 */
class ModeleController extends Controller
{
    public function index(Request $request)
    {
        $type = $request->string('type')->value();

        if (! array_key_exists($type, Modele::TYPES)) {
            $type = Modele::TYPE_CV;
        }

        return view('modeles.index', [
            'types' => Modele::TYPES,
            'type' => $type,
            'modeles' => Modele::actifs()->ofType($type)->ordered()->get(),
            'clientId' => $request->integer('client') ?: null,
        ]);
    }
}
