<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Cv;
use App\Models\Demande;
use App\Models\Historique;
use App\Models\Memoire;
use App\Models\Modele;
use App\Models\Paiement;
use App\Models\User;
use App\Notifications\DemandeAvancee;
use App\Notifications\NouvelleDemande;
use App\Paiement\Paiements;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Étape 5 : e-mails de suivi, page sur les données personnelles,
 * suppression du compte, menu sur petit écran.
 */
class SuiviEtDonneesTest extends TestCase
{
    use RefreshDatabase;

    private function demande(User $client, string $mode): Demande
    {
        $this->actingAs($client)->post(route('demandes.store'), [
            'type_document' => 'cv',
            'modele_id' => Modele::where('vue', 'modern')->firstOrFail()->id,
            'mode' => $mode,
            'consignes' => 'Mettre en avant la comptabilité',
        ]);

        return Demande::latest('id')->firstOrFail();
    }

    public function test_le_secretariat_est_prevenu_d_une_nouvelle_demande(): void
    {
        Notification::fake();
        $agent = User::factory()->secretariat()->create();
        $admin = User::factory()->admin()->create();
        $client = User::factory()->client()->create();

        $demande = $this->demande($client, Demande::MODE_SECRETARIAT);

        Notification::assertSentTo([$agent, $admin], NouvelleDemande::class, fn ($n) => $n->demande->is($demande));
        Notification::assertNotSentTo($client, NouvelleDemande::class);

        $mail = (new NouvelleDemande($demande))->toMail($agent);
        $this->assertStringContainsString('Nouvelle demande #'.$demande->id, $mail->subject);
        $this->assertSame(route('demandes.show', $demande), $mail->actionUrl);
        $this->assertStringContainsString('comptabilité', implode(' ', $mail->introLines));

        // Une demande faite par le secrétariat pour un client ne le prévient pas lui-même.
        Notification::fake();
        $fiche = Client::create(['nom' => 'Issa Kaboré']);
        $this->actingAs($agent)->post(route('demandes.store'), [
            'type_document' => 'cv', 'modele_id' => Modele::where('vue', 'modern')->firstOrFail()->id,
            'mode' => Demande::MODE_SECRETARIAT, 'client_id' => $fiche->id,
        ]);
        Notification::assertNothingSent();
    }

    public function test_le_client_est_prevenu_quand_son_document_est_a_relire_ou_pret(): void
    {
        $agent = User::factory()->secretariat()->create();
        $client = User::factory()->client()->create();
        $demande = $this->demande($client, Demande::MODE_SECRETARIAT);
        Notification::fake();

        $this->actingAs($agent)->post(route('demandes.status', $demande), ['statut' => Demande::STATUT_EN_COURS]);
        Notification::assertNothingSent();

        $this->actingAs($agent)->post(route('demandes.status', $demande), ['statut' => Demande::STATUT_A_RELIRE, 'commentaire' => 'Voici la première version']);
        Notification::assertSentTo($client, DemandeAvancee::class, function ($n) use ($client) {
            $mail = $n->toMail($client);

            return str_contains($mail->subject, 'prêt à relire') && str_contains(implode(' ', $mail->introLines), 'Voici la première version');
        });

        // Remettre le même état ne renvoie rien.
        Notification::fake();
        $this->actingAs($agent)->post(route('demandes.status', $demande), ['statut' => Demande::STATUT_A_RELIRE]);
        Notification::assertNothingSent();

        // Le client valide : il n'est pas prévenu de son propre geste.
        $this->actingAs($client)->post(route('demandes.status', $demande), ['statut' => Demande::STATUT_TERMINE]);
        Notification::assertNothingSent();

        $this->actingAs($agent)->post(route('demandes.status', $demande), ['statut' => Demande::STATUT_LIVRE]);
        Notification::assertSentTo($client, DemandeAvancee::class, function ($n) use ($client) {
            $mail = $n->toMail($client);

            return str_contains($mail->subject, 'livré') && str_contains(implode(' ', $mail->introLines), 'une fois payé');
        });
    }

    public function test_le_secretariat_est_prevenu_quand_le_client_demande_une_relecture(): void
    {
        $agent = User::factory()->secretariat()->create();
        $client = User::factory()->client()->create();
        $demande = $this->demande($client, Demande::MODE_CLIENT);
        $demande->update(['statut' => Demande::STATUT_EN_COURS]);
        $demande->statut = Demande::STATUT_EN_COURS;
        $demande->save();
        Notification::fake();

        $this->actingAs($client)->post(route('demandes.status', $demande), ['statut' => Demande::STATUT_A_RELIRE]);

        Notification::assertSentTo($agent, DemandeAvancee::class, fn ($n) => str_contains($n->toMail($agent)->subject, 'Relecture demandée'));
        Notification::assertNotSentTo($client, DemandeAvancee::class);
    }

    public function test_un_courrier_en_panne_ne_bloque_pas_la_demande(): void
    {
        User::factory()->secretariat()->create();
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1, 'mail.mailers.smtp.timeout' => 1]);
        $client = User::factory()->client()->create();

        $this->demande($client, Demande::MODE_SECRETARIAT);

        $this->assertSame(1, Demande::count());
    }

    public function test_la_page_donnees_personnelles_est_publique(): void
    {
        $this->get(route('donnees'))->assertOk()->assertSee('Vos données personnelles')->assertSee('Supprimer mon compte');
        $this->get('/')->assertSee(route('donnees'));
    }

    public function test_le_client_supprime_son_compte_et_ses_documents(): void
    {
        Storage::fake('local');
        $client = User::factory()->client()->create();
        $fiche = $client->ownClient();
        $fiche->update(['prenom' => 'Awa', 'adresse' => 'Secteur 15']);

        $demande = $this->demande($client, Demande::MODE_CLIENT);
        $this->actingAs($client)->post('/cv', [
            'demande' => $demande->id, 'modele_id' => $demande->modele_id,
            'prenom' => 'Awa', 'nom' => 'Ouédraogo', 'email' => 'awa@example.com',
        ]);
        $this->actingAs($client)->post(route('memoire.store'), [
            'modele_id' => Modele::ofType(Modele::TYPE_MEMOIRE)->where('vue', 'ujkz')->firstOrFail()->id,
            'titre' => 'Étude', 'auteur' => 'OUÉDRAOGO Awa', 'diplome' => 'Mémoire de Master', 'annee_academique' => '2026-2027',
        ]);
        $memoire = Memoire::firstOrFail();
        Storage::disk('local')->put('memoires/'.$memoire->id.'/image.png', 'x');

        \App\Models\Tarif::create(['type_document' => 'cv', 'mode' => Demande::MODE_CLIENT, 'montant' => 2000]);
        $this->actingAs($client)->post(route('paiements.store', $demande->fresh()), ['moyen' => Paiement::MOYEN_ORANGE, 'telephone' => '70123456']);
        $paiement = Paiement::firstOrFail();
        app(Paiements::class)->appliquer($paiement, \App\Paiement\Resultat::reussi($paiement->reference));

        $this->actingAs($client)->get(route('compte.show'))->assertOk()->assertSee('Supprimer mon compte');

        $this->actingAs($client)->delete(route('compte.destroy'), ['password' => 'mauvais'])
            ->assertSessionHasErrorsIn('suppression', 'password');
        $this->assertNotNull($client->fresh());

        $this->actingAs($client)->delete(route('compte.destroy'), ['password' => 'password'])
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertNull(User::find($client->id));
        $this->assertSame(0, Cv::count());
        $this->assertSame(0, Memoire::count());
        Storage::disk('local')->assertMissing('memoires/'.$memoire->id.'/image.png');

        $fiche->refresh();
        $this->assertSame('Client supprimé', $fiche->nom);
        $this->assertNull($fiche->prenom);
        $this->assertNull($fiche->adresse);
        $this->assertNull($fiche->email);
        $this->assertNull($fiche->user_id);

        // Les paiements restent pour la comptabilité, sans numéro de téléphone.
        $paiement->refresh();
        $this->assertTrue($paiement->estReussi());
        $this->assertNull($paiement->telephone);
        $this->assertNull($demande->fresh()->consignes);
        $this->assertSame(['compte.supprime'], Historique::where('client_id', $fiche->id)->pluck('action')->all());
    }

    public function test_un_compte_du_secretariat_ne_se_supprime_pas_ici(): void
    {
        $agent = User::factory()->secretariat()->create();

        $this->actingAs($agent)->get(route('compte.show'))->assertOk()->assertDontSee('Supprimer mon compte');
        $this->actingAs($agent)->delete(route('compte.destroy'), ['password' => 'password'])->assertForbidden();
        $this->assertNotNull($agent->fresh());
    }

    public function test_le_menu_se_replie_sur_petit_ecran(): void
    {
        $this->actingAs(User::factory()->client()->create())->get(route('dashboard'))->assertOk()
            ->assertSee('<details class="group md:hidden">', false)
            ->assertSee('Mon compte');
    }
}
