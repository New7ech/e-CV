<?php

use App\Paiement\Paiements;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Redemande au service de paiement où en sont les paiements en ligne restés
// en attente (par exemple si son avis n'a pas pu atteindre le serveur).
Artisan::command('paiements:actualiser', function (Paiements $paiements) {
    $this->info($paiements->actualiserEnAttente().' paiement(s) mis à jour.');
})->purpose('Vérifier auprès du service de paiement les paiements en attente');

Schedule::command('paiements:actualiser')->everyFiveMinutes()->withoutOverlapping();
