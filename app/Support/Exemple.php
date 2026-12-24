<?php

namespace App\Support;

use App\Models\Cv;
use App\Models\Education;
use App\Models\Experience;
use App\Models\Lettre;
use App\Models\Skill;

/**
 * Un CV et une lettre d'exemple (jamais enregistrés), pour l'aperçu d'un modèle
 * dans l'administration.
 */
class Exemple
{
    public static function cv(): Cv
    {
        $cv = new Cv([
            'prenom' => 'Awa',
            'nom' => 'Ouédraogo',
            'titre' => 'Assistante comptable',
            'email' => 'awa.ouedraogo@exemple.bf',
            'telephone' => '+226 70 00 00 00',
            'adresse' => 'Ouaga 2000, Ouagadougou',
            'objectif' => 'Comptable rigoureuse, trois ans d’expérience en cabinet et en entreprise. Je souhaite mettre ma maîtrise de la comptabilité SYSCOHADA et de la fiscalité au service d’une structure en croissance.',
            'langues' => "Français : courant\nMooré : langue maternelle\nAnglais : intermédiaire",
            'interets' => "Lecture\nBénévolat associatif\nFootball",
        ]);
        $cv->setRelation('experiences', collect([
            ['Comptable', 'Société Sahel Distribution', '2023 - 2025', "Tenue de la comptabilité générale\nDéclarations fiscales mensuelles\nPréparation de la paie de 40 salariés"],
            ['Assistante comptable', 'Cabinet Kaboré & Associés', '2021 - 2023', "Saisie des factures et rapprochements bancaires\nPréparation des bilans de fin d’année"],
        ])->map(fn ($e) => new Experience(['poste' => $e[0], 'entreprise' => $e[1], 'periode' => $e[2], 'description' => $e[3]])));
        $cv->setRelation('educations', collect([
            ['Master en comptabilité, contrôle et audit', 'Université Joseph Ki-Zerbo', '2021'],
            ['Licence en sciences de gestion', 'Université Joseph Ki-Zerbo', '2019'],
        ])->map(fn ($f) => new Education(['diplome' => $f[0], 'etablissement' => $f[1], 'dates' => $f[2]])));
        $cv->setRelation('skills', collect([
            ['SYSCOHADA', 'avancé'], ['SAGE Comptabilité', 'avancé'], ['Excel', 'intermédiaire'], ['Fiscalité burkinabè', 'intermédiaire'],
        ])->map(fn ($s) => new Skill(['nom' => $s[0], 'niveau' => $s[1]])));

        return $cv;
    }

    public static function lettre(): Lettre
    {
        $lettre = (new Lettre([
            'nom_complet' => 'Awa OUÉDRAOGO',
            'email' => 'awa.ouedraogo@exemple.bf',
            'telephone' => '+226 70 00 00 00',
            'adresse' => 'Ouaga 2000, Ouagadougou',
            'ville' => 'Ouagadougou',
            'entreprise' => 'Banque du Faso',
            'destinataire' => 'Monsieur le Directeur des Ressources Humaines',
            'poste' => 'Responsable comptable',
        ]))->forceFill(['cv_id' => 0]);
        $lettre->corps = implode("\n\n", [
            'Monsieur le Directeur des Ressources Humaines,',
            'Je vous adresse ma candidature au poste de responsable comptable au sein de Banque du Faso. Titulaire d’un master en comptabilité, contrôle et audit, je souhaite mettre mes compétences au service de votre structure.',
            'Comptable chez Société Sahel Distribution depuis 2023, j’y tiens la comptabilité générale, prépare les déclarations fiscales et la paie de 40 salariés.',
            'Je me tiens à votre disposition pour un entretien au cours duquel je pourrai vous exposer plus en détail ma motivation.',
            'Dans l’attente de votre réponse, je vous prie d’agréer, Monsieur le Directeur des Ressources Humaines, l’expression de mes salutations distinguées.',
        ]);

        return $lettre;
    }
}
