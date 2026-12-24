{{-- Le détail d'une expérience : une puce par ligne saisie, ou un simple paragraphe. Variable : $description. --}}
@php
    $taches = \App\Models\Cv::lignes($description);
@endphp
@if (count($taches) > 1)
    @foreach ($taches as $tache)
        <div class="tache">&#8226;&nbsp; {{ $tache }}</div>
    @endforeach
@elseif ($taches)
    <p>{{ $taches[0] }}</p>
@endif
