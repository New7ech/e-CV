<?php

namespace App\Support;

use App\Models\MemoireReference;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Mise en forme des références d'un mémoire selon le style de citation du
 * modèle :
 *
 * - APA (7e édition), dans son adaptation française (« et » entre les deux
 *   derniers auteurs, « s.d. », « éd. », « dir. ») : liste classée par ordre
 *   alphabétique des auteurs, citation (Auteur, année) ;
 * - IEEE : liste numérotée [1], [2]… dans l'ordre choisi, citation [n].
 *
 * Une entrée est une suite de morceaux [texte, italique] : le Word et
 * l'écran mettent les titres en italique de la même façon.
 */
class Bibliographie
{
    public const APA = 'apa';

    public const IEEE = 'ieee';

    private function __construct(public readonly string $style) {}

    /**
     * Le style d'après le réglage « citations » du modèle (texte libre de l'administration).
     */
    public static function pourModele(?string $citations): self
    {
        return new self(Str::contains((string) $citations, 'IEEE', true) ? self::IEEE : self::APA);
    }

    public function estIeee(): bool
    {
        return $this->style === self::IEEE;
    }

    public function nom(): string
    {
        return $this->estIeee() ? 'IEEE' : 'APA (7e édition)';
    }

    /**
     * Les références dans l'ordre de la bibliographie.
     *
     * @param  Collection<int, MemoireReference>  $references
     * @return Collection<int, MemoireReference>
     */
    public function trier(Collection $references): Collection
    {
        if ($this->estIeee()) {
            return $references->sortBy([['ordre', 'asc'], ['id', 'asc']])->values();
        }

        return $references->sortBy(fn (MemoireReference $r) => [
            self::cleDeTri($r->listeAuteurs()[0] ?? ''),
            self::cleDeTri((string) $r->annee),
            self::cleDeTri($r->titre),
        ])->values();
    }

    /**
     * Comment citer la référence dans le texte.
     */
    public function citation(MemoireReference $reference, ?int $numero = null): string
    {
        if ($this->estIeee()) {
            return '['.($numero ?? '?').']';
        }

        $noms = array_map(fn ($a) => self::nomDeFamille($a), $reference->listeAuteurs());
        $qui = match (true) {
            count($noms) === 0 => Str::limit($reference->titre, 40),
            count($noms) === 1 => $noms[0],
            count($noms) === 2 => $noms[0].' et '.$noms[1],
            default => $noms[0].' et al.',
        };

        return '('.$qui.', '.$this->anneeApa($reference).')';
    }

    /**
     * L'entrée de la bibliographie, en morceaux [texte, italique].
     *
     * @return list<array{0: string, 1: bool}>
     */
    public function entree(MemoireReference $reference): array
    {
        return $this->estIeee() ? $this->ieee($reference) : $this->apa($reference);
    }

    /**
     * @param  list<array{0: string, 1: bool}>  $morceaux
     */
    public static function texte(array $morceaux): string
    {
        return implode('', array_column($morceaux, 0));
    }

    /**
     * @param  list<array{0: string, 1: bool}>  $morceaux
     */
    public static function html(array $morceaux): string
    {
        return implode('', array_map(
            fn ($m) => $m[1] ? '<em>'.e($m[0]).'</em>' : e($m[0]),
            $morceaux,
        ));
    }

    // ------------------------------------------------------------------
    // APA
    // ------------------------------------------------------------------

    /**
     * @return list<array{0: string, 1: bool}>
     */
    private function apa(MemoireReference $r): array
    {
        $m = new BibliographieMorceaux;
        $auteurs = $this->auteursApa($r->listeAuteurs());
        $m->texte(($auteurs !== '' ? self::point($auteurs).' ' : '').'('.$this->anneeApa($r).'). ');

        switch ($r->type) {
            case 'article':
                $m->texte(self::point($r->titre).' ');
                if ($r->source) {
                    $m->italique($r->source);
                    if ($r->volume) {
                        $m->texte(', ')->italique($r->volume);
                    }
                    if ($r->numero) {
                        $m->texte('('.$r->numero.')');
                    }
                    if ($r->pages) {
                        $m->texte(', '.self::pages($r->pages));
                    }
                    $m->texte('. ');
                }
                break;

            case 'chapitre':
                $m->texte(self::point($r->titre).' ');
                $m->texte('Dans '.($r->directeurs ? $r->directeurs.' (dir.), ' : ''));
                $m->italique((string) $r->source);
                $m->texte(($r->pages ? ' (p. '.self::pages($r->pages).')' : '').'. ');
                $m->texte(self::editeurApa($r));
                break;

            case 'these':
                $m->italique($r->titre);
                $precision = implode(', ', array_filter([$r->source, $r->editeur]));
                $m->texte(($precision !== '' ? ' ['.$precision.']' : '').'. ');
                break;

            case 'rapport':
                $m->italique($r->titre);
                $m->texte(($r->numero ? ' (Rapport n° '.$r->numero.')' : '').'. ');
                $m->texte(self::editeurApa($r));
                break;

            case 'web':
                $m->italique($r->titre);
                $m->texte('. ');
                if ($r->source) {
                    $m->texte(self::point($r->source).' ');
                }
                if ($r->consulte_le && $r->url) {
                    $m->texte('Consulté le '.$r->consulte_le->locale('fr')->translatedFormat('j F Y').', à l\'adresse '.$r->url);

                    return $m->tout();
                }
                break;

            default: // ouvrage
                $m->italique($r->titre);
                $m->texte(($r->edition ? ' ('.self::edition($r->edition).')' : '').'. ');
                $m->texte(self::editeurApa($r));
        }

        if ($r->url) {
            $m->texte(self::lien($r->url));
        }

        return $m->tout();
    }

    /**
     * @param  list<string>  $auteurs
     */
    private function auteursApa(array $auteurs): string
    {
        $noms = array_map(fn ($a) => self::auteurApa($a), $auteurs);
        $n = count($noms);

        if ($n > 20) {
            return implode(', ', array_slice($noms, 0, 19)).', … '.$noms[$n - 1];
        }
        if ($n <= 1) {
            return $noms[0] ?? '';
        }

        return implode(', ', array_slice($noms, 0, -1)).' et '.$noms[$n - 1];
    }

    /**
     * « SAWADOGO, Issa Jean-Baptiste » → « SAWADOGO, I. J.-B. » ; un organisme reste tel quel.
     */
    private static function auteurApa(string $auteur): string
    {
        if (! str_contains($auteur, ',')) {
            return $auteur;
        }

        [$nom, $prenoms] = array_map('trim', explode(',', $auteur, 2));
        $initiales = self::initiales($prenoms);

        return $initiales === '' ? $nom : $nom.', '.$initiales;
    }

    private function anneeApa(MemoireReference $r): string
    {
        return trim((string) $r->annee) !== '' ? trim($r->annee) : 's.d.';
    }

    private static function editeurApa(MemoireReference $r): string
    {
        if (! $r->editeur) {
            return '';
        }

        return self::point(($r->lieu ? $r->lieu.' : ' : '').$r->editeur).' ';
    }

    // ------------------------------------------------------------------
    // IEEE
    // ------------------------------------------------------------------

    /**
     * @return list<array{0: string, 1: bool}>
     */
    private function ieee(MemoireReference $r): array
    {
        $m = new BibliographieMorceaux;
        $auteurs = $this->auteursIeee($r->listeAuteurs());
        if ($auteurs !== '') {
            $m->texte($auteurs.', ');
        }
        $annee = trim((string) $r->annee);
        $lieuEditeur = implode(' : ', array_filter([$r->lieu, $r->editeur]));

        switch ($r->type) {
            case 'article':
                $m->texte('« '.$r->titre.' », ');
                $m->italique((string) $r->source);
                $m->texte(self::suite([
                    $r->volume ? 'vol. '.$r->volume : null,
                    $r->numero ? 'no. '.$r->numero : null,
                    $r->pages ? 'pp. '.self::pages($r->pages) : null,
                    $annee ?: null,
                ]));
                break;

            case 'chapitre':
                $m->texte('« '.$r->titre.' », dans ');
                $m->italique((string) $r->source);
                $m->texte(self::suite([
                    $r->directeurs ? $r->directeurs.', dir.' : null,
                    $lieuEditeur ?: null,
                    $annee ?: null,
                    $r->pages ? 'pp. '.self::pages($r->pages) : null,
                ]));
                break;

            case 'these':
                $m->texte('« '.$r->titre.' »');
                $m->texte(self::suite([$r->source, $r->editeur, $r->lieu, $annee ?: null]));
                break;

            case 'rapport':
                $m->texte('« '.$r->titre.' »');
                $m->texte(self::suite([$r->editeur, $r->lieu, $r->numero ? 'Rapport n° '.$r->numero : null, $annee ?: null]));
                break;

            case 'web':
                $m->texte('« '.$r->titre.' »');
                if ($r->source) {
                    $m->texte(', ')->italique($r->source);
                }
                $m->texte('. ');
                if ($r->url) {
                    $m->texte('[En ligne]. Disponible : '.$r->url);
                    if ($r->consulte_le) {
                        $m->texte(' (consulté le '.$r->consulte_le->locale('fr')->translatedFormat('j F Y').')');
                    }
                    $m->texte('.');
                }

                return $m->tout();

            default: // ouvrage
                $m->italique($r->titre);
                $m->texte(', ');
                $m->texte(self::point(implode(', ', array_filter([
                    $r->edition ? self::edition($r->edition) : null,
                    implode(', ', array_filter([$lieuEditeur ?: null, $annee ?: null])) ?: null,
                ])) ?: 's.d.'));
        }

        if ($r->url && $r->type !== 'web') {
            $m->texte(' '.(self::estDoi($r->url) ? 'doi: '.self::doi($r->url) : '[En ligne]. Disponible : '.$r->url));
        }

        return $m->tout();
    }

    /**
     * @param  list<string>  $auteurs
     */
    private function auteursIeee(array $auteurs): string
    {
        $noms = array_map(function ($a) {
            if (! str_contains($a, ',')) {
                return $a;
            }
            [$nom, $prenoms] = array_map('trim', explode(',', $a, 2));
            $initiales = self::initiales($prenoms);

            return trim($initiales.' '.$nom);
        }, $auteurs);

        $n = count($noms);
        if ($n > 6) {
            return $noms[0].' et al.';
        }
        if ($n <= 1) {
            return $noms[0] ?? '';
        }

        return implode(', ', array_slice($noms, 0, -1)).' et '.$noms[$n - 1];
    }

    /**
     * La fin d'une entrée IEEE : « , a, b, c. »
     *
     * @param  list<?string>  $parties
     */
    private static function suite(array $parties): string
    {
        $parties = array_values(array_filter($parties, fn ($p) => $p !== null && trim($p) !== ''));

        return $parties === [] ? '.' : ', '.self::point(implode(', ', $parties));
    }

    // ------------------------------------------------------------------
    // Outils
    // ------------------------------------------------------------------

    /**
     * « Jean-Baptiste Issa » → « J.-B. I. »
     */
    private static function initiales(string $prenoms): string
    {
        $mots = preg_split('/\s+/u', trim($prenoms), -1, PREG_SPLIT_NO_EMPTY);

        return implode(' ', array_map(
            fn ($mot) => implode('-', array_map(
                fn ($bout) => mb_strtoupper(mb_substr(trim($bout, '.'), 0, 1)).'.',
                array_filter(explode('-', $mot), fn ($b) => trim($b, '.') !== ''),
            )),
            $mots,
        ));
    }

    private static function nomDeFamille(string $auteur): string
    {
        return trim(str_contains($auteur, ',') ? explode(',', $auteur, 2)[0] : $auteur);
    }

    private static function edition(string $edition): string
    {
        $edition = trim($edition);
        if (ctype_digit($edition)) {
            return $edition.'e éd.';
        }

        return Str::contains($edition, 'éd', true) ? $edition : $edition.' éd.';
    }

    private static function pages(string $pages): string
    {
        return preg_replace('/\s*[-–]\s*/u', '–', trim($pages));
    }

    private static function estDoi(string $url): bool
    {
        return (bool) preg_match('#^(https?://(dx\.)?doi\.org/|doi:\s*)?10\.\d{4,9}/\S+$#i', trim($url));
    }

    private static function doi(string $url): string
    {
        return preg_replace('#^(https?://(dx\.)?doi\.org/|doi:\s*)#i', '', trim($url));
    }

    /**
     * L'adresse en fin d'entrée APA : un DOI s'écrit https://doi.org/…
     */
    private static function lien(string $url): string
    {
        return self::estDoi($url) ? 'https://doi.org/'.self::doi($url) : trim($url);
    }

    /**
     * Ajoute un point final, sauf si la phrase finit déjà par une ponctuation.
     */
    private static function point(string $texte): string
    {
        $texte = rtrim($texte);

        return $texte === '' || preg_match('/[.?!…]$/u', $texte) ? $texte : $texte.'.';
    }

    private static function cleDeTri(string $texte): string
    {
        return Str::lower(Str::ascii($texte));
    }
}
