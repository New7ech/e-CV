<?php

namespace App\Ia;

use App\Models\Cv;

/**
 * Rédige le corps d'une lettre de motivation cohérente avec le CV du client,
 * le poste, l'entreprise et, s'il est donné, le texte de l'offre.
 *
 * - redigerAvecIa() : l'IA écrit une lettre sur mesure, sans rien inventer.
 * - brouillonSansIa() : un brouillon propre construit à partir du CV, sans trou
 *   à compléter, utilisé quand l'IA n'est pas configurée ou ne répond pas.
 *
 * Le corps commence à la formule d'appel et s'arrête à la formule de politesse :
 * en-tête, date, objet et signature sont posés par la mise en page.
 */
class LettreRedaction
{
    /**
     * @param  array{poste: string, entreprise: string, destinataire?: ?string, offre?: ?string, civilite?: ?string, nom_complet?: ?string}  $demande
     */
    public function __construct(private readonly array $demande, private readonly ?Cv $cv = null)
    {
    }

    public function redigerAvecIa(): string
    {
        $texte = Claude::ecrire($this->consigneSysteme(), $this->consigneUtilisateur(), 1500);

        return $this->nettoyer($texte);
    }

    public function brouillonSansIa(): string
    {
        $poste = self::nomCommun($this->texte('poste'));
        $entreprise = $this->texte('entreprise');
        $paragraphes = [];

        $education = $this->cv?->educations->first();
        $ouverture = 'Je vous adresse ma candidature au poste de '.$poste.' au sein de '.$entreprise.'.';
        if ($education && $education->diplome) {
            $ouverture .= ' Titulaire du diplôme « '.$education->diplome.' »'
                .($education->etablissement ? ' obtenu à '.$education->etablissement : '')
                .', je souhaite mettre mes compétences au service de votre structure.';
        }
        $paragraphes[] = $ouverture;

        $experiences = $this->cv ? $this->cv->experiences->take(2)->values() : collect();
        if ($experiences->isNotEmpty()) {
            $phrases = $experiences->map(function ($experience, $i) {
                $poste = $experience->poste ? self::nomCommun($experience->poste) : null;
                $lieu = $experience->entreprise ? ' chez '.$experience->entreprise : '';
                $periode = $experience->periode ? ' ('.$experience->periode.')' : '';
                $taches = array_slice(Cv::lignes($experience->description), 0, 3);

                $cadre = $poste
                    ? self::de('expérience', $poste).$lieu.$periode
                    : 'expérience'.$lieu.$periode;
                $debut = $i === 0 ? 'Au cours de mon '.$cadre : 'Lors de mon '.$cadre;

                return $taches
                    ? $debut.', mes principales missions ont été : '.$this->liste(array_map([$this, 'minuscule'], $taches)).'.'
                    : ($i === 0 ? 'J\'ai acquis une première expérience '.($poste ? 'comme '.$poste : '').$lieu.$periode.'.' : 'J\'ai également travaillé '.($poste ? 'comme '.$poste : '').$lieu.$periode.'.');
            })->all();
            $paragraphes[] = implode(' ', $phrases);
        } else {
            $paragraphes[] = 'En début de parcours professionnel, je dispose d\'une solide formation, d\'une grande capacité d\'apprentissage et de l\'envie de m\'investir pleinement dans les missions qui me seront confiées.';
        }

        $competences = $this->cv ? $this->cv->skills->pluck('nom')->filter()->take(5)->map(fn ($c) => self::expression($c))->values()->all() : [];
        if ($competences) {
            $paragraphes[] = 'Parmi mes atouts pour ce poste : '.$this->liste($competences).'. '
                .'Rejoindre '.$entreprise.' serait pour moi l\'occasion de les mettre en pratique et de contribuer à vos objectifs avec rigueur et sérieux.';
        } else {
            $paragraphes[] = 'Rejoindre '.$entreprise.' serait pour moi l\'occasion de contribuer à vos objectifs avec rigueur et sérieux.';
        }

        $paragraphes[] = 'Je me tiens à votre disposition pour un entretien au cours duquel je pourrai vous exposer plus en détail ma motivation.';

        $appel = $this->formuleAppel();
        $paragraphes[] = 'Dans l\'attente de votre réponse, je vous prie d\'agréer, '.$appel.', l\'expression de mes salutations distinguées.';

        return $appel.",\n\n".implode("\n\n", $paragraphes);
    }

    /**
     * « Monsieur le Directeur » si le destinataire commence ainsi, sinon « Madame, Monsieur ».
     */
    public function formuleAppel(): string
    {
        $destinataire = trim((string) ($this->demande['destinataire'] ?? ''));

        if (preg_match('/^(Monsieur|Madame)\b/u', $destinataire)) {
            return rtrim($destinataire, " ,.");
        }

        return 'Madame, Monsieur';
    }

    /**
     * Un intitulé de poste au milieu d'une phrase : « Réceptionniste » devient « réceptionniste »,
     * « Assistant de direction » devient « assistant de direction ». Les sigles et les intitulés
     * où chaque mot a sa majuscule (« Directeur Financier ») restent tels quels.
     */
    public static function nomCommun(string $texte): string
    {
        $texte = trim($texte);
        $mots = preg_split('/\s+/u', $texte);

        if ($texte === '' || preg_match('/^\p{Lu}{2,}/u', $mots[0])) {
            return $texte;
        }
        if (count($mots) > 1 && preg_match('/^\p{Lu}/u', $mots[1])) {
            return $texte;
        }

        return mb_strtolower(mb_substr($texte, 0, 1)).mb_substr($texte, 1);
    }

    /**
     * Une compétence dans une énumération : « Accueil du public » devient « accueil du public »,
     * mais un seul mot (« Excel », « Photoshop ») ou un nom de logiciel (« Sage Comptabilité ») reste tel quel.
     */
    public static function expression(string $texte): string
    {
        $mots = preg_split('/\s+/u', trim($texte));

        return count($mots) > 1 ? self::nomCommun($texte) : trim($texte);
    }

    /**
     * « expérience de comptable », « expérience d'aide-comptable ».
     */
    private static function de(string $nom, string $complement): string
    {
        return preg_match('/^[aeiouyhâàéèêëîïôöûùü]/iu', $complement)
            ? $nom.' d\''.$complement
            : $nom.' de '.$complement;
    }

    private function consigneSysteme(): string
    {
        return <<<'TXT'
Tu es un rédacteur professionnel de lettres de motivation pour des candidats au Burkina Faso.
Tu écris en français correct, sobre et professionnel, adapté aux entreprises, ONG et administrations d'Afrique de l'Ouest.

Règles absolues :
- N'invente aucun fait : aucun diplôme, employeur, poste, date, chiffre, résultat ou compétence qui ne figure pas dans les informations fournies.
- Ne laisse aucun passage à compléter, aucun crochet, aucune variable.
- Si le texte de l'offre est fourni, reprends 2 ou 3 de ses exigences précises et montre, avec les vraies expériences et formations du candidat, comment il y répond.
- 3 ou 4 paragraphes, 220 à 330 mots au total.
- Commence directement par la formule d'appel donnée, suivie d'une virgule. Termine par la formule de politesse avec la même formule d'appel.
- N'écris ni l'en-tête, ni les coordonnées, ni la date, ni l'objet, ni la signature : la mise en page les ajoute.
- Accorde au féminin ou au masculin selon la civilité donnée ; si elle est inconnue, utilise des tournures neutres.
- Réponds uniquement avec le texte de la lettre, paragraphes séparés par une ligne vide.
TXT;
    }

    private function consigneUtilisateur(): string
    {
        $lignes = [
            'Formule d\'appel : '.$this->formuleAppel(),
            'Poste visé : '.$this->texte('poste'),
            'Entreprise ou structure : '.$this->texte('entreprise'),
        ];

        if ($destinataire = trim((string) ($this->demande['destinataire'] ?? ''))) {
            $lignes[] = 'Destinataire : '.$destinataire;
        }
        $civilite = trim((string) ($this->demande['civilite'] ?? ''));
        $lignes[] = 'Civilité du candidat : '.($civilite !== '' ? $civilite : 'inconnue');

        $lignes[] = '';
        $lignes[] = 'CV du candidat :';
        $lignes[] = $this->cv ? $this->resumeCv() : '(pas de CV fourni : reste général sur le parcours, sans rien inventer)';

        $offre = trim((string) ($this->demande['offre'] ?? ''));
        $lignes[] = '';
        $lignes[] = $offre !== '' ? "Texte de l'offre :\n".mb_substr($offre, 0, 6000) : "Texte de l'offre : non fourni.";

        return implode("\n", $lignes);
    }

    private function resumeCv(): string
    {
        $cv = $this->cv;
        $lignes = [];

        if ($cv->titre) {
            $lignes[] = 'Métier ou poste recherché : '.$cv->titre;
        }
        if ($cv->objectif) {
            $lignes[] = 'Profil : '.$cv->objectif;
        }
        foreach ($cv->experiences as $e) {
            $lignes[] = '- Expérience : '.trim($e->poste.' — '.$e->entreprise, ' —').($e->periode ? ' ('.$e->periode.')' : '')
                .(trim((string) $e->description) !== '' ? ' : '.implode(' ; ', Cv::lignes($e->description)) : '');
        }
        foreach ($cv->educations as $f) {
            $lignes[] = '- Formation : '.trim($f->diplome.' — '.$f->etablissement, ' —').($f->dates ? ' ('.$f->dates.')' : '');
        }
        $competences = $cv->skills->pluck('nom')->filter()->all();
        if ($competences) {
            $lignes[] = 'Compétences : '.implode(', ', $competences);
        }
        foreach ($cv->languesListe() as $langue) {
            $lignes[] = '- Langue : '.$langue['nom'].($langue['niveau'] ? ' ('.$langue['niveau'].')' : '');
        }

        return $lignes ? implode("\n", $lignes) : '(CV presque vide)';
    }

    private function nettoyer(string $texte): string
    {
        $texte = trim($texte, " \t\n\r\"«»");
        // Une ligne « Objet : … » ou une signature ajoutée malgré la consigne est retirée.
        $texte = preg_replace('/^\s*Objet\s*:.*$/mu', '', $texte);
        $texte = preg_replace("/\n{3,}/", "\n\n", (string) $texte);

        return trim((string) $texte);
    }

    private function texte(string $cle): string
    {
        return trim((string) ($this->demande[$cle] ?? ''));
    }

    private function liste(array $elements): string
    {
        $elements = array_values(array_filter(array_map('trim', $elements)));
        if (count($elements) <= 1) {
            return $elements[0] ?? '';
        }
        $dernier = array_pop($elements);

        return implode(', ', $elements).' et '.$dernier;
    }

    private function minuscule(string $texte): string
    {
        $texte = rtrim($texte, ' .;');

        // On garde les sigles (« SYSCOHADA ») tels quels.
        if (preg_match('/^\p{Lu}{2,}/u', $texte)) {
            return $texte;
        }

        return mb_strtolower(mb_substr($texte, 0, 1)).mb_substr($texte, 1);
    }
}
