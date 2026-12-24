<?php

namespace Tests\Feature;

use App\Models\Memoire;
use App\Models\Modele;
use App\Models\User;
use App\Soutenance\PlanSoutenance;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

        $reponse = $this->get(route('memoire.soutenance', $memoire));
        $reponse->assertOk()->assertHeader('X-Soutenance-Ia', 'non');
        $this->assertStringContainsString('soutenance-sinare-mahamadi.pptx', $reponse->headers->get('content-disposition'));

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

        $reponse = $this->get(route('memoire.soutenance', $memoire));
        $reponse->assertOk()->assertHeader('X-Soutenance-Ia', 'oui');
        $textes = $this->diapositives($reponse->getFile()->getPathname());
        // couverture, plan, 4 contenus, 2 chapitres, merci
        $this->assertCount(9, $textes);
        $this->assertStringContainsString('CHAPITRE I', $textes[3]);
        $this->assertStringContainsString('Concepts clés', $textes[4]);
        Http::assertSent(fn ($r) => str_contains($r['messages'][0]['content'], 'ressource stratégique'));
    }

    public function test_ia_en_panne_on_retombe_sur_le_plan_sans_ia(): void
    {
        config(['services.anthropic.key' => 'cle-de-test']);
        Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => 'pas du JSON']]])]);
        $memoire = $this->memoire(User::factory()->secretariat()->create());

        $this->get(route('memoire.soutenance', $memoire))->assertOk()->assertHeader('X-Soutenance-Ia', 'non');
    }

    public function test_memoire_vide_ou_non_paye(): void
    {
        $agent = User::factory()->secretariat()->create();
        $vide = $this->memoire($agent, avecTexte: false);
        $this->get(route('memoire.soutenance', $vide))->assertRedirect()->assertSessionHas('erreur');

        $memoire = $this->memoire($agent);
        $this->actingAs($memoire->client->user)->get(route('memoire.soutenance', $memoire))->assertRedirect()->assertSessionHas('erreur');
    }

    public function test_titres_en_majuscules_remis_en_casse_normale(): void
    {
        $this->assertSame('Résultats et discussion', PlanSoutenance::casse('2.1. RÉSULTATS ET DISCUSSION'));
        $this->assertSame('Le cas de la SONABEL', PlanSoutenance::casse('Le cas de la SONABEL'));
        $this->assertSame('IV', PlanSoutenance::romain(4));
    }
}
