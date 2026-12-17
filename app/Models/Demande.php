<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Une demande de document : type, modèle, qui rédige, et son état.
 */
class Demande extends Model
{
    public const MODE_CLIENT = 'client';

    public const MODE_SECRETARIAT = 'secretariat';

    public const MODES = [
        self::MODE_CLIENT => 'Je rédige moi-même',
        self::MODE_SECRETARIAT => 'Je confie la rédaction au secrétariat',
    ];

    public const STATUT_BROUILLON = 'brouillon';

    public const STATUT_EN_COURS = 'en_cours';

    public const STATUT_A_RELIRE = 'a_relire';

    public const STATUT_TERMINE = 'termine';

    public const STATUT_LIVRE = 'livre';

    public const STATUTS = [
        self::STATUT_BROUILLON => 'Brouillon',
        self::STATUT_EN_COURS => 'En cours',
        self::STATUT_A_RELIRE => 'À relire',
        self::STATUT_TERMINE => 'Terminé',
        self::STATUT_LIVRE => 'Livré',
    ];

    /**
     * Couleur du badge d'état (classes Tailwind).
     */
    public const STATUT_COULEURS = [
        self::STATUT_BROUILLON => 'bg-gray-200 text-gray-800',
        self::STATUT_EN_COURS => 'bg-blue-100 text-blue-800',
        self::STATUT_A_RELIRE => 'bg-amber-100 text-amber-800',
        self::STATUT_TERMINE => 'bg-green-100 text-green-800',
        self::STATUT_LIVRE => 'bg-purple-100 text-purple-800',
    ];

    protected $fillable = [
        'type_document',
        'modele_id',
        'mode',
        'consignes',
    ];

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function modele()
    {
        return $this->belongsTo(Modele::class);
    }

    public function cv()
    {
        return $this->belongsTo(Cv::class);
    }

    public function lettre()
    {
        return $this->belongsTo(Lettre::class);
    }

    public function memoire()
    {
        return $this->belongsTo(Memoire::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function statutLabel(): string
    {
        return self::STATUTS[$this->statut] ?? $this->statut;
    }

    public function statutCouleur(): string
    {
        return self::STATUT_COULEURS[$this->statut] ?? 'bg-gray-200 text-gray-800';
    }

    public function modeLabel(): string
    {
        return $this->mode === self::MODE_SECRETARIAT ? 'Rédigé par le secrétariat' : 'Rédigé par le client';
    }

    public function typeLabel(): string
    {
        return Modele::TYPES[$this->type_document] ?? $this->type_document;
    }

    /**
     * Le document produit pour cette demande (CV, lettre ou mémoire), s'il existe.
     */
    public function document(): Cv|Lettre|Memoire|null
    {
        return match ($this->type_document) {
            Modele::TYPE_LETTRE => $this->lettre,
            Modele::TYPE_MEMOIRE => $this->memoire,
            default => $this->cv,
        };
    }

    /**
     * États vers lesquels le client lui-même peut faire passer la demande,
     * avec le libellé du bouton. Le secrétariat, lui, peut choisir n'importe quel état.
     *
     * @return array<string, string>
     */
    public function clientTransitions(): array
    {
        if ($this->mode === self::MODE_CLIENT) {
            return match ($this->statut) {
                self::STATUT_EN_COURS => [
                    self::STATUT_A_RELIRE => 'Demander une relecture au secrétariat',
                    self::STATUT_TERMINE => 'J\'ai terminé mon document',
                ],
                self::STATUT_A_RELIRE => [self::STATUT_EN_COURS => 'Reprendre la rédaction'],
                self::STATUT_TERMINE => [self::STATUT_EN_COURS => 'Rouvrir pour corriger'],
                default => [],
            };
        }

        return match ($this->statut) {
            self::STATUT_A_RELIRE => [
                self::STATUT_TERMINE => 'Je valide le document',
                self::STATUT_EN_COURS => 'Je demande une correction',
            ],
            default => [],
        };
    }

    public function paiements()
    {
        return $this->hasMany(Paiement::class)->latest('id');
    }

    /**
     * Le prix de cette demande selon les tarifs de l'administrateur,
     * ou null s'il n'est pas encore fixé.
     */
    public function tarif(): ?int
    {
        return Tarif::montantPour($this->type_document, $this->mode);
    }

    /**
     * Le paiement réussi de cette demande, s'il y en a un.
     */
    public function paiementReussi(): ?Paiement
    {
        return $this->paiements->firstWhere('statut', Paiement::STATUT_REUSSI);
    }

    /**
     * Payée : un paiement a réussi, ou le document est gratuit (tarif à 0).
     */
    public function estPayee(): bool
    {
        return $this->paiementReussi() !== null || $this->tarif() === 0;
    }

    /**
     * La demande d'un document créé sans passer par une demande : elle est
     * créée au moment où il en faut une, par exemple pour payer.
     */
    public static function pourDocument(Cv|Lettre|Memoire $document, ?User $par = null): self
    {
        if ($document->demande) {
            return $document->demande;
        }

        $type = match (true) {
            $document instanceof Lettre => Modele::TYPE_LETTRE,
            $document instanceof Memoire => Modele::TYPE_MEMOIRE,
            default => Modele::TYPE_CV,
        };

        $demande = new self([
            'type_document' => $type,
            'modele_id' => $document->modele_id,
            'mode' => $document->creator?->isStaff() ? self::MODE_SECRETARIAT : self::MODE_CLIENT,
        ]);
        $demande->client_id = $document->client_id;
        $demande->statut = self::STATUT_EN_COURS;
        $demande->created_by = $par?->id;
        $demande->{$type === Modele::TYPE_LETTRE ? 'lettre_id' : ($type === Modele::TYPE_MEMOIRE ? 'memoire_id' : 'cv_id')} = $document->id;
        $demande->save();

        $document->setRelation('demande', $demande);

        return $demande;
    }

    /**
     * Passe la demande à « en cours » quand son document vient d'être créé.
     */
    public function markStarted(): void
    {
        if ($this->statut === self::STATUT_BROUILLON) {
            $this->statut = self::STATUT_EN_COURS;
        }
    }
}
