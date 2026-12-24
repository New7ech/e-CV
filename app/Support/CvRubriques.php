<?php

namespace App\Support;

use App\Models\Cv;

/**
 * Les rubriques du CV. Chacune est facultative : elle paraît si elle est cochée
 * (Cv::rubriques_actives) et qu'elle a un contenu.
 *
 * - Rubriques habituelles : enregistrées comme avant (objectif, expériences, formations,
 *   compétences, langues, centres d'intérêt) ; tous les modèles respectent la coche.
 * - Nouvelles rubriques : dans Cv::rubriques ; affichées par les modèles réglables.
 */
class CvRubriques
{
    /** Rubriques habituelles, cochées d'office. */
    public const HABITUELLES = [
        'profil' => 'Profil',
        'experiences' => 'Expérience professionnelle',
        'formation' => 'Formation',
        'competences' => 'Compétences',
        'langues' => 'Langues',
        'interets' => 'Centres d’intérêt',
    ];

    /**
     * Nouvelles rubriques faites d'une liste d'éléments : titre, lieu, date et détails
     * (libellés des champs dans le formulaire ; null : champ absent).
     */
    public const LISTES = [
        'parcours_scolaire' => ['titre' => 'Parcours scolaire', 'champs' => ['titre' => 'Diplôme ou classe (CEP, BEPC, BAC D…)', 'lieu' => 'École ou lycée', 'date' => 'Année', 'details' => null]],
        'stages' => ['titre' => 'Stages', 'champs' => ['titre' => 'Intitulé du stage', 'lieu' => 'Structure d’accueil', 'date' => 'Période', 'details' => 'Tâches (une par ligne)']],
        'certifications' => ['titre' => 'Certifications', 'champs' => ['titre' => 'Certification ou attestation', 'lieu' => 'Organisme', 'date' => 'Année', 'details' => null]],
        'projets' => ['titre' => 'Projets réalisés', 'champs' => ['titre' => 'Nom du projet', 'lieu' => 'Cadre (école, entreprise, association…)', 'date' => 'Année', 'details' => 'Description (une ligne par point)']],
        'benevolat' => ['titre' => 'Bénévolat et vie associative', 'champs' => ['titre' => 'Rôle', 'lieu' => 'Association', 'date' => 'Période', 'details' => 'Actions (une par ligne)']],
        'distinctions' => ['titre' => 'Distinctions et prix', 'champs' => ['titre' => 'Distinction ou prix', 'lieu' => 'Décerné par', 'date' => 'Année', 'details' => null]],
        'publications' => ['titre' => 'Publications', 'champs' => ['titre' => 'Titre', 'lieu' => 'Revue, journal ou éditeur', 'date' => 'Année', 'details' => null]],
        'references' => ['titre' => 'Références', 'champs' => ['titre' => 'Nom', 'lieu' => 'Fonction et structure', 'date' => null, 'details' => 'Contact (téléphone, e-mail)']],
    ];

    /** Nouvelles rubriques courtes, placées dans la colonne. */
    public const COURTES = [
        'infos' => 'Informations personnelles',
        'logiciels' => 'Logiciels et informatique',
        'qualites' => 'Qualités',
    ];

    /** Champs des informations personnelles. */
    public const INFOS = [
        'naissance' => 'Date et lieu de naissance',
        'nationalite' => 'Nationalité',
        'situation' => 'Situation familiale',
        'permis' => 'Permis de conduire',
    ];

    /** Ordre des rubriques dans la partie principale des modèles réglables. */
    public const ORDRE_PRINCIPAL = ['profil', 'experiences', 'stages', 'formation', 'parcours_scolaire', 'certifications', 'projets', 'benevolat', 'distinctions', 'publications', 'references'];

    /** Toutes les rubriques et leur titre. */
    public static function toutes(): array
    {
        return self::HABITUELLES + array_map(fn ($r) => $r['titre'], self::LISTES) + self::COURTES;
    }

    /**
     * Rubriques de la partie principale à afficher, dans l'ordre : le profil (texte) puis
     * des listes d'éléments (quoi, quand, où, lignes de détail).
     *
     * @return list<array{cle: string, titre: string, texte?: string, elements?: list<array{quoi: string, quand: ?string, ou: ?string, lignes: list<string>, puces: bool}>}>
     */
    public static function principales(Cv $cv): array
    {
        $rubriques = [];
        foreach (self::ORDRE_PRINCIPAL as $cle) {
            if (! $cv->affiche($cle)) {
                continue;
            }
            if ($cle === 'profil') {
                if (filled($cv->objectif)) {
                    $rubriques[] = ['cle' => $cle, 'titre' => self::HABITUELLES[$cle], 'texte' => (string) $cv->objectif];
                }

                continue;
            }
            $elements = match ($cle) {
                'experiences' => $cv->experiences->map(fn ($e) => ['quoi' => (string) $e->poste, 'quand' => $e->periode, 'ou' => $e->entreprise, 'lignes' => Cv::lignes($e->description), 'puces' => true])->all(),
                'formation' => $cv->educations->map(fn ($f) => ['quoi' => (string) $f->diplome, 'quand' => $f->dates, 'ou' => $f->etablissement, 'lignes' => [], 'puces' => false])->all(),
                default => array_map(fn ($e) => ['quoi' => $e['titre'], 'quand' => $e['date'] ?? null, 'ou' => $e['lieu'] ?? null,
                    'lignes' => Cv::lignes($e['details'] ?? null), 'puces' => $cle !== 'references'], $cv->elements($cle)),
            };
            if ($elements) {
                $titre = self::HABITUELLES[$cle] ?? self::LISTES[$cle]['titre'];
                $rubriques[] = ['cle' => $cle, 'titre' => $titre, 'elements' => array_values($elements)];
            }
        }

        return $rubriques;
    }

    /**
     * Les nouvelles rubriques saisies, nettoyées : listes sans les lignes vides, textes coupés.
     */
    public static function nettoyer(array $saisies): array
    {
        $propres = [];
        foreach (array_keys(self::LISTES) as $cle) {
            $elements = [];
            foreach ((array) ($saisies[$cle] ?? []) as $e) {
                $e = array_map(fn ($v) => trim((string) $v), array_intersect_key((array) $e, array_flip(['titre', 'lieu', 'date', 'details'])));
                if (($e['titre'] ?? '') !== '' || ($e['lieu'] ?? '') !== '') {
                    $elements[] = $e + ['titre' => '', 'lieu' => '', 'date' => '', 'details' => ''];
                }
            }
            if ($elements) {
                $propres[$cle] = $elements;
            }
        }
        $infos = array_filter(array_map(fn ($v) => trim((string) $v), array_intersect_key((array) ($saisies['infos'] ?? []), self::INFOS)));
        if ($infos) {
            $propres['infos'] = $infos;
        }
        foreach (['logiciels', 'qualites'] as $cle) {
            if (trim((string) ($saisies[$cle] ?? '')) !== '') {
                $propres[$cle] = trim((string) $saisies[$cle]);
            }
        }

        return $propres;
    }
}
