@extends('layouts.web')

@section('title', __('Évaluation').' '.$e->subject_name.' – '.config('terrain.app_name'))
@section('description', __('Évaluation FootProWorld de :n : :s/100, niveau de preuve :p.', ['n' => $e->subject_name, 's' => $e->score, 'p' => \App\Terrain\Growth\EvaluationGrid::PROOF_LABELS[$e->proof]]))

@section('content')
@php
  use App\Terrain\Growth\EvaluationGrid as G;
  $date = \Illuminate\Support\Carbon::parse($e->created_at)->locale(app()->getLocale());
  $until = $e->expires_at ? \Illuminate\Support\Carbon::parse($e->expires_at)->locale(app()->getLocale()) : null;
@endphp
<div class="page gut fm ev">
  <p class="fm-crumb"><a href="{{ route('evaluations', ['type' => $e->type]) }}">{{ __('Évaluations') }}</a> › {{ __(G::TYPES[$e->type]) }}</p>

  @error('eval')<p class="msg err" role="alert">{{ $message }}</p>@enderror
  @if ($e->status === 'retiree')
    <p class="msg err" role="alert">{{ __('Évaluation retirée par FootProWorld') }}{{ $e->withdrawn_reason ? ' : '.$e->withdrawn_reason : '.' }}</p>
  @elseif ($expired)
    <p class="msg err" role="alert">{{ __('Cette évaluation a expiré le :d. Elle n’est plus affichée publiquement.', ['d' => $until->isoFormat('LL')]) }}</p>
  @endif

  <header class="ev-hero">
    <div class="ev-ring" style="--p: {{ $e->score }}"><b>{{ $e->score }}</b><small>/100</small></div>
    <div>
      <span class="fm-aud">{{ __('Évaluation FootProWorld') }} · {{ __(G::TYPES[$e->type]) }}</span>
      <h1>@if ($subjectUrl)<a href="{{ $subjectUrl }}">{{ $e->subject_name }}</a>@else{{ $e->subject_name }}@endif</h1>
      <p class="ev-level">{{ $e->type === 'joueur' ? G::level($e->type, $e->score) : str_repeat('★', G::stars($e->score)).str_repeat('☆', 5 - G::stars($e->score)) }}</p>
      <div class="ev-badges">
        <span class="ev-proof p-{{ $e->proof }}">{{ __('Preuves :') }} {{ __(G::PROOF_LABELS[$e->proof]) }}</span>
        <span class="ev-conf">{{ __('Confiance :c %', ['c' => $e->confidence]) }}</span>
        @if ($e->flags)<span class="ev-flagcount">⚠ {{ trans_choice(':n anomalie|:n anomalies', $e->flags, ['n' => $e->flags]) }}</span>@endif
      </div>
    </div>
  </header>

  @php $ctxE = json_decode((string) $e->context, true) ?: []; @endphp
  @if (! empty($ctxE['on_site']))
    <p class="ev-onsite"><span class="ev-proof p-sur_place">{{ __('Évalué sur place') }}</span> {{ __('par :n', ['n' => $ctxE['evaluator'] ?? __('un évaluateur agréé')]) }}@if (! empty($ctxE['evaluator_title'])) ({{ $ctxE['evaluator_title'] }})@endif, {{ __('évaluateur agréé FootProWorld') }}.</p>
  @endif
  @if (! empty($r['summary']))<p class="ev-summary">{{ $r['summary'] }}</p>@endif
  @if (! empty($r['observations']))<div class="ev-summary"><b>{{ __('Observations de l’évaluateur') }}</b><br>{{ $r['observations'] }}</div>@endif

  <section>
    <h2>{{ __('Détail par critère') }}</h2>
    <div class="ev-crits">
      @foreach ($r['criteria'] ?? [] as $c)
        <div class="ev-c">
          <div class="ev-c-top"><b>{{ $c['label'] }}</b><span class="ev-proof p-{{ $c['proof'] }}">{{ __(G::PROOF_LABELS[$c['proof']]) }}</span><span class="ev-c-score">{{ $c['score'] }}</span></div>
          <div class="ev-bar"><i style="width: {{ $c['score'] }}%"></i>@if ($c['cap'] < 100)<em style="left: {{ $c['cap'] }}%" title="{{ __('Plafond de preuve') }}"></em>@endif</div>
          <small class="fm-small">{{ __('Poids :w %', ['w' => $c['weight']]) }}@if ($c['raw'] > $c['cap']) · {{ __('plafonnée à :c faute de preuve plus solide', ['c' => $c['cap']]) }}@endif</small>
          @foreach ($c['flags'] ?? [] as $fl)<p class="ev-flag">⚠ {{ $fl }}</p>@endforeach
          @if (! empty($c['notes']))<p class="ev-note">{{ $c['notes'] }}</p>@endif
        </div>
      @endforeach
    </div>
  </section>

  @if (! empty($r['strengths']) || ! empty($r['improvements']))
    <section class="ev-two">
      @if (! empty($r['strengths']))<div><h2>{{ __('Points forts') }}</h2><ul class="fm-skills">@foreach ($r['strengths'] as $s)<li><x-ico name="check" />{{ $s }}</li>@endforeach</ul></div>@endif
      @if (! empty($r['improvements']))<div><h2>{{ __('Pour progresser') }}</h2><ul class="ev-imp">@foreach ($r['improvements'] as $s)<li>{{ $s }}</li>@endforeach</ul></div>@endif
    </section>
  @endif

  @if ($links->isNotEmpty())
    <section><h2>{{ __('Vidéos et liens fournis') }}</h2>
      <ul class="ev-links">@foreach ($links as $l)<li><a href="{{ $l['url'] }}" target="_blank" rel="noopener nofollow ugc">{{ \Illuminate\Support\Str::limit($l['url'], 60) }}</a> <small>({{ $r['criteria'][$l['criterion']]['label'] ?? $l['criterion'] }})</small></li>@endforeach</ul>
    </section>
  @endif

  <section class="ev-meta">
    <p>{{ __('Référence :c · évaluée le :d', ['c' => $e->code, 'd' => $date->isoFormat('LL')]) }}@if ($until) · {{ __('valable jusqu’au :d', ['d' => $until->isoFormat('LL')]) }}@endif · {{ empty($r['ai']) ? __('analyse automatique par les règles') : __('règles + relecture par l’IA') }}</p>
    <p><a href="{{ route('evaluations.method') }}">{{ __('Comment cette note est calculée') }}</a></p>
    <p class="fm-small">{{ __('Évaluation calculée par FootProWorld à partir des réponses, des preuves fournies et des données du site. Outil d’aide à la décision : elle ne remplace pas l’observation en match ou la visite de la structure.') }}</p>
  </section>

  @if ($owner)
    <section class="fm-cta">
      <b>{{ $e->public ? __('Cette évaluation est publique.') : __('Cette évaluation est privée : toi seul la vois.') }}</b>
      <form method="POST" action="{{ route('evaluations.visibility', $e->code) }}" class="fm-pay">@csrf
        <input type="hidden" name="public" value="{{ $e->public ? 0 : 1 }}">
        @php $ctxAge = (int) (json_decode((string) $e->context, true)['age'] ?? 18); @endphp
        @if (! $e->public && $e->type === 'joueur' && $ctxAge < 18 && ! $e->guardian_name)
          <label for="guardian_name">{{ __('Nom du parent ou tuteur') }}</label>
          <input id="guardian_name" class="input" name="guardian_name" maxlength="120" required>
          <label class="check"><input type="checkbox" name="guardian_ok" value="1" required><span>{{ __('Je suis le parent ou tuteur et j’accepte la publication.') }}</span></label>
          @error('guardian_name')<p class="field-error">{{ $message }}</p>@enderror @error('guardian_ok')<p class="field-error">{{ $message }}</p>@enderror
        @endif
        <button class="btn {{ $e->public ? 'ghost' : '' }}" type="submit">{{ $e->public ? __('Rendre privée') : __('Rendre publique') }}</button>
      </form>
      @if ($e->type !== 'joueur')<a class="fm-link" href="{{ route('support') }}">{{ __('Être accompagné pour progresser') }} →</a>@else<a class="fm-link" href="{{ route('coach.ia', ['q' => __('Mon évaluation FootProWorld est de :s/100. Aide-moi à progresser sur mes points faibles.', ['s' => $e->score])]) }}">{{ __('Travailler mes points faibles avec le Coach IA') }} →</a>@endif
    </section>
  @endif
</div>
@endsection
