<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * La devise du Burkina Faso est « La Patrie ou la Mort, Nous vaincrons »
 * depuis la révision constitutionnelle de novembre 2024. Les modèles de
 * mémoire enregistrés avec l'ancienne devise sont mis à jour.
 * Une devise saisie autrement par l'administrateur n'est pas touchée.
 */
return new class extends Migration
{
    private const ANCIENNE = 'Unité – Progrès – Justice';

    private const NOUVELLE = 'La Patrie ou la Mort, Nous vaincrons';

    public function up(): void
    {
        $this->remplacer(self::ANCIENNE, self::NOUVELLE);
    }

    public function down(): void
    {
        $this->remplacer(self::NOUVELLE, self::ANCIENNE);
    }

    private function remplacer(string $avant, string $apres): void
    {
        DB::table('modeles')->whereNotNull('reglages')->orderBy('id')->each(function ($modele) use ($avant, $apres) {
            $reglages = json_decode((string) $modele->reglages, true);

            if (! is_array($reglages) || ($reglages['devise'] ?? null) !== $avant) {
                return;
            }

            $reglages['devise'] = $apres;
            DB::table('modeles')->where('id', $modele->id)->update([
                'reglages' => json_encode($reglages, JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);
        });
    }
};
