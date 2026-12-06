@extends('layouts.web')

@section('title', __('Évaluations FootProWorld').' – '.config('terrain.app_name'))
@section('description', __('Classements des joueurs, clubs et académies évalués par FootProWorld, avec niveau de preuve et indice de confiance.'))

@section('content')
@php use App\Terrain\Growth\EvaluationGrid as G; @endphp
<div class="page gut ev">
  <header class="fm-head">
    <span class="fm-ico" aria-hidden="true"><x-ico name="star" /></span>
    <div>
      <h1>{{ __('Évaluations FootProWorld') }}</h1>
      <p>{{ __('Des notes calculées avec une grille fixe et vérifiées : plus il y a de preuves, plus la note peut monter.') }}
        <a href="{{ route('evaluations.method') }}">{{ __('Comment c’est calculé') }}</a></p>
    </div>
  </header>

  <nav class="fm-filters" aria-label="{{ __('Type') }}">
    @foreach (G::TYPES as $k => $label)
      <a href="{{ route('evaluations', ['type' => $k]) }}" @if ($type === $k) aria-current="page" @endif>{{ __($label === 'Joueur' ? 'Joueurs' : ($label === 'Club' ? 'Clubs' : 'Académies')) }}</a>
    @endforeach
  </nav>

  <div class="ev-ask">
    <span>{{ $type === 'joueur' ? __('Tu es joueur ? Fais évaluer ton niveau gratuitement.') : __('Vous dirigez une structure ? Faites-la évaluer gratuitement.') }}</span>
    <a class="btn sm" href="{{ route('evaluations.create', $type) }}">{{ __('Demander une évaluation') }}</a>
  </div>

  @if ($rows->isEmpty())
    <p class="fm-empty">{{ __('Aucune évaluation publique pour le moment dans cette catégorie.') }}</p>
  @else
    <ol class="ev-list">
      @foreach ($rows as $i => $e)
        <li>
          <a href="{{ route('evaluations.show', $e->code) }}">
            <span class="ev-rank">{{ $i + 1 }}</span>
            <span class="ev-who"><b>{{ $e->subject_name }}</b><small>{{ G::level($e->type, $e->score) }} · {{ __('confiance :c %', ['c' => $e->confidence]) }}</small></span>
            <span class="ev-proof p-{{ $e->proof }}">{{ __(G::PROOF_LABELS[$e->proof]) }}</span>
            <span class="ev-score">{{ $e->score }}<small>/100</small></span>
          </a>
        </li>
      @endforeach
    </ol>
  @endif

  <aside class="fm-verify">
    <b>{{ __('Faites venir nos évaluateurs') }}</b>
    <span>{{ __('Une journée d’évaluation sur place pour tous vos joueurs, notés avec le niveau de preuve le plus élevé.') }}</span>
    <a class="btn ghost sm" href="{{ route('missions.form') }}">{{ __('Demander une évaluation sur place') }}</a>
    @if ($me && \App\Http\Controllers\OnSiteEvaluationController::evaluatorFor($me['id']))<a class="fm-link" href="{{ route('evaluator.dashboard') }}">{{ __('Espace évaluateur') }} →</a>@endif
  </aside>

  <aside class="fm-verify">
    <b>{{ __('Clubs formateurs et académies') }}</b>
    <span>{{ __('Un plan d’accompagnement et de coaching pour progresser et monter dans l’évaluation.') }}</span>
    <a class="btn ghost sm" href="{{ route('support') }}">{{ __('Découvrir l’accompagnement') }}</a>
  </aside>
</div>
@endsection
