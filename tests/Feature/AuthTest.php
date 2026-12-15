<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_inscription_cree_un_compte_client_avec_sa_fiche(): void
    {
        $response = $this->post('/inscription', [
            'name' => 'Awa Ouédraogo',
            'email' => 'awa@example.com',
            'telephone' => '70000000',
            'password' => 'motdepasse1',
            'password_confirmation' => 'motdepasse1',
        ]);

        $response->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticated();

        $user = User::where('email', 'awa@example.com')->firstOrFail();
        $this->assertSame(User::ROLE_CLIENT, $user->role);
        $this->assertNotNull($user->client);
        $this->assertSame('Awa Ouédraogo', $user->client->nom);
        $this->assertSame('70000000', $user->client->telephone);
    }

    public function test_inscription_ne_permet_pas_de_choisir_son_role(): void
    {
        $this->post('/inscription', [
            'name' => 'Pirate',
            'email' => 'pirate@example.com',
            'role' => 'admin',
            'password' => 'motdepasse1',
            'password_confirmation' => 'motdepasse1',
        ]);

        $this->assertSame(User::ROLE_CLIENT, User::where('email', 'pirate@example.com')->value('role'));
    }

    public function test_connexion_par_email(): void
    {
        $user = User::factory()->client()->create();

        $this->post('/connexion', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);
    }

    public function test_mauvais_mot_de_passe_refuse(): void
    {
        $user = User::factory()->client()->create();

        $this->post('/connexion', ['email' => $user->email, 'password' => 'faux'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_deconnexion(): void
    {
        $this->actingAs(User::factory()->client()->create())
            ->post('/deconnexion')
            ->assertRedirect('/');

        $this->assertGuest();
    }

    public function test_mot_de_passe_oublie_envoie_un_lien_et_permet_de_le_changer(): void
    {
        Notification::fake();
        $user = User::factory()->client()->create();

        $this->post('/mot-de-passe-oublie', ['email' => $user->email])
            ->assertSessionHas('status');

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user) {
            $this->post('/nouveau-mot-de-passe', [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'nouveau-mdp-1',
                'password_confirmation' => 'nouveau-mdp-1',
            ])->assertRedirect(route('login'));

            $this->assertTrue(Hash::check('nouveau-mdp-1', $user->fresh()->password));

            return true;
        });
    }

    public function test_mot_de_passe_oublie_ne_revele_pas_si_le_compte_existe(): void
    {
        Notification::fake();

        $this->post('/mot-de-passe-oublie', ['email' => 'inconnu@example.com'])
            ->assertSessionHas('status')
            ->assertSessionHasNoErrors();

        Notification::assertNothingSent();
    }

    public function test_commande_ecv_admin_cree_le_compte_administrateur(): void
    {
        $this->artisan('ecv:admin', ['--email' => 'mohamed@example.com', '--name' => 'Mohamed'])
            ->expectsQuestion('Mot de passe (8 caractères au moins)', 'motdepasse-admin')
            ->expectsQuestion('Retapez le mot de passe', 'motdepasse-admin')
            ->assertSuccessful();

        $admin = User::where('email', 'mohamed@example.com')->firstOrFail();
        $this->assertTrue($admin->isAdmin());
        $this->assertTrue(Hash::check('motdepasse-admin', $admin->password));
    }

    public function test_commande_ecv_admin_promeut_un_compte_existant(): void
    {
        $user = User::factory()->client()->create(['email' => 'mohamed@example.com']);

        $this->artisan('ecv:admin', ['--email' => 'mohamed@example.com'])
            ->expectsConfirmation('Le compte mohamed@example.com existe déjà (Client). Le passer administrateur ?', 'yes')
            ->assertSuccessful();

        $this->assertTrue($user->fresh()->isAdmin());
    }
}
