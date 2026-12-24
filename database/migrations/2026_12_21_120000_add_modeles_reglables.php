<?php

use App\Support\CvTheme;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Trois modèles de CV réglables (structure et couleurs modifiables dans l'administration),
 * et une lettre réglable qui prend d'elle-même les couleurs du CV choisi.
 */
return new class extends Migration
{
    private const CV = [
        'prune' => ['Colonne claire à gauche, bandeau prune pour le nom, titres sur barre pleine, niveaux en points.', 10],
        'grenat' => ['Colonne grenat aux coins arrondis, titres soulignés à empattement, sans bandeau.', 11],
        'foret' => ['Bandeau et colonne vert forêt à droite, titres en pastilles bleues, niveaux en étoiles.', 12],
    ];

    public function up(): void
    {
        $now = now();
        foreach (self::CV as $cle => [$description, $ordre]) {
            $exemple = CvTheme::EXEMPLES[$cle];
            if (DB::table('modeles')->where('type_document', 'cv')->where('vue', CvTheme::VUE)->where('nom', $exemple['nom'])->exists()) {
                continue;
            }
            DB::table('modeles')->insert([
                'nom' => $exemple['nom'],
                'type_document' => 'cv',
                'vue' => CvTheme::VUE,
                'description' => $description,
                'reglages' => json_encode($exemple['reglages']),
                'apercu' => 'images/modeles/cv-reglable-'.$cle.'.png',
                'actif' => true,
                'ordre' => $ordre,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        if (! DB::table('modeles')->where('type_document', 'lettre')->where('vue', CvTheme::VUE)->exists()) {
            DB::table('modeles')->insert([
                'nom' => 'Lettre assortie au CV',
                'type_document' => 'lettre',
                'vue' => CvTheme::VUE,
                'description' => 'Prend d\'elle-même les couleurs et la police du CV joint. Choisie d\'office avec un CV réglable.',
                'reglages' => json_encode(['source' => 'cv']),
                'apercu' => 'images/modeles/lettre-reglable.png',
                'actif' => true,
                'ordre' => 5,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        $ids = DB::table('modeles')->where('vue', CvTheme::VUE)
            ->where(fn ($q) => $q->whereIn('nom', array_column(CvTheme::EXEMPLES, 'nom'))->orWhere('nom', 'Lettre assortie au CV'))
            ->pluck('id');

        // On ne retire un modèle que si aucun document ne l'utilise.
        foreach ($ids as $id) {
            $utilise = DB::table('cvs')->where('modele_id', $id)->exists()
                || DB::table('lettres')->where('modele_id', $id)->exists()
                || DB::table('demandes')->where('modele_id', $id)->exists();
            if (! $utilise) {
                DB::table('modeles')->where('id', $id)->delete();
            }
        }
    }
};
