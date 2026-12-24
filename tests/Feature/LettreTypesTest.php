<?php

namespace Tests\Feature;

use App\Models\Lettre;
use App\Models\Modele;
use App\Models\User;
use App\Support\LettreTypes;
use App\Support\LettreWord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Types de lettre (stage, concours, partenariat…), rubriques à cocher et mise en page administrative.
 */
class LettreTypesTest extends TestCase
{
    use RefreshDatabase;

    private function modele(string $vue): int
    {
        return Modele::where('type_document', 'lettre')->where('vue', $vue)->value('id');
    }

    private function base(array $extra = []): array
    {
        return array_merge([
            'modele_id' => $this->modele('administrative'),
            'nom_complet' => 'Issa Kaboré',
            'email' => 'issa@example.com',
            'telephone' => '70112233',
            'adresse' => 'Secteur 15, Ouagadougou',
            'ville' => 'Ouagadougou',
            'entreprise' => 'Mairie de Ouagadougou',
            'destinataire' => 'Monsieur le Maire de la Commune de Ouagadougou',
            'corps' => "Monsieur le Maire,\n\nJ'ai l'honneur de solliciter un partenariat.",
        ], $extra);
    }

    /** Le texte du document Word (balises retirées). */
    private function texteWord(Lettre $lettre): string
    {
        $fichier = (new LettreWord($lettre))->enregistrerTemporaire();
        $zip = new \ZipArchive;
        $zip->open($fichier);
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        @unlink($fichier);
        $this->assertTrue((new \DOMDocument)->loadXML($xml));

        return html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1);
    }

    public function test_une_demande_de_partenariat_n_a_pas_besoin_de_poste(): void
    {
        $user = User::factory()->client()->create();

        $this->actingAs($user)->post(route('letter.store'), $this->base([
            'type' => 'partenariat',
            'infos' => ['organisation' => 'Association Jeunesse et Développement', 'fonction' => 'président', 'qualite' => 'Président de l’Association Jeunesse et Développement', 'references' => 'N/Réf. : 012/AJD/P', 'pieces' => "Statuts\nPlan d’action", 'ecole' => 'ne doit pas rester'],
            'rubriques_choisies' => '1',
            'actives' => ['coordonnees', 'qualite', 'lieu_date', 'destinataire', 'references', 'objet', 'pieces', 'signature'],
        ]))->assertSessionHasNoErrors();

        $lettre = Lettre::firstOrFail();
        $this->assertSame('partenariat', $lettre->type);
        $this->assertNull($lettre->poste);
        $this->assertArrayNotHasKey('ecole', $lettre->infos, 'Les champs d’un autre type ne sont pas gardés.');
        $this->assertSame('Demande de partenariat', $lettre->objetTexte());
        $this->assertSame('Président', $lettre->fonctionSignature());

        $html = view('letter.templates.administrative', ['lettre' => $lettre])->render();
        $this->assertStringContainsString('À Monsieur le Maire de la Commune de Ouagadougou', $html);
        $this->assertStringContainsString('N/Réf. : 012/AJD/P', $html);
        $this->assertStringContainsString('Pièces jointes : statuts, plan d’action', $html);
        $this->assertStringContainsString('Tél. : 70112233', $html);

        $word = $this->texteWord($lettre);
        $this->assertStringContainsString('À Monsieur le Maire de la Commune de Ouagadougou', $word);
        $this->assertStringContainsString('Objet : Demande de partenariat', $word);
        $this->assertStringContainsString('Président', $word);

        $pdf = $this->actingAs(User::factory()->secretariat()->create())->get(route('letter.pdf', $lettre))->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    public function test_une_rubrique_decochee_ne_parait_ni_en_pdf_ni_en_word(): void
    {
        $user = User::factory()->client()->create();
        $this->actingAs($user)->post(route('letter.store'), $this->base([
            'modele_id' => $this->modele('classique'),
            'type' => 'stage',
            'infos' => ['ecole' => 'ESMT', 'copie' => 'Monsieur le Directeur Régional'],
            'rubriques_choisies' => '1',
            'actives' => ['destinataire', 'signature', 'copie'],
        ]))->assertSessionHasNoErrors();

        $lettre = Lettre::firstOrFail();
        $html = view('letter.templates.classique', ['lettre' => $lettre])->render();
        $word = $this->texteWord($lettre);
        foreach ([$html, $word] as $texte) {
            $this->assertStringNotContainsString('issa@example.com', $texte, 'Coordonnées décochées');
            $this->assertStringNotContainsString('Objet', $texte, 'Objet décoché');
            $this->assertStringNotContainsString('décembre', $texte, 'Date décochée');
            $this->assertStringContainsString('Monsieur le Directeur Régional', $texte, 'Copie cochée');
        }
    }

    public function test_une_lettre_autre_demande_son_objet(): void
    {
        $user = User::factory()->client()->create();
        $this->actingAs($user)->post(route('letter.store'), $this->base(['type' => 'autre']))
            ->assertSessionHasErrors('objet');

        $this->actingAs($user)->post(route('letter.store'), $this->base(['type' => 'autre', 'objet' => 'Demande d’attestation de travail']))
            ->assertSessionHasNoErrors();
        $this->assertSame('Objet : Demande d’attestation de travail', Lettre::firstOrFail()->ligneObjet());
    }

    public function test_une_candidature_exige_toujours_le_poste(): void
    {
        $user = User::factory()->client()->create();
        $this->actingAs($user)->post(route('letter.store'), $this->base(['type' => 'candidature']))
            ->assertSessionHasErrors('poste');
        // Un ancien formulaire, sans type ni rubriques : candidature, rubriques habituelles.
        $this->actingAs($user)->post(route('letter.store'), $this->base(['poste' => 'Comptable']))
            ->assertSessionHasNoErrors();
        $lettre = Lettre::firstOrFail();
        $this->assertSame('candidature', $lettre->type);
        $this->assertNull($lettre->rubriques_actives);
        $this->assertTrue($lettre->affiche('coordonnees'));
        $this->assertFalse($lettre->affiche('copie'));
    }

    public function test_chaque_type_a_un_brouillon_sans_trou(): void
    {
        config(['services.anthropic.key' => null]);
        $agent = User::factory()->secretariat()->create();
        $client = User::factory()->client()->create();
        $this->actingAs($client)->post('/cv', ['prenom' => 'Awa', 'nom' => 'Ouédraogo', 'email' => 'awa@example.com', 'telephone' => '70112233', 'template' => 'classic']);
        $clientId = $client->fresh()->client->id;

        $attendus = [
            'stage' => 'stage',
            'concours' => 'concours',
            'partenariat' => 'partenariat',
            'bourse' => 'bourse',
            'spontanee' => 'candidature spontanée',
        ];
        foreach (LettreTypes::TYPES as $type => $t) {
            $infos = array_map(fn ($c) => $c[1], $t['champs']);
            $corps = $this->actingAs($agent)->postJson(route('letter.rediger'), [
                'client_id' => $clientId,
                'type' => $type,
                'entreprise' => 'Ministère de la Santé',
                'destinataire' => 'Monsieur le Ministre de la Santé',
                'poste' => $t['poste'] ? 'Attaché de santé' : '',
                'objet' => $type === 'autre' ? 'Demande d’attestation' : '',
                'infos' => $infos,
            ])->assertOk()->json('corps');

            $this->assertStringStartsWith('Monsieur le Ministre,', $corps, $type);
            $this->assertDoesNotMatchRegularExpression('/\[[^\]]+\]|  |\( *\)| ,/', $corps, $type);
            if (isset($attendus[$type])) {
                $this->assertStringContainsStringIgnoringCase($attendus[$type], $corps, $type);
            }
        }
    }

    public function test_le_formulaire_propose_les_types_et_les_rubriques(): void
    {
        $user = User::factory()->client()->create();
        $this->actingAs($user)->get(route('letter.create', ['type' => 'concours']))->assertOk()
            ->assertSee('Type de lettre')->assertSee('Après l’admission à un concours')
            ->assertSee('Rubriques à afficher')->assertSee('Par voie hiérarchique', false)
            ->assertSee('name="infos[concours]"', false);
    }
}
