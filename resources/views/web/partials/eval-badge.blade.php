{{-- Badge « Évaluation FootProWorld » sur un profil (dernière évaluation publique et valide). $type : joueur | club --}}
@php $ev = \App\Http\Controllers\EvaluationController::badgeFor($type, $id); @endphp
@if ($ev)
  <a class="ev-chip" href="{{ route('evaluations.show', $ev->code) }}" title="{{ __('Évaluation FootProWorld') }}">
    <b>{{ $ev->score }}</b><span>/100 · {{ \App\Terrain\Growth\EvaluationGrid::level($ev->type, $ev->score) }}</span>
    <em class="p-{{ $ev->proof }}">{{ __(\App\Terrain\Growth\EvaluationGrid::PROOF_LABELS[$ev->proof]) }}</em>
  </a>
@endif
