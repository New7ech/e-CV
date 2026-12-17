<?php

namespace Tests\Feature;

use App\Models\Demande;
use App\Models\Historique;
use App\Models\Memoire;
use App\Models\MemoireCommentaire;
use App\Models\MemoirePartie;
use App\Models\Modele;
use App\Models\User;
use App\Support\Delta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;
use ZipArchive;

/**
 * Mémoire, deuxième palier : rédaction par chapitres, enregistrement
 * automatique, images, tableaux, commentaires du secrétariat et Word.
 */
class MemoireRedactionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function memoireDe(User $user, array $extra = []): Memoire
    {
        $this->actingAs($user)->post(route('memoire.store'), array_merge([
            'modele_id' => Modele::ofType(Modele::TYPE_MEMOIRE)->where('vue', 'ujkz')->firstOrFail()->id,
            'titre' => 'Gestion de l\'eau à Ouahigouya',
            'auteur' => 'SAWADOGO Issa',
            'diplome' => 'Mémoire de Master',
            'annee_academique' => '2026-2027',
            'plan' => "Cadre théorique\n- Concepts\n- Revue de la littérature\nRésultats",
        ], $extra))->assertSessionHasNoErrors();

        return Memoire::latest('id')->firstOrFail();
    }

    private function sauver(User $user, Memoire $memoire, MemoirePartie $partie, array $ops, ?string $titre = null, ?int $version = null): TestResponse
    {
        return $this->actingAs($user)->putJson(route('memoire.parties.update', [$memoire, $partie]), [
            'version' => $version ?? $partie->fresh()->version,
            'titre' => $titre,
            'contenu' => ['ops' => $ops],
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function docx(TestResponse $response): array
    {
        $path = $response->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path) === true);

        $parts = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            $parts[$name] = (string) $zip->getFromName($name);
        }
        $zip->close();
        @unlink($path);

        return $parts;
    }

    public function test_la_redaction_cree_les_parties_depuis_le_plan(): void
    {
        $agent = User::factory()->secretariat()->create();
        $client = \App\Models\Client::create(['nom' => 'Issa Sawadogo', 'telephone' => '76000000']);
        $memoire = $this->memoireDe($agent, ['client_id' => $client->id]);

        $this->assertFalse($memoire->redactionCommencee());

        $this->actingAs($agent)->get(route('memoire.redaction', $memoire))->assertOk()
            ->assertSee('Introduction générale')
            ->assertSee('Chapitre I : Cadre théorique')
            ->assertSee('Chapitre II : Résultats')
            ->assertSee('Dédicace')
            ->assertSee('Ajouter un chapitre')
            ->assertSee('Le secrétariat rédige sans limite');

        $memoire->refresh();
        $this->assertSame(
            ['dedicace', 'remerciements', 'sigles', 'resume', 'abstract', 'introduction', 'chapitre', 'chapitre', 'conclusion', 'annexes'],
            $memoire->partiesOrdonnees()->pluck('type')->all(),
        );

        $chapitre = $memoire->chapitresRediges()->first();
        $this->assertSame('Cadre théorique', $chapitre->titre);
        $this->assertSame("Concepts\n\nRevue de la littérature\n\n", Delta::texte($chapitre->ops()));
        $this->assertSame(['header' => 2], $chapitre->ops()[1]['attributes']);

        // Rouvrir la page ne recrée rien.
        $this->actingAs($agent)->get(route('memoire.redaction', $memoire))->assertOk();
        $this->assertSame(10, $memoire->parties()->count());

        // Une fois la rédaction commencée, le plan ne se modifie plus depuis la page de garde.
        $this->actingAs($agent)->get(route('memoire.edit', $memoire))->assertOk()->assertSee('La rédaction a commencé');
    }

    public function test_l_enregistrement_garde_seulement_ce_que_le_word_sait_faire(): void
    {
        $agent = User::factory()->secretariat()->create();
        $memoire = $this->memoireDe($agent, ['client_id' => \App\Models\Client::create(['nom' => 'Awa', 'telephone' => '70000000'])->id]);
        $memoire->preparerRedaction();
        $intro = $memoire->parties()->where('type', 'introduction')->firstOrFail();

        $this->sauver($agent, $memoire, $intro, [
            ['insert' => 'Le Burkina '],
            ['insert' => 'Faso', 'attributes' => ['bold' => true, 'color' => '#ff0000', 'link' => 'https://exemple.test']],
            ['insert' => "\n", 'attributes' => ['header' => 1]],
            ['insert' => ['image' => 'https://exemple.test/photo.png']],
            ['insert' => ['video' => 'https://exemple.test/film']],
            ['insert' => "Une ligne\u{0007} propre", 'attributes' => ['script' => 'super']],
            ['insert' => "\n", 'attributes' => ['list' => 'ordered', 'align' => 'center']],
        ])->assertOk()->assertJson(['version' => 1, 'mots' => 6]);

        $this->assertSame([
            ['insert' => 'Le Burkina '],
            ['insert' => 'Faso', 'attributes' => ['bold' => true]],
            ['insert' => "\n"],
            ['insert' => 'Une ligne propre', 'attributes' => ['script' => 'super']],
            ['insert' => "\n", 'attributes' => ['list' => 'ordered', 'align' => 'center']],
        ], $intro->fresh()->ops());

        $this->assertSame(1, $intro->fresh()->version);
        $this->assertSame($agent->id, $intro->fresh()->updated_by);
    }

    public function test_deux_personnes_n_ecrasent_pas_le_travail_l_une_de_l_autre(): void
    {
        $agent = User::factory()->secretariat()->create();
        $memoire = $this->memoireDe($agent, ['client_id' => \App\Models\Client::create(['nom' => 'Awa', 'telephone' => '70000000'])->id]);
        $memoire->preparerRedaction();
        $intro = $memoire->parties()->where('type', 'introduction')->firstOrFail();

        $this->sauver($agent, $memoire, $intro, [['insert' => "Version A\n"]], version: 0)->assertOk();
        $this->sauver($agent, $memoire, $intro, [['insert' => "Version B\n"]], version: 0)
            ->assertStatus(409)
            ->assertJsonFragment(['message' => 'Cette partie vient d\'être modifiée par quelqu\'un d\'autre. Rechargez la page pour voir la dernière version ; vos dernières frappes ne sont pas enregistrées.']);

        $this->assertSame("Version A\n", Delta::texte($intro->fresh()->ops()));

        // L'historique ne note pas chaque enregistrement automatique.
        $this->sauver($agent, $memoire, $intro, [['insert' => "Version C\n"]])->assertOk();
        $this->assertSame(1, Historique::where('action', 'memoire.redaction')->count());
    }

    public function test_le_client_ecrit_pendant_une_modification_qui_compte_une_fois(): void
    {
        $user = User::factory()->client()->create();
        $memoire = $this->memoireDe($user);
        $memoire->preparerRedaction();
        $chapitre = $memoire->chapitresRediges()->first();

        // Sans modification ouverte : lecture seule.
        $this->actingAs($user)->get(route('memoire.redaction', $memoire))->assertOk()
            ->assertSee('Lecture seule')
            ->assertSee('il vous en reste 3 sur 3')
            ->assertDontSee('Ajouter un chapitre');
        $this->sauver($user, $memoire, $chapitre, [['insert' => "Texte\n"]])->assertForbidden();

        // Ouvrir une modification puis la fermer sans rien changer ne coûte rien.
        $this->actingAs($user)->post(route('memoire.redaction.commencer', $memoire))->assertRedirect();
        $this->assertSame(0, (int) $memoire->fresh()->client_edits_count);
        $this->actingAs($user)->get(route('memoire.redaction', $memoire))->assertSee('elle ne comptera qu', false);
        $this->actingAs($user)->delete(route('memoire.redaction.terminer', $memoire))
            ->assertSessionHas('status', 'Modification fermée sans changement : elle n\'est pas comptée. Il vous reste 3 modification(s).');

        // Une modification oubliée, fermée au bout de 2 heures sans écrire, ne compte pas non plus.
        $this->actingAs($user)->post(route('memoire.redaction.commencer', $memoire));
        $this->travel(Memoire::SESSION_CLIENT_MINUTES + 1)->minutes();
        $this->sauver($user, $memoire, $chapitre, [['insert' => "Trop tard\n"]])->assertForbidden();
        $this->assertSame(0, (int) $memoire->fresh()->client_edits_count);

        // Il ouvre une modification et écrit plusieurs fois : elle compte une fois, au premier changement.
        $this->actingAs($user)->post(route('memoire.redaction.commencer', $memoire))->assertRedirect();
        foreach (['Un', 'Deux', 'Trois'] as $mot) {
            $this->sauver($user, $memoire, $chapitre, [['insert' => $mot."\n"]], 'Cadre conceptuel')->assertOk();
            $this->assertSame(1, $memoire->fresh()->client_edits_count);
        }
        $this->actingAs($user)->post(route('memoire.redaction.commencer', $memoire));
        $this->assertSame(1, $memoire->fresh()->client_edits_count, 'Reprendre une modification ouverte ne compte pas.');
        $this->assertSame('Cadre conceptuel', $chapitre->fresh()->titre);
        $this->assertSame(1, Historique::where('action', 'memoire.redaction')->where('details', 'like', 'Le client utilise%')->count());

        // Pendant la modification, la page de garde s'enregistre sans compter en plus.
        $this->actingAs($user)->get(route('memoire.edit', $memoire))->assertOk();
        $this->actingAs($user)->put(route('memoire.update', $memoire), [
            'modele_id' => $memoire->modele_id, 'titre' => 'Nouveau titre', 'auteur' => 'SAWADOGO Issa',
            'diplome' => 'Mémoire de Master', 'annee_academique' => '2026-2027',
        ])->assertSessionHasNoErrors();
        $this->assertSame(1, $memoire->fresh()->client_edits_count);
        $this->assertSame('Nouveau titre', $memoire->fresh()->titre);
        $this->assertNotNull($memoire->fresh()->plan, 'Le plan n\'est pas effacé une fois la rédaction commencée.');

        // Il termine : retour en lecture seule.
        $this->actingAs($user)->delete(route('memoire.redaction.terminer', $memoire))
            ->assertSessionHas('status', 'Modification terminée. Il vous reste 2 modification(s).');
        $this->sauver($user, $memoire, $chapitre, [['insert' => "Quatre\n"]])->assertForbidden();

        // Deux autres modifications avec un changement chacune (une image, un chapitre ajouté).
        $this->actingAs($user)->post(route('memoire.redaction.commencer', $memoire));
        $this->actingAs($user)->postJson(route('memoire.images.store', $memoire), ['image' => UploadedFile::fake()->image('a.png', 20, 20)])->assertCreated();
        $this->actingAs($user)->delete(route('memoire.redaction.terminer', $memoire));
        $this->actingAs($user)->post(route('memoire.redaction.commencer', $memoire));
        $this->actingAs($user)->post(route('memoire.parties.store', $memoire), ['titre' => 'Perspectives'])->assertRedirect();
        $this->assertSame(3, $memoire->fresh()->client_edits_count);
        $this->travel(Memoire::SESSION_CLIENT_MINUTES + 1)->minutes();
        $this->sauver($user, $memoire, $chapitre, [['insert' => "Cinq\n"]])->assertForbidden();

        // Les 3 sont utilisées : plus d'ouverture possible ; le secrétariat, lui, écrit toujours.
        $this->actingAs($user)->post(route('memoire.redaction.commencer', $memoire))->assertForbidden();
        $this->actingAs($user)->get(route('memoire.redaction', $memoire))->assertOk()->assertSee('Vous avez utilisé vos 3 modifications');

        $agent = User::factory()->secretariat()->create();
        $this->sauver($agent, $memoire, $chapitre, [['insert' => "Corrigé par le secrétariat\n"]], 'Cadre conceptuel')->assertOk();
    }

    public function test_un_memoire_livre_ne_se_redige_plus_pour_le_client(): void
    {
        $user = User::factory()->client()->create();
        $this->actingAs($user)->post(route('demandes.store'), [
            'type_document' => 'memoire', 'modele_id' => Modele::ofType(Modele::TYPE_MEMOIRE)->firstOrFail()->id, 'mode' => Demande::MODE_CLIENT,
        ]);
        $demande = Demande::firstOrFail();
        $memoire = $this->memoireDe($user, ['demande' => $demande->id]);
        $demande->refresh()->forceFill(['statut' => Demande::STATUT_LIVRE])->save();

        $this->actingAs($user)->get(route('memoire.redaction', $memoire))->assertOk()->assertSee('Ce mémoire est livré');
        $this->actingAs($user)->post(route('memoire.redaction.commencer', $memoire))->assertForbidden();
        $this->actingAs($user)->get(route('demandes.show', $demande))->assertOk()->assertSee('Rédiger les chapitres');
    }

    public function test_un_client_ne_voit_pas_la_redaction_d_un_autre(): void
    {
        $issa = User::factory()->client()->create();
        $memoire = $this->memoireDe($issa);
        $memoire->preparerRedaction();
        $partie = $memoire->parties()->firstOrFail();

        $awa = User::factory()->client()->create();
        $this->actingAs($awa)->get(route('memoire.redaction', $memoire))->assertForbidden();
        $this->actingAs($awa)->post(route('memoire.redaction.commencer', $memoire))->assertForbidden();
        $this->sauver($awa, $memoire, $partie, [['insert' => "Intrus\n"]])->assertForbidden();

        // Une partie d'un autre mémoire n'est pas trouvée par l'adresse de celui-ci.
        $autre = $this->memoireDe($awa);
        $autre->preparerRedaction();
        $this->actingAs($awa)->post(route('memoire.redaction.commencer', $autre));
        $this->sauver($awa, $autre, $partie, [['insert' => "Intrus\n"]])->assertNotFound();
    }

    public function test_les_images_sont_privees_et_vont_dans_le_word(): void
    {
        $agent = User::factory()->secretariat()->create();
        $client = \App\Models\Client::create(['nom' => 'Awa', 'telephone' => '70000000']);
        $memoire = $this->memoireDe($agent, ['client_id' => $client->id]);
        $memoire->preparerRedaction();

        $this->actingAs($agent)->postJson(route('memoire.images.store', $memoire), [
            'image' => UploadedFile::fake()->create('virus.exe', 10, 'application/octet-stream'),
        ])->assertUnprocessable()->assertJsonValidationErrors('image');

        $url = $this->actingAs($agent)->postJson(route('memoire.images.store', $memoire), [
            'image' => UploadedFile::fake()->image('carte.png', 1600, 800),
        ])->assertCreated()->json('url');

        $this->assertMatchesRegularExpression('#^/memoire/'.$memoire->id.'/images/[A-Za-z0-9]{40}\.png$#', $url);
        $this->actingAs($agent)->get($url)->assertOk();

        $autreClient = User::factory()->client()->create();
        $this->actingAs($autreClient)->get($url)->assertForbidden();

        $chapitre = $memoire->chapitresRediges()->first();
        $this->sauver($agent, $memoire, $chapitre, [
            ['insert' => ['image' => $url]],
            ['insert' => "\n"],
            ['insert' => 'Figure 1 : carte de la zone', 'attributes' => ['italic' => true]],
            ['insert' => "\n", 'attributes' => ['align' => 'center']],
        ])->assertOk();
        $this->assertSame(['image' => $url], $chapitre->fresh()->ops()[0]['insert']);

        $docx = $this->docx($this->actingAs($agent)->get(route('memoire.word', $memoire)));
        $medias = array_filter(array_keys($docx), fn ($nom) => str_starts_with($nom, 'word/media/'));
        $this->assertCount(1, $medias);
        $this->assertStringContainsString('Figure 1 : carte de la zone', $docx['word/document.xml']);
        // 1600 px de large ramenés à la largeur utile de la page (21 - 3 - 2,5 = 15,5 cm).
        $this->assertMatchesRegularExpression('/width:439\.\d+pt/', $docx['word/document.xml']);
    }

    public function test_le_word_reprend_le_texte_redige(): void
    {
        $agent = User::factory()->secretariat()->create();
        $client = \App\Models\Client::create(['nom' => 'Awa', 'telephone' => '70000000']);
        $memoire = $this->memoireDe($agent, ['client_id' => $client->id]);
        $memoire->preparerRedaction();
        $parties = $memoire->partiesOrdonnees();

        $this->sauver($agent, $memoire, $parties->firstWhere('type', 'dedicace'), [['insert' => "À ma mère & à mon père\n"]])->assertOk();

        $premier = $memoire->chapitresRediges()[0];
        $this->sauver($agent, $memoire, $premier, [
            ['insert' => 'Ce chapitre pose le '],
            ['insert' => 'cadre', 'attributes' => ['bold' => true]],
            ['insert' => " de l'étude.\nConcepts"],
            ['insert' => "\n", 'attributes' => ['header' => 2]],
            ['insert' => 'Gouvernance'],
            ['insert' => "\n", 'attributes' => ['header' => 3]],
            ['insert' => 'Premier point'],
            ['insert' => "\n", 'attributes' => ['list' => 'ordered']],
            ['insert' => 'Second point'],
            ['insert' => "\n", 'attributes' => ['list' => 'ordered']],
            ['insert' => 'Revue de la littérature'],
            ['insert' => "\n", 'attributes' => ['header' => 2]],
            ['insert' => 'Région'],
            ['insert' => "\n", 'attributes' => ['table' => 'row-a1']],
            ['insert' => 'Forages'],
            ['insert' => "\n", 'attributes' => ['table' => 'row-a1']],
            ['insert' => 'Nord'],
            ['insert' => "\n", 'attributes' => ['table' => 'row-b2']],
            ['insert' => '128'],
            ['insert' => "\n", 'attributes' => ['table' => 'row-b2', 'align' => 'right']],
        ], 'Cadre théorique et conceptuel')->assertOk();

        // Le second chapitre passe en premier.
        $second = $memoire->chapitresRediges()[1];
        $this->actingAs($agent)->post(route('memoire.parties.deplacer', [$memoire, $second]), ['sens' => 'haut'])->assertRedirect();
        $this->assertSame(['Résultats', 'Cadre théorique et conceptuel'], $memoire->fresh()->chapitresRediges()->pluck('titre')->all());

        $docx = $this->docx($this->actingAs($agent)->get(route('memoire.word', $memoire)));
        $doc = $docx['word/document.xml'];

        $this->assertStringContainsString('À ma mère &amp; à mon père', $doc);
        $this->assertStringNotContainsString('[Texte de la dédicace.]', $doc);
        $this->assertStringContainsString('[Vos remerciements', $doc, 'Une partie vide garde sa consigne.');

        $this->assertStringContainsString('Chapitre I : Résultats', $doc);
        $this->assertStringContainsString('Chapitre II : Cadre théorique et conceptuel', $doc);
        $this->assertStringContainsString('2.1. Concepts', $doc);
        $this->assertStringContainsString('2.1.1. Gouvernance', $doc);
        $this->assertStringContainsString('2.2. Revue de la littérature', $doc);
        $this->assertStringContainsString('<w:pStyle w:val="Heading2"/>', $doc);
        $this->assertStringContainsString('<w:pStyle w:val="Heading3"/>', $doc);

        $this->assertStringContainsString('cadre', $doc);
        $this->assertMatchesRegularExpression('#<w:b w:val="1"/>.*?<w:t[^>]*>cadre</w:t>#s', $doc);
        $this->assertSame(2, substr_count($doc, '<w:numPr>'), 'Deux éléments de liste numérotée.');
        $this->assertStringContainsString('w:val="decimal"', $docx['word/numbering.xml']);

        // Le tableau : 2 lignes de 2 cellules (plus les tableaux de la page de garde).
        $this->assertStringContainsString('Forages', $doc);
        $this->assertMatchesRegularExpression('#<w:tr>.*?Région.*?Forages.*?</w:tr>\s*<w:tr>.*?Nord.*?128.*?</w:tr>#s', $doc);

        $this->assertStringContainsString('Introduction générale', $doc);
        $this->assertStringContainsString('[Contexte et justification', $doc);
        $this->assertStringContainsString('Table des matières', $doc);
    }

    public function test_ajouter_et_supprimer_un_chapitre(): void
    {
        $agent = User::factory()->secretariat()->create();
        $memoire = $this->memoireDe($agent, ['client_id' => \App\Models\Client::create(['nom' => 'Awa', 'telephone' => '70000000'])->id]);
        $memoire->preparerRedaction();

        $this->actingAs($agent)->post(route('memoire.parties.store', $memoire), ['titre' => ''])->assertSessionHasErrors('titre');
        $this->actingAs($agent)->post(route('memoire.parties.store', $memoire), ['titre' => 'Recommandations'])->assertRedirect();
        $nouveau = $memoire->fresh()->chapitresRediges()->last();
        $this->assertSame('Recommandations', $nouveau->titre);
        $this->actingAs($agent)->get(route('memoire.redaction', ['memoire' => $memoire, 'partie' => $nouveau->id]))
            ->assertOk()->assertSee('Chapitre III');

        $intro = $memoire->parties()->where('type', 'introduction')->firstOrFail();
        $this->actingAs($agent)->delete(route('memoire.parties.destroy', [$memoire, $intro]))->assertNotFound();

        $this->actingAs($agent)->delete(route('memoire.parties.destroy', [$memoire, $nouveau]))->assertRedirect();
        $this->assertSame(2, $memoire->fresh()->chapitresRediges()->count());
    }

    public function test_les_commentaires_de_relecture(): void
    {
        $user = User::factory()->client()->create();
        $memoire = $this->memoireDe($user);
        $memoire->preparerRedaction();
        $chapitre = $memoire->chapitresRediges()->first();
        $agent = User::factory()->secretariat()->create(['name' => 'Mariam']);

        // Le client ne commente pas : c'est la relecture du secrétariat.
        $this->actingAs($user)->postJson(route('memoire.commentaires.store', $memoire), [
            'partie_id' => $chapitre->id, 'texte' => 'Moi aussi',
        ])->assertForbidden();

        $autre = $this->memoireDe($user);
        $autre->preparerRedaction();
        $this->actingAs($agent)->postJson(route('memoire.commentaires.store', $memoire), [
            'partie_id' => $autre->parties()->first()->id, 'texte' => 'Mauvaise partie',
        ])->assertUnprocessable();

        $commentaire = $this->actingAs($agent)->postJson(route('memoire.commentaires.store', $memoire), [
            'partie_id' => $chapitre->id, 'extrait' => 'Revue de la littérature', 'texte' => 'Ajoutez deux auteurs burkinabè.',
        ])->assertCreated()->assertJson(['auteur' => 'Mariam', 'resolu' => false, 'extrait' => 'Revue de la littérature'])->json();

        $this->actingAs($user)->get(route('memoire.redaction', ['memoire' => $memoire, 'partie' => $chapitre->id]))
            ->assertOk()->assertSee('Ajoutez deux auteurs burkinab', false)->assertDontSee('Ajouter le commentaire');

        // Le client marque la remarque comme traitée, sans utiliser de modification.
        $this->actingAs($user)->patchJson(route('memoire.commentaires.update', [$memoire, $commentaire['id']]), ['resolu' => true])
            ->assertOk()->assertJson(['resolu' => true]);
        $this->assertSame(0, $memoire->fresh()->client_edits_count);
        $this->assertNotNull(MemoireCommentaire::find($commentaire['id'])->resolu_at);

        $this->actingAs($user)->deleteJson(route('memoire.commentaires.destroy', [$memoire, $commentaire['id']]))->assertForbidden();
        $this->actingAs($agent)->deleteJson(route('memoire.commentaires.destroy', [$memoire, $commentaire['id']]))->assertNoContent();
        $this->assertSame(0, MemoireCommentaire::count());

        $this->assertTrue(Historique::where('action', 'memoire.commentaire')->exists());
    }

    public function test_les_operations_de_l_editeur_se_lisent_en_lignes(): void
    {
        $lignes = Delta::lignes([
            ['insert' => 'A'],
            ['insert' => 'b', 'attributes' => ['bold' => true]],
            ['insert' => "\n", 'attributes' => ['header' => 2]],
            ['insert' => "\n\n", 'attributes' => ['table' => 'row-x']],
            ['insert' => 'fin sans retour'],
        ]);

        $this->assertCount(4, $lignes);
        $this->assertSame(['header' => 2], $lignes[0]['attributs']);
        $this->assertSame('b', $lignes[0]['morceaux'][1]['texte']);
        $this->assertSame(['table' => 'row-x'], $lignes[1]['attributs']);
        $this->assertSame('fin sans retour', $lignes[3]['morceaux'][0]['texte']);
        $this->assertSame(4, Delta::mots([['insert' => "L'eau potable au Burkina-Faso\n"]]));
    }
}
