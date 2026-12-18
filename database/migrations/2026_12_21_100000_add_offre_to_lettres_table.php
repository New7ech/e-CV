<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Le texte de l'offre d'emploi est gardé avec la lettre : il sert à la rédiger
 * (et à la refaire) de façon cohérente avec ce que demande l'employeur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lettres', function (Blueprint $table) {
            $table->text('offre')->nullable()->after('poste');
        });
    }

    public function down(): void
    {
        Schema::table('lettres', function (Blueprint $table) {
            $table->dropColumn('offre');
        });
    }
};
