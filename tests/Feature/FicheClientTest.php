<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Historique;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * La fiche client : saisie une fois, reprise dans le CV et la lettre.
 */
class FicheClientTest extends TestCase
{
    use RefreshDatabase;

    private function fichePayload(array $extra = []): array
    {
        return array_merge([
            'civilite' => 'Mme',
            'prenom' => 'Awa',
            'nom_famille' => 'Ouédraogo',
            'date_naissance' => '1998-04-12',
            'lieu_naissance' => 'Koudougou',
            'nationalite' => 'Burkinabè',
            'telephone' => '70112233',
            'email' => 'awa@example.com',
            'adresse' => 'Secteur 15',
            'ville' => 'Ouagadougou',
            'titre' => 'Comptable',
            'objectif' => 'Devenir responsable comptable.',
            'experiences' => [
                ['poste' => 'Comptable', 'entreprise' => 'Sahel Distribution', 'periode' => '2021 - 2025', 'description' => 'Paie et fiscalité'],
                ['poste' => '', 'entreprise' => '', 'periode' => '', 'description' => ''],
            ],
            'educations' => [['diplome' => 'Master CCA', 'etablissement' => 'Université Joseph Ki-Zerbo', 'dates' => '2019']],
            'skills' => [['nom' => 'SAGE', 'niveau' => 'Avancé']],
        ], $extra);
    }

    public function test_le_client_remplit_sa_fiche(): void
    {
        $user = User::factory()->client()->create();

        $this->actingAs($user)->get('/fiche')->assertOk()->assertSee('Ma fiche');

        $this->actingAs($user)->put('/fiche', $this->fichePayload())
            ->assertRedirect(route('dashboard'));

        $client = $user->client->fresh();
        $this->assertSame('Awa Ouédraogo', $client->nom);
        $this->assertSame('Koudougou', $client->lieu_naissance);
        $this->assertSame('1998-04-12', $client->date_naissance->format('Y-m-d'));
        $this->assertSame(1, $client->experiences()->count(), 'La ligne vide ne doit pas être gardée');
        $this->assertSame('Master CCA', $client->educations()->first()->diplome);
        $this->assertSame('SAGE', $client->skills()->first()->nom);

        $entree = Historique::where('action', 'fiche.modifiee')->firstOrFail();
        $this->assertSame($user->id, $entree->user_id);
        $this->assertSame($client->id, $entree->client_id);
    }

    public function test_une_nouvelle_saisie_remplace_le_parcours(): void
    {
        $user = User::factory()->client()->create();
        $this->actingAs($user)->put('/fiche', $this->fichePayload());
        $this->actingAs($user)->put('/fiche', $this->fichePayload(['experiences' => [['poste' => 'Auditrice', 'entreprise' => 'KPMG', 'periode' => '2025', 'description' => '']]]));

        $this->assertSame(['Auditrice'], $user->client->experiences()->pluck('poste')->all());
    }

    public function test_le_secretariat_complete_la_fiche_d_un_client_du_comptoir(): void
    {
        $agent = User::factory()->secretariat()->create();
        $client = Client::create(['nom' => 'Issa Sawadogo', 'telephone' => '76000000']);

        $this->actingAs($agent)->get(route('clients.fiche.edit', $client))
            ->assertOk()
            ->assertSee('Issa Sawadogo');

        $this->actingAs($agent)->put(route('clients.fiche.update', $client), $this->fichePayload(['prenom' => 'Issa', 'nom_famille' => 'Sawadogo']))
            ->assertRedirect(route('clients.show', $client));

        $this->assertSame('Issa', $client->fresh()->prenom);
        $this->actingAs($agent)->get(route('clients.show', $client))->assertSee('Fiche client modifiée');
    }

    public function test_un_client_ne_touche_pas_a_la_fiche_d_un_autre(): void
    {
        $awa = User::factory()->client()->create();
        $issa = User::factory()->client()->create();

        $this->actingAs($awa)->get(route('clients.fiche.edit', $issa->client))->assertForbidden();
        $this->actingAs($awa)->put(route('clients.fiche.update', $issa->client), $this->fichePayload())->assertForbidden();
    }

    public function test_la_fiche_est_reprise_dans_un_nouveau_cv_et_une_lettre(): void
    {
        $user = User::factory()->client()->create();
        $this->actingAs($user)->put('/fiche', $this->fichePayload());

        $this->actingAs($user)->get(route('cv.create'))
            ->assertOk()
            ->assertSee('Sahel Distribution')
            ->assertSee('Joseph Ki-Zerbo');

        $this->actingAs($user)->get(route('letter.create'))
            ->assertOk()
            ->assertSee('Awa Ouédraogo')
            ->assertSee('70112233');
    }

    public function test_garder_dans_la_fiche_complete_sans_ecraser(): void
    {
        $user = User::factory()->client()->create(['name' => 'Awa O']);
        $client = $user->client;
        $client->update(['ville' => 'Bobo-Dioulasso', 'objectif' => 'Objectif de la fiche']);

        $this->actingAs($user)->post('/cv', [
            'prenom' => 'Awa',
            'nom' => 'Ouédraogo',
            'email' => 'awa@example.com',
            'telephone' => '70999999',
            'objectif' => 'Objectif du CV',
            'template' => 'classic',
            'garder_dans_fiche' => '1',
            'experiences' => [['poste' => 'Comptable', 'entreprise' => 'Sahel', 'periode' => '2024', 'description' => '']],
        ]);

        $client->refresh();
        $this->assertSame('Awa', $client->prenom);
        $this->assertSame('Ouédraogo', $client->nom_famille);
        $this->assertSame('70999999', $client->telephone);
        $this->assertSame('Objectif de la fiche', $client->objectif, 'Ce qui est déjà dans la fiche ne doit pas être écrasé');
        $this->assertSame(['Comptable'], $client->experiences()->pluck('poste')->all());
    }
}
