<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Une demande : le client choisit un type de document et un modèle, et dit
     * s'il rédige lui-même ou s'il confie le travail au secrétariat.
     * Son état est visible des deux côtés.
     */
    public function up(): void
    {
        Schema::create('demandes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('type_document', 20);
            $table->foreignId('modele_id')->nullable()->constrained('modeles')->nullOnDelete();
            $table->string('mode', 20);
            $table->string('statut', 20)->default('brouillon')->index();
            $table->text('consignes')->nullable();
            $table->foreignId('cv_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('lettre_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('historiques', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('client_id')->nullable()->constrained()->cascadeOnDelete();
            $table->nullableMorphs('sujet');
            $table->string('action', 50);
            $table->text('details')->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('historiques');
        Schema::dropIfExists('demandes');
    }
};
