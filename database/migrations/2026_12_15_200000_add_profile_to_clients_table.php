<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * La fiche client : état civil et contacts, saisis une fois et repris
     * dans le CV, la lettre et plus tard la page de garde du mémoire.
     * « nom » reste le nom complet affiché dans la liste des clients.
     */
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->string('civilite', 20)->nullable()->after('nom');
            $table->string('prenom')->nullable()->after('civilite');
            $table->string('nom_famille')->nullable()->after('prenom');
            $table->date('date_naissance')->nullable()->after('nom_famille');
            $table->string('lieu_naissance')->nullable()->after('date_naissance');
            $table->string('nationalite')->nullable()->after('lieu_naissance');
            $table->string('adresse')->nullable()->after('email');
            $table->string('ville')->nullable()->after('adresse');
            $table->string('titre')->nullable()->after('ville');
            $table->text('objectif')->nullable()->after('titre');
        });

        Schema::create('client_experiences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('poste')->nullable();
            $table->string('entreprise')->nullable();
            $table->string('periode')->nullable();
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('client_educations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('diplome')->nullable();
            $table->string('etablissement')->nullable();
            $table->string('dates')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('client_skills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('nom')->nullable();
            $table->string('niveau')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_skills');
        Schema::dropIfExists('client_educations');
        Schema::dropIfExists('client_experiences');

        Schema::table('clients', function (Blueprint $table) {
            $table->dropColumn([
                'civilite', 'prenom', 'nom_famille', 'date_naissance', 'lieu_naissance',
                'nationalite', 'adresse', 'ville', 'titre', 'objectif',
            ]);
        });
    }
};
