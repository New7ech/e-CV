<?php

namespace Tests\Feature;

use App\Models\Cv;
use App\Models\Demande;
use App\Models\Historique;
use App\Models\Modele;
use App\Models\Paiement;
use App\Models\Tarif;
use App\Models\User;
use App\Support\CvTheme;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Défauts trouvés en relisant tout le projet : chacun a son test.
 */
class RevueProjetTest extends TestCase
{
    use RefreshDatabase;

    private function creerCv(User $client, array $plus = []): Cv
    {
        $this->actingAs($client)->post('/cv', $plus + [
            'prenom' => 'Awa', 'nom' => 'Ouédraogo', 'email' => 'awa@example.com', 'template' => 'classic',
        ])->assertSessionHasNoErrors();

        return Cv::latest('id')->firstOrFail();
    }

    /** Une photo de téléphone : 40 × 20, rouge à gauche, bleue à droite, à tourner d'un quart de tour. */
    private function photoTournee(): UploadedFile
    {
        $img = imagecreatetruecolor(40, 20);
        imagefilledrectangle($img, 0, 0, 19, 19, imagecolorallocate($img, 255, 0, 0));
        imagefilledrectangle($img, 20, 0, 39, 19, imagecolorallocate($img, 0, 0, 255));
        ob_start();
        imagejpeg($img, null, 100);
        $jpeg = ob_get_clean();
        $exif = "Exif\0\0".'MM'.pack('nNn', 42, 8, 1).pack('nnNnn', 0x0112, 3, 1, 6, 0).pack('N', 0);
        $jpeg = substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);

        return UploadedFile::fake()->createWithContent('photo.jpg', $jpeg);
    }

    public function test_supprimer_son_compte_efface_aussi_la_photo(): void
    {
        Storage::fake('public');
        $client = User::factory()->client()->create();
        $cv = $this->creerCv($client, ['photo' => UploadedFile::fake()->image('moi.jpg', 300, 400)]);
        Storage::disk('public')->assertExists($cv->photo);

        $this->actingAs($client)->delete(route('compte.destroy'), ['password' => 'password'])->assertRedirect('/');

        Storage::disk('public')->assertMissing($cv->photo);
    }

    public function test_une_photo_de_telephone_est_remise_droite_et_allegee(): void
    {
        Storage::fake('public');
        $client = User::factory()->client()->create();
        $cv = $this->creerCv($client, ['photo' => $this->photoTournee()]);

        $image = imagecreatefromstring(Storage::disk('public')->get($cv->photo));
        $this->assertSame([20, 40], [imagesx($image), imagesy($image)]);
        $haut = imagecolorsforindex($image, imagecolorat($image, 10, 5));
        $bas = imagecolorsforindex($image, imagecolorat($image, 10, 35));
        $this->assertGreaterThan(200, $haut['red']);
        $this->assertGreaterThan(200, $bas['blue']);
        // Les données de l'appareil (lieu de la prise de vue…) ne sont pas gardées.
        $this->assertStringNotContainsString('Exif', Storage::disk('public')->get($cv->photo));

        $grande = $this->creerCv($client, ['photo' => UploadedFile::fake()->image('grande.jpg', 3000, 4000)->size(5000)]);
        $this->assertSame([900, 1200], array_slice(getimagesizefromstring(Storage::disk('public')->get($grande->photo)), 0, 2));
    }

    public function test_le_word_du_cv_sort_meme_avec_une_barre_dans_le_nom(): void
    {
        $cv = $this->creerCv(User::factory()->client()->create(), ['nom' => 'Ouédraogo / Kaboré']);

        $this->actingAs(User::factory()->secretariat()->create())->get(route('cv.word', $cv))->assertOk();
    }

    public function test_un_paiement_d_abord_non_abouti_puis_paye_est_bien_enregistre(): void
    {
        Http::preventStrayRequests();
        config(['paiement.pilote' => 'ligdicash', 'paiement.ligdicash.url' => 'https://app.ligdicash.com',
            'paiement.ligdicash.api_key' => 'cle', 'paiement.ligdicash.api_token' => 'jeton']);
        Tarif::updateOrCreate(['type_document' => 'cv', 'mode' => Demande::MODE_CLIENT], ['montant' => 5000]);
        $statut = 'notcompleted';
        $montant = 5000;
        $reference = null;
        Http::fake([
            '*/checkout-invoice/create' => Http::response(['response_code' => '00', 'token' => 'JETON', 'response_text' => 'https://app.ligdicash.com/payer']),
            '*/checkout-invoice/confirm/*' => function () use (&$statut, &$montant, &$reference) {
                return Http::response(['response_code' => '00', 'status' => $statut, 'amount' => $montant, 'operator_name' => 'ORANGE MONEY BF', 'custom_data' => ['transaction_id' => $reference]]);
            },
        ]);

        $client = User::factory()->client()->create();
        $demande = Demande::pourDocument($this->creerCv($client), $client);
        $this->actingAs($client)->post(route('paiements.store', $demande), ['moyen' => Paiement::MOYEN_ORANGE, 'telephone' => '70123456']);
        $paiement = Paiement::firstOrFail();
        $reference = $paiement->reference;
        $avis = ['custom_data' => ['transaction_id' => $reference]];

        // Le client annule, revient sur e-CV : échec.
        $this->actingAs($client)->get(route('paiements.retour', $paiement));
        $this->assertSame(Paiement::STATUT_ECHOUE, $paiement->fresh()->statut);

        // Un montant faux ne passe toujours pas.
        [$statut, $montant] = ['completed', 100];
        $this->postJson(route('paiements.notification', 'ligdicash'), $avis)->assertOk();
        $this->assertSame(Paiement::STATUT_ECHOUE, $paiement->fresh()->statut);

        // Puis il paie sur la même page LigdiCash : l'argent reçu doit compter.
        $montant = 5000;
        $this->postJson(route('paiements.notification', 'ligdicash'), $avis)->assertOk()->assertJson(['statut' => Paiement::STATUT_REUSSI]);
        $this->assertTrue($demande->fresh()->estPayee());
        $this->assertNull($paiement->fresh()->motif);

        // Annulé par l'administrateur : un avis tardif ne le rétablit pas.
        $this->actingAs(User::factory()->admin()->create())->post(route('paiements.annuler', $paiement), ['motif' => 'Erreur']);
        $this->postJson(route('paiements.notification', 'ligdicash'), $avis)->assertOk();
        $this->assertSame(Paiement::STATUT_ANNULE, $paiement->fresh()->statut);

        // L'historique ne dit pas « Compte supprimé » pour une confirmation automatique.
        $this->assertSame('Service de paiement', Historique::where('action', 'paiement.reussi')->firstOrFail()->auteur());
    }

    public function test_mot_de_passe_oublie_ne_revele_pas_qui_a_un_compte(): void
    {
        $user = User::factory()->client()->create();
        foreach ([$user->email, 'inconnu@example.com'] as $email) {
            foreach ([1, 2] as $essai) {
                $this->post(route('password.email'), ['email' => $email])->assertSessionHasNoErrors()->assertSessionHas('status');
            }
        }
    }

    public function test_supprimer_un_modele_garde_la_vignette_d_un_modele_identique(): void
    {
        Storage::fake('public');
        $admin = User::factory()->admin()->create();
        foreach (['Un', 'Deux'] as $nom) {
            $this->actingAs($admin)->post(route('admin.modeles.store'), [
                'nom' => $nom, 'type_document' => 'cv', 'vue' => CvTheme::VUE, 'actif' => 1, 'theme' => array_map('strval', array_map(fn ($v) => is_bool($v) ? (int) $v : $v, CvTheme::DEFAUT)),
            ])->assertSessionHasNoErrors();
        }
        $deux = Modele::where('nom', 'Deux')->firstOrFail();
        $this->actingAs($admin)->delete(route('admin.modeles.destroy', Modele::where('nom', 'Un')->firstOrFail()));

        Storage::disk('public')->assertExists($deux->apercu);
    }

    public function test_chacun_change_son_mot_de_passe(): void
    {
        $agent = User::factory()->secretariat()->create();
        $nouveau = ['password' => 'nouveau-mot-de-passe', 'password_confirmation' => 'nouveau-mot-de-passe'];

        $this->actingAs($agent)->get(route('compte.show'))->assertOk()->assertSee('Changer mon mot de passe');
        $this->actingAs($agent)->put('/compte/mot-de-passe', ['current_password' => 'faux'] + $nouveau)->assertSessionHasErrorsIn('motdepasse', 'current_password');
        $this->assertTrue(Hash::check('password', $agent->fresh()->password));

        $this->actingAs($agent)->put('/compte/mot-de-passe', ['current_password' => 'password'] + $nouveau)->assertRedirect(route('compte.show'));
        $this->assertTrue(Hash::check('nouveau-mot-de-passe', $agent->fresh()->password));
    }

    public function test_l_adresse_d_exemple_n_est_pas_donnee_comme_contact(): void
    {
        config(['mail.from.address' => 'hello@example.com']);
        $this->get(route('donnees'))->assertDontSee('hello@example.com')->assertSee('passez au comptoir');

        config(['mail.from.address' => 'contact@techne.test']);
        $this->get(route('donnees'))->assertSee('contact@techne.test');
    }
}
