<?php

use App\Models\Modele;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Le mémoire de soutenance, premier palier : page de garde et squelette Word.
     *
     * - modeles.reglages : la mise en forme fixée par un modèle de mémoire
     *   (établissement, police, marges, interligne, numérotation, citations).
     * - memoires : les informations de la page de garde et le plan des chapitres.
     * - demandes.memoire_id : le mémoire produit pour une demande.
     * - le premier modèle : Université Joseph KI-ZERBO.
     */
    public function up(): void
    {
        Schema::table('modeles', function (Blueprint $table) {
            $table->json('reglages')->nullable()->after('description');
        });

        Schema::create('memoires', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('modele_id')->nullable()->constrained('modeles')->nullOnDelete();
            $table->string('template', 50)->default('ujkz');
            $table->string('titre', 500);
            $table->string('sous_titre', 500)->nullable();
            $table->string('auteur');
            $table->string('diplome')->default('Mémoire de Master');
            $table->string('ufr')->nullable();
            $table->string('departement')->nullable();
            $table->string('filiere')->nullable();
            $table->string('specialite')->nullable();
            $table->string('numero_ordre', 50)->nullable();
            $table->string('directeur')->nullable();
            $table->string('directeur_grade')->nullable();
            $table->string('codirecteur')->nullable();
            $table->string('codirecteur_grade')->nullable();
            $table->string('encadreur')->nullable();
            $table->string('encadreur_grade')->nullable();
            $table->date('date_soutenance')->nullable();
            $table->string('annee_academique', 20);
            $table->json('jury')->nullable();
            $table->text('plan')->nullable();
            $table->unsignedTinyInteger('client_edits_count')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('demandes', function (Blueprint $table) {
            $table->foreignId('memoire_id')->nullable()->after('lettre_id')->constrained()->nullOnDelete();
        });

        $now = now();
        DB::table('modeles')->insert([
            'nom' => 'Université Joseph KI-ZERBO',
            'type_document' => 'memoire',
            'vue' => 'ujkz',
            'description' => 'Mémoire de Master de l\'Université Joseph KI-ZERBO (Ouagadougou) : page de garde à deux colonnes, Times New Roman 12, interligne 1,5.',
            'reglages' => json_encode(Modele::REGLAGES_MEMOIRE_DEFAUT, JSON_UNESCAPED_UNICODE),
            'apercu' => null,
            'actif' => true,
            'ordre' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        DB::table('modeles')->where('type_document', 'memoire')->delete();

        Schema::table('demandes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('memoire_id');
        });

        Schema::dropIfExists('memoires');

        Schema::table('modeles', function (Blueprint $table) {
            $table->dropColumn('reglages');
        });
    }
};
