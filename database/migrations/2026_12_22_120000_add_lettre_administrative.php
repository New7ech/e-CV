<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Mise en page « Lettre administrative » : expéditeur et coordonnées libellées en haut à gauche,
 * date à droite, « À Monsieur… » centré, « Objet » souligné, paragraphes avec alinéa.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('modeles')->where('type_document', 'lettre')->where('vue', 'administrative')->exists()) {
            return;
        }
        // Juste après la lettre classique.
        DB::table('modeles')->where('type_document', 'lettre')->where('ordre', '>=', 2)->increment('ordre');
        DB::table('modeles')->insert([
            'nom' => 'Lettre administrative',
            'type_document' => 'lettre',
            'vue' => 'administrative',
            'description' => 'Présentation administrative : coordonnées libellées, date à droite, « À Monsieur… » centré, objet souligné, paragraphes avec alinéa. Pour les demandes de stage, de partenariat, après un concours…',
            'apercu' => 'images/modeles/lettre-administrative.png',
            'actif' => true,
            'ordre' => 2,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        $id = DB::table('modeles')->where('type_document', 'lettre')->where('vue', 'administrative')->value('id');
        if ($id && ! DB::table('lettres')->where('modele_id', $id)->exists() && ! DB::table('demandes')->where('modele_id', $id)->exists()) {
            DB::table('modeles')->where('id', $id)->delete();
            DB::table('modeles')->where('type_document', 'lettre')->where('ordre', '>', 2)->decrement('ordre');
        }
    }
};
