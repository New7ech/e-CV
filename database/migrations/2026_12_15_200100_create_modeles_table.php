<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Les modèles de documents, gérés par l'administrateur au lieu d'être
     * écrits en dur dans le code. « vue » est le fichier de mise en page utilisé
     * (resources/views/cv/templates/{vue}.blade.php pour un CV).
     */
    public function up(): void
    {
        Schema::create('modeles', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->string('type_document', 20)->index();
            $table->string('vue', 50);
            $table->text('description')->nullable();
            $table->string('apercu')->nullable();
            $table->boolean('actif')->default(true);
            $table->unsignedSmallInteger('ordre')->default(0);
            $table->timestamps();
        });

        $now = now();
        $modeles = [
            ['Classique', 'cv', 'classic', 'Un design sobre et élégant, parfait pour les secteurs traditionnels.', 1],
            ['Moderne', 'cv', 'modern', 'Deux colonnes et un bandeau sombre pour un CV qui se remarque.', 2],
            ['Minimaliste', 'cv', 'minimalist', 'Un CV épuré qui va droit à l\'essentiel.', 3],
            ['Créatif', 'cv', 'creative', 'Des couleurs et une mise en page originale pour les métiers créatifs.', 4],
            ['Lettre classique', 'lettre', 'classique', 'Une lettre de motivation sobre, coordonnées en haut à droite.', 1],
        ];

        foreach ($modeles as [$nom, $type, $vue, $description, $ordre]) {
            DB::table('modeles')->insert([
                'nom' => $nom,
                'type_document' => $type,
                'vue' => $vue,
                'description' => $description,
                'apercu' => 'images/modeles/'.$type.'-'.$vue.'.png',
                'actif' => true,
                'ordre' => $ordre,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('modeles');
    }
};
