<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mémoire, troisième palier : les références de la bibliographie.
 *
 * Chaque référence est saisie champ par champ (auteurs, année, titre…) et
 * mise en forme au moment de l'affichage selon le style de citation du
 * modèle (APA ou IEEE). Changer de modèle remet donc toute la
 * bibliographie en forme sans rien ressaisir.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('memoire_references', function (Blueprint $table) {
            $table->id();
            $table->foreignId('memoire_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->unsignedInteger('ordre')->default(0);
            $table->text('auteurs');
            $table->string('annee', 30)->nullable();
            $table->string('titre', 1000);
            $table->string('source', 500)->nullable();
            $table->string('directeurs', 500)->nullable();
            $table->string('edition', 50)->nullable();
            $table->string('volume', 30)->nullable();
            $table->string('numero', 50)->nullable();
            $table->string('pages', 30)->nullable();
            $table->string('editeur', 300)->nullable();
            $table->string('lieu', 150)->nullable();
            $table->string('url', 1000)->nullable();
            $table->date('consulte_le')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['memoire_id', 'ordre']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('memoire_references');
    }
};
