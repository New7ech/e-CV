<?php

namespace Tests\Feature;

use App\Models\Demande;
use App\Models\Paiement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TableauDeBordTest extends TestCase
{
    use RefreshDatabase;

    public function test_le_secretariat_voit_les_chiffres_du_mois(): void
    {
        $agent = User::factory()->secretariat()->create(['name' => 'Awa']);
        $client = User::factory()->client()->create();
        $this->actingAs($agent)->post(route('letter.store'), [
            'client_id' => $client->client->id, 'entreprise' => 'SONABEL', 'poste' => 'Comptable',
            'destinataire' => 'Madame la Directrice', 'corps' => 'Texte de la lettre suffisamment long.',
        ]);
        $demande = new Demande(['type_document' => 'cv', 'mode' => 'secretariat']);
        $demande->forceFill(['client_id' => $client->client->id, 'statut' => Demande::STATUT_A_RELIRE])->save();
        $paiement = new Paiement(['moyen' => Paiement::MOYEN_COMPTOIR, 'montant' => 15000, 'motif' => 'CV']);
        $paiement->forceFill(['statut' => Paiement::STATUT_REUSSI, 'paye_le' => now(), 'demande_id' => $demande->id]);
        $paiement->save();

        $this->actingAs($agent)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Bonjour, Awa', false)
            ->assertSee('15 000')
            ->assertSee('Documents produits')
            ->assertSee('À relire');
    }

    public function test_le_client_garde_mes_documents(): void
    {
        $client = User::factory()->client()->create();
        $this->actingAs($client)->get(route('dashboard'))->assertOk()->assertSee('Mes documents')->assertDontSee('Encaissé ce mois');
    }
}
