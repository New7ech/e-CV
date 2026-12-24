<?php

namespace Tests\Feature;

use App\Ia\LettreRedaction;
use App\Models\Cv;
use App\Models\Education;
use App\Models\Experience;
use App\Models\Lettre;
use App\Models\Skill;
use App\Support\CvMesure;
use App\Support\CvWord;
use Barryvdh\DomPDF\Facade\Pdf;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Chaque modèle de CV affiche tout ce qui est saisi, même quand le CV est long.
 */
class CvModelesTest extends TestCase
{
    public static function modeles(): array
    {
        return collect(['classic', 'modern', 'minimalist', 'creative', 'marine', 'rouge'])->mapWithKeys(fn ($m) => [$m => [$m]])->all();
    }

    private function cv(int $experiences, int $formations, int $competences): Cv
    {
        $cv = new Cv([
            'prenom' => 'Awa', 'nom' => 'Ouédraogo', 'titre' => 'Assistante comptable', 'email' => 'awa@example.com',
            'telephone' => '70000000', 'adresse' => 'Koudougou', 'objectif' => 'Profil de test.',
            'langues' => "Mooré : maternelle\nDioula", 'interets' => "Lecture\nJardinage",
        ]);
        $liste = fn (int $n, callable $f) => collect($n ? range(1, $n) : [])->map($f);
        $cv->setRelation('experiences', $liste($experiences, fn ($i) => new Experience(['poste' => "Poste-$i.", 'entreprise' => "Société-$i.", 'periode' => "200$i", 'description' => "Saisie-$i.\nClassement-$i."])));
        $cv->setRelation('educations', $liste($formations, fn ($i) => new Education(['diplome' => "Diplôme-$i.", 'etablissement' => "École-$i.", 'dates' => "199$i"])));
        $cv->setRelation('skills', $liste($competences, fn ($i) => new Skill(['nom' => "Compétence-$i.", 'niveau' => ''])));

        return $cv;
    }

    private function attendus(int $experiences, int $formations, int $competences): array
    {
        $textes = ['Assistante comptable', 'Profil de test.', 'Mooré', 'maternelle', 'Dioula', 'Lecture', 'Jardinage', 'awa@example.com'];
        foreach (['Poste' => $experiences, 'Saisie' => $experiences, 'Classement' => $experiences, 'Diplôme' => $formations, 'École' => $formations, 'Compétence' => $competences] as $mot => $n) {
            for ($i = 1; $i <= $n; $i++) {
                $textes[] = "$mot-$i.";
            }
        }

        return $textes;
    }

    #[DataProvider('modeles')]
    public function test_un_cv_court_affiche_tout_sur_une_page(string $modele): void
    {
        $html = html_entity_decode(view("cv.templates.$modele", ['cv' => $this->cv(1, 1, 3)])->render(), ENT_QUOTES);

        foreach ($this->attendus(1, 1, 3) as $texte) {
            $this->assertSame(1, substr_count(strip_tags(preg_replace('#<(style|title)>.*?</\1>#s', '', $html)), $texte), "$modele : $texte");
        }
        $this->assertDoesNotMatchRegularExpression('/Compétence-1\.\s*[:-]/u', strip_tags($html));
        $this->assertSame(1, $this->pages($modele, $this->cv(1, 1, 3)));
    }

    #[DataProvider('modeles')]
    public function test_un_cv_long_garde_tout_et_continue_a_la_page_suivante(string $modele): void
    {
        $cv = $this->cv(9, 9, 40);
        $html = html_entity_decode(view("cv.templates.$modele", ['cv' => $cv])->render(), ENT_QUOTES);
        $texte = strip_tags(preg_replace('#<(style|title)>.*?</\1>#s', '', $html));

        foreach ($this->attendus(9, 9, 40) as $attendu) {
            $this->assertSame(1, substr_count($texte, $attendu), "$modele : $attendu");
        }
        $this->assertGreaterThan(1, $this->pages($modele, $cv));
    }

    public function test_le_word_des_modeles_figes_garde_tout_et_n_a_pas_de_hauteur_bloquee(): void
    {
        foreach (['marine', 'rouge'] as $modele) {
            $chemin = (new CvWord($this->cv(9, 9, 40), $modele))->enregistrerTemporaire();
            $zip = new \ZipArchive;
            $this->assertTrue($zip->open($chemin) === true);
            $document = $zip->getFromName('word/document.xml');
            $zip->close();
            unlink($chemin);

            foreach ($this->attendus(9, 9, 40) as $texte) {
                $this->assertStringContainsString($texte, $document, "$modele : $texte");
            }
            // Seul le bandeau du modèle rouge a une hauteur fixe.
            $this->assertSame($modele === 'rouge' ? 1 : 0, preg_match_all('/<w:trHeight[^>]*w:hRule="exact"/', $document));
        }
    }

    public function test_une_longue_adresse_e_mail_est_coupee_avant_l_arobase(): void
    {
        $this->assertSame(['awa@example.com'], CvMesure::contact('awa@example.com', 13, 55)['lignes']);
        $this->assertSame(
            ['awa.ouedraogo.kabore.comptabilite', '@example.com'],
            CvMesure::contact('awa.ouedraogo.kabore.comptabilite@example.com', 13, 55)['lignes']
        );
    }

    public function test_la_lettre_ecrit_d_apostrophe_devant_une_voyelle(): void
    {
        foreach (['Assistante comptable' => 'poste d\'assistante comptable', 'Comptable' => 'poste de comptable'] as $poste => $attendu) {
            $corps = (new LettreRedaction(['poste' => $poste, 'entreprise' => 'Test']))->brouillonSansIa();
            $this->assertStringContainsString("candidature au $attendu au sein", $corps);

            $lettre = new Lettre(['nom_complet' => 'Awa', 'entreprise' => 'Test', 'poste' => $poste, 'corps' => $corps]);
            $html = html_entity_decode(view('letter.templates.classique', ['lettre' => $lettre])->render(), ENT_QUOTES);
            $this->assertStringContainsString("Objet : Candidature au $attendu", $html);
        }
    }

    private function pages(string $modele, Cv $cv): int
    {
        $pdf = Pdf::loadView("cv.templates.$modele", ['cv' => $cv]);
        $pdf->render();

        return $pdf->getDomPDF()->getCanvas()->get_page_count();
    }
}
