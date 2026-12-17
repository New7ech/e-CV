<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Le mémoire, deuxième palier : la rédaction par chapitres.
     *
     * - memoire_parties : chaque partie rédigée en ligne (dédicace, remerciements,
     *   sigles, résumé, abstract, introduction, chapitres, conclusion, annexes).
     *   Le texte est gardé au format de l'éditeur (JSON), avec un numéro de
     *   version pour ne pas écraser le travail d'un autre.
     * - memoire_commentaires : les remarques du secrétariat pour la relecture.
     * - memoires.redaction_client_ecrit : le client a écrit pendant cette modification
     *   (elle ne compte qu'à partir de là) ;
     * - memoires.redaction_client_jusqua : fin de la modification en cours du
     *   client ; une modification compte une fois, quel que soit le nombre
     *   d'enregistrements automatiques pendant qu'elle est ouverte.
     */
    public function up(): void
    {
        Schema::create('memoire_parties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('memoire_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->string('titre', 500)->nullable();
            $table->unsignedInteger('ordre')->default(0);
            $table->longText('contenu')->nullable();
            $table->unsignedInteger('mots')->default(0);
            $table->unsignedInteger('version')->default(0);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['memoire_id', 'type', 'ordre']);
        });

        Schema::create('memoire_commentaires', function (Blueprint $table) {
            $table->id();
            $table->foreignId('memoire_id')->constrained()->cascadeOnDelete();
            $table->foreignId('partie_id')->nullable()->constrained('memoire_parties')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('extrait')->nullable();
            $table->text('texte');
            $table->timestamp('resolu_at')->nullable();
            $table->foreignId('resolu_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('memoires', function (Blueprint $table) {
            $table->timestamp('redaction_client_jusqua')->nullable()->after('client_edits_count');
            $table->boolean('redaction_client_ecrit')->default(false)->after('redaction_client_jusqua');
        });
    }

    public function down(): void
    {
        Schema::table('memoires', function (Blueprint $table) {
            $table->dropColumn(['redaction_client_jusqua', 'redaction_client_ecrit']);
        });
        Schema::dropIfExists('memoire_commentaires');
        Schema::dropIfExists('memoire_parties');
    }
};
