<?php

namespace App\Support;

/**
 * Petite aide pour assembler une entrée : les morceaux qui se suivent avec
 * la même mise en forme sont réunis.
 *
 * @internal
 */
final class BibliographieMorceaux
{
    /** @var list<array{0: string, 1: bool}> */
    private array $morceaux = [];

    public function texte(string $texte): self
    {
        return $this->ajouter($texte, false);
    }

    public function italique(string $texte): self
    {
        return $this->ajouter($texte, true);
    }

    /**
     * @return list<array{0: string, 1: bool}>
     */
    public function tout(): array
    {
        $morceaux = $this->morceaux;
        $dernier = count($morceaux) - 1;
        if ($dernier >= 0) {
            $morceaux[$dernier][0] = rtrim($morceaux[$dernier][0]);
        }

        return array_values(array_filter($morceaux, fn ($m) => $m[0] !== ''));
    }

    private function ajouter(string $texte, bool $italique): self
    {
        if ($texte === '') {
            return $this;
        }

        $dernier = count($this->morceaux) - 1;
        if ($dernier >= 0 && $this->morceaux[$dernier][1] === $italique) {
            $this->morceaux[$dernier][0] .= $texte;
        } else {
            $this->morceaux[] = [$texte, $italique];
        }

        return $this;
    }
}
