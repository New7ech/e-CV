@php
    // Modèle réglable : structure, couleurs et style viennent des réglages du modèle (administration).
    // Les positions sont calculées par App\Support\CvTheme, comme pour le Word (CvWord::reglable).
    // Écrit pour dompdf : positions en mm, pas de flexbox. La colonne est fixe (elle revient sur
    // chaque page) ; le bandeau, la photo et le contenu de la colonne ne sont que sur la première page.
    use App\Support\CvTheme;

    $theme = $theme ?? CvTheme::pour($cv->modele);
    $d = CvTheme::disposition($cv, $theme);
    $haut = CvTheme::MARGE_HAUT;
    $gauche = $d['main_x'];
    $droite = 210 - $d['main_x'] - $d['main_l'];
    // Les éléments posés sont placés par rapport au coin de la zone de texte (marges de la page).
    $x = fn (float $mm) => round($mm - $gauche, 2).'mm';
    $y = fn (float $mm) => round($mm - $haut, 2).'mm';
    $serif = $theme['police_titres'] === 'serif';
    $nomComplet = trim($cv->prenom.' '.$cv->nom);
    $icones = [];
    foreach (['tel', 'mail', 'pin'] as $icone) {
        $f = \App\Support\CvDecor::teinter(public_path('images/cv/ic_'.$icone.'.png'), $theme['texte_colonne']);
        $icones[$icone] = 'data:image/png;base64,'.base64_encode((string) file_get_contents($f));
        @unlink($f);
        @unlink(preg_replace('/\.png$/', '', $f));
    }
    $niveau = function (array $l, string $plein, string $eteint) use ($theme) {
        if ($l['note'] === null) {
            return '';
        }
        $signe = $theme['niveaux'] === 'etoiles' ? '★' : '●';

        return '<span style="color: #'.$plein.'">'.str_repeat($signe, $l['note']).'</span><span style="color: #'.$eteint.'">'.str_repeat($signe, 5 - $l['note']).'</span>';
    };
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<title>CV de {{ $nomComplet }}</title>
<style>
@page { size: A4; margin: {{ $haut }}mm {{ $droite }}mm {{ CvTheme::MARGE_BAS }}mm {{ $gauche }}mm; }
@font-face { font-family: 'Carlito'; font-weight: normal; src: url('{{ resource_path('fonts/Carlito-Regular.ttf') }}'); }
@font-face { font-family: 'Carlito'; font-weight: bold; src: url('{{ resource_path('fonts/Carlito-Bold.ttf') }}'); }
body, div, p, table, td { margin: 0; padding: 0; }
body { font-family: 'Carlito', sans-serif; font-size: {{ CvTheme::TAILLE_TEXTE }}pt; line-height: {{ CvTheme::css() }}; color: #2B2B2B; }
.titre-police { font-family: {!! $serif ? "'DejaVu Serif', serif" : "'Carlito', sans-serif" !!}; }
.symbole { font-family: 'DejaVu Sans', sans-serif; font-size: {{ $theme['niveaux'] === 'etoiles' ? 9.5 : 7 }}pt; letter-spacing: 0.3mm; }
.colonne { position: fixed; z-index: -3; left: {{ $x($d['colonne_x']) }}; top: -{{ $haut }}mm; width: {{ CvTheme::COLONNE }}mm; height: 297mm; background: #{{ $theme['couleur_colonne'] }};
  @if ($theme['arrondi']) {{ $theme['colonne'] === 'gauche' ? 'border-top-right-radius: 16mm; border-bottom-right-radius: 16mm;' : 'border-top-left-radius: 16mm; border-bottom-left-radius: 16mm;' }} @endif }
.bandeau { position: absolute; z-index: -2; left: {{ $x($d['bandeau_x']) }}; top: -{{ $haut }}mm; width: {{ $d['bandeau_l'] }}mm; height: {{ CvTheme::BANDEAU }}mm; background: #{{ $theme['couleur_bandeau'] }}; }
@if ($d['photo'])
.photo { position: absolute; left: {{ $x($d['photo']['x'] - 1.6) }}; top: {{ $y($d['photo']['y'] - 1.6) }}; width: {{ $d['photo']['d'] + 3.2 }}mm; height: {{ $d['photo']['d'] + 3.2 }}mm; }
@endif
.cote { position: absolute; left: {{ $x($d['cote_x']) }}; top: {{ $y($d['cote_y']) }}; width: {{ CvTheme::COTE }}mm; font-size: {{ CvTheme::TAILLE_COLONNE }}pt; color: #{{ $theme['texte_colonne'] }}; }
.cote .bloc { margin-bottom: 7mm; }
.cote .intitule { line-height: {{ CvTheme::css(1.35, $serif) }}; font-size: 11pt; font-weight: bold; letter-spacing: 0.5pt; color: #{{ $theme['titre_colonne'] }}; border-bottom: 0.3mm solid #{{ $theme['titre_colonne'] }}; padding-bottom: 1mm; margin-bottom: 3mm; }
.cote .intitule.pastille { border: none; height: auto; line-height: {{ CvTheme::css(1.1, $serif) }}; border-radius: 3.5mm; padding: 1.4mm 0 1.2mm 0; text-align: center; background: #{{ $theme['couleur_accent'] }}; color: #{{ $theme['texte_accent'] }}; }
.liste { width: 100%; border-collapse: collapse; }
.liste td { vertical-align: top; padding-bottom: 1.6mm; }
.liste td.note { text-align: right; width: 22mm; white-space: nowrap; }
.contact td { padding-bottom: 2mm; vertical-align: top; }
.contact img { width: 4mm; height: 4mm; margin-top: 0.4mm; }
.jauge { height: 1.6mm; margin-top: 0.8mm; }
.jauge div { height: 1.6mm; }
.entete { height: {{ $theme['bandeau'] ? CvTheme::BANDEAU - $haut : 0 }}mm; }
.entete table { width: 100%; height: {{ CvTheme::BANDEAU - $haut - 2 }}mm; border-collapse: collapse; }
.entete td { vertical-align: middle; }
.nom { font-size: {{ $d['taille_nom'] }}pt; font-weight: bold; line-height: {{ CvTheme::css(1.08, $serif) }}; letter-spacing: 0.6pt; color: #{{ $theme['bandeau'] ? $theme['texte_bandeau'] : $theme['couleur_accent'] }}; }
.metier { font-size: 12pt; letter-spacing: 1.5pt; margin-top: 2mm; color: #{{ $theme['bandeau'] ? $theme['texte_bandeau'] : '555555' }}; }
.trait-nom { width: 30mm; height: 0.7mm; background: #{{ $theme['couleur_accent'] }}; margin-top: 3.5mm; }
.titre { page-break-after: avoid; margin-top: 7mm; margin-bottom: 3.5mm; font-weight: bold; }
.titre.barre { background: #{{ $theme['couleur_accent'] }}; color: #{{ $theme['texte_accent'] }}; font-size: 11.5pt; line-height: {{ CvTheme::css(1.35, $serif) }}; letter-spacing: 1pt; padding: 1.2mm 3mm; }
.titre.souligne { line-height: {{ CvTheme::css(1.2, $serif) }}; }
.titre.souligne { color: #{{ $theme['couleur_accent'] }}; font-size: 15pt; margin-bottom: 1.2mm; }
.trait { width: 22mm; height: 0.6mm; background: #{{ $theme['couleur_accent'] }}; margin-bottom: 3.5mm; page-break-after: avoid; }
.titre.pastille { width: 84mm; line-height: {{ CvTheme::css(1.1, $serif) }}; padding: 1.5mm 0 1.3mm 0; border-radius: 3.75mm; background: #{{ $theme['couleur_accent'] }}; color: #{{ $theme['texte_accent'] }}; font-size: 12pt; text-align: center; }
.premier { height: {{ $theme['bandeau'] ? 4 : 6 }}mm; }
.profil { text-align: justify; }
.element { margin-bottom: 4mm; }
.insecable { page-break-inside: avoid; }
.element table { width: 100%; border-collapse: collapse; }
.element td { vertical-align: top; }
.element .quoi { font-weight: bold; font-size: 11pt; }
.element .quand { text-align: right; width: 34mm; font-weight: bold; color: #{{ $theme['couleur_accent'] }}; }
.element .ou { color: #666666; }
.tache { padding-left: 4mm; text-indent: -4mm; }
.suite td.note { width: 30mm; }
</style>
</head>
<body>
<div class="colonne"></div>
@if ($theme['bandeau'])
    <div class="bandeau"></div>
@endif
@if ($d['photo'])
    {{-- La photo (ou le rond « CV ») et son anneau, en une image sans transparence. --}}
    <img class="photo" src="{{ CvTheme::photoAvecAnneau($cv, $theme) }}" alt="">
@endif

{{-- Un bloc de la colonne ; dans la partie principale quand il n'y tient pas ($suite). --}}
@php
    $bloc = function (string $cle, bool $suite) use ($d, $theme, $icones, $niveau) {
        $b = $d['blocs'][$cle];
        $plein = $suite ? $theme['couleur_accent'] : $theme['texte_colonne'];
        $eteint = $suite ? $theme['eteint_page'] : $theme['eteint_colonne'];
        $html = '';
        if ($cle === 'contact') {
            $html .= '<table class="liste contact">';
            foreach ($b['lignes'] as $l) {
                $html .= '<tr><td style="width: 7mm"><img src="'.$icones[$l['icone']].'" alt=""></td><td style="font-size: '.$l['taille'].'pt">'.implode('<br>', array_map('e', $l['lignes'])).'</td></tr>';
            }

            return $html.'</table>';
        }
        $html .= '<table class="liste'.($suite ? ' suite' : '').'">';
        foreach ($b['lignes'] as $l) {
            $texte = e($l['nom']).($l['note'] === null && $l['niveau'] !== '' ? ' : '.e($l['niveau']) : '');
            if ($l['note'] !== null && $theme['niveaux'] === 'barres') {
                $html .= '<tr><td colspan="2">'.$texte.'<div class="jauge" style="background: #'.$eteint.'"><div style="width: '.($l['note'] * 20).'%; background: #'.$plein.'"></div></div></td></tr>';
            } elseif ($l['note'] !== null) {
                $html .= '<tr><td>'.$texte.'</td><td class="note symbole">'.$niveau($l, $plein, $eteint).'</td></tr>';
            } else {
                $html .= '<tr><td colspan="2">'.(in_array($cle, ['interets', 'qualites'], true) ? '•&nbsp;&nbsp;' : '').$texte.'</td></tr>';
            }
        }

        return $html.'</table>';
    };
    $titre = function (string $texte) use ($theme) {
        $html = '<div class="titre titre-police '.$theme['titres'].'">'.e(mb_strtoupper($texte)).'</div>';

        return $theme['titres'] === 'souligne' ? $html.'<div class="trait"></div>' : $html;
    };
@endphp

<div class="cote">
    @foreach ($d['colonne'] as $cle)
        <div class="bloc">
            <div class="intitule titre-police {{ $theme['titres'] === 'pastille' ? 'pastille' : '' }}">{{ mb_strtoupper($d['blocs'][$cle]['titre']) }}</div>
            {!! $bloc($cle, false) !!}
        </div>
    @endforeach
</div>

<div class="{{ $theme['bandeau'] ? 'entete' : '' }}">
    <table style="width: 100%; border-collapse: collapse;{{ $theme['bandeau'] ? ' height: '.(CvTheme::BANDEAU - $haut - 2).'mm' : '' }}"><tr><td style="vertical-align: middle">
        <div class="nom titre-police">{{ mb_strtoupper($nomComplet) }}</div>
        @if ($cv->titre)
            <div class="metier">{{ mb_strtoupper($cv->titre) }}</div>
        @endif
        @unless ($theme['bandeau'])
            <div class="trait-nom"></div>
        @endunless
    </td></tr></table>
</div>

<div class="premier"></div>
{{-- Rubriques de la partie principale : seules celles cochées et remplies (CvRubriques). --}}
@foreach (\App\Support\CvRubriques::principales($cv) as $rubrique)
    @if (isset($rubrique['texte']))
        {!! $titre($rubrique['titre']) !!}
        <div class="profil">{{ $rubrique['texte'] }}</div>
        @continue
    @endif
    {!! $titre($rubrique['titre']) !!}
    @foreach ($rubrique['elements'] as $element)
        <div class="element {{ \App\Support\CvMesure::insecable(implode("\n", $element['lignes'])) ? 'insecable' : '' }}">
            <table><tr>
                <td class="quoi">{{ $element['quoi'] }}</td>
                <td class="quand">{{ $element['quand'] }}</td>
            </tr></table>
            @if ($element['ou'])
                <div class="ou">{{ $element['ou'] }}</div>
            @endif
            @foreach ($element['lignes'] as $ligne)
                <div class="tache">{!! $element['puces'] ? '•&nbsp;&nbsp;' : '' !!}{{ $ligne }}</div>
            @endforeach
        </div>
    @endforeach
@endforeach

@foreach ($d['suite'] as $cle)
    <div class="insecable">
        {!! $titre($d['blocs'][$cle]['titre']) !!}
        {!! $bloc($cle, true) !!}
    </div>
@endforeach
</body>
</html>
