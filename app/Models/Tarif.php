<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Le prix d'un document, en francs CFA, selon son type et la formule choisie.
 */
class Tarif extends Model
{
    protected $fillable = ['type_document', 'mode', 'montant'];

    protected function casts(): array
    {
        return ['montant' => 'integer'];
    }

    /**
     * Le montant fixé par l'administrateur, ou null s'il n'est pas encore fixé.
     */
    public static function montantPour(string $typeDocument, string $mode): ?int
    {
        return static::query()
            ->where('type_document', $typeDocument)
            ->where('mode', $mode)
            ->value('montant');
    }

    public static function formater(?int $montant): string
    {
        return $montant === null ? 'à fixer' : number_format($montant, 0, ',', ' ').' FCFA';
    }
}
