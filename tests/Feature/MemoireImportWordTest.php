<?php

namespace Tests\Feature;

use App\Models\Memoire;
use App\Models\MemoirePartie;
use App\Models\Modele;
use App\Models\User;
use App\Support\Delta;
use App\Support\ReferenceDepuisTexte;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use Tests\TestCase;

/**
 * Le secrétariat reprend le mémoire Word de l'étudiant : le texte est découpé
 * en parties et remis au format de l'établissement.
 */
class MemoireImportWordTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function memoire(User $agent): Memoire
    {
        $client = User::factory()->client()->create();
        $this->actingAs($agent)->post(route('memoire.store'), [
            'client_id' => $client->client->id,
            'modele_id' => Modele::ofType(Modele::TYPE_MEMOIRE)->where('vue', 'ujkz')->firstOrFail()->id,
            'titre' => 'Le pétrole au Burkina Faso',
            'auteur' => 'SINARE Mahamadi',
            'diplome' => 'Mémoire de Master',
            'annee_academique' => '2025-2026',
            'plan' => "Premier chapitre\nDeuxième chapitre",
        ])->assertSessionHasNoErrors();

        return Memoire::latest('id')->firstOrFail();
    }

    /**
     * Un mémoire d'étudiant comme on en reçoit : page de garde, sommaire,
     * titres en style « Titre 1 / Titre 2 », liste, tableau, image, bibliographie.
     */
    private function fichierEtudiant(): UploadedFile
    {
        $word = new PhpWord;
        $word->addTitleStyle(1, ['bold' => true, 'size' => 14]);
        $word->addTitleStyle(2, ['bold' => true, 'size' => 12]);
        $section = $word->addSection();
        $section->addText('UNIVERSITÉ JOSEPH KI-ZERBO');
        $section->addText('THÈME : LE PÉTROLE');
        $section->addTitle('SOMMAIRE', 1);
        $section->addText('Introduction ........ 1');
        $section->addTitle('DÉDICACE', 1);
        $section->addText('À ma mère.');
        $section->addTitle('INTRODUCTION GÉNÉRALE', 1);
        $run = $section->addTextRun();
        $run->addText('Le pétrole occupe une place ');
        $run->addText('centrale', ['bold' => true]);
        $run->addText(' dans l\'économie.');
        $section->addTitle('PREMIÈRE PARTIE : CADRE THÉORIQUE', 1);
        $section->addTitle('CHAPITRE I : CLARIFICATION DES CONCEPTS', 1);
        $section->addText('Ce chapitre présente les concepts.');
        $section->addTitle('1.1. Le pétrole brut', 2);
        $section->addListItem('premier élément', 0);
        $section->addText('Tableau 1 : Production par année');
        $table = $section->addTable();
        foreach ([['Année', 'Production'], ['2020', '120']] as $ligne) {
            $table->addRow();
            foreach ($ligne as $cellule) {
                $table->addCell(2000)->addText($cellule);
            }
        }
        $image = imagecreatetruecolor(40, 30);
        $png = tempnam(sys_get_temp_dir(), 'img').'.png';
        imagepng($image, $png);
        $section->addImage($png, ['width' => 40, 'height' => 30]);
        $section->addText('Figure 1 : Évolution des importations');
        $section->addTitle('CHAPITRE II : MÉTHODOLOGIE', 1);
        $section->addText('Enquête menée à Ouagadougou.');
        $section->addTitle('CONCLUSION GÉNÉRALE', 1);
        $section->addText('Le pétrole reste stratégique.');
        $section->addTitle('BIBLIOGRAPHIE', 1);
        $section->addText('Kaboré, A. et Traoré, S. (2019). Le pétrole au Sahel. Ouagadougou : Presses de l\'UJKZ.');
        $section->addText('Une ligne qui n\'est pas une référence');

        $chemin = tempnam(sys_get_temp_dir(), 'etudiant').'.docx';
        IOFactory::createWriter($word, 'Word2007')->save($chemin);

        return new UploadedFile($chemin, 'memoire.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', null, true);
    }

    public function test_le_word_de_l_etudiant_est_decoupe_en_parties(): void
    {
        $agent = User::factory()->secretariat()->create();
        $memoire = $this->memoire($agent);

        $this->actingAs($agent)->post(route('memoire.importer', $memoire), ['fichier' => $this->fichierEtudiant()])
            ->assertRedirect(route('memoire.redaction', $memoire))
            ->assertSessionHas('status', fn ($s) => str_contains($s, '2 chapitre(s), 1 tableau(x), 1 image(s), 1 référence(s)'))
            ->assertSessionHas('references_a_saisir', ['Une ligne qui n\'est pas une référence']);

        $parties = $memoire->fresh()->partiesOrdonnees()->keyBy(fn ($p) => $p->type.$p->ordre);

        $this->assertSame("À ma mère.\n", Delta::texte($parties['dedicace0']->ops()));
        $intro = $parties['introduction0']->ops();
        $this->assertContains(['insert' => 'centrale', 'attributes' => ['bold' => true]], $intro);
        $this->assertStringNotContainsString('PREMIÈRE PARTIE', Delta::texte($intro));

        $chapitres = $memoire->fresh()->chapitresRediges();
        $this->assertSame(['Clarification des concepts', 'Méthodologie'], $chapitres->pluck('titre')->all());

        $lignes = Delta::lignes($chapitres[0]->ops());
        $attributs = array_column($lignes, 'attributs');
        $this->assertContains(['header' => 2], $attributs);
        $this->assertContains(['list' => 'bullet'], $attributs);
        $this->assertContains(['legende' => 'tableau'], $attributs);
        $this->assertContains(['legende' => 'figure'], $attributs);
        $this->assertCount(4, array_filter($attributs, fn ($a) => isset($a['table'])));
        $titre = collect($lignes)->first(fn ($l) => ($l['attributs']['header'] ?? null) === 2);
        $this->assertSame('Le pétrole brut', $titre['morceaux'][0]['texte']);
        $image = collect($chapitres[0]->ops())->first(fn ($op) => is_array($op['insert']));
        $this->assertNotNull(\App\Http\Controllers\MemoireRedactionController::cheminImage($memoire, $image['insert']['image']));

        $reference = $memoire->references()->firstOrFail();
        $this->assertSame("Kaboré, A.\nTraoré, S.", $reference->auteurs);
        $this->assertSame('2019', $reference->annee);
        $this->assertSame('Le pétrole au Sahel', $reference->titre);
        $this->assertSame('Ouagadougou', $reference->lieu);

        // Le mémoire remis au format sort en Word.
        $this->actingAs($agent)->get(route('memoire.word', $memoire))->assertOk();
    }

    public function test_un_fichier_qui_n_est_pas_un_word_est_refuse(): void
    {
        $agent = User::factory()->secretariat()->create();
        $memoire = $this->memoire($agent);

        $this->actingAs($agent)->post(route('memoire.importer', $memoire), [
            'fichier' => UploadedFile::fake()->create('memoire.pdf', 100, 'application/pdf'),
        ])->assertSessionHasErrors('fichier');

        $this->assertSame(0, MemoirePartie::where('memoire_id', $memoire->id)->where('mots', '>', 0)->count());
    }

    public function test_une_reference_d_article_est_bien_rangee(): void
    {
        $this->assertSame([
            'type' => 'article',
            'auteurs' => 'Ouédraogo, M.',
            'annee' => '2021',
            'titre' => 'Les prix du carburant',
            'source' => 'Revue d\'économie africaine',
            'volume' => '12',
            'numero' => '3',
            'pages' => '45-67',
        ], ReferenceDepuisTexte::lire('Ouédraogo, M. (2021). Les prix du carburant. Revue d\'économie africaine, 12(3), 45–67.'));

        $this->assertNull(ReferenceDepuisTexte::lire('Site du ministère, consulté en 2023.'));
    }
}
