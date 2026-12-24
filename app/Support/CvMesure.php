<?php

namespace App\Support;

use App\Models\Cv;

/**
 * Estime la place que prend un texte, pour les modèles de CV à deux colonnes.
 *
 * dompdf fait passer à la page suivante la colonne principale, mais pas la colonne
 * de côté. On prévoit donc la hauteur de ses blocs : ceux qui n'y tiennent pas sont
 * mis à la suite de la colonne principale, pour qu'aucune information ne soit perdue.
 *
 * Les largeurs sont un peu surestimées exprès. Mesures en millimètres, polices en points.
 */
class CvMesure
{
    private const MM_PAR_POINT = 25.4 / 72;

    /** Helvetica est plus large que Carlito, la police de référence. */
    public const HELVETICA = 1.12;

    public static function largeur(string $texte, float $taille, float $police = 1): float
    {
        $em = 0;
        foreach (mb_str_split($texte) as $c) {
            $em += match (true) {
                (bool) preg_match('/[MWmw@]/u', $c) => 0.88,
                (bool) preg_match('/\p{Lu}/u', $c) => 0.64,
                (bool) preg_match('/[\sijl.,;:\'|()-]/u', $c) => 0.29,
                default => 0.52,
            };
        }

        return $em * $taille * self::MM_PAR_POINT * $police;
    }

    /**
     * Nombre de lignes du texte dans la largeur donnée.
     */
    public static function lignes(?string $texte, float $taille, float $largeur, float $police = 1): int
    {
        $total = 0;
        foreach (preg_split('/\R/u', trim((string) $texte)) as $paragraphe) {
            $lignes = 1;
            $x = 0;
            foreach (preg_split('/\s+/u', $paragraphe) as $mot) {
                $l = self::largeur($mot.' ', $taille, $police);
                if ($x > 0 && $x + $l > $largeur) {
                    $lignes++;
                    $x = 0;
                }
                $x += $l;
            }
            $total += $lignes;
        }

        return $total;
    }

    /**
     * La plus grande taille, jusqu'à $max, qui fait tenir le mot le plus long dans la largeur
     * (une adresse e-mail ne se coupe pas : trop longue, elle sortirait de la colonne).
     */
    public static function tailleDuMot(?string $texte, float $max, float $largeur, float $police = 1): float
    {
        $plusLong = max(array_map(fn ($mot) => self::largeur($mot, $max, $police), preg_split('/\s+/u', (string) $texte)));

        return $plusLong > $largeur ? round($max * $largeur / $plusLong, 1) : $max;
    }

    /**
     * Une coordonnée dans une colonne étroite : une adresse e-mail très longue est coupée
     * avant le « @ » plutôt que d'être écrite en tout petit.
     *
     * @return array{lignes: list<string>, taille: float}
     */
    public static function contact(string $texte, float $max, float $largeur, float $police = 1): array
    {
        $lignes = [$texte];
        $taille = self::tailleDuMot($texte, $max, $largeur, $police);

        if ($taille < $max * 0.8 && str_contains($texte, '@')) {
            [$nom, $domaine] = explode('@', $texte, 2);
            $lignes = [$nom, '@'.$domaine];
            $taille = min(array_map(fn ($l) => self::tailleDuMot($l, $max, $largeur, $police), $lignes));
        }

        return ['lignes' => $lignes, 'taille' => $taille];
    }

    /**
     * Les blocs qui tiennent dans la hauteur, dans l'ordre donné.
     *
     * @param  array<string, float>  $hauteurs  Hauteur de chaque bloc ; 0 pour un bloc vide.
     * @return list<string>
     */
    public static function quiTiennent(array $hauteurs, float $disponible): array
    {
        $gardes = [];
        foreach ($hauteurs as $nom => $hauteur) {
            if ($hauteur > 0 && $hauteur <= $disponible) {
                $gardes[] = $nom;
                $disponible -= $hauteur;
            }
        }

        return $gardes;
    }

    /**
     * Une expérience courte reste sur une seule page ; une longue peut être partagée entre deux.
     */
    public static function insecable(?string $description): bool
    {
        return count(Cv::lignes($description)) <= 8 && mb_strlen((string) $description) <= 600;
    }

    /**
     * Bandeau du modèle « Bordeaux et rouge » : tailles du métier et du profil pour qu'ils y tiennent.
     * Un profil trop long (null) passe dans la colonne de droite, sous son propre titre.
     *
     * @return array{metier: float, profil: ?float}
     */
    public static function bandeauRouge(Cv $cv): array
    {
        $metier = 0.0;
        $place = 63.0 - 13.0;
        if ($cv->titre) {
            $metier = max(14, min(30, round(30 * 105 / max(1, self::largeur($cv->titre, 30)), 1)));
            $place -= 1.5 + self::lignes($cv->titre, $metier, 108) * $metier * 0.45;
        }

        $place -= 3.2;
        for ($taille = 15.5; $taille >= 11; $taille -= 0.5) {
            if (self::lignes($cv->objectif, $taille, 119) * $taille * 0.44 <= $place) {
                return ['metier' => $metier, 'profil' => $taille];
            }
        }

        return ['metier' => $metier, 'profil' => null];
    }

    /**
     * Blocs de la colonne de gauche du modèle « Bordeaux et rouge » qui y tiennent (PDF et Word).
     *
     * @return list<string>
     */
    public static function colonneRouge(Cv $cv): array
    {
        $bloc = fn (int $lignes) => $lignes ? 19.6 + $lignes * 6.8 + 10.5 : 0;

        return self::quiTiennent([
            'contact' => $bloc(collect([$cv->telephone, $cv->adresse, $cv->email])->filter()->sum(fn ($l) => collect(self::contact($l, 16, 73)['lignes'])->sum(fn ($m) => self::lignes($m, 16, 73)))),
            'formation' => $bloc($cv->educations->sum(fn ($f) => self::lignes($f->diplome, 16, 75) + self::lignes('● '.$f->etablissement.' ('.$f->dates.')', 16, 75))),
            'competences' => $bloc($cv->skills->sum(fn ($s) => self::lignes('●  '.$s->nom, 16, 67))),
            'langues' => $bloc(collect($cv->languesListe())->sum(fn ($l) => self::lignes('●  '.$l['nom'].' : '.$l['niveau'], 16, 67))),
        ], 297 - 100.5 - 4 + 10.5);
    }
}
