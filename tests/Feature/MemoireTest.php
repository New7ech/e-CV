<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Demande;
use App\Models\Memoire;
use App\Models\Modele;
use App\Models\User;
use App\Paiement\Paiements;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;
use ZipArchive;

/**
 * Mémoire, premier palier : modèle Université Joseph KI-ZERBO,
 * page de garde et squelette Word.
 */
class MemoireTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Le mémoire payé au comptoir : le client a alors le Word.
     */
    private function payer(Memoire $memoire): void
    {
        app(Paiements::class)->encaisserAuComptoir(
            Demande::pourDocument($memoire->fresh()),
            25000,
            null,
            User::factory()->secretariat()->create(),
        );
    }

    private function modeleUjkz(): Modele
    {
        return Modele::ofType(Modele::TYPE_MEMOIRE)->where('vue', 'ujkz')->firstOrFail();
    }

    private function payload(array $extra = []): array
    {
        return array_merge([
            'modele_id' => $this->modeleUjkz()->id,
            'titre' => 'La participation citoyenne & la décentralisation à Koudougou',
            'auteur' => 'OUÉDRAOGO Awa',
            'diplome' => 'Mémoire de Master',
            'ufr' => 'Unité de Formation et de Recherche en Sciences Humaines (UFR/SH)',
            'departement' => 'Histoire et Archéologie',
            'filiere' => 'Pouvoirs politiques et représentations sociales',
            'directeur' => 'Pr Maurice BAZEMO',
            'directeur_grade' => 'Professeur Titulaire',
            'date_soutenance' => '2027-06-12',
            'annee_academique' => '2026-2027',
            'jury' => [
                ['role' => 'Président', 'nom' => 'Pr Issa SAWADOGO', 'grade' => 'Professeur Titulaire'],
                ['role' => '', 'nom' => '', 'grade' => ''],
            ],
            'plan' => "Cadre théorique\n- Concepts\n- Revue de la littérature\nRésultats",
        ], $extra);
    }

    /**
     * Les parties XML du fichier Word téléchargé.
     *
     * @return array<string, string>
     */
    private function docx(TestResponse $response): array
    {
        $path = $response->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path) === true, 'Le fichier n\'est pas un .docx valide.');

        $parts = [];
        foreach (['word/document.xml', 'word/styles.xml', 'word/settings.xml', 'word/footer4.xml', 'word/footer7.xml'] as $name) {
            $parts[$name] = (string) $zip->getFromName($name);
        }
        $zip->close();
        @unlink($path);

        return $parts;
    }

    public function test_le_modele_ujkz_est_dans_la_galerie(): void
    {
        $modele = $this->modeleUjkz();
        $this->assertTrue($modele->actif);
        $this->assertSame(['ujkz'], Modele::availableViews(Modele::TYPE_MEMOIRE));
        $this->assertSame('Université Joseph KI-ZERBO', $modele->reglagesMemoire()['universite']);
        $this->assertSame('Times New Roman', $modele->reglagesMemoire()['police']);

        $this->get(route('modeles.index', ['type' => 'memoire']))->assertOk()
            ->assertSee('Université Joseph KI-ZERBO')
            ->assertDontSee('Mémoire (bientôt)');
    }

    public function test_le_client_prepare_son_memoire_depuis_une_demande(): void
    {
        $user = User::factory()->client()->create();
        $user->client->update(['prenom' => 'Awa', 'nom_famille' => 'Ouédraogo']);

        $this->actingAs($user)->post(route('demandes.store'), [
            'type_document' => 'memoire', 'modele_id' => $this->modeleUjkz()->id, 'mode' => Demande::MODE_CLIENT,
        ])->assertRedirect(route('memoire.create', ['demande' => Demande::firstOrFail()->id]));
        $demande = Demande::firstOrFail();

        $this->actingAs($user)->get(route('memoire.create', ['demande' => $demande->id]))
            ->assertOk()
            ->assertSee('OUÉDRAOGO Awa')
            ->assertSee(Memoire::anneeAcademiqueCourante())
            ->assertSee('UNIVERSITÉ JOSEPH KI-ZERBO');

        $this->actingAs($user)->post(route('memoire.store'), $this->payload(['demande' => $demande->id]))
            ->assertRedirect(route('demandes.show', $demande));

        $memoire = Memoire::firstOrFail();
        $demande->refresh();
        $this->assertSame($memoire->id, $demande->memoire_id);
        $this->assertSame(Demande::STATUT_EN_COURS, $demande->statut);
        $this->assertSame($user->client->id, $memoire->client_id);
        $this->assertSame('ujkz', $memoire->template);
        $this->assertCount(1, $memoire->membresJury(), 'Les lignes de jury vides ne sont pas gardées.');

        $this->actingAs($user)->get(route('demandes.show', $demande))->assertOk()
            ->assertSee("Voir l'aperçu PDF", false)
            ->assertDontSee(route('memoire.word', $memoire));

        $this->payer($memoire);
        $this->actingAs($user)->get(route('demandes.show', $demande))->assertOk()
            ->assertSee('Télécharger le Word')
            ->assertSee(route('memoire.word', $memoire));
        $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertSee('décentralisation à Koudougou');
    }

    public function test_le_word_a_la_page_de_garde_et_le_squelette(): void
    {
        $user = User::factory()->client()->create();
        $this->actingAs($user)->post(route('memoire.store'), $this->payload());
        $memoire = Memoire::firstOrFail();
        $this->payer($memoire);

        $response = $this->actingAs($user)->get(route('memoire.word', $memoire));
        $response->assertOk()->assertDownload('memoire-ouedraogo-awa.docx');
        $xml = $this->docx($response);
        $document = $xml['word/document.xml'];

        // Le XML est valide même avec « & » dans le titre.
        $dom = new \DOMDocument;
        $this->assertTrue($dom->loadXML($document));
        $texte = $dom->textContent;

        // Page de garde
        foreach ([
            'MINISTÈRE DE L\'ENSEIGNEMENT SUPÉRIEUR, DE LA RECHERCHE ET DE L\'INNOVATION',
            'UNIVERSITÉ JOSEPH KI-ZERBO',
            'Unité de Formation et de Recherche en Sciences Humaines (UFR/SH)',
            'Département Histoire et Archéologie',
            'BURKINA FASO',
            'La Patrie ou la Mort, Nous vaincrons',
            'MÉMOIRE DE MASTER',
            'Option : Pouvoirs politiques et représentations sociales',
            'LA PARTICIPATION CITOYENNE & LA DÉCENTRALISATION À KOUDOUGOU',
            'Présenté et soutenu publiquement le 12 juin 2027 par :',
            'OUÉDRAOGO Awa',
            'Pr Maurice BAZEMO',
            'Pr Issa SAWADOGO',
            'Année académique : 2026-2027',
        ] as $attendu) {
            $this->assertStringContainsString($attendu, $texte);
        }

        // Pièces liminaires et corps, dans l'ordre
        $ordre = ['Dédicace', 'Remerciements', 'Sigles et abréviations', 'Sommaire', 'Liste des tableaux', 'Liste des figures',
            'Introduction générale', 'Chapitre I : Cadre théorique', '1.1. Concepts', '1.2. Revue de la littérature',
            'Chapitre II : Résultats', 'Conclusion générale', 'Bibliographie', 'Annexes', 'Table des matières'];
        $position = -1;
        foreach ($ordre as $partie) {
            $trouve = mb_strpos($texte, $partie, max(0, $position));
            $this->assertNotFalse($trouve, $partie.' manque.');
            $this->assertGreaterThan($position, $trouve, $partie.' n\'est pas à sa place.');
            $position = $trouve;
        }

        // Vrais styles de titres, sommaire et table des matières en champs Word
        $this->assertStringContainsString('w:val="Heading1"', $document);
        $this->assertStringContainsString('w:val="Heading2"', $document);
        $this->assertSame(2, substr_count($document, 'TOC \\o'));
        $this->assertStringContainsString('w:updateFields', $xml['word/settings.xml']);

        // Format du modèle : Times New Roman 12, interligne 1,5, marge de gauche 3 cm
        $this->assertStringContainsString('Times New Roman', $xml['word/styles.xml']);
        $this->assertStringContainsString('w:line="360"', $xml['word/styles.xml']);
        $this->assertStringContainsString('w:left="1701"', $document);

        // Word refuse les mesures décimales
        $this->assertDoesNotMatchRegularExpression('/w:(w|h|left|right|top|bottom|pos)="\d+\.\d+"/', $document);
        $this->assertStringContainsString('w:w="11906"', $document);

        // Pas de numéro sur la page de garde ; chiffres romains pour les pièces liminaires, puis à partir de 1
        $this->assertSame(2, substr_count($document, 'w:pgNumType w:start="1"'));
        $this->assertSame(3, substr_count($document, '<w:sectPr>') + substr_count($document, '<w:sectPr '));
        $this->assertStringContainsString('PAGE \\* roman', $xml['word/footer4.xml']);
        $this->assertStringContainsString('PAGE \\* Arabic', $xml['word/footer7.xml']);
    }

    public function test_l_administrateur_change_le_format_du_modele(): void
    {
        $admin = User::factory()->admin()->create();
        $modele = $this->modeleUjkz();

        $this->actingAs($admin)->get(route('admin.modeles.edit', $modele))->assertOk()->assertSee('Format du mémoire');

        $this->actingAs($admin)->put(route('admin.modeles.update', $modele), [
            'nom' => 'UJKZ – UFR/SEA',
            'type_document' => 'memoire',
            'vue' => 'ujkz',
            'actif' => '1',
            'reglages' => [
                'universite' => 'Université Joseph KI-ZERBO',
                'police' => 'Arial',
                'taille_police' => '11',
                'interligne' => '1.15',
                'marge_gauche' => '2.5',
                'numerotation' => 'decimal',
                'citations' => 'ISO 690',
            ],
        ])->assertRedirect(route('admin.modeles.index'));

        $reglages = $modele->fresh()->reglagesMemoire();
        $this->assertSame('Arial', $reglages['police']);
        $this->assertEquals(11, $reglages['taille_police']);
        $this->assertSame('decimal', $reglages['numerotation']);
        $this->assertEquals(2.5, $reglages['marge_haut'], 'Un réglage laissé vide reprend la valeur par défaut.');

        $agent = User::factory()->secretariat()->create();
        $client = Client::create(['nom' => 'Issa Sawadogo', 'telephone' => '76000000']);
        $this->actingAs($agent)->post(route('memoire.store'), $this->payload(['client_id' => $client->id, 'auteur' => 'Issa Sawadogo']));

        $xml = $this->docx($this->actingAs($agent)->get(route('memoire.word', Memoire::firstOrFail())));
        $this->assertStringContainsString('Arial', $xml['word/styles.xml']);
        $this->assertStringContainsString('w:left="1417"', $xml['word/document.xml']);
        $this->assertStringContainsString('1. Cadre théorique', $xml['word/document.xml']);
        $this->assertStringNotContainsString('Chapitre I', $xml['word/document.xml']);
        $this->assertStringContainsString('ISO 690', $xml['word/document.xml']);
    }

    public function test_le_client_modifie_trois_fois_le_secretariat_sans_limite(): void
    {
        $user = User::factory()->client()->create();
        $this->actingAs($user)->post(route('memoire.store'), $this->payload());
        $memoire = Memoire::firstOrFail();

        foreach ([1, 2, 3] as $n) {
            $this->actingAs($user)->put(route('memoire.update', $memoire), $this->payload(['titre' => 'Titre '.$n]))
                ->assertRedirect(route('dashboard'));
        }

        $this->assertSame('Titre 3', $memoire->fresh()->titre);
        $this->actingAs($user)->get(route('memoire.edit', $memoire))->assertForbidden();
        $this->payer($memoire);
        $this->actingAs($user)->get(route('memoire.word', $memoire))->assertOk();

        $agent = User::factory()->secretariat()->create();
        $this->actingAs($agent)->put(route('memoire.update', $memoire), $this->payload(['titre' => 'Par le secrétariat']))
            // Le paiement a rattaché le mémoire à une demande : on y revient.
            ->assertRedirect(route('demandes.show', $memoire->fresh()->demande));
        $this->assertSame('Par le secrétariat', $memoire->fresh()->titre);
    }

    public function test_un_client_ne_voit_pas_le_memoire_d_un_autre(): void
    {
        $issa = User::factory()->client()->create();
        $this->actingAs($issa)->post(route('memoire.store'), $this->payload());
        $memoire = Memoire::firstOrFail();

        $awa = User::factory()->client()->create();
        $this->actingAs($awa)->get(route('memoire.word', $memoire))->assertForbidden();
        $this->actingAs($awa)->get(route('memoire.edit', $memoire))->assertForbidden();
    }

    public function test_le_secretariat_prepare_le_memoire_d_un_client_du_comptoir(): void
    {
        $agent = User::factory()->secretariat()->create();
        $client = Client::create(['nom' => 'Issa Sawadogo', 'telephone' => '76000000']);

        $this->actingAs($agent)->get(route('memoire.create'))->assertRedirect(route('clients.index'));
        $this->actingAs($agent)->get(route('memoire.create', ['client' => $client->id]))->assertOk()->assertSee('Issa Sawadogo');
        $this->actingAs($agent)->post(route('memoire.store'), $this->payload(['client_id' => $client->id, 'auteur' => 'Issa Sawadogo']))
            ->assertRedirect(route('memoire.redaction', Memoire::firstOrFail()));

        $this->assertSame($client->id, Memoire::firstOrFail()->client_id);
        $this->actingAs($agent)->get(route('clients.show', $client))->assertOk()->assertSee('décentralisation à Koudougou');
    }

    public function test_les_champs_obligatoires_et_l_annee(): void
    {
        $user = User::factory()->client()->create();

        $this->actingAs($user)->post(route('memoire.store'), $this->payload(['titre' => '', 'annee_academique' => '2026']))
            ->assertSessionHasErrors(['titre', 'annee_academique']);
        $this->assertSame(0, Memoire::count());
    }

    public function test_le_plan_se_lit_ligne_par_ligne(): void
    {
        $this->assertSame([
            ['titre' => 'Chapitre à nommer', 'sections' => ['Section orpheline']],
            ['titre' => 'Méthodes', 'sections' => ['Zone d\'étude', 'Collecte']],
            ['titre' => 'Résultats', 'sections' => []],
        ], Memoire::parsePlan("- Section orpheline\n\nMéthodes\n– Zone d'étude\n  * Collecte\nRésultats\n"));

        $this->assertSame('2025-2026', Memoire::anneeAcademiqueCourante(\Illuminate\Support\Carbon::create(2026, 9, 30)));
        $this->assertSame('2026-2027', Memoire::anneeAcademiqueCourante(\Illuminate\Support\Carbon::create(2026, 10, 1)));
    }
}
