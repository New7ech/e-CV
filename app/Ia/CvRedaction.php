<?php

namespace App\Ia;

use App\Models\Cv;

/**
 * Aide à la rédaction du CV, à partir de ce qui est saisi dans le formulaire
 * (enregistré ou non) :
 *
 * - le profil : deux ou trois phrases tirées du parcours ;
 * - les tâches d'une expérience : une par ligne, dans un style de CV.
 *
 * Chaque texte existe en deux versions, avec l'IA et sans elle. Rien n'est
 * inventé : un texte de l'IA contenant un nombre absent des informations
 * données est refusé.
 */
class CvRedaction
{
    public function __construct(private readonly Cv $cv, private readonly ?string $civilite = null)
    {
    }

    /** Y a-t-il de quoi écrire un profil ? */
    public function profilPossible(): bool
    {
        return $this->profilSansIa() !== '';
    }

    /**
     * @throws IaIndisponible
     */
    public function profilAvecIa(): string
    {
        $consigne = 'Civilité du candidat : '.($this->civilite ?: 'inconnue')
            ."\n\nCV du candidat :\n".LettreRedaction::resumeCv($this->cv);
        $texte = Claude::ecrire($this->regles(<<<'TXT'
Écris le profil placé en haut du CV : 2 ou 3 phrases, 30 à 60 mots, en un seul paragraphe.
- Dis le métier, l'expérience ou la formation la plus utile, puis les compétences principales.
- N'écris ni « je », ni « il », ni « elle » : des phrases nominales, comme « Comptable formée à… ».
- N'additionne pas les périodes et ne calcule pas d'années d'expérience.
- N'ajoute pas de qualités personnelles que le CV ne mentionne pas.
- Si un « Profil » est déjà donné, garde ce que le candidat y dit de son projet.
TXT), $consigne);

        $texte = $this->sansInvention($texte, $consigne);

        return trim(preg_replace('/\s+/u', ' ', $texte), " \"«»");
    }

    public function profilSansIa(): string
    {
        $phrases = [];
        $experiences = $this->cv->experiences->filter(fn ($e) => filled($e->poste))->take(2)->values();
        $formation = $this->cv->educations->first(fn ($f) => filled($f->diplome));

        $metier = trim((string) $this->cv->titre) ?: trim((string) $experiences->first()?->poste);
        $diplome = $formation
            ? 'titulaire du diplôme « '.trim($formation->diplome).' »'.(filled($formation->etablissement) ? ' ('.trim($formation->etablissement).')' : '')
            : '';
        if ($metier !== '' || $diplome !== '') {
            $phrases[] = self::majuscule(implode(', ', array_filter([$metier, $diplome])));
        }

        if ($experiences->isNotEmpty()) {
            $phrases[] = 'Expérience '.LettreRedaction::liste($experiences->map(
                fn ($e) => ltrim(LettreRedaction::de('', LettreRedaction::nomCommun($e->poste)))
                    .(filled($e->entreprise) ? ' chez '.trim($e->entreprise) : '')
                    .(filled($e->periode) ? ' ('.trim($e->periode).')' : '')
            )->all());
        }

        $competences = $this->cv->skills->pluck('nom')->filter()->take(5)->map(fn ($c) => LettreRedaction::expression($c))->all();
        if ($competences) {
            $phrases[] = 'Compétences principales : '.LettreRedaction::liste($competences);
        }

        return $phrases ? implode('. ', array_map(fn ($p) => rtrim($p, ' .'), $phrases)).'.' : '';
    }

    /**
     * @throws IaIndisponible
     */
    public function tachesAvecIa(string $poste, string $entreprise, string $taches): string
    {
        $consigne = 'Poste : '.($poste !== '' ? $poste : 'non précisé')
            ."\nEntreprise : ".($entreprise !== '' ? $entreprise : 'non précisée')
            ."\n\nTâches notées par le candidat :\n".$taches;
        $texte = Claude::ecrire($this->regles(<<<'TXT'
Reformule les tâches d'une expérience professionnelle pour un CV : une tâche par ligne.
- Chaque ligne commence par un nom d'action (« Saisie de… », « Suivi de… », « Accueil des… ») et compte 15 mots au plus.
- Garde toutes les tâches données et leurs détails. Sépare celles qui sont mêlées dans une même phrase.
- N'ajoute aucune tâche, même habituelle pour ce poste.
- Ni titre, ni puce, ni numéro, ni point à la fin des lignes.
TXT), $consigne);

        return $this->tachesSansIa($this->sansInvention($texte, $consigne));
    }

    /**
     * Les mêmes tâches, une par ligne, sans puces ni points et avec une majuscule.
     */
    public function tachesSansIa(string $taches): string
    {
        $lignes = [];
        foreach (preg_split('/\R|;|•/u', $taches) as $ligne) {
            $ligne = preg_replace('/^\s*(?:[-–—*·▪●]+|\d{1,2}[.)](?=\s))\s*/u', '', $ligne);
            $ligne = self::majuscule(rtrim(trim($ligne), ' .,'));
            if ($ligne !== '' && ! in_array($ligne, $lignes, true)) {
                $lignes[] = $ligne;
            }
        }

        return implode("\n", $lignes);
    }

    private function regles(string $travail): string
    {
        return <<<TXT
Tu aides des candidats du Burkina Faso à rédiger leur CV, en français correct, sobre et professionnel.

{$travail}

Règles absolues :
- N'invente aucun fait : aucun diplôme, employeur, poste, date, chiffre, résultat, logiciel ou compétence absent des informations fournies.
- Corrige l'orthographe et la grammaire. Garde les noms propres et les sigles.
- Accorde selon la civilité donnée ; si elle est inconnue, utilise des tournures neutres.
- Ne laisse aucun passage à compléter, aucun crochet.
- Réponds uniquement avec le texte demandé, sans commentaire ni mise en forme.
TXT;
    }

    /**
     * Un nombre que le candidat n'a pas donné (années, montants, résultats) est une invention.
     *
     * @throws IaIndisponible
     */
    private function sansInvention(string $texte, string $source): string
    {
        preg_match_all('/\d+/', $texte, $ecrits);
        preg_match_all('/\d+/', $source, $donnes);

        if (array_diff($ecrits[0], $donnes[0]) || preg_match('/\[[^\]]*\]/u', $texte)) {
            throw new IaIndisponible('Le texte de l\'IA contenait une information absente du CV : il a été écarté.');
        }

        return $texte;
    }

    private static function majuscule(string $texte): string
    {
        return mb_strtoupper(mb_substr($texte, 0, 1)).mb_substr($texte, 1);
    }
}
