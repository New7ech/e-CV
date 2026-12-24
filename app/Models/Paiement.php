<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Un paiement pour une demande : au comptoir de Techné, ou en ligne par
 * Orange Money ou Moov Money.
 */
class Paiement extends Model
{
    public const MOYEN_COMPTOIR = 'comptoir';

    public const MOYEN_ORANGE = 'orange_money';

    public const MOYEN_MOOV = 'moov_money';

    public const MOYENS = [
        self::MOYEN_COMPTOIR => 'Au comptoir',
        self::MOYEN_ORANGE => 'Orange Money',
        self::MOYEN_MOOV => 'Moov Money',
    ];

    public const MOYENS_EN_LIGNE = [self::MOYEN_ORANGE, self::MOYEN_MOOV];

    public const STATUT_EN_ATTENTE = 'en_attente';

    public const STATUT_REUSSI = 'reussi';

    public const STATUT_ECHOUE = 'echoue';

    public const STATUT_ANNULE = 'annule';

    public const STATUTS = [
        self::STATUT_EN_ATTENTE => 'En attente',
        self::STATUT_REUSSI => 'Payé',
        self::STATUT_ECHOUE => 'Échoué',
        self::STATUT_ANNULE => 'Annulé',
    ];

    protected $fillable = ['moyen', 'montant', 'telephone', 'reference_externe', 'motif'];

    protected $hidden = ['jeton'];

    protected function casts(): array
    {
        return [
            'montant' => 'integer',
            'paye_le' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Paiement $paiement) {
            $paiement->reference ??= 'ECV-'.Str::upper(Str::random(12));
        });
    }

    public function demande()
    {
        return $this->belongsTo(Demande::class);
    }

    public function encaissePar()
    {
        return $this->belongsTo(User::class, 'encaisse_par');
    }

    public function moyenLabel(): string
    {
        return self::MOYENS[$this->moyen] ?? $this->moyen;
    }

    public function statutLabel(): string
    {
        return self::STATUTS[$this->statut] ?? $this->statut;
    }

    public function estReussi(): bool
    {
        return $this->statut === self::STATUT_REUSSI;
    }

    public function estEnAttente(): bool
    {
        return $this->statut === self::STATUT_EN_ATTENTE;
    }

    /** En attente, ou non abouti : le service peut encore confirmer que l'argent est arrivé. */
    public function peutAboutir(): bool
    {
        return in_array($this->statut, [self::STATUT_EN_ATTENTE, self::STATUT_ECHOUE], true);
    }

    public function montantFormate(): string
    {
        return Tarif::formater($this->montant);
    }

    /**
     * Marque le paiement comme réussi et lui donne un numéro de reçu
     * (R-2026-00001), une seule fois.
     */
    public function marquerReussi(?string $referenceExterne = null): void
    {
        if ($this->estReussi()) {
            return;
        }

        DB::transaction(function () use ($referenceExterne) {
            $this->statut = self::STATUT_REUSSI;
            $this->paye_le = now();
            if ($referenceExterne) {
                $this->reference_externe = $referenceExterne;
            }
            $this->save();
            $this->numero_recu = sprintf('R-%s-%05d', $this->paye_le->format('Y'), $this->id);
            $this->save();
        });
    }
}
