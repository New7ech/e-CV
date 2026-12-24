<?php

namespace Tests\Feature;

use App\Models\Cv;
use App\Models\Education;
use App\Models\Experience;
use App\Models\Lettre;
use App\Models\Modele;
use App\Models\Skill;
use App\Models\User;
use App\Support\CvTheme;
use App\Support\CvWord;
use App\Support\LettreWord;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Modèles de CV et de lettre « réglables » : créés dans l'administration, sans code.
 */
class ModelesReglablesTest extends TestCase
{
    use RefreshDatabase;

    public static function exemples(): array
    {
        return collect(CvTheme::EXEMPLES)->keys()->mapWithKeys(fn ($k) => [$k => [$k]])->all();
    }

    private function cv(int $experiences, int $formations, int $competences, array $reglages): Cv
    {
        $cv = new Cv([
            'prenom' => 'Awa', 'nom' => 'Ouédraogo', 'titre' => 'Assistante comptable', 'email' => 'awa@example.com',
            'telephone' => '70000000', 'adresse' => 'Koudougou', 'objectif' => 'Profil de test.',
            'langues' => "Mooré : maternelle\nDioula", 'interets' => "Lecture\nJardinage",
        ]);
        $cv->template = CvTheme::VUE;
        $cv->setRelation('modele', (new Modele)->forceFill(['vue' => CvTheme::VUE, 'reglages' => $reglages]));
        $liste = fn (int $n, callable $f) => collect($n ? range(1, $n) : [])->map($f);
        $cv->setRelation('experiences', $liste($experiences, fn ($i) => new Experience(['poste' => "Poste-$i.", 'entreprise' => "Société-$i. & Fils", 'periode' => "200$i", 'description' => "Saisie-$i.\nClassement-$i."])));
        $cv->setRelation('educations', $liste($formations, fn ($i) => new Education(['diplome' => "Diplôme-$i.", 'etablissement' => "École-$i.", 'dates' => "199$i"])));
        $cv->setRelation('skills', $liste($competences, fn ($i) => new Skill(['nom' => "Compétence-$i.", 'niveau' => $i % 2 ? 'avancé' : ''])));

        return $cv;
    }

    /** Textes qui doivent tous paraître, une seule fois (les niveaux reconnus deviennent des signes). */
    private function attendus(int $experiences, int $formations, int $competences): array
    {
        $textes = ['AWA OUÉDRAOGO', 'ASSISTANTE COMPTABLE', 'Profil de test.', 'Mooré', 'Dioula', 'Lecture', 'Jardinage', 'awa@example.com', '70000000', 'Koudougou'];
        foreach (['Poste' => $experiences, 'Saisie' => $experiences, 'Classement' => $experiences, 'Diplôme' => $formations, 'École' => $formations, 'Compétence' => $competences] as $mot => $n) {
            for ($i = 1; $i <= $n; $i++) {
                $textes[] = "$mot-$i.";
            }
        }

        return $textes;
    }

    private function texte(string $html): string
    {
        return html_entity_decode(strip_tags(preg_replace('#<(style|title)>.*?</\1>#s', '', $html)), ENT_QUOTES);
    }

    private function pages(Cv $cv): int
    {
        $pdf = Pdf::loadView('cv.templates.reglable', ['cv' => $cv]);
        $pdf->render();

        return $pdf->getDomPDF()->getCanvas()->get_page_count();
    }

    private function word(Cv $cv): string
    {
        $chemin = (new CvWord($cv, CvTheme::VUE))->enregistrerTemporaire();
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($chemin) === true);
        $document = $zip->getFromName('word/document.xml');
        $zip->close();
        unlink($chemin);
        // Un « & » mal échappé rendrait le fichier illisible pour Word.
        $this->assertTrue((new \DOMDocument)->loadXML($document));

        return html_entity_decode(strip_tags($document), ENT_QUOTES | ENT_XML1);
    }

    public function test_les_reglages_sont_nettoyes_et_les_textes_restent_lisibles(): void
    {
        $theme = CvTheme::depuis(['colonne' => 'milieu', 'couleur_colonne' => '#f2e6c9', 'couleur_accent' => 'rouge', 'bandeau' => '0', 'inconnu' => 'x', 'photo' => 'carree']);

        $this->assertSame('gauche', $theme['colonne']);
        $this->assertSame('F2E6C9', $theme['couleur_colonne']);
        $this->assertSame(CvTheme::DEFAUT['couleur_accent'], $theme['couleur_accent']);
        $this->assertFalse($theme['bandeau']);
        $this->assertSame('carree', $theme['photo']);
        $this->assertArrayNotHasKey('inconnu', CvTheme::nettoyer(['inconnu' => 'x']));
        // Colonne claire : texte foncé ; colonne foncée : texte blanc.
        $this->assertSame('2B2B2B', $theme['texte_colonne']);
        $this->assertSame('FFFFFF', CvTheme::depuis(['couleur_colonne' => '761A36'])['texte_colonne']);
    }

    public function test_un_niveau_ecrit_librement_devient_une_note_sur_cinq(): void
    {
        foreach (['4/5' => 4, '8/10' => 4, '80 %' => 4, 'avancé' => 4, 'Courant' => 4, 'langue maternelle' => null, 'maternelle' => 5,
            'intermédiaire' => 3, 'débutant' => 2, '' => null, 'trois ans' => null] as $niveau => $note) {
            $this->assertSame($note, CvTheme::niveau((string) $niveau), "« $niveau »");
        }
    }

    #[DataProvider('exemples')]
    public function test_un_cv_court_tient_sur_une_page_en_pdf_et_en_word(string $exemple): void
    {
        $cv = $this->cv(1, 1, 3, CvTheme::EXEMPLES[$exemple]['reglages']);
        $pdf = $this->texte(view('cv.templates.reglable', ['cv' => $cv])->render());
        $word = $this->word($cv);

        foreach ($this->attendus(1, 1, 3) as $texte) {
            $this->assertSame(1, substr_count($pdf, $texte), "PDF $exemple : $texte");
            $this->assertSame(1, substr_count($word, $texte), "Word $exemple : $texte");
        }
        $this->assertStringContainsString('Société-1. & Fils', $word);
        $this->assertSame(1, $this->pages($cv));
    }

    #[DataProvider('exemples')]
    public function test_un_cv_long_garde_tout_et_passe_a_la_page_suivante(string $exemple): void
    {
        $cv = $this->cv(9, 9, 40, CvTheme::EXEMPLES[$exemple]['reglages']);
        $pdf = $this->texte(view('cv.templates.reglable', ['cv' => $cv])->render());
        $word = $this->word($cv);

        foreach ($this->attendus(9, 9, 40) as $texte) {
            $this->assertSame(1, substr_count($pdf, $texte), "PDF $exemple : $texte");
            $this->assertSame(1, substr_count($word, $texte), "Word $exemple : $texte");
        }
        $this->assertGreaterThan(1, $this->pages($cv));

        // 40 compétences ne tiennent pas dans la colonne : elles passent dans la partie principale.
        $disposition = CvTheme::disposition($cv, CvTheme::pour($cv->modele));
        $this->assertContains('contact', $disposition['colonne']);
        $this->assertContains('competences', $disposition['suite']);
    }

    public function test_les_niveaux_en_toutes_lettres_gardent_le_texte(): void
    {
        $cv = $this->cv(1, 1, 3, ['niveaux' => 'texte']);
        $pdf = $this->texte(view('cv.templates.reglable', ['cv' => $cv])->render());

        $this->assertStringContainsString('Compétence-1. : avancé', $pdf);
        $this->assertStringContainsString('Mooré : maternelle', $pdf);
        $this->assertStringNotContainsString('●', $pdf);
    }

    public function test_sans_photo_un_rond_de_couleur_porte_cv(): void
    {
        $theme = CvTheme::depuis(CvTheme::EXEMPLES['prune']['reglages']);
        $cv = $this->cv(1, 1, 1, CvTheme::EXEMPLES['prune']['reglages']);

        // Le rond prend la couleur du bandeau, et le texte « CV » se détache en blanc.
        $this->assertSame(\App\Support\PhotoRonde::monogramme('CV', '3B2A35', 'FFFFFF'), CvTheme::photo($cv, $theme));
        $rond = imagecreatefromstring(base64_decode(substr(CvTheme::photo($cv, $theme), 22)));
        $this->assertSame(0x3B2A35, imagecolorat($rond, 300, 60) & 0xFFFFFF);
        $this->assertSame(127, imagecolorat($rond, 2, 2) >> 24);

        // Pour le PDF : anneau compris, sans aucune transparence (coins de la couleur de la colonne).
        $pdf = imagecreatefromstring(base64_decode(substr(CvTheme::photoAvecAnneau($cv, $theme), 22)));
        $this->assertSame(0xD9CFCB, imagecolorat($pdf, 1, 1) & 0xFFFFFF);
        $this->assertSame(0, imagecolorat($pdf, 1, 1) >> 24);
        $this->assertStringContainsString(CvTheme::photoAvecAnneau($cv, $theme), view('cv.templates.reglable', ['cv' => $cv])->render());
    }

    public function test_l_administrateur_cree_un_modele_reglable_sans_image(): void
    {
        Storage::fake('public');
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('admin.modeles.create'))->assertOk()->assertSee('Réglages du modèle')->assertSee("Partir d'un exemple", false);

        $this->actingAs($admin)->post(route('admin.modeles.store'), [
            'nom' => 'Sable et bleu',
            'type_document' => 'cv',
            'vue' => 'reglable',
            'theme' => ['colonne' => 'droite', 'bandeau' => '0', 'arrondi' => '1', 'couleur_colonne' => '#F2E6C9', 'couleur_bandeau' => '#000000',
                'couleur_accent' => '#1D4E89', 'photo' => 'carree', 'titres' => 'barre', 'niveaux' => 'barres', 'police_titres' => 'serif', 'source' => 'cv'],
            'actif' => '1',
            'ordre' => 20,
        ])->assertRedirect(route('admin.modeles.index'));

        $modele = Modele::where('nom', 'Sable et bleu')->firstOrFail();
        $this->assertSame('droite', $modele->reglages['colonne']);
        $this->assertSame('F2E6C9', $modele->reglages['couleur_colonne']);
        $this->assertFalse($modele->reglages['bandeau']);
        $this->assertArrayNotHasKey('source', $modele->reglages);
        // Sans image envoyée, la vignette est dessinée d'après les réglages.
        $this->assertStringStartsWith('modeles/auto-', $modele->apercu);
        $this->assertStringStartsWith("\x89PNG", Storage::disk('public')->get($modele->apercu));

        // Un client choisit ce modèle : son CV sort en PDF et en Word avec ces réglages.
        $client = User::factory()->client()->create();
        $this->actingAs($client)->post('/cv', ['prenom' => 'Awa', 'nom' => 'Ouédraogo', 'email' => 'awa@example.com', 'modele_id' => $modele->id])->assertSessionHasNoErrors();
        $cv = Cv::latest('id')->firstOrFail();
        $this->assertSame('reglable', $cv->template);
        $this->actingAs($client)->get(route('cv.pdf', $cv))->assertOk();
        $agent = User::factory()->secretariat()->create();
        $this->actingAs($agent)->get(route('cv.word', $cv))->assertOk();
    }

    public function test_la_vignette_et_l_exemple_sont_reserves_a_l_administrateur(): void
    {
        $admin = User::factory()->admin()->create();
        $agent = User::factory()->secretariat()->create();
        $theme = ['colonne' => 'droite', 'couleur_colonne' => '#4E7A55', 'titres' => 'pastille'];

        $png = $this->actingAs($admin)->get(route('admin.modeles.vignette', ['type' => 'cv', 'theme' => $theme]))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertStringStartsWith("\x89PNG", $png->getContent());
        $this->actingAs($admin)->get(route('admin.modeles.vignette', ['type' => 'lettre', 'theme' => ['source' => 'propre', 'bandeau' => '0']]))->assertOk();

        $pdf = $this->actingAs($admin)->post(route('admin.modeles.exemple'), ['type_document' => 'cv', 'theme' => $theme])->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $pdf = $this->actingAs($admin)->put(route('admin.modeles.exemple'), ['type_document' => 'lettre', 'theme' => ['source' => 'propre', 'couleur_bandeau' => '#1F4E5F']])->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $this->actingAs($agent)->get(route('admin.modeles.vignette', ['type' => 'cv']))->assertForbidden();
        $this->actingAs($agent)->post(route('admin.modeles.exemple'), ['type_document' => 'cv'])->assertForbidden();
    }

    public function test_la_lettre_assortie_prend_les_couleurs_du_cv(): void
    {
        $client = User::factory()->client()->create();
        $grenat = Modele::where('nom', CvTheme::EXEMPLES['grenat']['nom'])->firstOrFail();
        $assortie = Modele::ofType('lettre')->where('vue', 'reglable')->firstOrFail();

        $this->actingAs($client)->post('/cv', ['prenom' => 'Awa', 'nom' => 'Ouédraogo', 'email' => 'awa@example.com', 'modele_id' => $grenat->id]);
        $cv = Cv::latest('id')->firstOrFail();
        $this->actingAs($client)->get(route('letter.create', ['cv' => $cv->id]))
            ->assertOk()
            ->assertViewHas('values', fn ($v) => $v['modele_id'] === $assortie->id);

        $this->actingAs($client)->post(route('letter.store'), [
            'modele_id' => $assortie->id, 'cv_id' => $cv->id, 'nom_complet' => 'Awa Ouédraogo', 'email' => 'awa@example.com',
            'ville' => 'Ouagadougou', 'entreprise' => 'Kaboré & Associés', 'poste' => 'Comptable',
            'corps' => "Madame, Monsieur,\n\nMa candidature.\n\nSalutations distinguées.",
        ])->assertSessionHasNoErrors();
        $lettre = Lettre::latest('id')->firstOrFail();

        // Grenat : pas de bandeau, nom en grenat, police à empattement.
        $couleurs = LettreWord::couleurs($lettre);
        $this->assertSame(['fond' => '761A36', 'bandeau' => false, 'serif' => true], array_intersect_key($couleurs, array_flip(['fond', 'bandeau', 'serif'])));
        $html = view('letter.templates.reglable', ['lettre' => $lettre])->render();
        $this->assertStringContainsString('#761A36', $html);
        $this->assertStringContainsString('Kaboré &amp; Associés', $html);

        $agent = User::factory()->secretariat()->create();
        $this->actingAs($agent)->get(route('letter.pdf', $lettre))->assertOk();
        $this->actingAs($agent)->get(route('letter.word', $lettre))->assertOk();

        // Une lettre réglable à ses propres couleurs ne suit pas le CV.
        $assortie->update(['reglages' => ['source' => 'propre', 'couleur_bandeau' => '1F4E5F', 'couleur_colonne' => '1F4E5F', 'couleur_accent' => 'C8963E', 'bandeau' => true]]);
        $this->assertSame('1F4E5F', LettreWord::couleurs($lettre->fresh())['fond']);
        $this->assertTrue(LettreWord::couleurs($lettre->fresh())['bandeau']);
    }
}
