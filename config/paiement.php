<?php

return [

    /*
    | Le service de paiement en ligne utilisé pour Orange Money et Moov Money.
    | « test » ne fait circuler aucun argent et ne marche pas en production.
    | « ligdicash » passe par LigdiCash, avec les clés ci-dessous.
    */
    'pilote' => env('PAIEMENT_PILOTE', 'test'),

    'pilotes' => [
        'test' => App\Paiement\PiloteTest::class,
        'ligdicash' => App\Paiement\PiloteLigdiCash::class,
    ],

    /*
    | LigdiCash : clés données par LigdiCash pour le projet API de Techné
    | (tableau de bord client.ligdicash.com, « gestion des projets API »).
    | Vides par défaut : sans clés, le paiement en ligne reste fermé.
    */
    'ligdicash' => [
        'url' => env('LIGDICASH_URL', 'https://app.ligdicash.com'),
        'api_key' => env('LIGDICASH_API_KEY'),
        'api_token' => env('LIGDICASH_API_TOKEN'),
        // Nom affiché sur la page de paiement LigdiCash.
        'boutique' => env('LIGDICASH_BOUTIQUE', 'Techné · e-CV'),
    ],

    // Indicatif ajouté aux numéros de 8 chiffres (Burkina Faso).
    'indicatif' => '226',

];
