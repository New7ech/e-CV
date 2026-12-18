<?php

namespace App\Support;

/**
 * Lit une référence bibliographique écrite à la main (style APA le plus souvent)
 * et la découpe en champs : auteurs, année, titre, éditeur ou revue.
 *
 *   « Kaboré, A. et Traoré, S. (2019). Le pétrole au Sahel. Ouagadougou : Presses de l'UJKZ. »
 *   « Ouédraogo, M. (2021). Titre de l'article. Revue X, 12(3), 45-67. »
 *
 * Renvoie null si la ligne ne ressemble pas assez à une référence : elle est
 * alors signalée pour être saisie à la main plutôt que mal rangée.
 */
class ReferenceDepuisTexte
{
    /**
     * @return array<string, string>|null champs d'une MemoireReference
     */
    public static function lire(string $ligne): ?array
    {
        $ligne = trim(preg_replace('/^\s*(\[\d+\]|\d+[\.\)])\s*/u', '', $ligne));
        $ligne = trim((string) preg_replace('/\s+/u', ' ', $ligne));

        if (! preg_match('/^(?<auteurs>.{2,400}?)\s*\(\s*(?<annee>\d{4}[a-z]?|s\.\s?d\.?)\s*\)\s*[.,]?\s*(?<suite>.+)$/u', $ligne, $m)) {
            return null;
        }

        // Le titre va jusqu'au premier point suivi d'un espace et d'une majuscule (ou jusqu'à la fin).
        if (preg_match('/^(?<titre>.+?[^\s.]{2})\.\s+(?<reste>\p{Lu}.*)$/u', $m['suite'], $t)) {
            $titre = $t['titre'];
            $reste = rtrim($t['reste'], ' .');
        } else {
            $titre = rtrim($m['suite'], ' .');
            $reste = '';
        }

        $champs = [
            'type' => 'ouvrage',
            'auteurs' => implode("\n", self::auteurs($m['auteurs'])),
            'annee' => str_replace(' ', '', $m['annee']),
            'titre' => mb_substr(trim($titre), 0, 1000),
        ];

        if (preg_match('#(https?://\S+)#u', $reste, $u)) {
            $champs['url'] = rtrim($u[1], '.');
            $reste = trim(str_replace($u[1], '', $reste), ' .,');
            $champs['type'] = $reste === '' ? 'web' : $champs['type'];
        }

        // Article : « Revue, 12(3), 45-67 »
        if (preg_match('/^(?<source>[^,]+),\s*(?<volume>\d+)\s*(\((?<numero>[^)]+)\))?\s*,\s*(p\.\s*)?(?<pages>\d+\s*[-–]\s*\d+)/u', $reste, $a)) {
            return array_merge($champs, [
                'type' => 'article',
                'source' => trim($a['source']),
                'volume' => $a['volume'],
                'numero' => $a['numero'] ?? '',
                'pages' => str_replace(['–', ' '], ['-', ''], $a['pages']),
            ]);
        }

        // Mémoire ou thèse
        if (preg_match('/\b(m[ée]moire|th[èe]se)\b/iu', $reste)) {
            $morceaux = array_map('trim', explode(',', $reste));

            return array_merge($champs, ['type' => 'these', 'source' => array_shift($morceaux) ?? '', 'editeur' => implode(', ', $morceaux)]);
        }

        // Ouvrage : « Lieu : Éditeur » ou « Éditeur »
        if ($reste !== '') {
            if (preg_match('/^(?<lieu>[^:]{2,80})\s*:\s*(?<editeur>.+)$/u', $reste, $o)) {
                $champs['lieu'] = trim($o['lieu']);
                $champs['editeur'] = trim($o['editeur']);
            } else {
                $champs['editeur'] = $reste;
            }
        }

        return $champs;
    }

    /**
     * @return list<string>
     */
    private static function auteurs(string $texte): array
    {
        $texte = trim($texte, " ,");
        // « Kaboré, A., Traoré, S. et Sawadogo, B. » : on coupe sur « et », « & », « ; » et sur « ., » entre deux auteurs.
        $texte = preg_replace('/\s+(et|&|and)\s+/u', ';', $texte);
        $texte = preg_replace('/(\b\p{Lu}\.)\s*,\s*(?=\p{Lu}[\p{L}\'’-]+\s*,)/u', '$1;', (string) $texte);

        return array_values(array_filter(array_map('trim', explode(';', (string) $texte))));
    }
}
