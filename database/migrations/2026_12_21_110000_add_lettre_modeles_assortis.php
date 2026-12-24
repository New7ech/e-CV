<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Trois modèles de lettre assortis aux CV Moderne, Marine et or, Bordeaux et rouge.
 */
return new class extends Migration
{
    private const MODELES = [
        ['Lettre moderne', 'moderne', 'Bandeau gris sombre avec le nom et les contacts. Assortie au CV Moderne.', 2],
        ['Lettre marine et or', 'marine', 'Bandeau bleu marine souligné d\'or. Assortie au CV Marine et or.', 3],
        ['Lettre bordeaux et rouge', 'rouge', 'Bandeau bordeaux souligné de rouge. Assortie au CV Bordeaux et rouge.', 4],
    ];

    public function up(): void
    {
        $now = now();
        foreach (self::MODELES as [$nom, $vue, $description, $ordre]) {
            if (DB::table('modeles')->where('type_document', 'lettre')->where('vue', $vue)->exists()) {
                continue;
            }

            DB::table('modeles')->insert([
                'nom' => $nom,
                'type_document' => 'lettre',
                'vue' => $vue,
                'description' => $description,
                'apercu' => 'images/modeles/lettre-'.$vue.'.png',
                'actif' => true,
                'ordre' => $ordre,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        $ids = DB::table('modeles')->where('type_document', 'lettre')->whereIn('vue', array_column(self::MODELES, 1))->pluck('id');

        // On ne retire un modèle que si aucun document ne l'utilise.
        foreach ($ids as $id) {
            if (! DB::table('lettres')->where('modele_id', $id)->exists() && ! DB::table('demandes')->where('modele_id', $id)->exists()) {
                DB::table('modeles')->where('id', $id)->delete();
            }
        }
    }
};
