<?php

namespace Tests\Feature;

use App\Models\Cv;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Le CV se télécharge aussi en Word, avec la mise en page du modèle choisi.
 */
class CvWordTest extends TestCase
{
    use RefreshDatabase;

    private function cv(): Cv
    {
        Storage::fake('public');
        $this->actingAs(User::factory()->client()->create())->post('/cv', [
            'prenom' => 'Boukary',
            'nom' => 'Ouédraogo',
            'titre' => 'Assistant administratif',
            'email' => 'boukary@example.com',
            'telephone' => '70000000',
            'adresse' => 'Koudougou',
            'objectif' => 'Jeune diplômé en gestion.',
            'langues' => "Français : courant\nMooré : maternelle",
            'interets' => "Football\nLecture",
            'photo' => UploadedFile::fake()->image('photo.jpg', 300, 400),
            'template' => 'marine',
            'experiences' => [['poste' => 'Stagiaire', 'entreprise' => 'PME', 'periode' => '2025', 'description' => "Saisie comptable\nClassement"]],
            'educations' => [['diplome' => 'Licence', 'etablissement' => 'UNZ', 'dates' => '2026']],
            'skills' => [['nom' => 'Excel', 'niveau' => ''], ['nom' => 'Rigueur', 'niveau' => '']],
        ]);

        return Cv::firstOrFail();
    }

    public function test_le_secretariat_telecharge_le_cv_en_word_pour_chaque_modele(): void
    {
        $cv = $this->cv();
        $agent = User::factory()->secretariat()->create();

        foreach (['marine', 'rouge', 'classic'] as $modele) {
            $reponse = $this->actingAs($agent)->get(route('cv.word', ['cv' => $cv, 'template' => $modele]));
            $reponse->assertOk();
            $reponse->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');

            $fichier = $reponse->getFile()->getPathname();
            $zip = new \ZipArchive;
            $this->assertTrue($zip->open($fichier) === true);
            $document = $zip->getFromName('word/document.xml');
            $zip->close();

            $this->assertStringContainsString('OUÉDRAOGO', mb_strtoupper($document));
            $this->assertStringContainsString('Saisie comptable', $document);
        }
    }

    public function test_avant_paiement_le_client_n_a_pas_le_word(): void
    {
        $cv = $this->cv();
        $client = User::where('role', 'client')->firstOrFail();

        $this->actingAs($client)->from(route('dashboard'))
            ->get(route('cv.word', $cv))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('erreur');
    }

    public function test_un_modele_inconnu_est_refuse(): void
    {
        $cv = $this->cv();

        $this->actingAs(User::factory()->secretariat()->create())
            ->get(route('cv.word', ['cv' => $cv, 'template' => 'inexistant']))
            ->assertNotFound();
    }
}
