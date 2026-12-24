<?php

namespace App\Ia;

use App\Models\Cv;
use App\Support\LettreTypes;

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
     * @param  array{poste?: ?string, entreprise: string, destinataire?: ?string, offre?: ?string, civilite?: ?string, nom_complet?: ?string, type?: ?string, objet?: ?string, infos?: ?array, cv_joint?: bool}  $demande
     */
    public function __construct(private readonly array $demande, private readonly ?Cv $cv = null)
    {
    }

    public function redigerAvecIa(): string
    {
        $texte = Claude::ecrire($this->consigneSysteme(), $this->consigneUtilisateur());

        return $this->nettoyer($texte);
    }

    /** Le type de lettre (candidature, stage, concours…). */
    private function type(): string
    {
        return LettreTypes::existe($this->demande['type'] ?? null) ? $this->demande['type'] : LettreTypes::DEFAUT;
    }

    private function info(string $cle): string
    {
        return trim((string) (($this->demande['infos'] ?? [])[$cle] ?? ''));
    }

    /**
     * L'objet proposé pour un type de lettre (« Demande de stage d'application »), sans « Objet : ».
     */
    public static function objetPar(string $type, string $poste = '', array $infos = []): string
    {
        $info = fn (string $cle) => trim((string) ($infos[$cle] ?? ''));
        $poste = self::nomCommun(trim($poste));

        return match ($type) {
            'spontanee' => $poste !== '' ? 'Candidature spontanée au '.self::de('poste', $poste) : 'Candidature spontanée',
            'stage' => self::demandeDe(self::typeStage($info('type_stage'))),
            'concours' => self::demandeDe(preg_replace('/^(mon|ma|mes|une?|la|le|les)\s+/iu', '', $info('demande') ?: 'mon affectation')),
            'partenariat' => 'Demande de partenariat',
            'bourse' => 'Demande de bourse d’études'.($info('annee') !== '' ? ' pour l’année académique '.$info('annee') : ''),
            'autre' => '',
            default => $poste !== '' ? 'Candidature au '.self::de('poste', $poste) : 'Candidature',
        };
    }

    /** « Demande de stage », « Demande d'affectation ». */
    private static function demandeDe(string $quoi): string
    {
        return self::de('Demande', self::nomCommun($quoi));
    }

    /** « stage d'application » ; « académique » devient « stage académique ». */
    private static function typeStage(string $type): string
    {
        $type = self::nomCommun(trim($type));

        return $type === '' ? 'stage' : (preg_match('/^stage\b/iu', $type) ? $type : 'stage '.$type);
    }

    public function brouillonSansIa(): string
    {
        $type = $this->type();
        if ($type !== 'candidature') {
            $paragraphes = match ($type) {
                'spontanee' => $this->spontanee(),
                'stage' => $this->stage(),
                'concours' => $this->concours(),
                'partenariat' => $this->partenariat(),
                'bourse' => $this->bourse(),
                default => $this->autre(),
            };
            $appel = $this->formuleAppel();
            $formule = in_array($type, ['spontanee'], true) ? 'mes salutations distinguées' : 'ma haute considération';
            $attente = $type === 'spontanee' ? 'Dans l\'attente de votre réponse' : 'Dans l\'attente d\'une suite favorable';
            $paragraphes[] = $attente.', je vous prie d\'agréer, '.$appel.', l\'expression de '.$formule.'.';

            return $appel.",\n\n".implode("\n\n", $paragraphes);
        }

        $poste = self::nomCommun($this->texte('poste'));
        $entreprise = $this->texte('entreprise');
        $paragraphes = [];

        $education = $this->cv?->educations->first();
        $ouverture = 'Je vous adresse ma candidature au '.self::de('poste', $poste).' au sein '.self::deLa($entreprise).'.';
        if ($education && $education->diplome) {
            $ouverture .= ' Titulaire du diplôme « '.$education->diplome.' »'
                .($education->etablissement ? ' ('.$education->etablissement.')' : '')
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
                    ? $debut.', mes principales missions ont été : '.self::liste(array_map([$this, 'minuscule'], $taches)).'.'
                    : ($i === 0 ? 'J\'ai acquis une première expérience '.($poste ? 'comme '.$poste : '').$lieu.$periode.'.' : 'J\'ai également travaillé '.($poste ? 'comme '.$poste : '').$lieu.$periode.'.');
            })->all();
            $paragraphes[] = implode(' ', $phrases);
        } else {
            $paragraphes[] = 'En début de parcours professionnel, je dispose d\'une solide formation, d\'une grande capacité d\'apprentissage et de l\'envie de m\'investir pleinement dans les missions qui me seront confiées.';
        }

        $competences = $this->cv ? $this->cv->skills->pluck('nom')->filter()->take(5)->map(fn ($c) => self::expression($c))->values()->all() : [];
        if ($competences) {
            $paragraphes[] = 'Parmi mes atouts pour ce poste : '.self::liste($competences).'. '
                .'Rejoindre '.self::avecArticle($entreprise).' serait pour moi l\'occasion de les mettre en pratique et de contribuer à vos objectifs avec rigueur et sérieux.';
        } else {
            $paragraphes[] = 'Rejoindre '.self::avecArticle($entreprise).' serait pour moi l\'occasion de contribuer à vos objectifs avec rigueur et sérieux.';
        }

        $paragraphes[] = 'Je me tiens à votre disposition pour un entretien au cours duquel je pourrai vous exposer plus en détail ma motivation.';

        $appel = $this->formuleAppel();
        $paragraphes[] = 'Dans l\'attente de votre réponse, je vous prie d\'agréer, '.$appel.', l\'expression de mes salutations distinguées.';

        return $appel.",\n\n".implode("\n\n", $paragraphes);
    }

    /** Phrase sur le CV joint, s'il y en a un. */
    private function phraseCv(): ?string
    {
        return ($this->demande['cv_joint'] ?? $this->cv !== null)
            ? 'Mon curriculum vitae, joint à cette lettre, vous permettra d\'apprécier mon parcours.'
            : null;
    }

    /** Le diplôme le plus récent du CV : « Titulaire du diplôme « … » (établissement), ». */
    private function phraseDiplome(string $suite): ?string
    {
        $education = $this->cv?->educations->first();
        if (! $education || ! $education->diplome) {
            return null;
        }

        return 'Titulaire du diplôme « '.$education->diplome.' »'.($education->etablissement ? ' ('.$education->etablissement.')' : '').', '.$suite;
    }

    /** Les compétences du CV (5 au plus) en énumération. */
    private function competences(): string
    {
        return $this->cv ? self::liste($this->cv->skills->pluck('nom')->filter()->take(5)->map(fn ($c) => self::expression($c))->all()) : '';
    }

    /** @return list<string> */
    private function spontanee(): array
    {
        $poste = self::nomCommun($this->texte('poste'));
        $entreprise = $this->texte('entreprise');
        $ouverture = 'Je me permets de vous adresser ma candidature spontanée'.($poste !== '' ? ' pour un '.self::de('poste', $poste) : '').' au sein '.self::deLa($entreprise).'.';
        $paragraphes = [$ouverture.(($d = $this->phraseDiplome('je souhaite mettre mes compétences au service de votre structure.')) ? ' '.$d : '')];
        if ($experience = $this->cv?->experiences->first()) {
            $taches = array_slice(Cv::lignes($experience->description), 0, 3);
            $cadre = trim(($experience->poste ? self::nomCommun($experience->poste) : '').($experience->entreprise ? ' chez '.$experience->entreprise : ''));
            $paragraphes[] = 'Au cours de mon expérience'.($cadre !== '' ? ' comme '.$cadre : '').($experience->periode ? ' ('.$experience->periode.')' : '')
                .($taches ? ', mes principales missions ont été : '.self::liste(array_map([$this, 'minuscule'], $taches)).'.' : ', j\'ai acquis de solides bases professionnelles.');
        }
        $competences = $this->competences();
        $paragraphes[] = ($competences !== '' ? 'Mes atouts, notamment '.$competences.', ' : 'Ma rigueur et ma capacité d\'adaptation ')
            .'pourraient être utiles '.self::aLa($entreprise).'. Je souhaiterais vous rencontrer pour vous présenter ma motivation.';
        if ($cv = $this->phraseCv()) {
            $paragraphes[] = $cv;
        }

        return $paragraphes;
    }

    /** @return list<string> */
    private function stage(): array
    {
        $typeStage = self::typeStage($this->info('type_stage'));
        $formation = $this->info('formation');
        $ecole = $this->info('ecole');
        $entreprise = $this->texte('entreprise');

        $cadre = match (true) {
            $formation !== '' && $ecole !== '' => 'Actuellement en '.$formation.' '.self::aLa($ecole),
            $formation !== '' => 'Actuellement en '.$formation,
            $ecole !== '' => 'Dans le cadre de ma formation '.self::aLa($ecole),
            default => 'Dans le cadre de ma formation',
        };
        $paragraphes = [$cadre.', je dois effectuer un '.$typeStage.($formation !== '' || $ecole !== '' ? ' pour valider mon année.' : '.')];

        $service = $this->info('service');
        $ou = $service === '' ? '' : (preg_match('/^(service|département|bureau|pôle)\b/iu', $service)
            ? ', de préférence au niveau du '.self::nomCommun($service)
            : (preg_match('/^(direction|division|cellule|section)\b/iu', $service) ? ', de préférence au niveau de la '.self::nomCommun($service) : ', de préférence dans le domaine suivant : '.self::nomCommun($service)));
        $periode = $this->info('periode');
        $paragraphes[] = 'J\'ai l\'honneur de solliciter un '.$typeStage.' au sein '.self::deLa($entreprise).$ou.($periode !== '' ? ' (période souhaitée : '.$periode.')' : '').'. '
            .'Ce stage me permettrait de mettre en pratique les connaissances acquises et de me familiariser avec le milieu professionnel.';

        $competences = $this->competences();
        if ($competences !== '') {
            $paragraphes[] = 'Au cours de ma formation, j\'ai acquis des connaissances en '.$competences.', que je souhaite approfondir à vos côtés.';
        }
        $paragraphes[] = 'Je m\'engage à respecter le règlement de votre structure et à m\'investir avec sérieux et rigueur dans les tâches qui me seront confiées.'
            .(($cv = $this->phraseCv()) ? ' '.$cv : '');

        return $paragraphes;
    }

    /** @return list<string> */
    private function concours(): array
    {
        $concours = $this->info('concours');
        $concours = $concours === '' ? 'concours' : (preg_match('/^concours\b/iu', $concours) ? self::nomCommun($concours) : 'concours '.$concours);
        $session = $this->info('session');
        $demande = $this->info('demande') ?: 'mon affectation';
        $poste = self::nomCommun($this->texte('poste'));
        $localite = $this->info('localite');

        $paragraphes = ['Suite à mon admission au '.$concours.($session !== '' ? ', session '.$session : '').', j\'ai l\'honneur de solliciter '.self::nomCommun($demande)
            .($poste !== '' ? ' en '.self::de('qualité', $poste) : '').($localite !== '' ? ', si possible à '.$localite : '').'.'];

        $paragraphes[] = 'Je tiens à exprimer ma profonde gratitude pour la confiance qui m\'est ainsi accordée. Je mesure pleinement les responsabilités qui seront les miennes au service '.self::deLa($this->texte('entreprise')).'.';
        if ($d = $this->phraseDiplome('je mettrai mes connaissances et mon énergie au service de l\'administration.')) {
            $paragraphes[] = $d;
        }
        $paragraphes[] = ($localite !== '' ? 'Tout en restant disponible pour servir là où les besoins du service l\'exigeront, je ' : 'Je ')
            .'m\'engage à exercer mes fonctions avec loyauté, rigueur et disponibilité.';

        return $paragraphes;
    }

    /** @return list<string> */
    private function partenariat(): array
    {
        $organisation = $this->info('organisation');
        $fonction = self::nomCommun($this->info('fonction'));
        $projet = $this->info('projet');
        $appui = $this->info('appui');
        $institution = self::avecArticle($this->texte('entreprise'));

        $debut = match (true) {
            $fonction !== '' && $organisation !== '' => 'En ma '.self::de('qualité', $fonction.' '.self::deLa($organisation)).', j\'ai l\'honneur de solliciter, au nom de notre structure, ',
            $organisation !== '' => 'Au nom de '.$organisation.', j\'ai l\'honneur de solliciter ',
            default => 'J\'ai l\'honneur de solliciter ',
        };
        $paragraphes = [$debut.'un partenariat avec '.$institution.($projet !== '' ? ' pour '.$this->minuscule($projet) : '').'.'];

        $paragraphes[] = ($appui !== '' ? 'Ce partenariat pourrait prendre la forme suivante : '.$this->minuscule($appui).'. ' : '')
            .'Il permettrait de renforcer l\'impact de nos actions et de contribuer, aux côtés de votre institution, à des objectifs que nous partageons.';
        $paragraphes[] = 'Nous restons à votre disposition pour vous présenter notre structure et notre projet plus en détail, lors d\'une rencontre à votre convenance.';

        return $paragraphes;
    }

    /** @return list<string> */
    private function bourse(): array
    {
        $formation = $this->info('formation');
        $ecole = $this->info('ecole');
        $annee = $this->info('annee');
        $cadre = match (true) {
            $formation !== '' && $ecole !== '' => 'Actuellement en '.$formation.' '.self::aLa($ecole).', j\'ai',
            $formation !== '' => 'Actuellement en '.$formation.', j\'ai',
            $ecole !== '' => 'Actuellement en formation '.self::aLa($ecole).', j\'ai',
            default => 'J\'ai',
        };
        $paragraphes = [$cadre.' l\'honneur de solliciter une bourse d\'études'.($annee !== '' ? ' pour l\'année académique '.$annee : '').' auprès '.self::deLa($this->texte('entreprise')).'.'];
        if ($d = $this->phraseDiplome('je souhaite poursuivre mes études avec sérieux.')) {
            $paragraphes[] = $d;
        }
        $paragraphes[] = 'Cette bourse me permettrait de poursuivre ma formation dans de bonnes conditions et de m\'y consacrer pleinement. Je m\'engage à faire preuve d\'assiduité et de sérieux tout au long de mon cursus.'
            .(($cv = $this->phraseCv()) ? ' '.$cv : '');

        return $paragraphes;
    }

    /** @return list<string> */
    private function autre(): array
    {
        $objet = trim((string) ($this->demande['objet'] ?? ''));

        return [$objet !== ''
            ? 'J\'ai l\'honneur de m\'adresser à vous au sujet suivant : '.$this->minuscule($objet).'.'
            : 'J\'ai l\'honneur de m\'adresser à vous au sujet de l\'objet ci-dessus.'];
    }

    /** Genre des noms communs qui commencent souvent un nom de structure (« Ministère de la Santé »). */
    private const GENRES = [
        'm' => ['ministère', 'office', 'centre', 'institut', 'fonds', 'programme', 'projet', 'lycée', 'collège', 'cabinet', 'hôpital', 'conseil',
            'tribunal', 'groupe', 'service', 'secrétariat', 'haut-commissariat', 'gouvernorat', 'laboratoire', 'complexe', 'établissement', 'comité', 'bureau', 'réseau', 'syndicat'],
        'f' => ['université', 'école', 'association', 'mairie', 'direction', 'agence', 'société', 'banque', 'organisation', 'fondation', 'commune', 'caisse',
            'cour', 'ambassade', 'entreprise', 'compagnie', 'coopérative', 'union', 'fédération', 'préfecture', 'région', 'province', 'institution', 'académie',
            'faculté', 'chambre', 'clinique', 'délégation', 'maison', 'mission', 'ong', 'radio', 'télévision', 'brigade', 'inspection', 'communauté'],
    ];

    /**
     * Un nom de structure avec son article au milieu d'une phrase : « Ministère de la Santé »
     * devient « le Ministère de la Santé », « La Poste » devient « la Poste », « Office… » devient
     * « l'Office… » ; un sigle ou un nom propre (« ONEA », « Orange Burkina ») reste tel quel.
     */
    public static function avecArticle(string $nom): string
    {
        $nom = trim($nom);
        if (preg_match('/^(La|Le|Les|L’|L\')\s?/u', $nom)) {
            return preg_replace_callback('/^(La|Le|Les|L’|L\')/u', fn ($m) => mb_strtolower($m[0]), $nom);
        }
        $premier = mb_strtolower(preg_split('/[\s’\']+/u', $nom)[0] ?? '');
        foreach (self::GENRES as $genre => $mots) {
            if (in_array($premier, $mots, true)) {
                return preg_match('/^[aeiouyhâàéèêëîïôöûùü]/iu', $nom) ? 'l’'.$nom : ($genre === 'm' ? 'le ' : 'la ').$nom;
            }
        }

        return $nom;
    }

    /** « au Ministère… », « à la Mairie… », « à l'Office… », « à ONEA ». */
    public static function aLa(string $nom): string
    {
        return preg_replace(['/^à le /u', '/^à les /u'], ['au ', 'aux '], 'à '.self::avecArticle($nom));
    }

    /** « du Ministère… », « de la Mairie… », « de l'Office… », « d'Orange Burkina ». */
    public static function deLa(string $nom): string
    {
        $nom = self::avecArticle($nom);
        if (preg_match('/^(le|les) /u', $nom, $m)) {
            return ($m[1] === 'le' ? 'du ' : 'des ').mb_substr($nom, mb_strlen($m[0]));
        }

        return preg_match('/^[aeiouyhâàéèêëîïôöûùü]/iu', $nom) ? 'd’'.$nom : 'de '.$nom;
    }

    /**
     * « Monsieur le Directeur » si le destinataire commence ainsi, sinon « Madame, Monsieur ».
     */
    public function formuleAppel(): string
    {
        $destinataire = trim((string) ($this->demande['destinataire'] ?? ''));

        if (preg_match('/^(Monsieur|Madame)\b/u', $destinataire)) {
            // « Monsieur le Directeur des Ressources Humaines » : on écrit « Monsieur le Directeur, ».
            $court = preg_replace('/\s+(de la|de l’|de l\'|des|du|de|d’|d\')\s?.*$/u', '', $destinataire);

            return rtrim($court ?: $destinataire, " ,.");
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
     * « poste de comptable », « poste d'assistante », « expérience d'aide-comptable ».
     */
    public static function de(string $nom, string $complement): string
    {
        return preg_match('/^[aeiouyhâàéèêëîïôöûùü]/iu', $complement)
            ? $nom.' d\''.$complement
            : $nom.' de '.$complement;
    }

    private function consigneSysteme(): string
    {
        return <<<'TXT'
Tu es un rédacteur professionnel de lettres (lettres de motivation, demandes de stage, demandes administratives, demandes de partenariat…) pour des personnes et des structures au Burkina Faso.
Tu écris en français correct, sobre et professionnel, adapté aux entreprises, ONG et administrations d'Afrique de l'Ouest.

Règles absolues :
- N'invente aucun fait : aucun diplôme, employeur, poste, date, chiffre, résultat ou compétence qui ne figure pas dans les informations fournies.
- Ne laisse aucun passage à compléter, aucun crochet, aucune variable.
- Respecte le type de lettre et l'objet donnés : une demande de stage, une demande après un concours ou une demande de partenariat n'est pas une candidature à un emploi.
- Pour une demande administrative (stage, concours, bourse, partenariat), emploie le registre administratif (« J'ai l'honneur de solliciter… ») et termine par « l'expression de ma haute considération ».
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
        $type = LettreTypes::de($this->type());
        $objet = trim((string) ($this->demande['objet'] ?? '')) ?: self::objetPar($this->type(), $this->texte('poste'), (array) ($this->demande['infos'] ?? []));
        $lignes = [
            'Type de lettre : '.$type['nom'],
            'Objet : '.($objet !== '' ? $objet : '(non précisé)'),
            'Formule d\'appel : '.$this->formuleAppel(),
            $type['structure'].' : '.$this->texte('entreprise'),
        ];
        if ($type['poste'] && $this->texte('poste') !== '') {
            $lignes[] = $type['poste'][0].' : '.$this->texte('poste');
        }
        foreach ($type['champs'] as $cle => [$libelle]) {
            if ($this->info($cle) !== '') {
                $lignes[] = preg_replace('/\s*\(facultatif\)$/u', '', $libelle).' : '.$this->info($cle);
            }
        }

        if ($destinataire = trim((string) ($this->demande['destinataire'] ?? ''))) {
            $lignes[] = 'Destinataire : '.$destinataire;
        }
        $civilite = trim((string) ($this->demande['civilite'] ?? ''));
        $lignes[] = 'Civilité du candidat : '.($civilite !== '' ? $civilite : 'inconnue');

        $lignes[] = '';
        $lignes[] = 'CV de l\'auteur de la lettre :';
        $lignes[] = $this->cv ? self::resumeCv($this->cv) : '(pas de CV fourni : reste général sur le parcours, sans rien inventer)';

        $offre = trim((string) ($this->demande['offre'] ?? ''));
        if ($this->type() === 'candidature' || $offre !== '') {
            $lignes[] = '';
            $lignes[] = $offre !== '' ? "Texte de l'offre :\n".mb_substr($offre, 0, 6000) : "Texte de l'offre : non fourni.";
        }

        return implode("\n", $lignes);
    }

    /** Le parcours en texte pour l'IA, sans le nom ni les contacts. */
    public static function resumeCv(Cv $cv): string
    {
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

    public static function liste(array $elements): string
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
