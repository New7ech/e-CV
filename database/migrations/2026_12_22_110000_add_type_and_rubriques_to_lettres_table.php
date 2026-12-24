<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Types de lettre (candidature, stage, concours, partenariat…), objet libre, champs propres
 * à chaque type et rubriques cochées. Le poste n'est plus obligatoire (demande de partenariat).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lettres', function (Blueprint $table) {
            $table->string('type', 30)->default('candidature')->after('template');
            $table->string('objet')->nullable()->after('poste');
            $table->json('infos')->nullable()->after('offre');
            $table->json('rubriques_actives')->nullable()->after('infos');
        });
        Schema::table('lettres', function (Blueprint $table) {
            $table->string('poste')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('lettres', function (Blueprint $table) {
            $table->dropColumn(['type', 'objet', 'infos', 'rubriques_actives']);
        });
    }
};
