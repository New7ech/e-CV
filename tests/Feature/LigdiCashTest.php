<?php

namespace Tests\Feature;

use App\Models\Demande;
use App\Models\Modele;
use App\Models\Paiement;
use App\Models\Tarif;
use App\Models\User;
use App\Paiement\Paiements;
use App\Paiement\PiloteLigdiCash;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as RequeteHttp;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Pilote LigdiCash, essayé avec des réponses imitées d'après la documentation
 * publique de LigdiCash. Aucun appel ne part vers LigdiCash.
 */
class LigdiCashTest extends TestCase
{
    use RefreshDatabase;

    private const PAGE = 'https://app.ligdicash.com/pay/v01/redirect/checkout-invoice/confirm?token=JETON-FACTURE';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        config([
            'paiement.pilote' => 'ligdicash',
            'paiement.ligdicash.url' => 'https://app.ligdicash.com',
            'paiement.ligdicash.api_key' => 'cle-api',
            'paiement.ligdicash.api_token' => 'jeton-api',
        ]);
        Tarif::updateOrCreate(['type_document' => 'cv', 'mode' => Demande::MODE_CLIENT], ['montant' => 5000]);
    }

    private function demandeCv(User $client): Demande
    {
        $modele = Modele::where('vue', 'modern')->firstOrFail();
        $this->actingAs($client)->post(route('demandes.store'), [
            'type_document' => 'cv', 'modele_id' => $modele->id, 'mode' => Demande::MODE_CLIENT,
        ]);

        return Demande::latest('id')->firstOrFail();
    }

    private function creation(array $reponse = []): array
    {
        return array_merge([
            'response_code' => '00',
            'token' => 'JETON-FACTURE',
            'response_text' => self::PAGE,
            'description' => '',
            'wiki' => '',
        ], $reponse);
    }

    private function confirmation(string $statut, string $reference, int $montant = 5000): array
    {
        return [
            'response_code' => '00',
            'status' => $statut,
            'token' => '',
            'response_text' => '',
            'operator_name' => $statut === 'completed' ? 'ORANGE MONEY BF' : '',
            'customer' => $statut === 'completed' ? '22670123456' : null,
            'montant' => $montant,
            'amount' => $montant,
            'request_id' => $statut === 'completed' ? 'LGD-778899' : '',
            'custom_data' => [
                ['keyof_customdata' => 'transaction_id', 'valueof_customdata' => $reference, 'datecreation_customdata' => '2026-12-18 10:00:00+00'],
                ['keyof_customdata' => 'logfile', 'valueof_customdata' => '202612181000', 'datecreation_customdata' => '2026-12-18 10:00:00+00'],
            ],
        ];
    }

    private function payer(User $client, Demande $demande)
    {
        return $this->actingAs($client)->post(route('paiements.store', $demande), [
            'moyen' => Paiement::MOYEN_MOOV, 'telephone' => '70123456',
        ]);
    }

    public function test_sans_cles_le_paiement_en_ligne_reste_ferme(): void
    {
        config(['paiement.ligdicash.api_key' => null]);
        $client = User::factory()->client()->create();
        $demande = $this->demandeCv($client);

        $this->assertFalse(app(Paiements::class)->enLigneDisponible());
        $this->actingAs($client)->get(route('demandes.show', $demande))->assertOk()
            ->assertSee('Le paiement se fait au comptoir')->assertDontSee('Numéro qui paie');
        $this->payer($client, $demande)->assertSessionHas('erreur');
        $this->assertSame(0, Paiement::count());
    }

    public function test_le_client_est_envoye_sur_la_page_ligdicash_puis_le_paiement_est_confirme(): void
    {
        $client = User::factory()->client()->create();
        $demande = $this->demandeCv($client);
        $reference = null;

        Http::fake([
            'app.ligdicash.com/pay/v01/redirect/checkout-invoice/create' => Http::response($this->creation()),
            'app.ligdicash.com/pay/v01/redirect/checkout-invoice/confirm/*' => function () use (&$reference) {
                return Http::response($this->confirmation('completed', $reference));
            },
        ]);

        $this->payer($client, $demande)->assertRedirect(self::PAGE);

        $paiement = Paiement::firstOrFail();
        $reference = $paiement->reference;
        $this->assertSame('ligdicash', $paiement->pilote);
        $this->assertSame('JETON-FACTURE', $paiement->jeton);
        $this->assertArrayNotHasKey('jeton', $paiement->toArray());

        Http::assertSent(function (RequeteHttp $requete) use ($paiement) {
            if (! str_ends_with($requete->url(), '/checkout-invoice/create')) {
                return false;
            }
            $commande = $requete['commande'];

            return $requete->hasHeader('Apikey', 'cle-api')
                && $requete->hasHeader('Authorization', 'Bearer jeton-api')
                && $commande['invoice']['total_amount'] === 5000
                && $commande['invoice']['devise'] === 'XOF'
                && $commande['invoice']['customer'] === ''
                && $commande['custom_data']['transaction_id'] === $paiement->reference
                && $commande['actions']['return_url'] === route('paiements.retour', $paiement)
                && $commande['actions']['callback_url'] === route('paiements.notification', 'ligdicash');
        });

        // Retour du client : e-CV redemande l'état à LigdiCash.
        $this->actingAs($client)->get(route('paiements.retour', $paiement))
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'Paiement reçu'));

        $paiement->refresh();
        $this->assertSame(Paiement::STATUT_REUSSI, $paiement->statut);
        $this->assertNotNull($paiement->numero_recu);
        $this->assertStringContainsString('LGD-778899', $paiement->reference_externe);
        // Le client avait coché Moov, mais il a payé avec Orange sur la page LigdiCash.
        $this->assertSame(Paiement::MOYEN_ORANGE, $paiement->moyen);
        $this->assertTrue($demande->fresh()->estPayee());

        Http::assertSent(fn (RequeteHttp $r) => str_contains($r->url(), '/checkout-invoice/confirm/?invoiceToken=JETON-FACTURE'));
    }

    public function test_refus_de_ligdicash_a_la_creation(): void
    {
        $client = User::factory()->client()->create();
        $demande = $this->demandeCv($client);
        Http::fake(['*' => Http::response($this->creation(['response_code' => '01', 'token' => '', 'response_text' => 'Echec (Code00)']))]);

        $this->payer($client, $demande)->assertSessionHas('erreur', fn ($m) => str_contains($m, 'a refusé'));
        $this->assertSame(Paiement::STATUT_ECHOUE, Paiement::firstOrFail()->statut);
    }

    public function test_ligdicash_injoignable_a_la_creation(): void
    {
        $client = User::factory()->client()->create();
        $demande = $this->demandeCv($client);
        Http::fake(['*' => fn () => throw new ConnectionException('délai dépassé')]);

        $this->payer($client, $demande)->assertSessionHas('erreur', fn ($m) => str_contains($m, 'ne répond pas'));
        $this->assertSame(Paiement::STATUT_ECHOUE, Paiement::firstOrFail()->statut);
    }

    public function test_l_avis_de_ligdicash_est_reverifie_et_jamais_cru_tel_quel(): void
    {
        $client = User::factory()->client()->create();
        $demande = $this->demandeCv($client);
        $statut = 'pending';
        $reference = null;

        Http::fake([
            '*/checkout-invoice/create' => Http::response($this->creation()),
            '*/checkout-invoice/confirm/*' => function () use (&$statut, &$reference) {
                return Http::response($this->confirmation($statut, $reference));
            },
        ]);
        $this->payer($client, $demande);
        $paiement = Paiement::firstOrFail();
        $reference = $paiement->reference;

        // Un faux avis « completed » : LigdiCash dit encore « pending », rien ne change.
        $avis = [
            'status' => 'completed', 'amount' => 5000, 'token' => '',
            'custom_data' => [['keyof_customdata' => 'transaction_id', 'valueof_customdata' => $reference]],
        ];
        $this->postJson(route('paiements.notification', 'ligdicash'), $avis)->assertOk();
        $this->assertSame(Paiement::STATUT_EN_ATTENTE, $paiement->fresh()->statut);

        // Une référence inconnue est refusée.
        $this->postJson(route('paiements.notification', 'ligdicash'), ['custom_data' => ['transaction_id' => 'ECV-INCONNU']])->assertForbidden();
        $this->postJson(route('paiements.notification', 'ligdicash'), ['custom_data' => ''])->assertForbidden();

        // LigdiCash confirme : l'avis suivant enregistre le paiement, et un second avis ne change plus rien.
        $statut = 'completed';
        $this->postJson(route('paiements.notification', 'ligdicash'), $avis)->assertOk()->assertJson(['statut' => Paiement::STATUT_REUSSI]);
        $recu = $paiement->fresh()->numero_recu;
        $this->assertNotNull($recu);
        $this->postJson(route('paiements.notification', 'ligdicash'), $avis)->assertOk();
        $this->assertSame($recu, $paiement->fresh()->numero_recu);

        // Le pilote de test n'est pas joignable quand LigdiCash est le pilote choisi.
        $this->postJson(route('paiements.notification', 'test'), [])->assertNotFound();
    }

    public function test_paiement_non_abouti_ou_montant_different(): void
    {
        $client = User::factory()->client()->create();
        $demande = $this->demandeCv($client);
        $reponse = 'notcompleted';
        $montant = 5000;
        $reference = null;

        Http::fake([
            '*/checkout-invoice/create' => Http::response($this->creation()),
            '*/checkout-invoice/confirm/*' => function () use (&$reponse, &$montant, &$reference) {
                return Http::response($this->confirmation($reponse, $reference, $montant));
            },
        ]);

        $this->payer($client, $demande);
        $premier = Paiement::latest('id')->firstOrFail();
        $reference = $premier->reference;
        $this->actingAs($client)->get(route('paiements.retour', $premier))->assertSessionHas('erreur');
        $this->assertSame(Paiement::STATUT_ECHOUE, $premier->fresh()->statut);

        $this->payer($client, $demande);
        $second = Paiement::latest('id')->firstOrFail();
        $reference = $second->reference;
        [$reponse, $montant] = ['completed', 100];
        $this->actingAs($client)->get(route('paiements.retour', $second));
        $this->assertSame(Paiement::STATUT_ECHOUE, $second->fresh()->statut);
        $this->assertStringContainsString('différent', $second->fresh()->motif);
        $this->assertFalse($demande->fresh()->estPayee());
    }

    public function test_une_reponse_qui_vise_un_autre_paiement_est_ignoree(): void
    {
        $client = User::factory()->client()->create();
        $demande = $this->demandeCv($client);
        Http::fake([
            '*/checkout-invoice/create' => Http::response($this->creation()),
            '*/checkout-invoice/confirm/*' => Http::response($this->confirmation('completed', 'ECV-AUTRE')),
        ]);

        $this->payer($client, $demande);
        $paiement = Paiement::firstOrFail();
        $this->actingAs($client)->get(route('paiements.retour', $paiement))
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'en attente'));
        $this->assertSame(Paiement::STATUT_EN_ATTENTE, $paiement->fresh()->statut);
    }

    public function test_la_commande_planifiee_rattrape_les_paiements_en_attente(): void
    {
        $client = User::factory()->client()->create();
        $demande = $this->demandeCv($client);
        $reference = null;
        Http::fake([
            '*/checkout-invoice/create' => Http::response($this->creation()),
            '*/checkout-invoice/confirm/*' => function () use (&$reference) {
                return Http::response($this->confirmation('completed', $reference));
            },
        ]);
        $this->payer($client, $demande);
        $paiement = Paiement::firstOrFail();
        $reference = $paiement->reference;

        $this->artisan('paiements:actualiser')->expectsOutput('1 paiement(s) mis à jour.')->assertSuccessful();
        $this->assertSame(Paiement::STATUT_REUSSI, $paiement->fresh()->statut);
    }

    public function test_lecture_de_custom_data_sous_ses_differentes_formes(): void
    {
        $this->assertSame('ECV-1', PiloteLigdiCash::transactionId(['transaction_id' => 'ECV-1']));
        $this->assertSame('ECV-2', PiloteLigdiCash::transactionId([['keyof_customdata' => 'logfile', 'valueof_customdata' => 'x'], ['keyof_customdata' => 'transaction_id', 'valueof_customdata' => 'ECV-2']]));
        $this->assertSame('ECV-3', PiloteLigdiCash::transactionId('{"transaction_id":"ECV-3"}'));
        $this->assertNull(PiloteLigdiCash::transactionId([]));
        $this->assertNull(PiloteLigdiCash::transactionId(''));
        $this->assertNull(PiloteLigdiCash::transactionId(null));
        $this->assertSame(Paiement::MOYEN_MOOV, PiloteLigdiCash::moyenDe('MOOV AFRICA BF'));
        $this->assertNull(PiloteLigdiCash::moyenDe('VISA'));
    }
}
