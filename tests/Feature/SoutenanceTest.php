<?php

namespace Tests\Feature;

use App\Models\Memoire;
use App\Models\Modele;
use App\Models\User;
use App\Soutenance\ModelePptx;
use App\Soutenance\PlanSoutenance;
use App\Soutenance\SoutenancePptx;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use ZipArchive;

/**
 * Le PowerPoint de soutenance est tiré du mémoire rédigé dans e-CV.
 */
class SoutenanceTest extends TestCase
{
    use RefreshDatabase;

    private function memoire(User $agent, bool $avecTexte = true): Memoire
    {
        $client = User::factory()->client()->create();
        $this->actingAs($agent)->post(route('memoire.store'), [
            'client_id' => $client->client->id,
            'modele_id' => Modele::ofType(Modele::TYPE_MEMOIRE)->where('vue', 'ujkz')->firstOrFail()->id,
            'titre' => 'Le pétrole au Burkina Faso',
            'auteur' => 'SINARE Mahamadi',
            'diplome' => 'Mémoire de Master',
            'directeur' => 'Dr KABORE Paul',
            'annee_academique' => '2025-2026',
            'plan' => "Cadre théorique\nRÉSULTATS ET DISCUSSION",
        ])->assertSessionHasNoErrors();
        $memoire = Memoire::latest('id')->firstOrFail();
        $this->get(route('memoire.redaction', $memoire)); // crée les parties

        if ($avecTexte) {
            foreach ($memoire->parties()->get() as $partie) {
                if (in_array($partie->type, ['introduction', 'chapitre', 'conclusion'], true)) {
                    $partie->setOps([
                        ['insert' => 'Première section'], ['insert' => "\n", 'attributes' => ['header' => 2]],
                        ['insert' => "Le pétrole est une ressource stratégique & rare. Il faut l'étudier.\nLa production a doublé en dix ans.\nLes PME en dépendent.\n"],
                    ]);
                    $partie->save();
                }
            }
        }

        return $memoire->fresh();
    }

    private function diapositives(string $chemin): array
    {
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($chemin) === true);
        $textes = [];
        for ($n = 1; ($xml = $zip->getFromName("ppt/slides/slide{$n}.xml")) !== false; $n++) {
            $this->assertNotFalse(simplexml_load_string($xml), "diapositive $n mal formée");
            $this->assertNotFalse($zip->getFromName("ppt/notesSlides/notesSlide{$n}.xml"));
            preg_match_all('#<a:t>([^<]*)</a:t>#', $xml, $m);
            $textes[] = html_entity_decode(implode(' ', $m[1]), ENT_XML1 | ENT_QUOTES);
        }
        $this->assertStringContainsString('<p:sldId id="256"', $zip->getFromName('ppt/presentation.xml'));
        $this->assertStringContainsString('slide'.count($textes).'.xml', $zip->getFromName('[Content_Types].xml'));
        $zip->close();

        return $textes;
    }

    public function test_sans_ia_le_powerpoint_reprend_le_memoire(): void
    {
        config(['services.anthropic.key' => null]);
        $memoire = $this->memoire(User::factory()->secretariat()->create());

        $this->get(route('memoire.soutenance', $memoire))->assertOk()->assertSee('À partir de zéro')->assertSee("À partir d'un PowerPoint existant", false);
        $reponse = $this->post(route('memoire.soutenance.generer', $memoire), ['mode' => 'zero', 'duree' => 15, 'jeton' => 'abc123']);
        $reponse->assertOk()->assertHeader('X-Soutenance-Mode', 'sans-ia')->assertCookie('soutenance_prete', 'abc123', false);
        $this->assertStringContainsString('Soutenance SINARE Mahamadi.pptx', $reponse->headers->get('content-disposition'));

        $textes = $this->diapositives($reponse->getFile()->getPathname());
        $this->assertStringContainsString('Le pétrole au Burkina Faso', $textes[0]);
        $this->assertStringContainsString('Dr KABORE Paul', $textes[0]);
        $this->assertStringContainsString('Plan de la présentation', $textes[1]);
        $this->assertStringContainsString('Résultats et discussion', implode(' ', $textes));
        $this->assertStringContainsString('ressource stratégique & rare', implode(' ', $textes));
        $this->assertStringContainsString('Merci de votre attention', end($textes));
    }

    public function test_avec_ia_les_diapositives_suivent_le_plan_propose(): void
    {
        config(['services.anthropic.key' => 'cle-de-test']);
        Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => json_encode(['diapositives' => [
            ['type' => 'contenu', 'partie' => 'introduction', 'titre' => 'Contexte', 'puces' => ['Ressource stratégique', 'Production doublée'], 'notes' => 'Je présente le contexte.'],
            ['type' => 'section', 'partie' => 1],
            ['type' => 'contenu', 'partie' => 1, 'titre' => 'Concepts clés', 'puces' => ['Pétrole brut', 'Raffinage'], 'notes' => 'Les concepts.'],
            ['type' => 'section', 'partie' => 2],
            ['type' => 'contenu', 'partie' => 2, 'titre' => 'Résultats', 'puces' => ['Dépendance des PME'], 'notes' => 'Les résultats.'],
            ['type' => 'contenu', 'partie' => 'conclusion', 'titre' => 'Perspectives', 'puces' => ['Diversifier'], 'notes' => 'Pour conclure.'],
        ]])]]])]);
        $memoire = $this->memoire(User::factory()->secretariat()->create());

        $reponse = $this->post(route('memoire.soutenance.generer', $memoire), ['mode' => 'zero', 'duree' => 15]);
        $reponse->assertOk()->assertHeader('X-Soutenance-Mode', 'ia');
        $textes = $this->diapositives($reponse->getFile()->getPathname());
        // couverture, plan, 4 contenus, 2 chapitres, merci
        $this->assertCount(9, $textes);
        $this->assertStringContainsString('CHAPITRE I', mb_strtoupper($textes[3]));
        $this->assertStringContainsString('Concepts clés', $textes[4]);
        Http::assertSent(fn ($r) => str_contains($r['messages'][0]['content'], 'ressource stratégique'));
    }

    public function test_ia_en_panne_on_retombe_sur_le_plan_sans_ia(): void
    {
        config(['services.anthropic.key' => 'cle-de-test']);
        Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => 'pas du JSON']]])]);
        $memoire = $this->memoire(User::factory()->secretariat()->create());

        $this->post(route('memoire.soutenance.generer', $memoire), ['mode' => 'zero', 'duree' => 15])->assertOk()->assertHeader('X-Soutenance-Mode', 'sans-ia');
    }

    public function test_memoire_vide_ou_non_paye(): void
    {
        $agent = User::factory()->secretariat()->create();
        $vide = $this->memoire($agent, avecTexte: false);
        $this->post(route('memoire.soutenance.generer', $vide), ['mode' => 'zero', 'duree' => 15])->assertRedirect()->assertSessionHas('erreur');

        $memoire = $this->memoire($agent);
        $this->actingAs($memoire->client->user)->post(route('memoire.soutenance.generer', $memoire), ['mode' => 'zero', 'duree' => 15])->assertRedirect()->assertSessionHas('erreur');
    }

    public function test_chaque_generation_tire_un_design_et_le_fichier_ne_trahit_pas_l_outil(): void
    {
        $styles = [];
        foreach (range(1, 12) as $graine) {
            $s = (new SoutenancePptx([], '', $graine))->style();
            $styles[] = $s['sombre'].$s['titre'].$s['couverture'].$s['contenu'].$s['section'];
        }
        $this->assertGreaterThan(6, count(array_unique($styles)));

        config(['services.anthropic.key' => null]);
        $memoire = $this->memoire(User::factory()->secretariat()->create());
        $chemin = $this->post(route('memoire.soutenance.generer', $memoire), ['mode' => 'zero', 'duree' => 15])->getFile()->getPathname();
        $zip = new ZipArchive;
        $zip->open($chemin);
        $this->assertStringContainsString('<dc:creator>SINARE Mahamadi</dc:creator>', $zip->getFromName('docProps/core.xml'));
        $this->assertStringNotContainsString('Techné', $zip->getFromName('docProps/app.xml'));
        $this->assertStringNotContainsString('e-CV', $zip->getFromName('docProps/core.xml'));
        $zip->close();
    }

    public function test_avec_un_modele_le_design_est_garde_et_le_texte_du_camarade_retire(): void
    {
        // Le « PowerPoint du camarade » : une présentation e-CV d'un autre étudiant.
        $camarade = (new SoutenancePptx([
            ['type' => 'couverture', 'titre' => 'La riziculture à Bagré', 'etablissement' => 'Université Joseph KI-ZERBO', 'diplome' => 'Master', 'auteur' => 'KONATE Awa', 'direction' => [['Sous la direction de', 'Pr ZERBO']], 'bas' => '', 'notes' => 'Notes de Awa'],
            ['type' => 'contenu', 'titre' => 'Rendements du riz', 'etiquette' => 'Chapitre I', 'puces' => ['Le riz pousse bien', 'Les engrais coûtent cher', 'Les femmes récoltent'], 'notes' => 'Secret de Awa'],
            ['type' => 'merci', 'titre' => 'Merci de votre attention', 'sous_titre' => 'Questions', 'auteur' => 'KONATE Awa'],
        ], 'KONATE Awa · La riziculture', 7, 'KONATE Awa'))->saveTemporary();
        $zip = new ZipArchive;
        $zip->open($camarade);
        $xml = $zip->getFromName('ppt/slides/slide2.xml');
        $zip->close();
        $modele = new ModelePptx($camarade);
        $zones = $modele->zonesModifiables(2);
        $this->assertNotEmpty($zones);

        // L'IA réécrit toutes les zones de la diapositive 2 et de la couverture.
        $textes = [];
        foreach ($zones as $z) {
            $textes[$z] = 'Pétrole zone '.$z;
        }
        $couverture = [];
        foreach ($modele->zonesModifiables(1) as $z) {
            $couverture[$z] = 'Couverture '.$z;
        }
        config(['services.anthropic.key' => 'cle-de-test']);
        Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => json_encode(['diapositives' => [
            ['modele' => 1, 'textes' => $couverture, 'notes' => 'Bonjour au jury.'],
            ['modele' => 2, 'textes' => $textes, 'notes' => 'Je présente le pétrole.'],
            ['modele' => 2, 'textes' => array_merge($textes, [$zones[array_key_last($zones)] => ['Deux', 'paragraphes']]), 'notes' => 'Suite.'],
            ['modele' => 3, 'textes' => [], 'notes' => 'Merci.'],
            ['modele' => 99, 'textes' => [], 'notes' => 'ignorée'],
        ]])]]])]);

        $memoire = $this->memoire(User::factory()->secretariat()->create());
        $reponse = $this->post(route('memoire.soutenance.generer', $memoire), [
            'mode' => 'modele', 'duree' => 15,
            'modele' => new UploadedFile($camarade, 'camarade.pptx', null, null, true),
        ]);
        $reponse->assertOk()->assertHeader('X-Soutenance-Mode', 'modele');
        $chemin = $reponse->getFile()->getPathname();

        $textesDiapos = $this->diapositives($chemin);
        $this->assertCount(4, $textesDiapos);
        $tout = implode(' ', $textesDiapos);
        $this->assertStringContainsString('Pétrole zone', $textesDiapos[1]);
        $this->assertStringContainsString('Deux paragraphes', $textesDiapos[2]);
        foreach (['KONATE', 'riz', 'Bagré', 'engrais'] as $mot) {
            $this->assertStringNotContainsString($mot, $tout);
        }

        $zip->open($chemin);
        // Le design de la diapositive est gardé : mêmes formes de fond (cartes, pastilles).
        preg_match_all('#<a:prstGeom prst="(\w+)"#', $xml, $avant);
        preg_match_all('#<a:prstGeom prst="(\w+)"#', $zip->getFromName('ppt/slides/slide2.xml'), $apres);
        $this->assertEquals(array_count_values(array_filter($avant[1], fn ($g) => $g !== 'rect')), array_count_values(array_filter($apres[1], fn ($g) => $g !== 'rect')));
        $notes = $zip->getFromName('ppt/notesSlides/notesSlide2.xml');
        $this->assertStringContainsString('Je présente le pétrole.', $notes);
        $this->assertStringNotContainsString('Secret de Awa', $notes);
        $this->assertStringContainsString('<dc:creator>SINARE Mahamadi</dc:creator>', $zip->getFromName('docProps/core.xml'));
        $zip->close();

        // Le modèle est gardé pour une nouvelle version.
        $this->get(route('memoire.soutenance', $memoire))->assertSee('Un modèle est déjà enregistré');
    }

    public function test_un_modele_sans_ia_est_refuse_proprement(): void
    {
        config(['services.anthropic.key' => null]);
        $memoire = $this->memoire(User::factory()->secretariat()->create());
        $camarade = (new SoutenancePptx([['type' => 'merci', 'titre' => 'Merci', 'sous_titre' => 'Q', 'auteur' => 'X']]))->saveTemporary();

        $this->post(route('memoire.soutenance.generer', $memoire), [
            'mode' => 'modele', 'duree' => 15, 'modele' => new UploadedFile($camarade, 'c.pptx', null, null, true),
        ])->assertRedirect()->assertSessionHas('erreur');

        $this->post(route('memoire.soutenance.generer', $memoire), [
            'mode' => 'modele', 'duree' => 15, 'modele' => UploadedFile::fake()->create('c.ppt', 10),
        ])->assertSessionHasErrors('modele');
    }

    public function test_titres_en_majuscules_remis_en_casse_normale(): void
    {
        $this->assertSame('Résultats et discussion', PlanSoutenance::casse('2.1. RÉSULTATS ET DISCUSSION'));
        $this->assertSame('Le cas de la SONABEL', PlanSoutenance::casse('Le cas de la SONABEL'));
        $this->assertSame('IV', PlanSoutenance::romain(4));
    }
}
