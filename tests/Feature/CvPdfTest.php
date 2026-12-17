<?php

namespace Tests\Feature;

use App\Models\Cv;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CvPdfTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Le formulaire envoie par défaut un bloc vide d'expérience,
     * de formation et de compétence. Un CV sans téléphone ni adresse
     * doit quand même s'enregistrer et mener au PDF.
     */
    public function test_cv_minimal_avec_blocs_vides_produit_un_pdf(): void
    {
        $this->actingAs(User::factory()->client()->create());

        $response = $this->post('/cv', [
            'prenom' => 'Awa',
            'nom' => 'Ouédraogo',
            'email' => 'awa@example.com',
            'telephone' => '',
            'adresse' => '',
            'template' => 'modern',
            'experiences' => [['poste' => '', 'entreprise' => '', 'periode' => '', 'description' => '']],
            'educations' => [['diplome' => '', 'etablissement' => '', 'dates' => '']],
            'skills' => [['nom' => '', 'niveau' => '']],
        ]);

        $cv = Cv::firstOrFail();
        $response->assertRedirect(route('cv.pdf', ['cv' => $cv, 'template' => 'modern']));

        $this->assertSame(0, $cv->experiences()->count());
        $this->assertSame(0, $cv->educations()->count());
        $this->assertSame(0, $cv->skills()->count());

        $pdf = $this->get(route('cv.pdf', ['cv' => $cv, 'template' => 'modern']));
        $pdf->assertOk();
        $pdf->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    public function test_cv_complet_produit_un_pdf_pour_chaque_modele(): void
    {
        $this->actingAs(User::factory()->client()->create());

        $this->post('/cv', [
            'prenom' => 'Awa',
            'nom' => 'Ouédraogo',
            'email' => 'awa@example.com',
            'telephone' => '70000000',
            'adresse' => 'Ouagadougou',
            'objectif' => 'Développeuse web',
            'template' => 'classic',
            'experiences' => [['poste' => 'Développeuse', 'entreprise' => 'Techné', 'periode' => '2024-2025', 'description' => 'Laravel']],
            'educations' => [['diplome' => 'Licence', 'etablissement' => 'UTM', 'dates' => '2023']],
            'skills' => [['nom' => 'PHP', 'niveau' => 'Avancé']],
        ])->assertRedirect();

        $cv = Cv::firstOrFail();
        $this->assertSame(1, $cv->experiences()->count());
        $this->assertSame(1, $cv->educations()->count());
        $this->assertSame(1, $cv->skills()->count());

        foreach (['classic', 'modern', 'minimalist', 'creative'] as $template) {
            $pdf = $this->get(route('cv.pdf', ['cv' => $cv, 'template' => $template]));
            $pdf->assertOk();
            $pdf->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF', $pdf->getContent());
        }

        $this->assertSame(4, $cv->views()->count());
    }

    /**
     * Les modèles figés « Bordeaux et rouge » et « Marine et or » utilisent le poste
     * recherché, les langues et les centres d'intérêt, et découpent la photo en rond.
     */
    public function test_modeles_figes_avec_titre_langues_interets_et_photo(): void
    {
        Storage::fake('public');
        $this->actingAs(User::factory()->client()->create());

        $this->post('/cv', [
            'prenom' => 'Boukary',
            'nom' => 'Ouédraogo',
            'titre' => 'Assistant administratif',
            'email' => 'boukary@example.com',
            'telephone' => '70000000',
            'adresse' => 'Koudougou',
            'objectif' => 'Jeune diplômé en gestion.',
            'langues' => "Français : courant\r\nMooré : maternelle\r\n\r\nAnglais",
            'interets' => "Football\nLecture",
            'photo' => UploadedFile::fake()->image('photo.jpg', 300, 400),
            'template' => 'rouge',
            'experiences' => [['poste' => 'Stagiaire', 'entreprise' => 'PME', 'periode' => '2025', 'description' => "Saisie comptable\nClassement"]],
            'educations' => [['diplome' => 'Licence', 'etablissement' => 'UNZ', 'dates' => '2026']],
            'skills' => [['nom' => 'Excel', 'niveau' => ''], ['nom' => 'Rigueur', 'niveau' => ''], ['nom' => 'Sage', 'niveau' => '']],
        ])->assertRedirect();

        $cv = Cv::firstOrFail();
        $this->assertSame('Assistant administratif', $cv->titre);
        $this->assertSame([
            ['nom' => 'Français', 'niveau' => 'courant'],
            ['nom' => 'Mooré', 'niveau' => 'maternelle'],
            ['nom' => 'Anglais', 'niveau' => ''],
        ], $cv->languesListe());
        $this->assertSame(['Football', 'Lecture'], $cv->interetsListe());
        $this->assertSame(['Saisie comptable', 'Classement'], Cv::lignes($cv->experiences()->first()->description));

        foreach (['rouge', 'marine'] as $template) {
            $pdf = $this->get(route('cv.pdf', ['cv' => $cv, 'template' => $template]));
            $pdf->assertOk();
            $pdf->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF', $pdf->getContent());
        }
    }

    public function test_modele_fige_sans_photo_ni_listes_produit_un_pdf(): void
    {
        $this->actingAs(User::factory()->client()->create());

        $this->post('/cv', [
            'prenom' => 'Awa',
            'nom' => 'Ouédraogo',
            'email' => 'awa@example.com',
            'template' => 'marine',
        ])->assertRedirect();

        $cv = Cv::firstOrFail();
        foreach (['rouge', 'marine'] as $template) {
            $this->get(route('cv.pdf', ['cv' => $cv, 'template' => $template]))->assertOk();
        }
    }
}
