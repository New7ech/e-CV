<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Cv;
use App\Models\Demande;
use App\Models\Modele;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Demandes : type de document, modèle, qui rédige, et état suivi des deux côtés.
 */
class DemandeTest extends TestCase
{
    use RefreshDatabase;

    private function modele(string $vue = 'modern'): Modele
    {
        return Modele::where('vue', $vue)->firstOrFail();
    }

    private function cvPayload(array $extra = []): array
    {
        return array_merge([
            'prenom' => 'Awa',
            'nom' => 'Ouédraogo',
            'email' => 'awa@example.com',
            'experiences' => [['poste' => 'Comptable', 'entreprise' => 'Sahel', 'periode' => '2024', 'description' => '']],
        ], $extra);
    }

    public function test_le_client_qui_redige_lui_meme_part_sur_le_formulaire_du_modele_choisi(): void
    {
        $user = User::factory()->client()->create();
        $modele = $this->modele('creative');

        $this->actingAs($user)->get(route('demandes.create', ['type' => 'cv', 'modele' => $modele->id]))
            ->assertOk()->assertSee('Créatif');

        $response = $this->actingAs($user)->post(route('demandes.store'), [
            'type_document' => 'cv',
            'modele_id' => $modele->id,
            'mode' => Demande::MODE_CLIENT,
        ]);

        $demande = Demande::firstOrFail();
        $response->assertRedirect(route('cv.create', ['demande' => $demande->id]));
        $this->assertSame(Demande::STATUT_BROUILLON, $demande->statut);
        $this->assertSame($user->client->id, $demande->client_id);

        // Le formulaire reprend le modèle de la demande ; l'enregistrement lie le CV et passe la demande « en cours ».
        $this->actingAs($user)->get(route('cv.create', ['demande' => $demande->id]))->assertOk();
        $this->actingAs($user)->post('/cv', $this->cvPayload(['demande' => $demande->id, 'modele_id' => $modele->id]))
            ->assertRedirect(route('demandes.show', $demande));

        $demande->refresh();
        $this->assertSame(Demande::STATUT_EN_COURS, $demande->statut);
        $this->assertSame('creative', $demande->cv->template);
        $this->assertSame($modele->id, $demande->cv->modele_id);

        // Un second envoi ne crée pas de deuxième CV pour la même demande.
        $this->actingAs($user)->post('/cv', $this->cvPayload(['demande' => $demande->id, 'modele_id' => $modele->id]))
            ->assertRedirect(route('cv.edit', $demande->cv_id));
        $this->assertSame(1, Cv::count());
    }

    public function test_un_modele_d_un_autre_type_ou_inactif_est_refuse(): void
    {
        $user = User::factory()->client()->create();
        $lettre = Modele::where('type_document', 'lettre')->firstOrFail();

        $this->actingAs($user)->post(route('demandes.store'), [
            'type_document' => 'cv', 'modele_id' => $lettre->id, 'mode' => Demande::MODE_CLIENT,
        ])->assertSessionHasErrors('modele_id');

        $modele = $this->modele();
        $modele->update(['actif' => false]);
        $this->actingAs($user)->post(route('demandes.store'), [
            'type_document' => 'cv', 'modele_id' => $modele->id, 'mode' => Demande::MODE_CLIENT,
        ])->assertSessionHasErrors('modele_id');

        $this->assertSame(0, Demande::count());
    }

    public function test_demande_confiee_au_secretariat_suivie_des_deux_cotes(): void
    {
        $user = User::factory()->client()->create();
        $agent = User::factory()->secretariat()->create();

        $this->actingAs($user)->post(route('demandes.store'), [
            'type_document' => 'cv',
            'modele_id' => $this->modele()->id,
            'mode' => Demande::MODE_SECRETARIAT,
            'consignes' => 'Poste de comptable à la banque',
        ]);
        $demande = Demande::firstOrFail();

        // Le client ne rédige pas lui-même une demande confiée.
        $this->actingAs($user)->get(route('cv.create', ['demande' => $demande->id]))->assertForbidden();
        $this->actingAs($user)->get(route('demandes.show', $demande))->assertOk()->assertSee('Brouillon')->assertSee('Poste de comptable');

        // Le secrétariat la voit, rédige le CV, puis la passe « à relire ».
        $this->actingAs($agent)->get(route('demandes.index'))->assertOk()->assertSee($user->client->nom);
        $this->actingAs($agent)->post('/cv', $this->cvPayload(['demande' => $demande->id, 'modele_id' => $demande->modele_id]))
            ->assertRedirect(route('demandes.show', $demande));
        $this->actingAs($agent)->post(route('demandes.status', $demande), ['statut' => Demande::STATUT_A_RELIRE, 'commentaire' => 'Merci de vérifier les dates'])
            ->assertRedirect(route('demandes.show', $demande));

        $this->assertSame(Demande::STATUT_A_RELIRE, $demande->fresh()->statut);
        $this->actingAs($user)->get(route('demandes.show', $demande))
            ->assertSee('À relire')
            ->assertSee('Merci de vérifier les dates')
            ->assertSee('Je valide le document');

        // Le client valide.
        $this->actingAs($user)->post(route('demandes.status', $demande), ['statut' => Demande::STATUT_TERMINE]);
        $this->assertSame(Demande::STATUT_TERMINE, $demande->fresh()->statut);

        // « Livré » reste au secrétariat.
        $this->actingAs($user)->post(route('demandes.status', $demande), ['statut' => Demande::STATUT_LIVRE])->assertForbidden();
        $this->actingAs($agent)->post(route('demandes.status', $demande), ['statut' => Demande::STATUT_LIVRE]);
        $this->assertSame(Demande::STATUT_LIVRE, $demande->fresh()->statut);
    }

    public function test_le_client_ne_peut_pas_sauter_les_etapes(): void
    {
        $user = User::factory()->client()->create();
        $this->actingAs($user)->post(route('demandes.store'), [
            'type_document' => 'cv', 'modele_id' => $this->modele()->id, 'mode' => Demande::MODE_SECRETARIAT,
        ]);
        $demande = Demande::firstOrFail();

        foreach ([Demande::STATUT_TERMINE, Demande::STATUT_A_RELIRE, Demande::STATUT_LIVRE] as $statut) {
            $this->actingAs($user)->post(route('demandes.status', $demande), ['statut' => $statut])->assertForbidden();
        }
        $this->assertSame(Demande::STATUT_BROUILLON, $demande->fresh()->statut);
    }

    public function test_un_client_ne_voit_pas_les_demandes_d_un_autre(): void
    {
        $awa = User::factory()->client()->create();
        $issa = User::factory()->client()->create();

        $this->actingAs($issa)->post(route('demandes.store'), [
            'type_document' => 'cv', 'modele_id' => $this->modele()->id, 'mode' => Demande::MODE_CLIENT,
        ]);
        $demande = Demande::firstOrFail();

        $this->actingAs($awa)->get(route('demandes.show', $demande))->assertForbidden();
        $this->actingAs($awa)->get(route('cv.create', ['demande' => $demande->id]))->assertForbidden();
        $this->actingAs($awa)->post(route('demandes.status', $demande), ['statut' => Demande::STATUT_EN_COURS])->assertForbidden();
        $this->actingAs($awa)->get(route('demandes.index'))->assertOk()->assertDontSee('#'.$demande->id);
    }

    public function test_le_client_ne_choisit_pas_le_client_de_la_demande(): void
    {
        $awa = User::factory()->client()->create();
        $autre = Client::create(['nom' => 'Autre', 'telephone' => '1']);

        $this->actingAs($awa)->post(route('demandes.store'), [
            'type_document' => 'cv', 'modele_id' => $this->modele()->id, 'mode' => Demande::MODE_CLIENT, 'client_id' => $autre->id,
        ]);

        $this->assertSame($awa->client->id, Demande::firstOrFail()->client_id);
    }

    public function test_le_secretariat_fait_une_demande_pour_un_client_du_comptoir(): void
    {
        $agent = User::factory()->secretariat()->create();
        $client = Client::create(['nom' => 'Issa Sawadogo', 'telephone' => '76000000']);

        $this->actingAs($agent)->get(route('demandes.create', ['client' => $client->id, 'type' => 'lettre']))
            ->assertOk()->assertSee('Issa Sawadogo')->assertSee('Lettre classique');

        $response = $this->actingAs($agent)->post(route('demandes.store'), [
            'type_document' => 'lettre',
            'modele_id' => Modele::where('type_document', 'lettre')->value('id'),
            'mode' => Demande::MODE_SECRETARIAT,
            'client_id' => $client->id,
        ]);

        $demande = Demande::firstOrFail();
        $this->assertSame($client->id, $demande->client_id);
        $response->assertRedirect(route('letter.create', ['demande' => $demande->id]));
    }

    public function test_la_liste_du_secretariat_se_filtre_par_etat(): void
    {
        $agent = User::factory()->secretariat()->create();
        $awa = User::factory()->client()->create(['name' => 'Awa Kaboré']);
        $issa = User::factory()->client()->create(['name' => 'Issa Zongo']);

        foreach ([$awa, $issa] as $user) {
            $this->actingAs($user)->post(route('demandes.store'), [
                'type_document' => 'cv', 'modele_id' => $this->modele()->id, 'mode' => Demande::MODE_SECRETARIAT,
            ]);
        }
        Demande::where('client_id', $issa->client->id)->update(['statut' => Demande::STATUT_A_RELIRE]);

        $this->actingAs($agent)->get(route('demandes.index', ['statut' => Demande::STATUT_A_RELIRE]))
            ->assertOk()->assertSee('Issa Zongo')->assertDontSee('Awa Kaboré');
    }
}
