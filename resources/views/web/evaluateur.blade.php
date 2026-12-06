@extends('layouts.web')

@section('title', __('Espace évaluateur').' – '.config('terrain.app_name'))
@section('noindex', '1')

@section('content')
@php use App\Terrain\Growth\EvaluationGrid as G; @endphp
<div class="page gut fm ev">
  <header class="fm-head">
    <span class="fm-ico" aria-hidden="true"><x-ico name="check" /></span>
    <div>
      <h1>{{ __('Espace évaluateur') }}</h1>
      <p>{{ $ev->name }}@if ($ev->title) · {{ $ev->title }}@endif · <span class="ev-proof p-sur_place">{{ __('Évaluateur agréé') }}</span></p>
    </div>
  </header>

  @if ($missions->isNotEmpty())
    <section>
      <h2>{{ __('Mes missions') }}</h2>
      <ul class="fm-certlist">
        @foreach ($missions as $m)
          <li><x-ico name="stadium" /><span><b>{{ $m->structure_name }}</b>{{ $m->city }}, {{ $m->country }} · {{ __(':n joueurs', ['n' => $m->players]) }} · {{ $m->dates }} · {{ $m->reference }}</span>
            <span class="ev-proof {{ $m->status === 'realisee' ? 'p-verifie' : 'p-justifie' }}">{{ $m->status === 'realisee' ? __('Réalisée') : __('Confirmée') }}</span></li>
        @endforeach
      </ul>
    </section>
  @endif

  <section>
    <h2>{{ __('Nouvelle évaluation sur place') }}</h2>
    <form method="GET" action="{{ route('evaluator.dashboard') }}" class="fm-verify-form">
      <label for="ev-type" class="visually-hidden">{{ __('Type') }}</label>
      <select id="ev-type" class="input" name="type" style="flex:0 0 auto;min-width:0">
        @foreach (G::TYPES as $k => $l)<option value="{{ $k }}" @selected($type === $k)>{{ __($l) }}</option>@endforeach
      </select>
      <label for="ev-q" class="visually-hidden">{{ __('Rechercher') }}</label>
      <input id="ev-q" class="input" name="q" value="{{ $q }}" placeholder="{{ __('Nom du joueur, du club ou de l’académie') }}" style="text-transform:none" required minlength="2">
      <button class="btn" type="submit">{{ __('Rechercher') }}</button>
    </form>
    @if ($q !== '')
      @if ($results->isEmpty())
        <p class="fm-empty">{{ __('Aucun profil trouvé. La personne ou la structure doit d’abord avoir un compte FootProWorld.') }}</p>
      @else
        <ul class="ev-list">
          @foreach ($results as $r)
            <li><a href="{{ route('evaluator.form', [$type, $r['id']]) }}"><span class="ev-who"><b>{{ $r['name'] }}</b><small>{{ $r['meta'] }}</small></span><span class="btn sm">{{ __('Évaluer') }}</span></a></li>
          @endforeach
        </ul>
      @endif
    @endif
  </section>

  <section>
    <h2>{{ __('Mes dernières évaluations') }}</h2>
    @if ($mine->isEmpty())
      <p class="fm-empty">{{ __('Aucune pour le moment.') }}</p>
    @else
      <ol class="ev-list">
        @foreach ($mine as $e)
          <li><a href="{{ route('evaluations.show', $e->code) }}"><span class="ev-who"><b>{{ $e->subject_name }}</b><small>{{ __(G::TYPES[$e->type]) }} · {{ \Illuminate\Support\Carbon::parse($e->created_at)->format('d/m/Y') }} · {{ $e->public ? __('publique') : __('privée') }}</small></span><span class="ev-score">{{ $e->score }}<small>/100</small></span></a></li>
        @endforeach
      </ol>
    @endif
  </section>
</div>
@endsection
