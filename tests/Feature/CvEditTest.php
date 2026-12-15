<?php

namespace Tests\Feature;

use App\Models\Cv;
use App\Models\Demande;
use App\Models\Historique;
use App\Models\Modele;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * CV modifiable après coup : 3 fois pour le client, sans limite pour le secrétariat.
 */
class CvEditTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $extra = []): array
    {
        return array_merge([
            'prenom' => 'Awa',
            'nom' => 'Ouédraogo',
            'email' => 'awa@example.com',
            'modele_id' => Modele::where('vue', 'classic')->value('id'),
            'experiences' => [['poste' => 'Comptable', 'entreprise' => 'Sahel', 'periode' => '2024', 'description' => '']],
            'educations' => [['diplome' => 'Master', 'etablissement' => 'UJKZ', 'dates' => '2019']],
            'skills' => [['nom' => 'SAGE', 'niveau' => 'Avancé']],
        ], $extra);
    }

    private function cvOf(User $user): Cv
    {
        $this->actingAs($user)->post('/cv', $this->payload());

        return Cv::latest('id')->firstOrFail();
    }

    public function test_le_client_modifie_son_cv_trois_fois_puis_plus(): void
    {
        $user = User::factory()->client()->create();
        $cv = $this->cvOf($user);

        foreach ([1, 2, 3] as $n) {
            $this->actingAs($user)->get(route('cv.edit', $cv))->assertOk();
            $this->actingAs($user)->put(route('cv.update', $cv), $this->payload(['objectif' => 'Version '.$n]))
                ->assertRedirect(route('dashboard'));
            $this->assertSame($n, $cv->fresh()->client_edits_count);
        }

        $this->assertSame('Version 3', $cv->fresh()->objectif);
        $this->actingAs($user)->get(route('cv.edit', $cv))->assertForbidden();
        $this->actingAs($user)->put(route('cv.update', $cv), $this->payload(['objectif' => 'Version 4']))->assertForbidden();
        $this->assertSame('Version 3', $cv->fresh()->objectif);

        $this->assertSame(1 + 3, Historique::where('sujet_type', $cv->getMorphClass())->where('sujet_id', $cv->id)->count());
    }

    public function test_le_secretariat_modifie_sans_limite_et_sans_compter(): void
    {
        $user = User::factory()->client()->create();
        $agent = User::factory()->secretariat()->create();
        $cv = $this->cvOf($user);
        $cv->forceFill(['client_edits_count' => 3])->save();

        foreach (range(1, 5) as $n) {
            $this->actingAs($agent)->put(route('cv.update', $cv), $this->payload(['objectif' => 'Agent '.$n]))
                ->assertRedirect(route('clients.show', $cv->client_id));
        }

        $this->assertSame('Agent 5', $cv->fresh()->objectif);
        $this->assertSame(3, $cv->fresh()->client_edits_count);
    }

    public function test_la_modification_remplace_le_parcours_et_le_modele(): void
    {
        $user = User::factory()->client()->create();
        $cv = $this->cvOf($user);

        $this->actingAs($user)->put(route('cv.update', $cv), $this->payload([
            'modele_id' => Modele::where('vue', 'minimalist')->value('id'),
            'experiences' => [
                ['poste' => 'Auditrice', 'entreprise' => 'KPMG', 'periode' => '2025', 'description' => ''],
                ['poste' => '', 'entreprise' => '', 'periode' => '', 'description' => ''],
            ],
            'educations' => [],
            'skills' => [],
        ]));

        $cv->refresh();
        $this->assertSame('minimalist', $cv->template);
        $this->assertSame(['Auditrice'], $cv->experiences()->pluck('poste')->all());
        $this->assertSame(0, $cv->educations()->count());

        $pdf = $this->actingAs($user)->get(route('cv.pdf', $cv));
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    public function test_la_photo_est_gardee_si_on_n_en_envoie_pas_d_autre(): void
    {
        Storage::fake('public');
        $user = User::factory()->client()->create();

        $this->actingAs($user)->post('/cv', $this->payload(['photo' => UploadedFile::fake()->image('moi.jpg')]));
        $cv = Cv::firstOrFail();
        $photo = $cv->photo;
        Storage::disk('public')->assertExists($photo);

        $this->actingAs($user)->put(route('cv.update', $cv), $this->payload());
        $this->assertSame($photo, $cv->fresh()->photo);

        $this->actingAs($user)->put(route('cv.update', $cv), $this->payload(['photo' => UploadedFile::fake()->image('nouvelle.jpg')]));
        $this->assertNotSame($photo, $cv->fresh()->photo);
        Storage::disk('public')->assertMissing($photo);
    }

    public function test_un_document_livre_n_est_plus_modifiable_par_le_client(): void
    {
        $user = User::factory()->client()->create();
        $agent = User::factory()->secretariat()->create();

        $this->actingAs($user)->post(route('demandes.store'), [
            'type_document' => 'cv', 'modele_id' => Modele::where('vue', 'classic')->value('id'), 'mode' => Demande::MODE_CLIENT,
        ]);
        $demande = Demande::firstOrFail();
        $this->actingAs($user)->post('/cv', $this->payload(['demande' => $demande->id]));
        $cv = $demande->fresh()->cv;

        $this->actingAs($agent)->post(route('demandes.status', $demande), ['statut' => Demande::STATUT_LIVRE]);

        $this->actingAs($user)->get(route('cv.edit', $cv))->assertForbidden();
        $this->actingAs($agent)->get(route('cv.edit', $cv))->assertOk();
        $this->actingAs($user)->get(route('cv.pdf', $cv))->assertOk();
    }

    public function test_un_client_ne_modifie_pas_le_cv_d_un_autre(): void
    {
        $cv = $this->cvOf(User::factory()->client()->create());
        $autre = User::factory()->client()->create();

        $this->actingAs($autre)->get(route('cv.edit', $cv))->assertForbidden();
        $this->actingAs($autre)->put(route('cv.update', $cv), $this->payload(['objectif' => 'Piraté']))->assertForbidden();
        $this->assertNotSame('Piraté', $cv->fresh()->objectif);
    }
}
