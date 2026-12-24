<?php

namespace App\Http\Controllers;

use App\Models\Cv;
use App\Models\CvView;
use App\Models\Modele;
use App\Paiement\Acces;
use App\Support\CvWord;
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

        // Seules les rubriques cochées paraissent.
        $pdf = Pdf::loadView(Modele::viewNameFor(Modele::TYPE_CV, $template), ['cv' => $cv->avecChoix()]);

        // Avant paiement, le client voit un aperçu marqué « non payé ».
        if (! Acces::complet($request->user(), $cv)) {
            return Filigrane::appliquer($pdf)->stream('cv-apercu.pdf');
        }

        return $pdf->stream('cv.pdf');
    }

    /**
     * Le CV en Word, avec la mise en page du modèle choisi. Le Word se modifie :
     * comme pour le mémoire, il n'est donné qu'une fois le CV payé.
     */
    public function word(Request $request, Cv $cv)
    {
        $this->authorize('view', $cv);

        $template = (string) $request->query('template', $cv->template ?: 'classic');
        if (! in_array($template, Modele::availableViews(Modele::TYPE_CV), true)) {
            abort(404, "Ce modèle n'existe pas.");
        }

        if (! Acces::complet($request->user(), $cv)) {
            return back()->with('erreur', 'Le fichier Word est disponible une fois le CV payé. En attendant, vous pouvez voir l\'aperçu PDF.');
        }

        $chemin = (new CvWord($cv->avecChoix(), $template))->enregistrerTemporaire();
        $nom = 'CV '.str_replace(['/', '\\'], '-', trim($cv->prenom.' '.$cv->nom)).'.docx';

        return response()->download($chemin, $nom, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ])->deleteFileAfterSend();
    }
}
