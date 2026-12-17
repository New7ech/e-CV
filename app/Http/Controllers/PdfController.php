<?php

namespace App\Http\Controllers;

use App\Models\Cv;
use App\Models\CvView;
use App\Models\Modele;
use App\Paiement\Acces;
use App\Support\Filigrane;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class PdfController extends Controller
{
    public function generate(Request $request, Cv $cv)
    {
        $this->authorize('view', $cv);

        // Track the view
        CvView::create([
            'cv_id' => $cv->id,
            'ip_address' => $request->ip(),
            'user_agent' => $request->header('User-Agent'),
        ]);

        // Par défaut, le modèle choisi pour ce CV ; ?template= permet de voir un autre modèle.
        $template = (string) $request->query('template', $cv->template ?: 'classic');

        if (! in_array($template, Modele::availableViews(Modele::TYPE_CV), true)) {
            abort(404, "Ce modèle n'existe pas.");
        }

        $pdf = Pdf::loadView(Modele::viewNameFor(Modele::TYPE_CV, $template), ['cv' => $cv]);

        // Avant paiement, le client voit un aperçu marqué « non payé ».
        if (! Acces::complet($request->user(), $cv)) {
            return Filigrane::appliquer($pdf)->stream('cv-apercu.pdf');
        }

        return $pdf->stream('cv.pdf');
    }
}
