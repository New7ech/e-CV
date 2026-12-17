<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

/**
 * Le texte d'une partie du mémoire, au format de l'éditeur en ligne
 * (Quill) : une liste d'opérations « insert ». Le texte porte sa mise en
 * forme (gras, italique…), et chaque retour à la ligne porte celle de sa
 * ligne (titre de section, liste, alignement, cellule de tableau).
 *
 * Avant d'enregistrer, on ne garde que ce que le Word sait reproduire :
 * tout le reste (liens, couleurs, images venues d'ailleurs) est retiré.
 */
class Delta
{
    public const MAX_CARACTERES = 400_000;

    public const MAX_OPERATIONS = 20_000;

    /** Mise en forme gardée sur le texte. */
    private const FORMATS_TEXTE = [
        'bold' => [true],
        'italic' => [true],
        'underline' => [true],
        'script' => ['sub', 'super'],
    ];

    /** Mise en forme gardée sur une ligne. Le titre 1 est réservé au titre du chapitre. */
    private const FORMATS_LIGNE = [
        'header' => [2, 3],
        'list' => ['ordered', 'bullet'],
        'align' => ['center', 'right', 'justify'],
        'blockquote' => [true],
        // Légende numérotée d'un tableau ou d'une figure (listes des tableaux et des figures).
        'legende' => ['tableau', 'figure'],
    ];

    /**
     * Nettoie les opérations envoyées par l'éditeur.
     *
     * @param  callable(string): bool  $imageAutorisee  dit si l'adresse d'une image est une image de ce mémoire
     * @return list<array<string, mixed>>
     *
     * @throws ValidationException
     */
    public static function nettoyer(mixed $ops, callable $imageAutorisee): array
    {
        if (! is_array($ops) || ! array_is_list($ops)) {
            throw ValidationException::withMessages(['contenu' => 'Le texte envoyé est illisible. Rechargez la page.']);
        }

        if (count($ops) > self::MAX_OPERATIONS) {
            throw ValidationException::withMessages(['contenu' => 'Cette partie est trop longue : découpez-la en plusieurs chapitres.']);
        }

        $propres = [];
        $longueur = 0;

        foreach ($ops as $op) {
            if (! is_array($op) || ! array_key_exists('insert', $op)) {
                continue;
            }

            $insert = $op['insert'];
            $attributs = is_array($op['attributes'] ?? null) ? $op['attributes'] : [];

            if (is_string($insert)) {
                $texte = str_replace(["\r\n", "\r"], "\n", $insert);
                $texte = (string) preg_replace('/[^\P{Cc}\n\t]/u', '', $texte);

                if ($texte === '') {
                    continue;
                }

                $longueur += mb_strlen($texte);
                $propres[] = self::op($texte, self::attributs($attributs, str_contains($texte, "\n")));

                continue;
            }

            if (is_array($insert) && isset($insert['image']) && is_string($insert['image']) && $imageAutorisee($insert['image'])) {
                $propres[] = ['insert' => ['image' => $insert['image']]];
            }
        }

        if ($longueur > self::MAX_CARACTERES) {
            throw ValidationException::withMessages(['contenu' => 'Cette partie est trop longue : découpez-la en plusieurs chapitres.']);
        }

        $dernier = end($propres);
        if ($dernier === false || ! is_string($dernier['insert']) || ! str_ends_with($dernier['insert'], "\n")) {
            $propres[] = ['insert' => "\n"];
        }

        return $propres;
    }

    /**
     * @return array<string, mixed>
     */
    private static function attributs(array $attributs, bool $finDeLigne): array
    {
        $gardes = [];

        foreach (self::FORMATS_TEXTE as $nom => $valeurs) {
            if (isset($attributs[$nom]) && in_array($attributs[$nom], $valeurs, true)) {
                $gardes[$nom] = $attributs[$nom];
            }
        }

        if (! $finDeLigne) {
            return $gardes;
        }

        if (isset($attributs['table']) && is_string($attributs['table']) && preg_match('/^row-[a-z0-9]{1,16}$/', $attributs['table'])) {
            // Une cellule de tableau : seul l'alignement s'y ajoute.
            $gardes['table'] = $attributs['table'];
            if (isset($attributs['align']) && in_array($attributs['align'], self::FORMATS_LIGNE['align'], true)) {
                $gardes['align'] = $attributs['align'];
            }

            return $gardes;
        }

        foreach (self::FORMATS_LIGNE as $nom => $valeurs) {
            if (isset($attributs[$nom]) && in_array($attributs[$nom], $valeurs, true)) {
                $gardes[$nom] = $attributs[$nom];
            }
        }

        // Une légende reste une ligne simple, centrée par le Word.
        if (isset($gardes['legende'])) {
            unset($gardes['header'], $gardes['list'], $gardes['blockquote'], $gardes['align']);
        }

        return $gardes;
    }

    private static function op(string $texte, array $attributs): array
    {
        return $attributs === [] ? ['insert' => $texte] : ['insert' => $texte, 'attributes' => $attributs];
    }

    /**
     * Découpe les opérations en lignes : chaque ligne a ses morceaux de texte
     * (ou images) et la mise en forme de la ligne.
     *
     * @return list<array{morceaux: list<array{texte?: string, image?: string, attributs: array}>, attributs: array}>
     */
    public static function lignes(array $ops): array
    {
        $lignes = [];
        $morceaux = [];

        foreach ($ops as $op) {
            $insert = $op['insert'] ?? null;
            $attributs = is_array($op['attributes'] ?? null) ? $op['attributes'] : [];

            if (is_array($insert)) {
                if (isset($insert['image']) && is_string($insert['image'])) {
                    $morceaux[] = ['image' => $insert['image'], 'attributs' => []];
                }

                continue;
            }

            if (! is_string($insert)) {
                continue;
            }

            $parts = explode("\n", $insert);
            foreach ($parts as $i => $part) {
                if ($i > 0) {
                    $lignes[] = ['morceaux' => $morceaux, 'attributs' => $attributs];
                    $morceaux = [];
                }
                if ($part !== '') {
                    $morceaux[] = ['texte' => $part, 'attributs' => $attributs];
                }
            }
        }

        if ($morceaux !== []) {
            $lignes[] = ['morceaux' => $morceaux, 'attributs' => []];
        }

        return $lignes;
    }

    /**
     * Le texte seul, sans mise en forme.
     */
    public static function texte(array $ops): string
    {
        return implode('', array_map(
            fn ($op) => is_string($op['insert'] ?? null) ? $op['insert'] : '',
            $ops,
        ));
    }

    public static function mots(array $ops): int
    {
        return (int) preg_match_all('/[\p{L}\p{N}]+(?:[\'’-][\p{L}\p{N}]+)*/u', self::texte($ops));
    }

    /**
     * Le début d'un chapitre tiré du plan : une ligne de titre par section,
     * suivie d'une ligne vide où écrire.
     *
     * @param  list<string>  $sections
     * @return list<array<string, mixed>>
     */
    public static function depuisSections(array $sections): array
    {
        $ops = [];

        foreach ($sections as $section) {
            $ops[] = ['insert' => $section];
            $ops[] = ['insert' => "\n", 'attributes' => ['header' => 2]];
            $ops[] = ['insert' => "\n"];
        }

        return $ops === [] ? [['insert' => "\n"]] : $ops;
    }
}
