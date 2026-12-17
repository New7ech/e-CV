<?php

namespace Tests\Feature;

use App\Models\Cv;
use App\Models\Demande;
use App\Models\Historique;
use App\Models\Memoire;
use App\Models\Modele;
use App\Models\Paiement;
use App\Models\Tarif;
use App\Models\User;
use App\Paiement\Paiements;
use App\Paiement\PiloteTest;
use App\Support\Filigrane;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Étape 5 : tarifs, paiement au comptoir et en ligne (pilote de test),
 * aperçu « non payé » avant paiement, reçu.
 */
class PaiementTest extends TestCase
{
    use RefreshDatabase;

    private function demandeCv(User $client, string $mode = Demande::MODE_CLIENT): Demande
    {
        $modele = Modele::where('vue', 'modern')->firstOrFail();
        $this->actingAs($client)->post(route('demandes.store'), [
            'type_document' => 'cv', 'modele_id' => $modele->id, 'mode' => $mode,
        ]);
        $demande = Demande::latest('id')->firstOrFail();
        $this->actingAs($client)->post('/cv', [
            'demande' => $demande->id, 'modele_id' => $modele->id,
            'prenom' => 'Awa', 'nom' => 'Ouédraogo', 'email' => 'awa@example.com',
        ]);

        return $demande->fresh();
    }

    private function memoireDe(User $client): Memoire
    {
        $this->actingAs($client)->post(route('memoire.store'), [
            'modele_id' => Modele::ofType(Modele::TYPE_MEMOIRE)->where('vue', 'ujkz')->firstOrFail()->id,
            'titre' => 'Étude', 'auteur' => 'KABORÉ Issa', 'diplome' => 'Mémoire de Master', 'annee_academique' => '2026-2027',
        ])->assertSessionHasNoErrors();

        return Memoire::latest('id')->firstOrFail();
    }

    private function tarifCv(?int $montant = 5000): void
    {
        Tarif::updateOrCreate(['type_document' => 'cv', 'mode' => Demande::MODE_CLIENT], ['montant' => $montant]);
    }

    private function texteDuPdf(TestResponse $response): ?string
    {
        if (! trim((string) shell_exec('command -v pdftotext'))) {
            return null;
        }
        $fichier = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($fichier, $response->getContent());
        $texte = shell_exec('pdftotext '.escapeshellarg($fichier).' - 2>/dev/null');
        @unlink($fichier);

        return (string) $texte;
    }

    public function test_l_administrateur_fixe_les_tarifs(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('admin.tarifs.index'))->assertOk()->assertSee('Le secrétariat rédige');
        $this->actingAs($admin)->put(route('admin.tarifs.update'), ['tarifs' => [
            'cv' => ['client' => '2500', 'secretariat' => '5000'],
            'memoire' => ['client' => '0', 'secretariat' => ''],
        ]])->assertRedirect(route('admin.tarifs.index'));

        $this->assertSame(2500, Tarif::montantPour('cv', 'client'));
        $this->assertSame(5000, Tarif::montantPour('cv', 'secretariat'));
        $this->assertSame(0, Tarif::montantPour('memoire', 'client'));
        $this->assertNull(Tarif::montantPour('memoire', 'secretariat'));
        $this->assertTrue(Historique::where('action', 'tarifs.modifies')->exists());

        $this->actingAs($admin)->put(route('admin.tarifs.update'), ['tarifs' => ['cv' => ['client' => '-3']]])
            ->assertSessionHasErrors('tarifs.cv.client');

        $agent = User::factory()->secretariat()->create();
        $this->actingAs($agent)->get(route('admin.tarifs.index'))->assertForbidden();
        $this->actingAs($agent)->put(route('admin.tarifs.update'), ['tarifs' => []])->assertForbidden();
    }

    public function test_avant_paiement_le_client_voit_un_apercu_marque_non_paye(): void
    {
        $this->tarifCv();
        $client = User::factory()->client()->create();
        $cv = $this->demandeCv($client)->cv;

        $apercu = $this->actingAs($client)->get(route('cv.pdf', $cv))->assertOk();
        $this->assertStringContainsString('cv-apercu.pdf', $apercu->headers->get('content-disposition'));
        if (($texte = $this->texteDuPdf($apercu)) !== null) {
            // pdftotext découpe le texte en biais lettre par lettre : on cherche le bandeau.
            $this->assertStringContainsString('disponible une fois payé', $texte);
            $this->assertStringContainsString('AWA', mb_strtoupper($texte));
        }

        // Le secrétariat voit toujours le document complet.
        $complet = $this->actingAs(User::factory()->secretariat()->create())->get(route('cv.pdf', $cv))->assertOk();
        $this->assertStringContainsString('cv.pdf', $complet->headers->get('content-disposition'));
        $this->assertStringNotContainsString('apercu', $complet->headers->get('content-disposition'));
        if (($texte = $this->texteDuPdf($complet)) !== null) {
            $this->assertStringNotContainsString('disponible une fois payé', $texte);
        }

        $this->actingAs($client)->get(route('dashboard'))->assertOk()->assertSee('Aperçu PDF')->assertSee('Payer');
    }

    public function test_paiement_en_ligne_reussi_avec_le_pilote_de_test(): void
    {
        $this->tarifCv(5000);
        $client = User::factory()->client()->create();
        $demande = $this->demandeCv($client);

        $this->actingAs($client)->get(route('demandes.show', $demande))->assertOk()
            ->assertSee('5 000 FCFA')->assertSee('Orange Money')->assertSee('Moov Money');

        $response = $this->actingAs($client)->post(route('paiements.store', $demande), [
            'moyen' => Paiement::MOYEN_ORANGE, 'telephone' => '70 12 34 56',
        ]);
        $paiement = Paiement::firstOrFail();
        $response->assertRedirect(route('paiements.simulation', $paiement));
        $this->assertSame(Paiement::STATUT_EN_ATTENTE, $paiement->statut);
        $this->assertSame('22670123456', $paiement->telephone);
        $this->assertSame(5000, $paiement->montant);
        $this->assertSame('test', $paiement->pilote);
        $this->assertFalse($demande->fresh()->estPayee());

        $this->actingAs($client)->get(route('paiements.simulation', $paiement))->assertOk()->assertSee('aucun argent ne circule');
        $this->actingAs($client)->post(route('paiements.simuler', $paiement), ['resultat' => 'reussi'])
            ->assertRedirect(route('paiements.retour', $paiement));
        $this->actingAs($client)->get(route('paiements.retour', $paiement))
            ->assertRedirect(route('demandes.show', $demande).'#paiement')
            ->assertSessionHas('status');

        $paiement->refresh();
        $this->assertTrue($paiement->estReussi());
        $this->assertMatchesRegularExpression('/^R-\d{4}-\d{5}$/', $paiement->numero_recu);
        $this->assertTrue($demande->fresh()->estPayee());
        $this->assertTrue(Historique::where('action', 'paiement.reussi')->exists());

        // Le document complet, et plus d'aperçu.
        $complet = $this->actingAs($client)->get(route('cv.pdf', $demande->cv))->assertOk();
        $this->assertStringNotContainsString('apercu', $complet->headers->get('content-disposition'));

        // Le reçu, pour le client et le secrétariat, pas pour un autre client.
        $recu = $this->actingAs($client)->get(route('paiements.recu', $paiement))->assertOk();
        $this->assertSame('application/pdf', $recu->headers->get('content-type'));
        if (($texte = $this->texteDuPdf($recu)) !== null) {
            $this->assertStringContainsString($paiement->numero_recu, $texte);
            $this->assertStringContainsString('5 000 FCFA', $texte);
            $this->assertStringContainsString('Orange Money', $texte);
        }
        $this->actingAs(User::factory()->client()->create())->get(route('paiements.recu', $paiement))->assertForbidden();

        // La page de test ne sert plus une fois le paiement traité.
        $this->actingAs($client)->post(route('paiements.simuler', $paiement), ['resultat' => 'echoue'])->assertStatus(410);
        $this->assertTrue($paiement->fresh()->estReussi());

        // Payer une deuxième fois n'est pas possible.
        $this->actingAs($client)->post(route('paiements.store', $demande), ['moyen' => Paiement::MOYEN_MOOV, 'telephone' => '76000000'])
            ->assertRedirect(route('demandes.show', $demande));
        $this->assertSame(1, Paiement::count());
    }

    public function test_paiement_en_ligne_echoue(): void
    {
        $this->tarifCv();
        $client = User::factory()->client()->create();
        $demande = $this->demandeCv($client);

        $this->actingAs($client)->post(route('paiements.store', $demande), ['moyen' => Paiement::MOYEN_MOOV, 'telephone' => '+226 76 00 00 00']);
        $paiement = Paiement::firstOrFail();
        $this->actingAs($client)->post(route('paiements.simuler', $paiement), ['resultat' => 'echoue']);
        $this->actingAs($client)->get(route('paiements.retour', $paiement))->assertSessionHas('erreur');

        $this->assertSame(Paiement::STATUT_ECHOUE, $paiement->fresh()->statut);
        $this->assertFalse($demande->fresh()->estPayee());
        $this->actingAs($client)->get(route('paiements.recu', $paiement))->assertNotFound();
    }

    public function test_le_paiement_en_ligne_demande_un_numero_et_un_prix(): void
    {
        $client = User::factory()->client()->create();
        $demande = $this->demandeCv($client);

        // Prix pas encore fixé : le client paie au comptoir.
        $this->actingAs($client)->get(route('demandes.show', $demande))->assertSee('à fixer')->assertSee('au comptoir de Techné')
            ->assertDontSee('Numéro qui paie');
        $this->actingAs($client)->post(route('paiements.store', $demande), ['moyen' => Paiement::MOYEN_ORANGE, 'telephone' => '70123456'])
            ->assertSessionHas('erreur');
        $this->assertSame(0, Paiement::count());

        $this->tarifCv();
        $this->actingAs($client)->post(route('paiements.store', $demande), ['moyen' => Paiement::MOYEN_ORANGE, 'telephone' => '1234'])
            ->assertSessionHasErrors('telephone');
        $this->actingAs($client)->post(route('paiements.store', $demande), ['moyen' => 'wave', 'telephone' => '70123456'])
            ->assertSessionHasErrors('moyen');

        // Le secrétariat ne paie pas en ligne à la place du client, un autre client non plus.
        $this->actingAs(User::factory()->secretariat()->create())->post(route('paiements.store', $demande), ['moyen' => Paiement::MOYEN_ORANGE, 'telephone' => '70123456'])->assertForbidden();
        $this->actingAs(User::factory()->client()->create())->post(route('paiements.store', $demande), ['moyen' => Paiement::MOYEN_ORANGE, 'telephone' => '70123456'])->assertForbidden();
    }

    public function test_le_pilote_de_test_ne_marche_pas_en_production(): void
    {
        $this->tarifCv();
        $client = User::factory()->client()->create();
        $demande = $this->demandeCv($client);
        $this->actingAs($client)->post(route('paiements.store', $demande), ['moyen' => Paiement::MOYEN_ORANGE, 'telephone' => '70123456']);
        $paiement = Paiement::firstOrFail();

        $this->app['env'] = 'production';

        $this->assertFalse(app(Paiements::class)->enLigneDisponible());
        $this->actingAs($client)->get(route('paiements.simulation', $paiement))->assertNotFound();
        // Hors environnement de test, le jeton CSRF serait exigé : on le laisse de côté ici.
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->actingAs($client)->post(route('paiements.store', $demande), ['moyen' => Paiement::MOYEN_ORANGE, 'telephone' => '70123456'])
            ->assertSessionHas('erreur');
        $this->assertSame(1, Paiement::count());
    }

    public function test_le_secretariat_encaisse_au_comptoir_et_l_administrateur_peut_annuler(): void
    {
        $client = User::factory()->client()->create();
        $demande = $this->demandeCv($client);
        $agent = User::factory()->secretariat()->create();

        $this->actingAs($client)->post(route('paiements.comptoir', $demande), ['montant' => 3000])->assertForbidden();

        $this->actingAs($agent)->get(route('demandes.show', $demande))->assertSee('Encaisser au comptoir');
        $this->actingAs($agent)->post(route('paiements.comptoir', $demande), ['montant' => 3000, 'reference_externe' => 'Ticket 42'])
            ->assertSessionHas('status');

        $paiement = Paiement::firstOrFail();
        $this->assertTrue($paiement->estReussi());
        $this->assertSame(Paiement::MOYEN_COMPTOIR, $paiement->moyen);
        $this->assertSame($agent->id, $paiement->encaisse_par);
        $this->assertTrue($demande->fresh()->estPayee());
        $this->actingAs($client)->get(route('demandes.show', $demande))->assertSee('Payé : 3 000 FCFA')->assertSee($paiement->numero_recu);

        // Le secrétariat n'annule pas, l'administrateur oui, avec un motif.
        $this->actingAs($agent)->post(route('paiements.annuler', $paiement), ['motif' => 'erreur'])->assertForbidden();
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post(route('paiements.annuler', $paiement), [])->assertSessionHasErrors('motif');
        $this->actingAs($admin)->post(route('paiements.annuler', $paiement), ['motif' => 'Mauvaise demande'])->assertSessionHas('status');

        $this->assertSame(Paiement::STATUT_ANNULE, $paiement->fresh()->statut);
        $this->assertFalse($demande->fresh()->estPayee());
        $this->assertTrue(Historique::where('action', 'paiement.annule')->exists());
        $this->actingAs($client)->get(route('paiements.recu', $paiement))->assertOk();
    }

    public function test_avis_signe_du_service_de_paiement(): void
    {
        $this->tarifCv(5000);
        $client = User::factory()->client()->create();
        $demande = $this->demandeCv($client);
        $this->actingAs($client)->post(route('paiements.store', $demande), ['moyen' => Paiement::MOYEN_ORANGE, 'telephone' => '70123456']);
        $paiement = Paiement::firstOrFail();
        auth()->logout();

        $url = route('paiements.notification', 'test');
        $this->post($url, ['reference' => $paiement->reference, 'statut' => 'reussi', 'signature' => 'faux'])->assertForbidden();
        $this->post(route('paiements.notification', 'autre'), ['reference' => $paiement->reference])->assertNotFound();

        // Un montant différent fait échouer le paiement.
        $autre = $this->demandeCv(User::factory()->client()->create());
        $this->actingAs($autre->client->user)->post(route('paiements.store', $autre), ['moyen' => Paiement::MOYEN_ORANGE, 'telephone' => '70123456']);
        $paiementAutre = Paiement::where('demande_id', $autre->id)->firstOrFail();
        auth()->logout();
        $this->post($url, ['reference' => $paiementAutre->reference, 'statut' => 'reussi', 'montant' => 100,
            'signature' => PiloteTest::signature($paiementAutre->reference, 'reussi')])->assertOk();
        $this->assertSame(Paiement::STATUT_ECHOUE, $paiementAutre->fresh()->statut);

        $this->post($url, ['reference' => $paiement->reference, 'statut' => 'reussi', 'montant' => 5000,
            'signature' => PiloteTest::signature($paiement->reference, 'reussi')])->assertOk()->assertJson(['statut' => 'reussi']);
        $this->assertTrue($demande->fresh()->estPayee());

        // Un second avis contraire ne change plus rien.
        $this->post($url, ['reference' => $paiement->reference, 'statut' => 'echoue',
            'signature' => PiloteTest::signature($paiement->reference, 'echoue')])->assertOk();
        $this->assertTrue($paiement->fresh()->estReussi());
    }

    public function test_un_document_fait_sans_demande_se_paie_aussi(): void
    {
        $client = User::factory()->client()->create();
        $modele = Modele::where('vue', 'modern')->firstOrFail();
        $this->actingAs($client)->post('/cv', ['modele_id' => $modele->id, 'prenom' => 'Issa', 'nom' => 'Kaboré', 'email' => 'issa@example.com']);
        $cv = Cv::firstOrFail();
        $this->assertNull($cv->demande);

        $this->actingAs(User::factory()->client()->create())->post(route('paiements.document', ['type' => 'cv', 'id' => $cv->id]))->assertForbidden();

        $response = $this->actingAs($client)->post(route('paiements.document', ['type' => 'cv', 'id' => $cv->id]));
        $demande = $cv->fresh()->demande;
        $this->assertNotNull($demande);
        $response->assertRedirect(route('demandes.show', $demande).'#paiement');
        $this->assertSame(Demande::MODE_CLIENT, $demande->mode);
        $this->assertSame(Demande::STATUT_EN_COURS, $demande->statut);
        $this->assertSame($client->client->id, $demande->client_id);

        // Un deuxième clic reprend la même demande.
        $this->actingAs($client)->post(route('paiements.document', ['type' => 'cv', 'id' => $cv->id]));
        $this->assertSame(1, Demande::count());
    }

    public function test_memoire_word_reserve_au_document_paye_et_tarif_gratuit(): void
    {
        $client = User::factory()->client()->create();
        $memoire = $this->memoireDe($client);
        $demande = Demande::pourDocument($memoire, $client);

        $this->actingAs($client)->from(route('demandes.show', $demande))->get(route('memoire.word', $memoire))
            ->assertRedirect(route('demandes.show', $demande))->assertSessionHas('erreur');

        Tarif::create(['type_document' => 'memoire', 'mode' => Demande::MODE_CLIENT, 'montant' => 0]);
        $this->assertTrue($demande->fresh()->estPayee());
        $this->actingAs($client)->get(route('memoire.word', $memoire))->assertOk();
        $this->actingAs($client)->get(route('demandes.show', $demande))->assertSee('Ce document est gratuit');
    }

    public function test_l_apercu_du_memoire_porte_la_mention_en_tete_de_page(): void
    {
        $memoire = $this->memoireDe(User::factory()->client()->create());

        $avec = (new \App\Support\MemoireWord($memoire->load('modele'), apercu: true))->saveTemporary();
        $sans = (new \App\Support\MemoireWord($memoire, apercu: false))->saveTemporary();

        $entetes = fn (string $chemin) => collect(range(0, ($zip = new \ZipArchive)->open($chemin) === true ? $zip->numFiles - 1 : -1))
            ->map(fn ($i) => $zip->getNameIndex($i))
            ->filter(fn ($nom) => str_starts_with($nom, 'word/header'))
            ->map(fn ($nom) => $zip->getFromName($nom))
            ->implode('');

        $this->assertStringContainsString(Filigrane::TEXTE, $entetes($avec));
        $this->assertStringNotContainsString(Filigrane::TEXTE, $entetes($sans));
        @unlink($avec);
        @unlink($sans);
    }
}
