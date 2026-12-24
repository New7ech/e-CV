<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Cv;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Qui voit quoi : client, secrétariat, administrateur.
 */
class RoleAccessTest extends TestCase
{
    use RefreshDatabase;

    private function cvFor(Client $client, array $attributes = []): Cv
    {
        $cv = new Cv(array_merge([
            'prenom' => 'Awa',
            'nom' => 'Ouédraogo',
            'email' => 'awa@example.com',
            'template' => 'modern',
        ], $attributes));
        $cv->client_id = $client->id;
        $cv->save();

        return $cv;
    }

    private function cvPayload(array $extra = []): array
    {
        return array_merge([
            'prenom' => 'Issa',
            'nom' => 'Sawadogo',
            'email' => 'issa@example.com',
            'template' => 'classic',
        ], $extra);
    }

    public function test_un_visiteur_est_renvoye_vers_la_connexion(): void
    {
        $client = Client::create(['nom' => 'Issa', 'telephone' => '70']);
        $cv = $this->cvFor($client);

        foreach (['/dashboard', '/cv/create', '/letter/create', '/clients', '/admin/secretariat', route('cv.pdf', $cv)] as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }

        $this->post('/cv', $this->cvPayload())->assertRedirect(route('login'));
        $this->assertSame(1, Cv::count());
    }

    public function test_la_page_d_accueil_reste_publique(): void
    {
        $this->get('/')->assertOk()->assertSee('Se connecter');
    }

    public function test_un_client_ne_voit_que_ses_propres_documents(): void
    {
        $awa = User::factory()->client()->create();
        $issa = User::factory()->client()->create();

        $cvAwa = $this->cvFor($awa->client, ['prenom' => 'Awa', 'nom' => 'Kaboré']);
        $cvIssa = $this->cvFor($issa->client, ['prenom' => 'Issa', 'nom' => 'Zongo']);

        $this->actingAs($awa)->get('/dashboard')
            ->assertOk()
            ->assertSee('Kaboré')
            ->assertDontSee('Zongo');

        $this->actingAs($awa)->get(route('cv.pdf', $cvAwa))->assertOk();
        $this->actingAs($awa)->get(route('cv.pdf', $cvIssa))->assertForbidden();
    }

    public function test_un_client_n_accede_ni_aux_clients_ni_a_l_administration(): void
    {
        $client = User::factory()->client()->create();

        $this->actingAs($client)->get('/clients')->assertForbidden();
        $this->actingAs($client)->get('/clients/nouveau')->assertForbidden();
        $this->actingAs($client)->post('/clients', ['nom' => 'X', 'telephone' => '1'])->assertForbidden();
        $this->actingAs($client)->get('/admin/secretariat')->assertForbidden();
    }

    public function test_un_client_ne_voit_pas_les_cv_d_avant_les_comptes(): void
    {
        $cv = new Cv(['prenom' => 'Ancien', 'nom' => 'CV', 'email' => 'a@example.com', 'template' => 'modern']);
        $cv->save();

        $this->actingAs(User::factory()->client()->create())
            ->get(route('cv.pdf', $cv))->assertForbidden();

        $this->actingAs(User::factory()->secretariat()->create())
            ->get(route('cv.pdf', $cv))->assertOk();
    }

    public function test_le_cv_d_un_client_va_toujours_sur_sa_propre_fiche(): void
    {
        $awa = User::factory()->client()->create();
        $issa = User::factory()->client()->create();

        // Même s'il essaie d'envoyer la fiche d'un autre client.
        $this->actingAs($awa)
            ->post('/cv', $this->cvPayload(['client_id' => $issa->client->id]))
            ->assertRedirect();

        $cv = Cv::firstOrFail();
        $this->assertSame($awa->client->id, $cv->client_id);
        $this->assertSame($awa->id, $cv->created_by);
        $this->assertSame(0, $issa->client->cvs()->count());
    }

    public function test_le_secretariat_voit_et_cherche_tous_les_clients(): void
    {
        $agent = User::factory()->secretariat()->create();
        User::factory()->client()->create(['name' => 'Awa Kaboré']);
        Client::create(['nom' => 'Issa Zongo', 'telephone' => '76112233']);

        $this->actingAs($agent)->get('/dashboard')->assertOk()->assertSee('Tableau de bord');

        $this->actingAs($agent)->get('/clients')
            ->assertOk()
            ->assertSee('Awa Kaboré')
            ->assertSee('Issa Zongo');

        $this->actingAs($agent)->get('/clients?q=7611')
            ->assertOk()
            ->assertSee('Issa Zongo')
            ->assertDontSee('Awa Kaboré');
    }

    public function test_le_secretariat_cree_une_fiche_au_comptoir_sans_email(): void
    {
        $agent = User::factory()->secretariat()->create();

        $response = $this->actingAs($agent)->post('/clients', [
            'nom' => 'Issa Zongo',
            'telephone' => '76112233',
        ]);

        $client = Client::where('nom', 'Issa Zongo')->firstOrFail();
        $response->assertRedirect(route('clients.show', $client));
        $this->assertNull($client->email);
        $this->assertNull($client->user_id);
        $this->assertSame($agent->id, $client->created_by);

        $this->actingAs($agent)->post('/clients', ['nom' => 'Sans téléphone'])
            ->assertSessionHasErrors('telephone');
    }

    public function test_le_secretariat_cree_un_cv_pour_un_client_et_voit_tous_les_cv(): void
    {
        $agent = User::factory()->secretariat()->create();
        $client = Client::create(['nom' => 'Issa Zongo', 'telephone' => '76112233']);
        $autre = User::factory()->client()->create();
        $cvAutre = $this->cvFor($autre->client);

        $this->actingAs($agent)->get(route('cv.create', ['client' => $client->id]))
            ->assertOk()
            ->assertSee('Issa Zongo');

        // Sans client choisi, le secrétariat est renvoyé vers la liste.
        $this->actingAs($agent)->get(route('cv.create'))->assertRedirect(route('clients.index'));
        $this->actingAs($agent)->post('/cv', $this->cvPayload())->assertSessionHasErrors('client_id');

        $this->actingAs($agent)
            ->post('/cv', $this->cvPayload(['client_id' => $client->id]))
            ->assertRedirect();

        $cv = $client->cvs()->firstOrFail();
        $this->assertSame($agent->id, $cv->created_by);

        $this->actingAs($agent)->get(route('clients.show', $client))->assertOk()->assertSee('Sawadogo');
        $this->actingAs($agent)->get(route('cv.pdf', $cv))->assertOk();
        $this->actingAs($agent)->get(route('cv.pdf', $cvAutre))->assertOk();
    }

    public function test_le_secretariat_n_accede_pas_a_l_administration(): void
    {
        $agent = User::factory()->secretariat()->create();

        $this->actingAs($agent)->get('/admin/secretariat')->assertForbidden();
        $this->actingAs($agent)->post('/admin/secretariat', [
            'name' => 'X', 'email' => 'x@example.com',
            'password' => 'motdepasse1', 'password_confirmation' => 'motdepasse1',
        ])->assertForbidden();
    }

    public function test_rattacher_une_fiche_du_comptoir_au_compte_du_client(): void
    {
        $agent = User::factory()->secretariat()->create();
        $comptoir = Client::create(['nom' => 'Issa Zongo', 'telephone' => '76112233']);
        $cv = $this->cvFor($comptoir);
        $issa = User::factory()->client()->create(['email' => 'issa@example.com']);

        $this->actingAs($agent)
            ->post(route('clients.attach', $comptoir), ['email' => 'issa@example.com'])
            ->assertRedirect(route('clients.show', $issa->client));

        $this->assertSame($issa->client->id, $cv->fresh()->client_id);
        $this->assertNull(Client::find($comptoir->id));
        $this->assertSame('76112233', $issa->client->fresh()->telephone);

        // Le client voit maintenant ce CV depuis chez lui.
        $this->actingAs($issa)->get(route('cv.pdf', $cv))->assertOk();
    }

    public function test_on_ne_rattache_pas_une_fiche_a_un_compte_du_secretariat(): void
    {
        $agent = User::factory()->secretariat()->create();
        $comptoir = Client::create(['nom' => 'Issa Zongo', 'telephone' => '76112233']);

        $this->actingAs($agent)
            ->post(route('clients.attach', $comptoir), ['email' => $agent->email])
            ->assertSessionHasErrors('email');

        $this->assertNull($comptoir->fresh()->user_id);
    }

    public function test_l_administrateur_gere_les_comptes_du_secretariat(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get('/admin/secretariat')->assertOk();
        $this->actingAs($admin)->get('/clients')->assertOk();

        $this->actingAs($admin)->post('/admin/secretariat', [
            'name' => 'Fatim Traoré',
            'email' => 'fatim@example.com',
            'password' => 'motdepasse1',
            'password_confirmation' => 'motdepasse1',
        ])->assertRedirect(route('admin.staff.index'));

        $agent = User::where('email', 'fatim@example.com')->firstOrFail();
        $this->assertSame(User::ROLE_SECRETARIAT, $agent->role);

        $this->actingAs($admin)->delete(route('admin.staff.destroy', $agent))->assertRedirect();
        $this->assertNull(User::find($agent->id));
    }

    public function test_l_administrateur_ne_supprime_pas_un_client_ni_un_admin_depuis_cette_page(): void
    {
        $admin = User::factory()->admin()->create();
        $client = User::factory()->client()->create();

        $this->actingAs($admin)->delete(route('admin.staff.destroy', $client))->assertForbidden();
        $this->actingAs($admin)->delete(route('admin.staff.destroy', $admin))->assertForbidden();
        $this->assertNotNull(User::find($client->id));
    }
}
