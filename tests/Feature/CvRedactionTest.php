<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as RequeteHttp;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Aide à la rédaction du CV : le profil et les tâches, avec ou sans IA.
 */
class CvRedactionTest extends TestCase
{
    use RefreshDatabase;

    private const PARCOURS = [
        'titre' => 'Comptable',
        'experiences' => [
            ['poste' => 'Aide-comptable', 'entreprise' => 'Cabinet Sawadogo', 'periode' => '2023 - 2025', 'description' => 'Saisie des pièces'],
            ['poste' => 'Caissière', 'entreprise' => 'Marina Market', 'periode' => '', 'description' => ''],
        ],
        'educations' => [['diplome' => 'Licence en comptabilité', 'etablissement' => 'Université Joseph Ki-Zerbo', 'dates' => '2022']],
        'skills' => [['nom' => 'SYSCOHADA', 'niveau' => ''], ['nom' => 'Accueil du public', 'niveau' => '']],
    ];

    private function client(): User
    {
        return User::factory()->client()->create();
    }

    private function ia(string $texte, string $fin = 'end_turn'): void
    {
        config(['services.anthropic.key' => 'cle-de-test', 'services.anthropic.model' => 'claude-sonnet-5-5']);
        Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => $texte]], 'stop_reason' => $fin])]);
    }

    public function test_sans_ia_le_profil_est_tire_du_parcours(): void
    {
        config(['services.anthropic.key' => null]);

        $this->actingAs($this->client())->postJson(route('cv.rediger.profil'), self::PARCOURS)
            ->assertOk()
            ->assertJsonPath('source', 'modele')
            ->assertJsonPath('message', 'Voici un profil construit à partir du CV.')
            ->assertJsonPath('texte', 'Comptable, titulaire du diplôme « Licence en comptabilité » (Université Joseph Ki-Zerbo). '
                .'Expérience d\'aide-comptable chez Cabinet Sawadogo (2023 - 2025) et de caissière chez Marina Market. '
                .'Compétences principales : SYSCOHADA et accueil du public.');
    }

    public function test_un_profil_partiel_reste_correct_et_un_cv_vide_est_refuse(): void
    {
        config(['services.anthropic.key' => null]);
        $client = $this->client();

        $this->actingAs($client)->postJson(route('cv.rediger.profil'), ['educations' => [['diplome' => 'BEPC']]])
            ->assertOk()->assertJsonPath('texte', 'Titulaire du diplôme « BEPC ».');

        $this->actingAs($client)->postJson(route('cv.rediger.profil'), ['experiences' => [['poste' => '', 'description' => '']]])
            ->assertStatus(422)->assertJsonPath('message', 'Remplissez d\'abord le métier, une expérience, une formation ou une compétence.');
    }

    public function test_avec_ia_le_profil_est_redige_sans_envoyer_le_nom_ni_les_contacts(): void
    {
        $this->ia("« Comptable formée au SYSCOHADA,\navec une expérience en cabinet. »");

        $this->actingAs($this->client())->postJson(route('cv.rediger.profil'), self::PARCOURS + [
            'civilite' => 'Mme', 'prenom' => 'Zalissa', 'nom' => 'Tiendrébéogo', 'email' => 'zalissa@example.com', 'telephone' => '70998877',
        ])->assertOk()
            ->assertJsonPath('source', 'ia')
            ->assertJsonPath('texte', 'Comptable formée au SYSCOHADA, avec une expérience en cabinet.');

        Http::assertSent(function (RequeteHttp $requete) {
            return str_contains($requete['messages'][0]['content'], 'Cabinet Sawadogo')
                && str_contains($requete['messages'][0]['content'], 'Civilité du candidat : Mme')
                && str_contains($requete['system'], 'N\'invente aucun fait')
                && $requete['output_config'] === ['effort' => 'low']
                && $requete['max_tokens'] >= 4000
                && ! preg_match('/Zalissa|Tiendr|example\.com|70998877/', $requete->body());
        });
    }

    public function test_un_nombre_invente_par_l_ia_est_ecarte(): void
    {
        $this->ia('Comptable avec 10 ans d\'expérience.');

        $reponse = $this->actingAs($this->client())->postJson(route('cv.rediger.profil'), self::PARCOURS)
            ->assertOk()->assertJsonPath('source', 'modele');
        $this->assertStringNotContainsString('10 ans', $reponse->json('texte'));
        $this->assertStringContainsString('absente du CV', $reponse->json('message'));
    }

    public function test_un_texte_coupe_par_l_ia_n_est_pas_garde(): void
    {
        $this->ia('Comptable formée au', 'max_tokens');

        $this->actingAs($this->client())->postJson(route('cv.rediger.profil'), self::PARCOURS)
            ->assertOk()->assertJsonPath('source', 'modele');
    }

    public function test_les_taches_sont_une_par_ligne_avec_ou_sans_ia(): void
    {
        config(['services.anthropic.key' => null]);
        $client = $this->client();

        $this->actingAs($client)->postJson(route('cv.rediger.taches'), [
            'poste' => 'Caissière', 'description' => "- accueil des clients.\n• tenue de la caisse ; inventaire\n\n2) étiquetage\n3 rayons à gérer\nInventaire",
        ])->assertOk()->assertJsonPath('texte', "Accueil des clients\nTenue de la caisse\nInventaire\nÉtiquetage\n3 rayons à gérer");

        $this->actingAs($client)->postJson(route('cv.rediger.taches'), ['poste' => 'Caissière', 'description' => ''])
            ->assertStatus(422)->assertJsonPath('message', 'Notez d\'abord les tâches, même en quelques mots.');

        $this->ia("- Accueil des clients.\n- Tenue de la caisse");
        $this->actingAs($client)->postJson(route('cv.rediger.taches'), ['poste' => 'Caissière', 'description' => 'jaccueil les client et je tien la caisse'])
            ->assertOk()->assertJsonPath('source', 'ia')->assertJsonPath('texte', "Accueil des clients\nTenue de la caisse");
    }

    public function test_les_boutons_sont_sur_le_cv_et_sur_la_fiche_pour_les_personnes_connectees(): void
    {
        $this->postJson(route('cv.rediger.profil'), self::PARCOURS)->assertUnauthorized();

        $client = $this->client();
        $agent = User::factory()->secretariat()->create();
        $this->actingAs($client)->get(route('cv.create'))->assertOk()->assertSee('Proposer un profil')->assertSee('Reformuler les tâches');
        $this->actingAs($client)->get(route('fiche.edit'))->assertOk()->assertSee('Proposer un profil')->assertSee('Reformuler les tâches');
        $this->actingAs($agent)->postJson(route('cv.rediger.profil'), self::PARCOURS)->assertOk();
    }

    public function test_la_page_des_donnees_dit_ce_qui_est_envoye_a_l_ia(): void
    {
        config(['services.anthropic.key' => null]);
        $this->get(route('donnees'))->assertOk()->assertDontSee('Anthropic');
        config(['services.anthropic.key' => 'cle-de-test']);
        $this->get(route('donnees'))->assertOk()->assertSee('Anthropic');
    }
}
