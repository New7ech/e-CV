<?php

namespace Tests\Feature;

use App\Models\Cv;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Règle de modification : le client a 3 modifications par document,
 * le secrétariat n'a pas de limite. Le bouton « Modifier » arrive à l'étape 3 ;
 * ici on vérifie la règle elle-même.
 */
class CvEditLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_le_client_peut_modifier_son_cv_trois_fois_puis_plus(): void
    {
        $client = User::factory()->client()->create();
        $cv = new Cv(['prenom' => 'A', 'nom' => 'B', 'email' => 'a@example.com', 'template' => 'modern']);
        $cv->client_id = $client->client->id;
        $cv->save();

        foreach ([0, 1, 2] as $done) {
            $cv->client_edits_count = $done;
            $this->assertTrue($client->can('update', $cv), 'Modification n°'.($done + 1).' refusée');
        }

        $cv->client_edits_count = 3;
        $this->assertFalse($client->can('update', $cv));
        $this->assertSame(0, $cv->clientEditsRemaining());

        $this->assertTrue(User::factory()->secretariat()->create()->can('update', $cv));
        $this->assertTrue(User::factory()->admin()->create()->can('update', $cv));
    }

    public function test_un_client_ne_peut_pas_modifier_le_cv_d_un_autre(): void
    {
        $awa = User::factory()->client()->create();
        $issa = User::factory()->client()->create();
        $cv = new Cv(['prenom' => 'A', 'nom' => 'B', 'email' => 'a@example.com', 'template' => 'modern']);
        $cv->client_id = $issa->client->id;
        $cv->save();

        $this->assertFalse($awa->can('update', $cv));
        $this->assertFalse($awa->can('view', $cv));
    }
}
