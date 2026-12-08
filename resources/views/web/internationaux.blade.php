@extends('layouts.web')

@section('title', __('Internationaux à l’étranger').' – '.$names[$code].' – '.config('terrain.app_name'))
@section('description', __('La forme des internationaux :pays qui jouent à l’étranger : matchs, buts, passes décisives et cartons, sur 30 jours.', ['pays' => $names[$code]]))

@section('content')
@php $P = \App\Terrain\Growth\Abroad::POINTS; @endphp
<div class="page gut pg">
  <header class="pg-hero">
    <span class="fm-aud">{{ __('Évaluation FootProWorld') }}</span>
    <h1>{{ __('Internationaux à l’étranger') }} : {{ $names[$code] }}</h1>
    <p class="meta">{{ __('Ce que font les joueurs de la sélection dans leurs clubs à l’étranger, sur les 30 derniers jours. Mis à jour automatiquement après chaque match.') }}</p>
  </header>

  @if (count($names) > 1)
    <nav class="chips feedtabs" aria-label="{{ __('Pays') }}">
      @foreach ($names as $c => $n)<a class="chip" href="{{ route('abroad', ['pays' => $c]) }}" @if ($c === $code) aria-current="true" @endif>{{ $n }}</a>@endforeach
    </nav>
  @endif
  @if ($page)<p><a href="{{ route('pages.show', $page->slug) }}">{{ __('Suivre la page :name', ['name' => $page->name]) }} →</a></p>@endif

  @if ($rows->isEmpty())
    <div class="post post-empty"><b>{{ __('Pas encore de données.') }}</b><p class="meta">{{ __('Les statistiques apparaissent après les prochains matchs des championnats suivis.') }}</p></div>
  @else
    <div class="tbl ab-tbl"><table>
      <thead><tr><th>#</th><th>{{ __('Joueur') }}</th><th title="{{ __('Matchs (titulaire)') }}">{{ __('M') }}</th><th title="{{ __('Buts') }}">⚽</th><th title="{{ __('Passes décisives') }}">{{ __('PD') }}</th><th title="{{ __('Cartons jaunes / rouges') }}">🟨/🟥</th><th>{{ __('Pts') }}</th></tr></thead>
      <tbody>
      @foreach ($rows as $i => $r)
        <tr><td>{{ $i + 1 }}</td><td><b>{{ $r->name }}</b><br><span class="meta">{{ $r->team }}</span></td>
          <td>{{ $r->matches }}<span class="meta"> ({{ $r->starts }})</span></td><td>{{ $r->goals }}</td><td>{{ $r->assists }}</td><td>{{ $r->yellow }}/{{ $r->red }}</td>
          <td><b>{{ $r->points }}</b></td></tr>
      @endforeach
      </tbody></table></div>
    <p class="meta" style="font-size:12px">{{ __('M = matchs joués (titularisations entre parenthèses) · PD = passes décisives · Pts = points de forme') }}</p>
  @endif

  <section class="pg-note" style="margin-top:18px">
    <h2 class="pg-h2">{{ __('Comment c’est calculé') }}</h2>
    <p class="meta">{{ __('Titulaire :a pts · entré en jeu :b pt · but :c pts · passe décisive :d pts · carton jaune :e · carton rouge :f.', ['a' => $P['started'], 'b' => $P['came_on'], 'c' => $P['goals'], 'd' => $P['assists'], 'e' => $P['yellow'], 'f' => $P['red']]) }}
      @if ($competitions){{ __('Seuls les matchs des championnats suivis par FootProWorld sont comptés (:list) : un joueur d’un autre championnat n’apparaît pas encore.', ['list' => implode(', ', array_slice($competitions, 0, 12))]) }}@endif
      {{ __('Source : résultats officiels (API-Football), sélection actuelle du pays.') }}</p>
  </section>
</div>
@endsection
