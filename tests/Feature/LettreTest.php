<?php

namespace Tests\Feature;

use App\Models\Cv;
use App\Models\Demande;
use App\Models\Lettre;
use App\Models\Modele;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Lettre de motivation enregistrée, liée au CV, modifiable, en PDF.
 */
class LettreTest extends TestCase
{
    use RefreshDatabase;

    private function modeleLettre(): int
    {
        return Modele::where('type_document', 'lettre')->value('id');
    }

    private function cvOf(User $user): Cv
    {
        $this->actingAs($user)->post('/cv', ['prenom' => 'Awa', 'nom' => 'Ouédraogo', 'email' => 'awa@example.com', 'telephone' => '70112233', 'template' => 'classic']);

        return Cv::latest('id')->firstOrFail();
    }

    private function payload(array $extra = []): array
    {
        return array_merge([
            'modele_id' => $this->modeleLettre(),
            'nom_complet' => 'Awa Ouédraogo',
            'email' => 'awa@example.com',
            'ville' => 'Ouagadougou',
            'entreprise' => 'Banque du Faso',
            'poste' => 'Comptable',
            'corps' => "Madame, Monsieur,\n\nJe vous écris…",
        ], $extra);
    }

    public function test_le_client_enregistre_une_lettre_liee_a_son_cv(): void
    {
        $user = User::factory()->client()->create();
        $cv = $this->cvOf($user);

        $this->actingAs($user)->get(route('letter.create', ['cv' => $cv->id]))
            ->assertOk()->assertSee('Awa Ouédraogo')->assertSee('70112233');

        $this->actingAs($user)->post(route('letter.store'), $this->payload(['cv_id' => $cv->id]));

        $lettre = Lettre::firstOrFail();
        $this->assertSame($cv->id, $lettre->cv_id);
        $this->assertSame($user->client->id, $lettre->client_id);
        $this->assertSame('classique', $lettre->template);

        $pdf = $this->actingAs($user)->get(route('letter.pdf', $lettre));
        $pdf->assertOk();
        $pdf->assertHeader('Content-Type', 'application/pdf');

        $this->actingAs($user)->get(route('dashboard'))->assertSee('Banque du Faso');
    }

    public function test_on_ne_lie_pas_la_lettre_au_cv_d_un_autre_client(): void
    {
        $awa = User::factory()->client()->create();
        $cvIssa = $this->cvOf(User::factory()->client()->create());

        $this->actingAs($awa)->post(route('letter.store'), $this->payload(['cv_id' => $cvIssa->id]))
            ->assertSessionHasErrors('cv_id');
        $this->assertSame(0, Lettre::count());
    }

    public function test_la_lettre_se_modifie_trois_fois_pour_le_client(): void
    {
        $user = User::factory()->client()->create();
        $this->actingAs($user)->post(route('letter.store'), $this->payload());
        $lettre = Lettre::firstOrFail();

        foreach ([1, 2, 3] as $n) {
            $this->actingAs($user)->put(route('letter.update', $lettre), $this->payload(['poste' => 'Poste '.$n]))->assertRedirect(route('dashboard'));
        }

        $this->assertSame('Poste 3', $lettre->fresh()->poste);
        $this->actingAs($user)->get(route('letter.edit', $lettre))->assertForbidden();

        $agent = User::factory()->secretariat()->create();
        $this->actingAs($agent)->put(route('letter.update', $lettre), $this->payload(['poste' => 'Par le secrétariat']))
            ->assertRedirect(route('clients.show', $lettre->client_id));
        $this->assertSame('Par le secrétariat', $lettre->fresh()->poste);
    }

    public function test_un_client_ne_voit_pas_la_lettre_d_un_autre(): void
    {
        $issa = User::factory()->client()->create();
        $this->actingAs($issa)->post(route('letter.store'), $this->payload());
        $lettre = Lettre::firstOrFail();

        $awa = User::factory()->client()->create();
        $this->actingAs($awa)->get(route('letter.pdf', $lettre))->assertForbidden();
        $this->actingAs($awa)->get(route('letter.edit', $lettre))->assertForbidden();
    }

    public function test_la_lettre_d_une_demande_passe_la_demande_en_cours(): void
    {
        $user = User::factory()->client()->create();
        $this->actingAs($user)->post(route('demandes.store'), [
            'type_document' => 'lettre', 'modele_id' => $this->modeleLettre(), 'mode' => Demande::MODE_CLIENT,
        ])->assertRedirect(route('letter.create', ['demande' => Demande::firstOrFail()->id]));
        $demande = Demande::firstOrFail();

        $this->actingAs($user)->post(route('letter.store'), $this->payload(['demande' => $demande->id]))
            ->assertRedirect(route('demandes.show', $demande));

        $demande->refresh();
        $this->assertSame(Demande::STATUT_EN_COURS, $demande->statut);
        $this->assertNotNull($demande->lettre_id);
        $this->actingAs($user)->get(route('demandes.show', $demande))->assertOk()->assertSee('Banque du Faso');
    }

    public function test_le_secretariat_ecrit_la_lettre_d_un_client(): void
    {
        $agent = User::factory()->secretariat()->create();
        $client = \App\Models\Client::create(['nom' => 'Issa Sawadogo', 'telephone' => '76000000']);

        $this->actingAs($agent)->get(route('letter.create'))->assertRedirect(route('clients.index'));
        $this->actingAs($agent)->get(route('letter.create', ['client' => $client->id]))->assertOk()->assertSee('Issa Sawadogo');
        $this->actingAs($agent)->post(route('letter.store'), $this->payload(['client_id' => $client->id, 'nom_complet' => 'Issa Sawadogo']));

        $this->assertSame($client->id, Lettre::firstOrFail()->client_id);
    }
}
