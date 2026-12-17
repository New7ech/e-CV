<?php

return [

    /*
    | Le service de paiement en ligne utilisé pour Orange Money et Moov Money.
    | « test » ne fait circuler aucun argent et ne marche pas en production.
    | Un vrai service s'ajoute dans « pilotes » une fois choisi.
    */
    'pilote' => env('PAIEMENT_PILOTE', 'test'),

    'pilotes' => [
        'test' => App\Paiement\PiloteTest::class,
    ],

    // Indicatif ajouté aux numéros de 8 chiffres (Burkina Faso).
    'indicatif' => '226',

];
