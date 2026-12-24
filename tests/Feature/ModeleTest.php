<?php

namespace Tests\Feature;

use App\Models\Cv;
use App\Models\Modele;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Galerie de modèles et gestion de la liste par l'administrateur.
 */
class ModeleTest extends TestCase
{
    use RefreshDatabase;

    public function test_les_modeles_de_depart_sont_en_base(): void
    {
        $this->assertSame(['classic', 'modern', 'minimalist', 'creative', 'rouge', 'marine', 'reglable', 'reglable', 'reglable'], Modele::ofType('cv')->ordered()->pluck('vue')->all());
        $this->assertSame(['classique', 'administrative', 'moderne', 'marine', 'rouge', 'reglable'], Modele::ofType('lettre')->ordered()->pluck('vue')->all());
    }

    public function test_l_accueil_et_la_galerie_montrent_les_quatre_modeles_de_cv(): void
    {
        $this->get('/')->assertOk()->assertSee('Créatif')->assertSee('Minimaliste')->assertSee('images/modeles/cv-creative.png');

        $this->get(route('modeles.index'))->assertOk()
            ->assertSee('Classique')->assertSee('Moderne')->assertSee('Minimaliste')->assertSee('Créatif');

        $this->get(route('modeles.index', ['type' => 'lettre']))->assertOk()->assertSee('Lettre classique');
    }

    public function test_un_modele_inactif_n_est_plus_propose(): void
    {
        Modele::where('vue', 'creative')->update(['actif' => false]);

        $this->get(route('modeles.index'))->assertOk()->assertDontSee('Créatif');

        $this->actingAs(User::factory()->client()->create())
            ->post('/cv', ['prenom' => 'A', 'nom' => 'B', 'email' => 'a@example.com', 'template' => 'creative'])
            ->assertSessionHasErrors('template');
        $this->assertSame(0, Cv::count());
    }

    public function test_l_administrateur_ajoute_un_modele_avec_apercu(): void
    {
        Storage::fake('public');
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('admin.modeles.create'))->assertOk();

        $this->actingAs($admin)->post(route('admin.modeles.store'), [
            'nom' => 'Moderne bleu',
            'type_document' => 'cv',
            'vue' => 'modern',
            'description' => 'Variante pour les banques',
            'apercu' => UploadedFile::fake()->image('apercu.png', 400, 560),
            'actif' => '1',
            'ordre' => 5,
        ])->assertRedirect(route('admin.modeles.index'));

        $modele = Modele::where('nom', 'Moderne bleu')->firstOrFail();
        $this->assertTrue($modele->actif);
        Storage::disk('public')->assertExists($modele->apercu);

        $this->get(route('modeles.index'))->assertSee('Moderne bleu');
    }

    public function test_la_mise_en_page_doit_exister(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('admin.modeles.store'), [
            'nom' => 'Inventé',
            'type_document' => 'cv',
            'vue' => '../../etc/passwd',
            'actif' => '1',
        ])->assertSessionHasErrors('vue');

        $this->actingAs($admin)->post(route('admin.modeles.store'), [
            'nom' => 'Mauvais type',
            'type_document' => 'lettre',
            'vue' => 'modern',
            'actif' => '1',
        ])->assertSessionHasErrors('vue');

        $this->assertSame(0, Modele::whereIn('nom', ['Inventé', 'Mauvais type'])->count());
    }

    public function test_l_administrateur_desactive_un_modele(): void
    {
        $admin = User::factory()->admin()->create();
        $modele = Modele::where('vue', 'minimalist')->firstOrFail();

        $this->actingAs($admin)->put(route('admin.modeles.update', $modele), [
            'nom' => 'Minimaliste',
            'type_document' => 'cv',
            'vue' => 'minimalist',
            'actif' => '0',
        ])->assertRedirect(route('admin.modeles.index'));

        $this->assertFalse($modele->fresh()->actif);
    }

    public function test_un_modele_utilise_ne_se_supprime_pas(): void
    {
        $admin = User::factory()->admin()->create();
        $client = User::factory()->client()->create();
        $modele = Modele::where('vue', 'classic')->firstOrFail();

        $this->actingAs($client)->post('/cv', ['prenom' => 'A', 'nom' => 'B', 'email' => 'a@example.com', 'modele_id' => $modele->id]);

        $this->actingAs($admin)->delete(route('admin.modeles.destroy', $modele))->assertSessionHasErrors('modele');
        $this->assertNotNull($modele->fresh());

        $libre = Modele::where('vue', 'creative')->firstOrFail();
        $this->actingAs($admin)->delete(route('admin.modeles.destroy', $libre))->assertRedirect(route('admin.modeles.index'));
        $this->assertNull($libre->fresh());
    }

    public function test_seul_l_administrateur_gere_les_modeles(): void
    {
        foreach ([User::factory()->client()->create(), User::factory()->secretariat()->create()] as $user) {
            $this->actingAs($user)->get(route('admin.modeles.index'))->assertForbidden();
            $this->actingAs($user)->post(route('admin.modeles.store'), ['nom' => 'X', 'type_document' => 'cv', 'vue' => 'modern'])->assertForbidden();
        }
    }
}
