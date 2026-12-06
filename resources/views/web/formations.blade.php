@extends('layouts.web')

@section('title', __('Formations').' – '.config('terrain.app_name'))
@section('description', __('Formations de football gratuites et payantes avec certificat vérifiable : joueurs, entraîneurs, métiers du foot et parents.'))

@section('content')
@php use App\Terrain\Growth\Courses; @endphp
<div class="page gut fm">
  <header class="fm-head">
    <span class="fm-ico" aria-hidden="true"><x-ico name="grad" /></span>
    <div>
      <h1>{{ __('Formations') }}</h1>
      <p>{{ __('Apprends à ton rythme avec ton coach IA, réussis le quiz final et obtiens un certificat vérifiable.') }}</p>
    </div>
  </header>

  <nav class="fm-filters" aria-label="{{ __('Public') }}">
    <a href="{{ route('formations') }}" @if ($aud === '') aria-current="page" @endif>{{ __('Toutes') }}</a>
    @foreach (Courses::AUDIENCES as $k => $label)
      <a href="{{ route('formations', ['public' => $k]) }}" @if ($aud === $k) aria-current="page" @endif>{{ __($label) }}</a>
    @endforeach
  </nav>

  @if ($me)
    <p class="fm-mine-link"><a href="{{ route('formations.mine') }}">{{ __('Mes formations et certificats') }} →</a></p>
  @endif

  <div class="fm-grid">
    @forelse ($courses as $c)
      @php $m = $mine[$c['slug']] ?? null; @endphp
      <a class="fm-card" href="{{ route('formations.show', $c['slug']) }}">
        <div class="fm-card-top">
          <span class="fm-aud">{{ __(Courses::AUDIENCES[$c['audience']] ?? $c['audience']) }}</span>
          <span class="fm-price {{ Courses::free($c) ? 'free' : '' }}">{{ Courses::free($c) ? __('Gratuit') : number_format($c['price'], 0, ',', ' ').' GNF' }}</span>
        </div>
        <h2>{{ $c['title'] }}</h2>
        <p>{{ $c['summary'] }}</p>
        <div class="fm-meta">
          <span>{{ __(':n leçons', ['n' => count($c['lessons'])]) }}</span>
          <span>{{ $c['duration'] }}</span>
          <span>{{ __($c['level']) }}</span>
          <span class="fm-cert"><x-ico name="check" /> {{ __('Certificat') }}</span>
        </div>
        @if ($m && $m['cert'])
          <div class="fm-status ok">{{ __('Certificat obtenu') }}</div>
        @elseif ($m && $m['status'] === 'actif')
          <div class="fm-bar" aria-label="{{ __('Progression : :p %', ['p' => $m['progress']]) }}"><i style="width: {{ $m['progress'] }}%"></i></div>
        @endif
      </a>
    @empty
      <p class="fm-empty">{{ __('Aucune formation pour ce public pour le moment. Reviens bientôt !') }}</p>
    @endforelse
  </div>

  <aside class="fm-verify">
    <b>{{ __('Vous êtes un club ou un recruteur ?') }}</b>
    <span>{{ __('Vérifiez l’authenticité d’un certificat avec son code.') }}</span>
    <a class="btn ghost sm" href="{{ route('certificates.verify') }}">{{ __('Vérifier un certificat') }}</a>
  </aside>
</div>
@endsection
