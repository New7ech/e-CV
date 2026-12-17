<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Historique;
use App\Models\Memoire;
use App\Models\MemoireReference;
use App\Models\Modele;
use App\Models\User;
use App\Support\Bibliographie;
use App\Support\MemoireWord;
use App\Support\WordEnPdf;
use App\Support\WordEnPdfException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Symfony\Component\Process\ExecutableFinder;
use Tests\TestCase;
use ZipArchive;

/**
 * Mémoire, troisième palier : bibliographie au style du modèle, légendes et
 * listes des tableaux et des figures, export PDF.
 */
class MemoireBibliographieTest extends TestCase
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
            'plan' => "Cadre théorique\n- Concepts\nRésultats",
        ], $extra))->assertSessionHasNoErrors();

        return Memoire::latest('id')->firstOrFail();
    }

    private function memoireDuSecretariat(): array
    {
        $agent = User::factory()->secretariat()->create();
        $client = Client::create(['nom' => 'Awa', 'telephone' => '70000000']);

        return [$agent, $this->memoireDe($agent, ['client_id' => $client->id])];
    }

    private function reference(array $champs): MemoireReference
    {
        return new MemoireReference($champs);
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
        foreach (['word/document.xml', 'word/styles.xml'] as $name) {
            $parts[$name] = (string) $zip->getFromName($name);
        }
        $zip->close();
        @unlink($path);

        return $parts;
    }

    public function test_les_references_se_mettent_en_forme_en_apa(): void
    {
        $apa = Bibliographie::pourModele('APA (7e édition)');
        $this->assertFalse($apa->estIeee());

        $ouvrage = $this->reference([
            'type' => 'ouvrage', 'auteurs' => "KI-ZERBO, Joseph\nOUÉDRAOGO, Awa Marie", 'annee' => '1972',
            'titre' => 'Histoire de l\'Afrique noire', 'edition' => '2', 'editeur' => 'Hatier', 'lieu' => 'Paris',
        ]);
        $this->assertSame(
            'KI-ZERBO, J. et OUÉDRAOGO, A. M. (1972). Histoire de l\'Afrique noire (2e éd.). Paris : Hatier.',
            Bibliographie::texte($apa->entree($ouvrage)),
        );
        $this->assertSame([['Histoire de l\'Afrique noire', true]], array_values(array_filter($apa->entree($ouvrage), fn ($m) => $m[1])));
        $this->assertSame('(KI-ZERBO et OUÉDRAOGO, 1972)', $apa->citation($ouvrage));

        $article = $this->reference([
            'type' => 'article', 'auteurs' => "SAWADOGO, Issa\nTRAORÉ, Ali\nZONGO, Paul", 'annee' => '2021',
            'titre' => 'La gestion des forages', 'source' => 'Revue d\'hydrologie', 'volume' => '12', 'numero' => '3',
            'pages' => '45-60', 'url' => '10.1000/xyz123',
        ]);
        $this->assertSame(
            'SAWADOGO, I., TRAORÉ, A. et ZONGO, P. (2021). La gestion des forages. Revue d\'hydrologie, 12(3), 45–60. https://doi.org/10.1000/xyz123',
            Bibliographie::texte($apa->entree($article)),
        );
        $this->assertSame('(SAWADOGO et al., 2021)', $apa->citation($article));

        $site = $this->reference([
            'type' => 'web', 'auteurs' => 'Institut national de la statistique et de la démographie', 'titre' => 'Annuaire statistique',
            'source' => 'INSD', 'url' => 'https://www.insd.bf/annuaire', 'consulte_le' => '2026-03-05',
        ]);
        $this->assertSame(
            'Institut national de la statistique et de la démographie. (s.d.). Annuaire statistique. INSD. Consulté le 5 mars 2026, à l\'adresse https://www.insd.bf/annuaire',
            Bibliographie::texte($apa->entree($site)),
        );

        // Ordre alphabétique des auteurs, sans tenir compte des accents.
        $tries = $apa->trier(collect([$site, $article, $ouvrage]))->map(fn ($r) => $r->listeAuteurs()[0])->all();
        $this->assertSame(['Institut national de la statistique et de la démographie', 'KI-ZERBO, Joseph', 'SAWADOGO, Issa'], $tries);
    }

    public function test_les_references_se_mettent_en_forme_en_ieee(): void
    {
        $ieee = Bibliographie::pourModele('IEEE');
        $this->assertTrue($ieee->estIeee());

        $article = $this->reference([
            'type' => 'article', 'auteurs' => "SAWADOGO, Issa\nTRAORÉ, Ali", 'annee' => '2021',
            'titre' => 'La gestion des forages', 'source' => 'Revue d\'hydrologie', 'volume' => '12', 'numero' => '3', 'pages' => '45-60',
        ]);
        $texte = Bibliographie::texte($ieee->entree($article));
        $this->assertStringStartsWith('I. SAWADOGO et A. TRAORÉ, « La gestion des forages », ', $texte);
        $this->assertStringContainsString('vol. 12, no. 3, pp. 45–60, 2021.', $texte);
        $this->assertSame('[4]', $ieee->citation($article, 4));
    }

    public function test_le_secretariat_saisit_les_references_et_le_word_les_reprend(): void
    {
        [$agent, $memoire] = $this->memoireDuSecretariat();

        $this->actingAs($agent)->get(route('memoire.bibliographie', $memoire))->assertOk()
            ->assertSee('Style APA (7e édition)')
            ->assertSee('Aucune référence');

        $this->actingAs($agent)->post(route('memoire.references.store', $memoire), [
            'type' => 'ouvrage', 'auteurs' => " ZONGO, Paul \n\n", 'annee' => '2019', 'titre' => 'L\'eau au Sahel',
            'editeur' => 'L\'Harmattan', 'lieu' => 'Paris',
            // Un champ qui ne sert pas pour un ouvrage n'est pas gardé.
            'volume' => '9',
        ])->assertRedirect(route('memoire.bibliographie', $memoire))->assertSessionHasNoErrors();

        $this->actingAs($agent)->post(route('memoire.references.store', $memoire), [
            'type' => 'these', 'auteurs' => 'BAMOGO, Léa', 'annee' => '2023', 'titre' => 'Forages et santé',
            'source' => 'Mémoire de Master', 'editeur' => 'Université Joseph Ki-Zerbo',
        ])->assertSessionHasNoErrors();

        $this->actingAs($agent)->post(route('memoire.references.store', $memoire), ['type' => 'ouvrage', 'auteurs' => '', 'titre' => ''])
            ->assertSessionHasErrors(['auteurs', 'titre']);

        $zongo = MemoireReference::where('titre', 'L\'eau au Sahel')->firstOrFail();
        $this->assertSame('ZONGO, Paul', $zongo->auteurs);
        $this->assertNull($zongo->volume);
        $this->assertSame(2, Historique::where('action', 'memoire.bibliographie')->count());

        $this->actingAs($agent)->get(route('memoire.bibliographie', $memoire))->assertOk()
            ->assertSee('2 référence(s)')
            ->assertSee('<em>L&#039;eau au Sahel</em>', false)
            ->assertSee('(ZONGO, 2019)')
            ->assertSeeInOrder(['BAMOGO, L.', 'ZONGO, P.']);

        $this->actingAs($agent)->put(route('memoire.references.update', [$memoire, $zongo]), [
            'type' => 'ouvrage', 'auteurs' => 'ZONGO, Paul', 'annee' => '2020', 'titre' => 'L\'eau au Sahel', 'editeur' => 'L\'Harmattan', 'lieu' => 'Paris',
        ])->assertSessionHasNoErrors();
        $this->assertSame('2020', $zongo->fresh()->annee);

        $doc = $this->docx($this->actingAs($agent)->get(route('memoire.word', $memoire)))['word/document.xml'];
        $this->assertStringNotContainsString('[Références classées', $doc);
        $this->assertMatchesRegularExpression('#BAMOGO, L\..*ZONGO, P\. \(2020\)#s', $doc);
        $this->assertMatchesRegularExpression('#<w:i w:val="1"/>.*?<w:t[^>]*>L\'eau au Sahel</w:t>#s', $doc);
        $this->assertStringContainsString('w:hanging="720"', $doc, 'Retrait suspendu de 1,27 cm.');

        // Une référence d'un autre mémoire ne se modifie pas d'ici.
        [, $autre] = $this->memoireDuSecretariat();
        $this->actingAs($agent)->delete(route('memoire.references.destroy', [$autre, $zongo]))->assertNotFound();

        $this->actingAs($agent)->delete(route('memoire.references.destroy', [$memoire, $zongo]))->assertRedirect();
        $this->assertSame(1, $memoire->references()->count());
    }

    public function test_en_ieee_l_ordre_se_choisit(): void
    {
        [$agent, $memoire] = $this->memoireDuSecretariat();
        $memoire->modele->update(['reglages' => array_merge($memoire->reglages(), ['citations' => 'IEEE'])]);
        $this->assertSame('IEEE', $memoire->fresh()->reglages()['citations'], 'Le réglage du modèle choisit le style.');

        foreach (['Premier', 'Second'] as $titre) {
            $this->actingAs($agent)->post(route('memoire.references.store', $memoire), [
                'type' => 'rapport', 'auteurs' => 'Ministère de l\'Eau', 'annee' => '2020', 'titre' => $titre,
            ])->assertSessionHasNoErrors();
        }
        $second = MemoireReference::where('titre', 'Second')->firstOrFail();

        $this->actingAs($agent)->post(route('memoire.references.deplacer', [$memoire, $second]), ['sens' => 'haut'])->assertRedirect();
        $this->actingAs($agent)->get(route('memoire.bibliographie', $memoire))->assertOk()
            ->assertSee('Style IEEE')
            ->assertSeeInOrder(['[1]', 'Second', '[2]', 'Premier']);

        $doc = $this->docx($this->actingAs($agent)->get(route('memoire.word', $memoire)))['word/document.xml'];
        $this->assertMatchesRegularExpression('#\[1\].*Second.*\[2\].*Premier#s', $doc);
    }

    public function test_le_client_saisit_ses_references_pendant_une_modification(): void
    {
        $user = User::factory()->client()->create();
        $memoire = $this->memoireDe($user);
        $memoire->preparerRedaction();
        $champs = ['type' => 'ouvrage', 'auteurs' => 'ZONGO, Paul', 'annee' => '2019', 'titre' => 'L\'eau au Sahel'];

        $this->actingAs($user)->get(route('memoire.bibliographie', $memoire))->assertOk()
            ->assertSee('Lecture seule')
            ->assertDontSee('Ajouter une référence');
        $this->actingAs($user)->post(route('memoire.references.store', $memoire), $champs)->assertForbidden();

        $this->actingAs($user)->post(route('memoire.redaction.commencer', $memoire))->assertRedirect();
        $this->actingAs($user)->get(route('memoire.bibliographie', $memoire))->assertSee('Ajouter une référence');
        $this->actingAs($user)->post(route('memoire.references.store', $memoire), $champs)->assertSessionHasNoErrors();
        $this->actingAs($user)->post(route('memoire.references.store', $memoire), ['titre' => 'Autre'] + $champs)->assertSessionHasNoErrors();
        $this->assertSame(1, $memoire->fresh()->client_edits_count, 'La modification compte une fois, au premier changement.');

        // Un autre client ne voit pas cette bibliographie.
        $intrus = User::factory()->client()->create();
        $this->actingAs($intrus)->get(route('memoire.bibliographie', $memoire))->assertForbidden();
    }

    public function test_les_legendes_forment_les_listes_des_tableaux_et_des_figures(): void
    {
        [$agent, $memoire] = $this->memoireDuSecretariat();
        $memoire->preparerRedaction();
        $chapitre = $memoire->chapitresRediges()->first();

        $this->actingAs($agent)->putJson(route('memoire.parties.update', [$memoire, $chapitre]), [
            'version' => $chapitre->version,
            'titre' => 'Cadre',
            'contenu' => ['ops' => [
                ['insert' => 'Répartition des forages {par région}'],
                ['insert' => "\n", 'attributes' => ['legende' => 'tableau']],
                ['insert' => 'Nord'],
                ['insert' => "\n", 'attributes' => ['table' => 'row-a1']],
                ['insert' => 'Carte de la zone'],
                ['insert' => "\n", 'attributes' => ['legende' => 'figure']],
                ['insert' => 'Légende et titre'],
                ['insert' => "\n", 'attributes' => ['legende' => 'figure', 'header' => 2]],
                ['insert' => 'Pas une légende'],
                ['insert' => "\n", 'attributes' => ['legende' => 'autre']],
            ]],
        ])->assertOk();

        $this->assertSame(['legende' => 'tableau'], $chapitre->fresh()->ops()[1]['attributes']);
        $ops = $chapitre->fresh()->ops();
        $this->assertSame(['legende' => 'figure'], $ops[7]['attributes'], 'Une légende n\'est pas aussi un titre.');
        $this->assertArrayNotHasKey('attributes', end($ops), 'Une valeur inconnue est retirée.');

        $docx = $this->docx($this->actingAs($agent)->get(route('memoire.word', $memoire)));
        $doc = $docx['word/document.xml'];

        $this->assertStringContainsString('SEQ Tableau \* ARABIC', $doc);
        $this->assertStringContainsString('SEQ Figure \* ARABIC', $doc);
        $this->assertStringContainsString('Répartition des forages (par région)', $doc, 'Les accolades ne créent pas de champ.');
        $this->assertStringContainsString('TOC \h \z \c "Tableau"', $doc);
        $this->assertStringContainsString('TOC \h \z \c "Figure"', $doc);
        $this->assertStringNotContainsString('ECV-LISTE-', $doc);
        $this->assertStringContainsString('<w:outlineLvl w:val="0"/>', $docx['word/styles.xml']);
        $this->assertStringContainsString('<w:outlineLvl w:val="2"/>', $docx['word/styles.xml']);

        // Sans légende, la liste garde sa consigne.
        [, $vide] = $this->memoireDuSecretariat();
        $doc = $this->docx($this->actingAs($agent)->get(route('memoire.word', $vide)))['word/document.xml'];
        $this->assertStringNotContainsString('TOC \h \z \c', $doc);
        $this->assertStringContainsString('[Ajoutez des légendes « Tableau »', $doc);
    }

    public function test_le_pdf_vient_du_word_converti(): void
    {
        [$agent, $memoire] = $this->memoireDuSecretariat();

        $faux = new class extends WordEnPdf
        {
            public ?string $recu = null;

            public function convertir(string $docx): string
            {
                $this->recu = file_get_contents($docx);
                $pdf = tempnam(sys_get_temp_dir(), 'pdf-');
                file_put_contents($pdf, '%PDF-1.7 test');

                return $pdf;
            }
        };
        $this->app->instance(WordEnPdf::class, $faux);

        $response = $this->actingAs($agent)->get(route('memoire.pdf', $memoire))->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('memoire-sawadogo-issa.pdf', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('PK', (string) $faux->recu, 'Le convertisseur reçoit le fichier Word.');

        // Un client ne télécharge pas le mémoire d'un autre.
        $this->actingAs(User::factory()->client()->create())->get(route('memoire.pdf', $memoire))->assertForbidden();
    }

    public function test_sans_libreoffice_le_pdf_renvoie_un_message_clair(): void
    {
        [$agent, $memoire] = $this->memoireDuSecretariat();

        $this->app->instance(WordEnPdf::class, new class extends WordEnPdf
        {
            public function convertir(string $docx): string
            {
                throw new WordEnPdfException(installation: true);
            }
        });

        $this->actingAs($agent)->from(route('memoire.edit', $memoire))->get(route('memoire.pdf', $memoire))
            ->assertRedirect(route('memoire.edit', $memoire))
            ->assertSessionHas('erreur', 'L\'export PDF n\'est pas encore installé sur ce serveur : téléchargez le Word en attendant.');

        // Un programme introuvable est reconnu comme un manque d'installation.
        config(['services.libreoffice.python' => '/chemin/introuvable/python3']);
        $docx = (new MemoireWord($memoire))->saveTemporary();
        try {
            (new WordEnPdf)->convertir($docx);
            $this->fail('La conversion aurait dû échouer.');
        } catch (WordEnPdfException $e) {
            $this->assertTrue($e->installation);
        } finally {
            @unlink($docx);
        }
    }

    /**
     * La vraie conversion, quand LibreOffice est installé sur la machine de test.
     */
    public function test_libreoffice_remplit_le_sommaire_et_les_listes(): void
    {
        $finder = new ExecutableFinder;
        if (! $finder->find('soffice') || ! $finder->find('pdftotext') || trim((string) shell_exec('python3 -c "import uno; print(1)" 2>/dev/null')) !== '1') {
            $this->markTestSkipped('LibreOffice, python3-uno ou pdftotext ne sont pas installés.');
        }

        [$agent, $memoire] = $this->memoireDuSecretariat();
        $memoire->preparerRedaction();
        $chapitre = $memoire->chapitresRediges()->first();
        $this->actingAs($agent)->putJson(route('memoire.parties.update', [$memoire, $chapitre]), [
            'version' => $chapitre->version,
            'titre' => 'Cadre',
            'contenu' => ['ops' => [
                ['insert' => 'Concepts'],
                ['insert' => "\n", 'attributes' => ['header' => 2]],
                ['insert' => 'Répartition des forages'],
                ['insert' => "\n", 'attributes' => ['legende' => 'tableau']],
                ['insert' => 'Nord'],
                ['insert' => "\n", 'attributes' => ['table' => 'row-a1']],
                ['insert' => 'Carte de la zone'],
                ['insert' => "\n", 'attributes' => ['legende' => 'figure']],
            ]],
        ])->assertOk();
        $this->actingAs($agent)->post(route('memoire.references.store', $memoire), [
            'type' => 'ouvrage', 'auteurs' => 'ZONGO, Paul', 'annee' => '2019', 'titre' => 'L\'eau au Sahel',
        ])->assertSessionHasNoErrors();

        $response = $this->actingAs($agent)->get(route('memoire.pdf', $memoire))->assertOk();
        $pdf = $response->baseResponse->getFile()->getPathname();
        $this->assertStringStartsWith('%PDF', (string) file_get_contents($pdf, length: 4));
        $texte = (string) shell_exec('pdftotext -layout '.escapeshellarg($pdf).' -');
        @unlink($pdf);

        $this->assertMatchesRegularExpression('/Tableau 1 : Répartition des forages\s*\.+\s*\d+/u', $texte, 'La liste des tableaux a ses numéros de page.');
        $this->assertMatchesRegularExpression('/Figure 1 : Carte de la zone\s*\.+\s*\d+/u', $texte);
        $this->assertMatchesRegularExpression('/1\.1\. Concepts\s*\.+\s*\d+/u', $texte, 'Le sommaire est rempli.');
        $this->assertStringContainsString('ZONGO, P. (2019). L\'eau au Sahel.', $texte);
    }
}
