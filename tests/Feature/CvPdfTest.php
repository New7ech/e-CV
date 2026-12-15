<?php

namespace Tests\Feature;

use App\Models\Cv;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
