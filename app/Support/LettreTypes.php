<?php

namespace App\Support;

/**
 * Les types de lettre. Toutes les mises en page servent à tous les types ; le type change
 * l'objet proposé, les champs à remplir, le brouillon et les rubriques cochées d'office.
 *
 * Pour chaque type :
 * - nom : affiché dans la liste ;
 * - structure : libellé du champ « entreprise » (la structure à qui l'on écrit) ;
 * - poste : libellé du champ « poste », null s'il n'a pas de sens, et s'il est obligatoire ;
 * - champs : champs propres au type, enregistrés dans Lettre::infos (libellé, exemple) ;
 * - cochees : rubriques facultatives cochées d'office en plus des habituelles ;
 * - qualite : exemple de « qualité » sous le nom de l'expéditeur.
 */
class LettreTypes
{
    public const DEFAUT = 'candidature';

    public const TYPES = [
        'candidature' => [
            'nom' => 'Candidature à une offre d’emploi',
            'structure' => 'Entreprise ou structure',
            'poste' => ['Poste visé', true],
            'champs' => [],
            'cochees' => [],
            'qualite' => 'Comptable diplômée',
        ],
        'spontanee' => [
            'nom' => 'Candidature spontanée (demande d’emploi)',
            'structure' => 'Entreprise ou structure',
            'poste' => ['Poste ou domaine souhaité', false],
            'champs' => [],
            'cochees' => [],
            'qualite' => 'Technicien en génie civil',
        ],
        'stage' => [
            'nom' => 'Demande de stage',
            'structure' => 'Structure d’accueil',
            'poste' => null,
            'champs' => [
                'ecole' => ['École ou université', 'École Supérieure Multinationale des Télécommunications (ESMT)'],
                'formation' => ['Filière et niveau', 'IGTT 2 Technique'],
                'type_stage' => ['Type de stage', 'stage d’application'],
                'service' => ['Service ou domaine souhaité', 'service technique'],
                'periode' => ['Période ou durée (facultatif)', 'trois mois, de juillet à septembre 2026'],
            ],
            'cochees' => ['qualite'],
            'qualite' => 'Étudiant en IGTT 2 Technique',
        ],
        'concours' => [
            'nom' => 'Après l’admission à un concours',
            'structure' => 'Ministère ou institution',
            'poste' => ['Emploi obtenu', false],
            'champs' => [
                'concours' => ['Concours', 'concours direct de recrutement d’Attachés de santé'],
                'session' => ['Session', '2026'],
                'demande' => ['Ce que vous demandez', 'mon affectation'],
                'localite' => ['Localité souhaitée (facultatif)', 'Bobo-Dioulasso'],
            ],
            'cochees' => ['qualite', 'voie_hierarchique'],
            'qualite' => 'Admis au concours d’Attachés de santé, session 2026',
        ],
        'partenariat' => [
            'nom' => 'Demande de partenariat institutionnel',
            'structure' => 'Institution sollicitée',
            'poste' => null,
            'champs' => [
                'organisation' => ['Votre structure', 'Association Jeunesse et Développement du Kadiogo'],
                'fonction' => ['Votre fonction', 'Président'],
                'projet' => ['Projet ou domaine du partenariat', 'la formation des jeunes aux métiers du numérique'],
                'appui' => ['Nature du partenariat souhaité', 'un appui technique et la mise à disposition de formateurs'],
            ],
            'cochees' => ['qualite', 'references'],
            'qualite' => 'Président de l’Association Jeunesse et Développement du Kadiogo',
        ],
        'bourse' => [
            'nom' => 'Demande de bourse d’études',
            'structure' => 'Organisme',
            'poste' => null,
            'champs' => [
                'ecole' => ['École ou université', 'Université Joseph Ki-Zerbo'],
                'formation' => ['Filière et niveau', 'Master 1 en économie'],
                'annee' => ['Année académique', '2026-2027'],
            ],
            'cochees' => ['qualite'],
            'qualite' => 'Étudiante en Master 1 d’économie',
        ],
        'autre' => [
            'nom' => 'Autre lettre (objet libre)',
            'structure' => 'Structure destinataire',
            'poste' => null,
            'champs' => [],
            'cochees' => [],
            'qualite' => '',
        ],
    ];

    /**
     * Rubriques de la lettre. Une rubrique paraît si elle est cochée et qu'elle a un contenu.
     * Les habituelles sont cochées d'office pour tous les types.
     */
    public const RUBRIQUES = [
        'coordonnees' => 'Coordonnées de l’expéditeur (adresse, téléphone, e-mail)',
        'qualite' => 'Qualité sous le nom (ex. : Étudiant en IGTT 2)',
        'lieu_date' => 'Lieu et date',
        'destinataire' => 'Destinataire',
        'voie_hierarchique' => 'Mention « Par voie hiérarchique »',
        'references' => 'Références (V/Réf., N/Réf.)',
        'objet' => 'Objet',
        'pieces' => 'Pièces jointes',
        'signature' => 'Nom en signature',
        'copie' => 'Copie à (ampliation)',
    ];

    public const HABITUELLES = ['coordonnees', 'lieu_date', 'destinataire', 'objet', 'pieces', 'signature'];

    public static function existe(?string $type): bool
    {
        return isset(self::TYPES[(string) $type]);
    }

    public static function de(?string $type): array
    {
        return self::TYPES[self::existe($type) ? $type : self::DEFAUT];
    }

    /** Rubriques cochées d'office pour un type. */
    public static function cocheesParDefaut(?string $type): array
    {
        return array_values(array_intersect(array_keys(self::RUBRIQUES), array_merge(self::HABITUELLES, self::de($type)['cochees'])));
    }

    /** Le type, ses champs et ses libellés, pour le formulaire (JavaScript). */
    public static function pourFormulaire(): array
    {
        return array_map(fn ($t) => [
            'nom' => $t['nom'],
            'structure' => $t['structure'],
            'poste' => $t['poste'],
            'champs' => $t['champs'],
            'cochees' => self::cocheesParDefaut(array_search($t, self::TYPES, true)),
            'qualite' => $t['qualite'],
        ], self::TYPES);
    }
}
