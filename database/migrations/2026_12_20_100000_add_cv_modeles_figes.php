<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Deux modèles de CV « figés » (Bordeaux et rouge, Marine et or) :
 * la mise en page ne change jamais, seules les informations du client changent.
 *
 * Ils ont besoin de trois informations en plus sur le CV :
 * - titre : le poste recherché, sous le nom ;
 * - langues : une par ligne, « Français : courant » ;
 * - interets : les centres d'intérêt, un par ligne.
 */
return new class extends Migration
{
    private const MODELES = [
        ['Bordeaux et rouge', 'rouge', 'Colonne bordeaux, photo dans un cercle rouge et pastilles arrondies. Pour les métiers de la création.', 5],
        ['Marine et or', 'marine', 'Colonne bleu marine, photo cerclée d\'or, langues et centres d\'intérêt. Idéal pour un premier emploi.', 6],
    ];

    public function up(): void
    {
        Schema::table('cvs', function (Blueprint $table) {
            $table->string('titre', 120)->nullable()->after('prenom');
            $table->text('langues')->nullable()->after('objectif');
            $table->text('interets')->nullable()->after('langues');
        });

        $now = now();
        foreach (self::MODELES as [$nom, $vue, $description, $ordre]) {
            if (DB::table('modeles')->where('type_document', 'cv')->where('vue', $vue)->exists()) {
                continue;
            }

            DB::table('modeles')->insert([
                'nom' => $nom,
                'type_document' => 'cv',
                'vue' => $vue,
                'description' => $description,
                'apercu' => 'images/modeles/cv-'.$vue.'.png',
                'actif' => true,
                'ordre' => $ordre,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        $vues = array_column(self::MODELES, 1);
        $ids = DB::table('modeles')->where('type_document', 'cv')->whereIn('vue', $vues)->pluck('id');

        // On ne retire un modèle que si aucun document ne l'utilise.
        foreach ($ids as $id) {
            if (! DB::table('cvs')->where('modele_id', $id)->exists() && ! DB::table('demandes')->where('modele_id', $id)->exists()) {
                DB::table('modeles')->where('id', $id)->delete();
            }
        }

        Schema::table('cvs', function (Blueprint $table) {
            $table->dropColumn(['titre', 'langues', 'interets']);
        });
    }
};
