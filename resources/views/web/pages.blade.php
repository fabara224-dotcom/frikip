@extends('layouts.web')

@section('title', __('Pages à suivre').' – '.config('terrain.app_name'))
@section('description', __('Les pages FootProWorld : résultats, programme, classements, mercato, records et fan clubs.'))

@section('content')
@php use App\Terrain\Growth\Pages; $order = ['actu', 'competition', 'selection', 'club', 'joueur']; @endphp
<div class="page gut pg">
  <header class="pg-hero">
    <span class="fm-aud">{{ __('Pages FootProWorld') }}</span>
    <h1>{{ __('Pages à suivre') }}</h1>
    <p class="meta">{{ __('Scores, programmes, classements, mercato et records : ces pages sont tenues par l’équipe FootProWorld. Les fan clubs sont des pages de supporters, non officielles.') }}</p>
  </header>

  @php $titles = ['actu' => __('Actu et infos'), 'competition' => __('Compétitions'), 'selection' => __('Sélections'), 'club' => __('Fan clubs des clubs'), 'joueur' => __('Fan clubs des joueurs')]; @endphp
  @forelse (collect($order)->filter(fn ($k) => isset($groups[$k])) as $kind)
    <h2 class="pg-h2">{{ $titles[$kind] }}</h2>
    <div class="pg-grid">
      @foreach ($groups[$kind] as $p)
        <article class="pg-card">
          <a class="av pg-av" href="{{ route('pages.show', $p->slug) }}" style="background:{{ $p->color }}">{{ Pages::initials($p->name) }}</a>
          <div class="grow">
            <a href="{{ route('pages.show', $p->slug) }}"><b>{{ $p->name }}</b></a>
            <small class="meta">{{ trans_choice(':n abonné|:n abonnés', $p->followers, ['n' => $p->followers]) }}@if (Pages::isFanClub($p)) · {{ __('non officiel') }}@endif</small>
            @if ($p->description)<p>{{ $p->description }}</p>@endif
          </div>
          @if ($me)
            <form method="POST" action="{{ route('pages.follow', $p->slug) }}">@csrf
              <button class="btn sm {{ isset($following[$p->id]) ? 'ghost' : '' }}" type="submit">{{ isset($following[$p->id]) ? __('Suivi') : __('Suivre') }}</button>
            </form>
          @else
            <a class="btn sm" href="{{ route('phone.login') }}">{{ __('Suivre') }}</a>
          @endif
        </article>
      @endforeach
    </div>
  @empty
    <p class="meta">{{ __('Les pages arrivent bientôt.') }}</p>
  @endforelse
</div>
@endsection
