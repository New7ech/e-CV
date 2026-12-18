<?php

namespace Tests\Feature;

use App\Models\Cv;
use App\Models\Lettre;
use App\Models\Modele;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as RequeteHttp;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * La lettre est rédigée à partir du CV, du poste et de l'offre :
 * par l'IA quand elle est configurée, sinon par un brouillon sans trou.
 */
class LettreRedactionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Le CV est saisi par le client lui-même ; le secrétariat ($agent) rédige ensuite la lettre.
     */
    private function cvComplet(User $agent): Cv
    {
        $this->actingAs(User::factory()->client()->create())->post('/cv', [
            'prenom' => 'Mahamadi',
            'nom' => 'Sinaré',
            'email' => 'mahamadi@example.com',
            'telephone' => '56000000',
            'titre' => 'Comptable',
            'template' => 'marine',
            'experiences' => [['poste' => 'Aide-comptable', 'entreprise' => 'Cabinet Sawadogo', 'periode' => '2023 - 2025', 'description' => "Saisie des pièces comptables\nDéclarations de TVA"]],
            'educations' => [['diplome' => 'Licence en comptabilité', 'etablissement' => 'Université Joseph Ki-Zerbo', 'dates' => '2022']],
            'skills' => [['nom' => 'SYSCOHADA', 'niveau' => ''], ['nom' => 'Sage Comptabilité', 'niveau' => ''], ['nom' => 'Excel', 'niveau' => '']],
        ]);

        return Cv::latest('id')->firstOrFail();
    }

    public function test_sans_ia_le_brouillon_reprend_le_cv_sans_aucun_trou(): void
    {
        config(['services.anthropic.key' => null]);
        $agent = User::factory()->secretariat()->create();
        $cv = $this->cvComplet($agent);

        $reponse = $this->actingAs($agent)->postJson(route('letter.rediger'), [
            'client_id' => $cv->client_id,
            'cv_id' => $cv->id,
            'poste' => 'Réceptionniste',
            'entreprise' => 'SDG PIS',
            'destinataire' => 'Monsieur le Directeur Général',
        ])->assertOk()->assertJsonPath('source', 'modele');

        $corps = $reponse->json('corps');
        $this->assertStringStartsWith('Monsieur le Directeur Général,', $corps);
        $this->assertStringContainsString('poste de réceptionniste au sein de SDG PIS', $corps);
        $this->assertStringContainsString('Licence en comptabilité', $corps);
        $this->assertStringContainsString('expérience d\'aide-comptable chez Cabinet Sawadogo (2023 - 2025)', $corps);
        $this->assertStringContainsString('SYSCOHADA', $corps);
        $this->assertStringContainsString('je vous prie d\'agréer, Monsieur le Directeur Général,', $corps);
        $this->assertDoesNotMatchRegularExpression('/\[[^\]]+\]/', $corps);
    }

    public function test_avec_ia_la_lettre_vient_de_l_api_avec_le_cv_et_l_offre(): void
    {
        config(['services.anthropic.key' => 'cle-de-test', 'services.anthropic.model' => 'claude-sonnet-5-5']);
        Http::fake([
            'api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => "Madame, Monsieur,\n\nObjet : à retirer\n\nTexte rédigé."]]]),
        ]);
        $agent = User::factory()->secretariat()->create();
        $cv = $this->cvComplet($agent);

        $this->actingAs($agent)->postJson(route('letter.rediger'), [
            'client_id' => $cv->client_id,
            'cv_id' => $cv->id,
            'poste' => 'Comptable',
            'entreprise' => 'Banque du Faso',
            'offre' => 'Maîtrise du SYSCOHADA exigée.',
        ])->assertOk()
            ->assertJsonPath('source', 'ia')
            ->assertJsonPath('corps', "Madame, Monsieur,\n\nTexte rédigé.");

        Http::assertSent(function (RequeteHttp $requete) {
            $consigne = $requete['messages'][0]['content'];

            return $requete->hasHeader('x-api-key', 'cle-de-test')
                && $requete['model'] === 'claude-sonnet-5-5'
                && str_contains($consigne, 'Cabinet Sawadogo')
                && str_contains($consigne, 'Maîtrise du SYSCOHADA exigée.')
                && str_contains($requete['system'], 'N\'invente aucun fait');
        });
    }

    public function test_si_l_ia_echoue_on_garde_un_brouillon_et_un_message(): void
    {
        config(['services.anthropic.key' => 'cle-de-test']);
        Http::fake(['api.anthropic.com/*' => Http::response(['error' => 'panne'], 500)]);
        $agent = User::factory()->secretariat()->create();
        $cv = $this->cvComplet($agent);

        $this->actingAs($agent)->postJson(route('letter.rediger'), [
            'client_id' => $cv->client_id, 'cv_id' => $cv->id, 'poste' => 'Comptable', 'entreprise' => 'Banque du Faso',
        ])->assertOk()->assertJsonPath('source', 'modele')->assertJsonFragment(['message' => 'Le service d\'IA n\'a pas répondu correctement. Réessayez dans un instant. Voici un brouillon construit à partir du CV : relisez-le et complétez-le.']);
    }

    public function test_un_client_ne_redige_pas_pour_la_fiche_d_un_autre(): void
    {
        $agent = User::factory()->secretariat()->create();
        $cv = $this->cvComplet($agent);
        $client = User::factory()->client()->create();

        $this->actingAs($client)->postJson(route('letter.rediger'), [
            'client_id' => $cv->client_id, 'cv_id' => $cv->id, 'poste' => 'Comptable', 'entreprise' => 'Banque du Faso',
        ])->assertForbidden();
    }

    public function test_une_lettre_avec_un_passage_entre_crochets_est_refusee(): void
    {
        $agent = User::factory()->secretariat()->create();
        $cv = $this->cvComplet($agent);

        $this->actingAs($agent)->post(route('letter.store'), [
            'client_id' => $cv->client_id,
            'modele_id' => Modele::where('type_document', 'lettre')->value('id'),
            'nom_complet' => 'Mahamadi Sinaré',
            'entreprise' => 'SDG PIS',
            'poste' => 'Réceptionniste',
            'corps' => "Madame, Monsieur,\n\nJe postule au poste de [Poste visé].",
        ])->assertSessionHasErrors('corps');

        $this->assertSame(0, Lettre::count());
    }

    public function test_la_lettre_garde_l_offre_et_sort_en_pdf(): void
    {
        $agent = User::factory()->secretariat()->create();
        $cv = $this->cvComplet($agent);

        $this->actingAs($agent)->post(route('letter.store'), [
            'client_id' => $cv->client_id,
            'cv_id' => $cv->id,
            'modele_id' => Modele::where('type_document', 'lettre')->value('id'),
            'nom_complet' => 'Mahamadi Sinaré',
            'ville' => 'OUAGADOUGOU',
            'entreprise' => 'SDG PIS',
            'destinataire' => 'Monsieur le Directeur Général',
            'poste' => 'Réceptionniste',
            'offre' => 'Accueil, standard, bonne présentation.',
            'corps' => "Monsieur le Directeur Général,\n\nPremier paragraphe.\n\nSecond paragraphe.",
        ]);

        $lettre = Lettre::firstOrFail();
        $this->assertSame('Accueil, standard, bonne présentation.', $lettre->offre);

        $pdf = $this->actingAs($agent)->get(route('letter.pdf', $lettre));
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }
}
