<?php

namespace Tests\Feature;

use App\Models\Cv;
use App\Models\Modele;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Rubriques du CV : chacune (expérience et formation comprises) paraît seulement si elle est cochée.
 */
class CvRubriquesTest extends TestCase
{
    use RefreshDatabase;

    private function payload(string $vue, array $extra = []): array
    {
        return array_merge([
            'prenom' => 'Awa',
            'nom' => 'Ouédraogo',
            'email' => 'awa@example.com',
            'objectif' => 'Profil-test',
            'langues' => 'Mooré : maternelle',
            'modele_id' => Modele::where('vue', $vue)->value('id'),
            'experiences' => [['poste' => 'Poste-test', 'entreprise' => 'Sahel', 'periode' => '2024', 'description' => 'Tâche-test']],
            'educations' => [['diplome' => 'Diplome-test', 'etablissement' => 'UJKZ', 'dates' => '2019']],
            'skills' => [['nom' => 'Competence-test', 'niveau' => 'Avancé']],
            'rubriques_choisies' => '1',
            'rubriques' => [
                'parcours_scolaire' => [['titre' => 'BEPC-test', 'lieu' => 'CEG de Réo', 'date' => '2012'], ['titre' => '', 'lieu' => '', 'date' => '']],
                'stages' => [['titre' => 'Stage-test', 'lieu' => 'Cabinet & Associés', 'date' => '2019', 'details' => "Saisie-stage\nClassement-stage"]],
                'references' => [['titre' => 'Reference-test', 'lieu' => 'Expert-comptable', 'details' => '70 11 22 33']],
                'infos' => ['nationalite' => 'Burkinabè-test', 'permis' => ''],
                'qualites' => "Rigueur-test\nPonctualité-test",
            ],
            'actives' => ['profil', 'formation', 'langues', 'parcours_scolaire', 'stages', 'infos', 'qualites'],
        ], $extra);
    }

    private function word(Cv $cv, User $agent): string
    {
        $reponse = $this->actingAs($agent)->get(route('cv.word', $cv))->assertOk();
        $zip = new \ZipArchive;
        $zip->open($reponse->getFile()->getPathname());
        $xml = (string) $zip->getFromName('word/document.xml');
        $zip->close();

        return html_entity_decode(strip_tags($xml));
    }

    public function test_les_rubriques_cochees_paraissent_et_les_autres_non(): void
    {
        $agent = User::factory()->secretariat()->create();
        $client = User::factory()->client()->create();
        $this->actingAs($client)->post('/cv', $this->payload('reglable'))->assertRedirect();
        $cv = Cv::latest('id')->firstOrFail();

        // Enregistré : les lignes vides et les rubriques inconnues sont écartées.
        $this->assertSame(['profil', 'formation', 'langues', 'parcours_scolaire', 'stages', 'infos', 'qualites'], $cv->rubriques_actives);
        $this->assertCount(1, $cv->rubriques['parcours_scolaire']);
        $this->assertSame(['nationalite' => 'Burkinabè-test'], $cv->rubriques['infos']);

        $html = view('cv.templates.reglable', ['cv' => $cv->avecChoix()])->render();
        $word = $this->word($cv, $agent);
        foreach ([$html, $word] as $rendu) {
            foreach (['Profil-test', 'Diplome-test', 'Mooré', 'BEPC-test', 'CEG de Réo', 'Stage-test', 'Saisie-stage', 'Nationalité : Burkinabè-test', 'Rigueur-test', 'PARCOURS SCOLAIRE', 'STAGES', 'QUALITÉS'] as $texte) {
                $this->assertStringContainsString($texte, $rendu, $texte);
            }
            // Décochées : expérience, compétences, références (remplies pourtant).
            foreach (['Poste-test', 'Tâche-test', 'Competence-test', 'Reference-test', 'EXPÉRIENCE', 'RÉFÉRENCES', 'Permis'] as $texte) {
                $this->assertStringNotContainsString($texte, $rendu, $texte);
            }
        }

        // Le formulaire reprend les coches et le contenu.
        $this->actingAs($agent)->get(route('cv.edit', $cv))->assertOk()
            ->assertSee('Rubriques à afficher')->assertSee('BEPC-test')->assertSee('Rigueur-test')->assertSee('x-model="actives"', false);
    }

    public function test_les_modeles_fixes_respectent_aussi_les_coches(): void
    {
        $agent = User::factory()->secretariat()->create();
        $client = User::factory()->client()->create();
        $this->actingAs($client)->post('/cv', $this->payload('classic', ['actives' => ['competences']]))->assertRedirect();
        $cv = Cv::latest('id')->firstOrFail();

        foreach (['classic', 'marine', 'rouge'] as $vue) {
            $html = view(Modele::viewNameFor(Modele::TYPE_CV, $vue), ['cv' => $cv->avecChoix()])->render();
            $this->assertStringContainsString('Competence-test', $html, $vue);
            foreach (['Poste-test', 'Diplome-test', 'Profil-test', 'Mooré'] as $texte) {
                $this->assertStringNotContainsString($texte, $html, "$vue : $texte");
            }
        }
        $this->actingAs($agent)->get(route('cv.pdf', $cv))->assertOk();
        // Rien n'est effacé : décocher ne fait que cacher.
        $this->assertSame(1, $cv->experiences()->count());
        $this->assertSame('Profil-test', $cv->fresh()->objectif);
    }

    public function test_sans_choix_enregistre_les_rubriques_habituelles_paraissent(): void
    {
        $agent = User::factory()->secretariat()->create();
        $client = User::factory()->client()->create();
        $sansChoix = $this->payload('reglable');
        unset($sansChoix['rubriques_choisies'], $sansChoix['actives'], $sansChoix['rubriques']);
        $this->actingAs($client)->post('/cv', $sansChoix)->assertRedirect();
        $cv = Cv::latest('id')->firstOrFail();

        $this->assertNull($cv->rubriques_actives);
        $html = view('cv.templates.reglable', ['cv' => $cv->avecChoix()])->render();
        foreach (['Profil-test', 'Poste-test', 'Diplome-test', 'Competence-test', 'Mooré'] as $texte) {
            $this->assertStringContainsString($texte, $html, $texte);
        }

        // Tout décocher : seul l'en-tête reste.
        $this->actingAs($agent)->put(route('cv.update', $cv), array_merge($sansChoix, ['rubriques_choisies' => '1']))->assertRedirect();
        $cv->refresh();
        $this->assertSame([], $cv->rubriques_actives);
        $html = view('cv.templates.reglable', ['cv' => $cv->avecChoix()])->render();
        $this->assertStringContainsString('AWA OUÉDRAOGO', $html);
        foreach (['Profil-test', 'Poste-test', 'Diplome-test', 'Competence-test', 'Mooré'] as $texte) {
            $this->assertStringNotContainsString($texte, $html, $texte);
        }
    }

    public function test_une_rubrique_inconnue_est_refusee(): void
    {
        $agent = User::factory()->secretariat()->create();
        $client = User::factory()->client()->create();
        $this->actingAs($client)->post('/cv', $this->payload('reglable', ['actives' => ['profil', 'piratage']]))
            ->assertSessionHasErrors('actives.1');
    }
}
