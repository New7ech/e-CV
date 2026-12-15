<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Le formulaire de CV rend facultatifs le téléphone, l'adresse et les champs
 * des expériences, formations et compétences. Les colonnes doivent l'être
 * aussi, sinon l'enregistrement plante et le PDF n'est jamais produit.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cvs', function (Blueprint $table) {
            $table->string('telephone')->nullable()->change();
            $table->string('adresse')->nullable()->change();
        });

        Schema::table('experiences', function (Blueprint $table) {
            $table->string('poste')->nullable()->change();
            $table->string('entreprise')->nullable()->change();
            $table->string('periode')->nullable()->change();
        });

        Schema::table('education', function (Blueprint $table) {
            $table->string('diplome')->nullable()->change();
            $table->string('etablissement')->nullable()->change();
            $table->string('dates')->nullable()->change();
        });

        Schema::table('skills', function (Blueprint $table) {
            $table->string('nom')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('cvs', function (Blueprint $table) {
            $table->string('telephone')->nullable(false)->change();
            $table->string('adresse')->nullable(false)->change();
        });

        Schema::table('experiences', function (Blueprint $table) {
            $table->string('poste')->nullable(false)->change();
            $table->string('entreprise')->nullable(false)->change();
            $table->string('periode')->nullable(false)->change();
        });

        Schema::table('education', function (Blueprint $table) {
            $table->string('diplome')->nullable(false)->change();
            $table->string('etablissement')->nullable(false)->change();
            $table->string('dates')->nullable(false)->change();
        });

        Schema::table('skills', function (Blueprint $table) {
            $table->string('nom')->nullable(false)->change();
        });
    }
};
