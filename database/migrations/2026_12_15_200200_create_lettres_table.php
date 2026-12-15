<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * La lettre de motivation est maintenant enregistrée, rattachée à un client
     * et, si on le souhaite, au CV qu'elle accompagne. Le CV garde aussi
     * le modèle choisi dans la galerie.
     */
    public function up(): void
    {
        Schema::table('cvs', function (Blueprint $table) {
            $table->foreignId('modele_id')->nullable()->after('template')->constrained('modeles')->nullOnDelete();
        });

        Schema::create('lettres', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cv_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('modele_id')->nullable()->constrained('modeles')->nullOnDelete();
            $table->string('template', 50)->default('classique');
            $table->string('nom_complet');
            $table->string('email')->nullable();
            $table->string('telephone', 30)->nullable();
            $table->string('adresse')->nullable();
            $table->string('ville')->nullable();
            $table->string('entreprise');
            $table->string('destinataire')->nullable();
            $table->string('poste');
            $table->text('corps');
            $table->unsignedTinyInteger('client_edits_count')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lettres');

        Schema::table('cvs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('modele_id');
        });
    }
};
