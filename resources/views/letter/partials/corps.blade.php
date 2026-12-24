{{-- Destinataire, date, références, objet, texte, signature et copies, communs aux mises en page de lettre.
     Chaque bloc ne paraît que si sa rubrique est cochée et remplie (Lettre::affiche). --}}
@if ($lettre->blocDestinataire())
    <div class="destinataire">
        @foreach ($lettre->blocDestinataire() as [$ligne, $gras])
            <div @if ($gras) class="entreprise" @endif>{{ $ligne }}</div>
        @endforeach
        @if ($lettre->voieHierarchique())
            <div class="voie">Par voie hiérarchique</div>
        @endif
    </div>
@elseif ($lettre->voieHierarchique())
    <div class="destinataire"><div class="voie">Par voie hiérarchique</div></div>
@endif

@if ($lettre->lieuEtDate())
    <div class="date">{{ $lettre->lieuEtDate() }}</div>
@endif

@foreach ($lettre->references() as $i => $reference)
    <div class="reference {{ $i === 0 ? 'premiere' : '' }}">{{ $reference }}</div>
@endforeach

@if ($lettre->ligneObjet())
    <div class="objet">{{ $lettre->ligneObjet() }}</div>
@endif
@if ($lettre->lignePieces())
    <div class="pj">{{ $lettre->lignePieces() }}</div>
@endif

<div class="corps">
    @foreach ($lettre->paragraphes() as $paragraphe)
        <p>{!! nl2br(e($paragraphe)) !!}</p>
    @endforeach
</div>

@if ($lettre->affiche('signature'))
    <div class="signature">
        @if ($lettre->fonctionSignature())
            <div class="fonction">{{ $lettre->fonctionSignature() }}</div>
        @endif
        <div class="nom">{{ $lettre->nom_complet }}</div>
    </div>
@endif

@if ($lettre->copies())
    <div class="copies">
        <div class="titre-copies">Copie :</div>
        @foreach ($lettre->copies() as $copie)
            <div>- {{ $copie }}</div>
        @endforeach
    </div>
@endif
