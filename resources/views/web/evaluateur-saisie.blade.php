@extends('layouts.web')

@section('title', __('Saisie sur place').' – '.$subjectName)
@section('noindex', '1')

@section('content')
@php use App\Terrain\Growth\EvaluationGrid as G; $onSite = G::ON_SITE[$type]; @endphp
<div class="page gut fm ev">
  <p class="fm-crumb"><a href="{{ route('evaluator.dashboard') }}">{{ __('Espace évaluateur') }}</a> › {{ __(G::TYPES[$type]) }}</p>
  <h1>{{ $subjectName }}</h1>
  <p class="fm-lead">{{ __('Saisissez uniquement ce que vous avez mesuré ou constaté vous-même. Ces critères seront marqués « Évalué sur place » :') }}
    @foreach ($onSite as $k)<span class="ev-proof p-sur_place">{{ $grid[$k]['label'] }}</span> @endforeach</p>

  @if ($errors->any())<div class="msg err su-errors" role="alert"><b>{{ __('À corriger :') }}</b>@foreach ($errors->all() as $err)<div>• {{ $err }}</div>@endforeach</div>@endif

  <form method="POST" action="{{ route('evaluator.store', [$type, $subjectId]) }}" class="ev-form">@csrf
    @if ($missions->isNotEmpty())
      <div class="ev-q"><label for="mission">{{ __('Mission') }}</label>
        <select id="mission" class="input" name="mission_id"><option value="">{{ __('Hors mission') }}</option>
          @foreach ($missions as $m)<option value="{{ $m->id }}" @selected(old('mission_id') == $m->id)>{{ $m->structure_name }} · {{ $m->reference }}</option>@endforeach</select></div>
    @endif
    @foreach ($grid as $ck => $c)
      <fieldset class="ev-crit">
        <legend>{{ $c['label'] }} <small>{{ $c['weight'] }} %</small> @if (in_array($ck, $onSite, true))<span class="ev-proof p-sur_place">{{ __('sur place') }}</span>@endif</legend>
        @if (! $c['questions'])<p class="fm-small">{{ __('Calculé automatiquement à partir des données du site.') }}</p>@endif
        @foreach ($c['questions'] as $qk => $q)
          <div class="ev-q">
            <label for="q-{{ $qk }}">{{ $q[0] }}</label>
            @if ($q[1] === 'number')
              <input id="q-{{ $qk }}" class="input" type="number" inputmode="decimal" name="a[{{ $qk }}]" value="{{ old('a.'.$qk) }}" min="{{ $q[2][0] }}" max="{{ $q[2][1] }}" step="{{ $q[2][2] }}">
            @elseif ($q[1] === 'select')
              <select id="q-{{ $qk }}" class="input" name="a[{{ $qk }}]"><option value="">{{ __('Choisir…') }}</option>@foreach ($q[2] as $ok => $ol)<option value="{{ $ok }}" @selected(old('a.'.$qk) === $ok)>{{ $ol }}</option>@endforeach</select>
            @elseif ($q[1] === 'bool')
              <select id="q-{{ $qk }}" class="input" name="a[{{ $qk }}]"><option value="">{{ __('Choisir…') }}</option><option value="1" @selected(old('a.'.$qk) === '1')>{{ __('Oui') }}</option><option value="0" @selected(old('a.'.$qk) === '0')>{{ __('Non') }}</option></select>
            @else
              <textarea id="q-{{ $qk }}" class="input" name="a[{{ $qk }}]" rows="2" maxlength="{{ $q[2][1] ?? 300 }}">{{ old('a.'.$qk) }}</textarea>
            @endif
          </div>
        @endforeach
      </fieldset>
    @endforeach
    <fieldset class="ev-crit">
      <legend>{{ __('Observations de l’évaluateur') }}</legend>
      <label for="obs" class="visually-hidden">{{ __('Observations') }}</label>
      <textarea id="obs" class="input" name="observations" rows="4" maxlength="1500" placeholder="{{ __('Comportement en match, qualités, points à travailler…') }}">{{ old('observations') }}</textarea>
      <label class="check"><input type="checkbox" name="confirm" value="1" required><span>{{ __('Je certifie avoir mesuré ou constaté ces éléments moi-même, sur place.') }}</span></label>
    </fieldset>
    <button class="btn" type="submit">{{ __('Enregistrer l’évaluation') }}</button>
  </form>
</div>
@endsection
