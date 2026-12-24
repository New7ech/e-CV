<?php

namespace Tests\Feature;

use App\Models\Cv;
use App\Models\Education;
use App\Models\Experience;
use App\Models\Lettre;
use App\Models\Modele;
use App\Models\User;
use App\Support\CvWord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Mises en page de la lettre (assorties aux CV) et téléchargement en Word.
 */
class LettreModelesTest extends TestCase
{
    use RefreshDatabase;

    private function lettre(User $client, string $vue): Lettre
    {
        $this->actingAs($client)->post(route('letter.store'), [
            'modele_id' => Modele::ofType('lettre')->where('vue', $vue)->value('id'),
            'nom_complet' => 'Awa Ouédraogo',
            'email' => 'awa@example.com',
            'telephone' => '70112233',
            'ville' => 'Ouagadougou',
            'entreprise' => 'Kaboré & Associés',
            'poste' => 'Assistante comptable',
            'corps' => "Madame, Monsieur,\n\nMes missions : saisie & classement.\n\nSalutations distinguées.",
        ])->assertSessionHasNoErrors();

        return Lettre::latest('id')->firstOrFail();
    }

    private function documentWord(string $fichier): string
    {
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($fichier) === true);
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        // Un « & » mal échappé rendrait le fichier illisible pour Word.
        $this->assertTrue((new \DOMDocument)->loadXML($xml));

        return html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1);
    }

    public function test_chaque_mise_en_page_sort_en_pdf_et_en_word(): void
    {
        $client = User::factory()->client()->create();
        $agent = User::factory()->secretariat()->create();
        $vues = Modele::ofType('lettre')->ordered()->pluck('vue')->all();
        $this->assertEqualsCanonicalizing(Modele::availableViews('lettre'), $vues);

        foreach ($vues as $vue) {
            $lettre = $this->lettre($client, $vue);
            $this->assertSame($vue, $lettre->template);
            $this->assertNotNull($lettre->modele->apercuUrl(), $vue);

            $pdf = $this->actingAs($agent)->get(route('letter.pdf', $lettre))->assertOk();
            $this->assertStringStartsWith('%PDF', $pdf->getContent());
            $this->view('letter.templates.'.$vue, ['lettre' => $lettre])
                ->assertSee('Awa Ouédraogo')->assertSee('Kaboré & Associés')->assertSee('Tél. : 70112233')->assertSee('poste d\'assistante comptable');

            $word = $this->actingAs($agent)->get(route('letter.word', $lettre))->assertOk()->assertDownload('Lettre Awa Ouedraogo.docx');
            $texte = $this->documentWord($word->getFile()->getPathname());
            foreach (['Awa Ouédraogo', 'Kaboré & Associés', 'Tél. : 70112233', 'poste d\'assistante comptable', 'saisie & classement', 'Salutations distinguées.'] as $attendu) {
                $this->assertStringContainsString($attendu, $texte, $vue);
            }
        }
    }

    public function test_le_word_n_est_donne_au_client_qu_une_fois_paye(): void
    {
        $client = User::factory()->client()->create();
        $lettre = $this->lettre($client, 'marine');

        $this->actingAs($client)->from(route('dashboard'))->get(route('letter.word', $lettre))
            ->assertRedirect(route('dashboard'))->assertSessionHas('erreur');
        $this->actingAs($client)->get(route('dashboard'))->assertDontSee(route('letter.word', $lettre));

        $this->actingAs(User::factory()->client()->create())->get(route('letter.word', $lettre))->assertForbidden();

        $this->actingAs(User::factory()->secretariat()->create())->get(route('clients.show', $lettre->client_id))
            ->assertOk()->assertSee(route('letter.word', $lettre));
    }

    public function test_la_lettre_assortie_au_cv_est_proposee_d_office(): void
    {
        $client = User::factory()->client()->create();

        foreach (['marine' => 'marine', 'rouge' => 'rouge', 'modern' => 'moderne', 'classic' => 'classique'] as $cv => $lettre) {
            $this->actingAs($client)->post('/cv', ['prenom' => 'Awa', 'nom' => 'Ouédraogo', 'email' => 'awa@example.com', 'template' => $cv]);
            $this->actingAs($client)->get(route('letter.create', ['cv' => Cv::latest('id')->value('id')]))
                ->assertOk()
                ->assertViewHas('values', fn ($v) => $v['modele_id'] === Modele::ofType('lettre')->where('vue', $lettre)->value('id'));
        }
    }

    public function test_un_cv_avec_un_et_commercial_reste_lisible_dans_word(): void
    {
        $cv = new Cv(['prenom' => 'Awa', 'nom' => 'Ouédraogo', 'email' => 'awa@example.com']);
        $cv->setRelation('experiences', collect([new Experience(['poste' => 'Comptable', 'entreprise' => 'Kaboré & Associés'])]));
        $cv->setRelation('educations', collect([new Education(['diplome' => 'Licence', 'etablissement' => 'École <A> & B'])]));
        $cv->setRelation('skills', collect());

        foreach (['classic', 'marine', 'rouge'] as $modele) {
            $fichier = (new CvWord($cv, $modele))->enregistrerTemporaire();
            $texte = $this->documentWord($fichier);
            unlink($fichier);
            $this->assertStringContainsString('Kaboré & Associés', $texte);
            $this->assertStringContainsString('École <A> & B', $texte);
        }
    }
}
