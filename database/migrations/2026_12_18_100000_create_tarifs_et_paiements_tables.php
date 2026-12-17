<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Prix d'un document, par type (CV, lettre, mémoire) et par formule
        // (le client rédige lui-même, ou le secrétariat rédige), en francs CFA.
        Schema::create('tarifs', function (Blueprint $table) {
            $table->id();
            $table->string('type_document');
            $table->string('mode');
            $table->unsignedInteger('montant');
            $table->timestamps();

            $table->unique(['type_document', 'mode']);
        });

        Schema::create('paiements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('demande_id')->constrained()->cascadeOnDelete();
            // comptoir, orange_money ou moov_money
            $table->string('moyen');
            $table->unsignedInteger('montant');
            // en_attente, reussi, echoue ou annule
            $table->string('statut')->index();
            // Référence interne, donnée au service de paiement
            $table->string('reference')->unique();
            // Référence de l'opération chez le service de paiement, ou du ticket au comptoir
            $table->string('reference_externe')->nullable();
            $table->string('telephone', 30)->nullable();
            $table->string('pilote')->nullable();
            $table->string('numero_recu')->nullable()->unique();
            $table->foreignId('encaisse_par')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('cree_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paye_le')->nullable();
            $table->text('motif')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('paiements');
        Schema::dropIfExists('tarifs');
    }
};
