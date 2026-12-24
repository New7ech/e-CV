<?php

namespace App\Models;

use App\Ia\LettreRedaction;
use App\Models\Concerns\HasClientEdits;
use App\Support\LettreTypes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Lettre de motivation enregistrée, liée à un client et éventuellement à un CV.
 */
class Lettre extends Model
{
    use HasClientEdits;

    public const CLIENT_EDIT_LIMIT = Cv::CLIENT_EDIT_LIMIT;

    protected $fillable = [
        'nom_complet',
        'email',
        'telephone',
        'adresse',
        'ville',
        'entreprise',
        'destinataire',
        'poste',
        'offre',
        'corps',
        'type',
        'objet',
        'infos',
        'rubriques_actives',
    ];

    protected $casts = [
        'infos' => 'array',
        'rubriques_actives' => 'array',
    ];

    protected $attributes = [
        'type' => LettreTypes::DEFAUT,
    ];

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function cv()
    {
        return $this->belongsTo(Cv::class);
    }

    public function modele()
    {
        return $this->belongsTo(Modele::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function demande()
    {
        return $this->hasOne(Demande::class);
    }

    /**
     * Rubriques cochées ; sans choix enregistré, celles cochées d'office pour le type.
     *
     * @return list<string>
     */
    public function rubriquesCochees(): array
    {
        return $this->rubriques_actives ?? LettreTypes::cocheesParDefaut($this->type);
    }

    public function affiche(string $cle): bool
    {
        return in_array($cle, $this->rubriquesCochees(), true);
    }

    /** Un champ propre au type ou à une rubrique (Lettre::infos), sans espaces autour. */
    public function info(string $cle): string
    {
        return trim((string) ($this->infos[$cle] ?? ''));
    }

    /** « Étudiant en IGTT 2 Technique », sous le nom de l'expéditeur, si la rubrique est cochée. */
    public function qualite(): ?string
    {
        return $this->affiche('qualite') && $this->info('qualite') !== '' ? $this->info('qualite') : null;
    }

    /**
     * Les lignes de références (« V/Réf. : offre n° 12/2026 »).
     *
     * @return list<string>
     */
    public function references(): array
    {
        return $this->affiche('references') ? Cv::lignes($this->info('references')) : [];
    }

    /**
     * Les pièces jointes, une par ligne ; avec un CV joint et rien de saisi, « Curriculum vitae ».
     *
     * @return list<string>
     */
    public function piecesJointes(): array
    {
        if (! $this->affiche('pieces')) {
            return [];
        }
        $pieces = Cv::lignes($this->info('pieces'));

        return $pieces ?: ($this->cv_id !== null ? ['Curriculum vitae'] : []);
    }

    /** « Pièce jointe : curriculum vitae » ou « Pièces jointes : … ». */
    public function lignePieces(): ?string
    {
        $pieces = $this->piecesJointes();
        if (! $pieces) {
            return null;
        }
        $liste = implode(', ', array_map(fn ($p, $i) => $i === 0 ? $p : LettreRedaction::nomCommun($p), $pieces, array_keys($pieces)));

        return (count($pieces) > 1 ? 'Pièces jointes : ' : 'Pièce jointe : ').LettreRedaction::nomCommun($liste);
    }

    /** @return list<string> */
    public function copies(): array
    {
        return $this->affiche('copie') ? Cv::lignes($this->info('copie')) : [];
    }

    /** La fonction au-dessus du nom en signature (demande de partenariat) : « Le Président ». */
    public function fonctionSignature(): ?string
    {
        $fonction = $this->type === 'partenariat' ? $this->info('fonction') : '';

        return $fonction !== '' ? mb_strtoupper(mb_substr($fonction, 0, 1)).mb_substr($fonction, 1) : null;
    }

    public function voieHierarchique(): bool
    {
        return $this->affiche('voie_hierarchique');
    }

    /**
     * Adresse, téléphone et e-mail de l'expéditeur, sans les lignes vides.
     *
     * @return list<string>
     */
    public function coordonnees(): array
    {
        if (! $this->affiche('coordonnees')) {
            return [];
        }

        return array_values(array_filter([
            $this->adresse,
            $this->telephone ? 'Tél. : '.$this->telephone : null,
            $this->email,
        ]));
    }

    /**
     * Coordonnées avec leur libellé, pour la mise en page administrative (« Tél : … »).
     *
     * @return list<array{0: string, 1: string}>
     */
    public function coordonneesEtiquetees(): array
    {
        if (! $this->affiche('coordonnees')) {
            return [];
        }

        return array_values(array_filter([
            ['Adresse', (string) $this->adresse],
            ['Courriel', (string) $this->email],
            ['Tél.', (string) $this->telephone],
        ], fn ($l) => trim($l[1]) !== ''));
    }

    /**
     * Les lignes du destinataire, avec true pour celle à mettre en gras.
     *
     * @return list<array{0: string, 1: bool}>
     */
    public function blocDestinataire(): array
    {
        if (! $this->affiche('destinataire')) {
            return [];
        }
        if ($this->destinataire) {
            return [[$this->destinataire, false], [(string) $this->entreprise, true]];
        }

        // Sans nom de destinataire, une candidature va au service du personnel.
        return in_array($this->type, ['candidature', 'spontanee', 'stage'], true)
            ? [[(string) $this->entreprise, true], ['Service des ressources humaines', false]]
            : [[(string) $this->entreprise, true]];
    }

    /**
     * « Ouagadougou, le 21 décembre 2026 », ou « Le 21 décembre 2026 » sans ville.
     */
    public function lieuEtDate(): ?string
    {
        if (! $this->affiche('lieu_date')) {
            return null;
        }
        $date = ($this->updated_at ?? now())->locale('fr')->translatedFormat('j F Y');

        return $this->ville ? Str::title(mb_strtolower($this->ville)).', le '.$date : 'Le '.$date;
    }

    /** Le texte de l'objet : celui saisi, sinon celui du type (« Demande de stage »). */
    public function objetTexte(): string
    {
        $objet = trim((string) $this->objet);

        return $objet !== '' ? $objet : LettreRedaction::objetPar((string) $this->type, (string) $this->poste, (array) $this->infos);
    }

    /** « Objet : Demande de stage », ou null si la rubrique est décochée ou vide. */
    public function ligneObjet(): ?string
    {
        return $this->affiche('objet') && $this->objetTexte() !== '' ? 'Objet : '.$this->objetTexte() : null;
    }

    /** Résumé pour l'historique et les listes : « Demande de stage · ONEA ». */
    public function resume(): string
    {
        return trim($this->objetTexte().' · '.$this->entreprise, ' ·');
    }

    /**
     * Les paragraphes du texte. Les espaces avant « : ; ! ? » » et après « « » deviennent
     * insécables, pour qu'une ligne ne commence jamais par un signe de ponctuation.
     *
     * @return list<string>
     */
    public function paragraphes(): array
    {
        $texte = preg_replace(['/ (?=[:;!?»])/u', '/(?<=«) /u'], "\u{A0}", trim((string) $this->corps));

        return array_map('trim', preg_split('/\R\s*\R/u', $texte));
    }
}
