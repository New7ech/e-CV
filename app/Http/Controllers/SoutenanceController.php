<?php

namespace App\Http\Controllers;

use App\Ia\Claude;
use App\Ia\IaIndisponible;
use App\Models\Memoire;
use App\Paiement\Acces;
use App\Soutenance\ModelePptx;
use App\Soutenance\PlanSoutenance;
use App\Soutenance\SoutenancePptx;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Le PowerPoint de la soutenance, tiré du mémoire rédigé dans e-CV :
 * - « à partir de zéro » : un design tiré au hasard à chaque génération ;
 * - « à partir d'un modèle » : le PowerPoint d'un camarade sert de base, son
 *   design est gardé et tout son texte est remplacé par celui du mémoire.
 * Chaque diapositive a ses notes : le texte à dire et la durée conseillée.
 */
class SoutenanceController extends Controller
{
    public function create(Memoire $memoire)
    {
        $this->authorize('view', $memoire);

        return view('memoire.soutenance', [
            'memoire' => $memoire,
            'paye' => Acces::complet(request()->user(), $memoire),
            'modeleEnregistre' => Storage::disk('local')->exists($this->dossier($memoire).'/modele.pptx'),
            'rapportEnregistre' => Storage::disk('local')->exists($this->dossier($memoire).'/rapport.txt'),
            'iaActive' => Claude::disponible(),
            'redige' => $this->estRedige($memoire),
        ]);
    }

    public function generer(Request $request, Memoire $memoire)
    {
        $this->authorize('view', $memoire);

        if (! Acces::complet($request->user(), $memoire)) {
            return back()->with('erreur', 'La présentation de soutenance est disponible une fois le mémoire payé.');
        }
        if (! $this->estRedige($memoire)) {
            return back()->with('erreur', 'Rédigez ou importez d\'abord le mémoire : la présentation est tirée de son contenu.');
        }

        $donnees = $request->validate([
            'mode' => ['required', 'in:zero,modele'],
            'modele' => ['nullable', 'file', 'max:51200', function ($attribut, $fichier, $echec) {
                if (strtolower($fichier->getClientOriginalExtension()) !== 'pptx') {
                    $echec('Le modèle doit être un fichier PowerPoint .pptx (enregistrez un .ppt en .pptx dans PowerPoint).');
                }
            }],
            'rapport' => ['nullable', 'file', 'max:20480', function ($attribut, $fichier, $echec) {
                if (! in_array(strtolower($fichier->getClientOriginalExtension()), ['docx', 'txt'], true)) {
                    $echec('Le rapport d\'exemple doit être un fichier Word .docx.');
                }
            }],
            'duree' => ['required', 'integer', 'in:10,15,20,30'],
            'consignes' => ['nullable', 'string', 'max:1500'],
            'jeton' => ['nullable', 'string', 'max:40'],
        ], [], ['modele' => 'PowerPoint modèle', 'rapport' => 'rapport d\'exemple', 'duree' => 'durée']);

        $dossier = $this->dossier($memoire);
        $disque = Storage::disk('local');
        if ($request->hasFile('modele')) {
            $disque->putFileAs($dossier, $request->file('modele'), 'modele.pptx');
        }
        if ($request->hasFile('rapport')) {
            $disque->put($dossier.'/rapport.txt', $this->texteRapport($request->file('rapport')->getRealPath(), $request->file('rapport')->getClientOriginalExtension()));
        }

        $options = [
            'duree' => (int) $donnees['duree'],
            'consignes' => (string) ($donnees['consignes'] ?? ''),
            'rapport_exemple' => $disque->exists($dossier.'/rapport.txt') ? $disque->get($dossier.'/rapport.txt') : '',
        ];
        $memoire->load('modele', 'parties');
        $plan = new PlanSoutenance($memoire, $options);
        $pied = trim($memoire->auteur.' · '.$memoire->titre, ' ·');
        $nom = 'Soutenance '.(Str::of($memoire->auteur)->ascii()->replaceMatches('/[^A-Za-z0-9 ._-]/', '')->squish() ?: 'memoire').'.pptx';
        @set_time_limit(360);

        if ($donnees['mode'] === 'modele') {
            if (! $disque->exists($dossier.'/modele.pptx')) {
                return back()->withInput()->with('erreur', 'Ajoutez le PowerPoint modèle (fichier .pptx).');
            }
            if (! Claude::disponible()) {
                return back()->withInput()->with('erreur', 'Reprendre un modèle demande la rédaction par l\'IA, qui n\'est pas configurée. Choisissez « À partir de zéro » ou ajoutez la clé de l\'IA.');
            }
            try {
                $modele = new ModelePptx($disque->path($dossier.'/modele.pptx'));
                $diapos = $plan->avecModele($modele);
                $chemin = $modele->construire($diapos, tempnam(sys_get_temp_dir(), 'soutenance').'.pptx', ['auteur' => (string) $memoire->auteur, 'titre' => (string) $memoire->titre]);
            } catch (RuntimeException|IaIndisponible $e) {
                report($e);

                return back()->withInput()->with('erreur', 'La présentation n\'a pas pu être faite sur ce modèle : '.$e->getMessage().' Réessayez, ou choisissez « À partir de zéro ».');
            }

            return $this->telecharger($chemin, $nom, 'modele', $donnees['jeton'] ?? null);
        }

        $avecIa = false;
        if (Claude::disponible()) {
            try {
                $diapos = $plan->avecIa();
                $avecIa = true;
            } catch (IaIndisponible $e) {
                report($e);
            }
        }
        $diapos ??= $plan->sansIa();
        $chemin = (new SoutenancePptx($diapos, $pied, auteur: (string) $memoire->auteur))->saveTemporary();

        return $this->telecharger($chemin, $nom, $avecIa ? 'ia' : 'sans-ia', $donnees['jeton'] ?? null);
    }

    private function telecharger(string $chemin, string $nom, string $mode, ?string $jeton)
    {
        $reponse = response()->download($chemin, $nom, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'X-Soutenance-Mode' => $mode,
        ])->deleteFileAfterSend();

        if ($jeton && preg_match('/^[A-Za-z0-9]+$/', $jeton)) {
            $reponse->headers->setCookie(cookie('soutenance_prete', $jeton, 5, null, null, null, false));
        }

        return $reponse;
    }

    private function estRedige(Memoire $memoire): bool
    {
        return $memoire->parties()->get()->contains(fn ($p) => in_array($p->type, ['introduction', 'chapitre', 'conclusion'], true) && ! $p->estVide());
    }

    private function dossier(Memoire $memoire): string
    {
        return 'soutenance/'.$memoire->id;
    }

    /** Le texte d'un rapport Word (.docx) ou d'un fichier texte. */
    private function texteRapport(string $chemin, string $extension): string
    {
        if (strtolower($extension) === 'txt') {
            return mb_substr((string) file_get_contents($chemin), 0, 60000);
        }
        $zip = new ZipArchive;
        if ($zip->open($chemin) !== true) {
            return '';
        }
        $xml = (string) $zip->getFromName('word/document.xml');
        $zip->close();
        $texte = preg_replace(['#</w:p>#', '#<w:tab/>#', '#<[^>]+>#'], ["\n", ' ', ''], $xml);

        return mb_substr(trim(preg_replace("/\n{3,}/", "\n\n", html_entity_decode((string) $texte, ENT_XML1 | ENT_QUOTES))), 0, 60000);
    }
}
