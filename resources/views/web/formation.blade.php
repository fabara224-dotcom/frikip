@extends('layouts.web')

@section('title', $c['title'].' – '.config('terrain.app_name'))
@section('description', $c['summary'])

@section('content')
@php use App\Terrain\Growth\Courses; $free = Courses::free($c); @endphp
<div class="page gut fm">
  <p class="fm-crumb"><a href="{{ route('formations') }}">{{ __('Formations') }}</a> › {{ __(Courses::AUDIENCES[$c['audience']] ?? $c['audience']) }}</p>

  <header class="fm-hero">
    <span class="fm-aud">{{ __(Courses::AUDIENCES[$c['audience']] ?? $c['audience']) }}</span>
    <h1>{{ $c['title'] }}</h1>
    <p class="fm-lead">{{ $c['summary'] }}</p>
    <div class="fm-meta big">
      <span>{{ __(':n leçons', ['n' => count($c['lessons'])]) }}</span>
      <span>{{ $c['duration'] }}</span>
      <span>{{ __($c['level']) }}</span>
      <span>{{ __('Quiz final : :n questions', ['n' => count($c['quiz'])]) }}</span>
    </div>
  </header>

  <section class="fm-cta">
    @if ($cert)
      <p class="fm-status ok">{{ __('Tu as obtenu le certificat de cette formation.') }}</p>
      <a class="btn" href="{{ route('certificates.show', $cert->code) }}">{{ __('Voir mon certificat') }}</a>
      <a class="btn ghost" href="{{ route('formations.lesson', [$c['slug'], 1]) }}">{{ __('Revoir les leçons') }}</a>
    @elseif ($access)
      <div class="fm-bar big" aria-label="{{ __('Progression : :p %', ['p' => $progress]) }}"><i style="width: {{ $progress }}%"></i></div>
      <p class="fm-small">{{ __('Progression : :p %', ['p' => $progress]) }}</p>
      @if ($progress >= 100)
        <a class="btn" href="{{ route('formations.quiz', $c['slug']) }}">{{ __('Passer le quiz final') }}</a>
      @else
        <form method="POST" action="{{ route('formations.enroll', $c['slug']) }}">@csrf<button class="btn" type="submit">{{ $progress > 0 ? __('Continuer') : __('Commencer') }}</button></form>
      @endif
    @elseif (! $me)
      <p class="fm-price-big">{{ $free ? __('Gratuit') : number_format($c['price'], 0, ',', ' ').' GNF' }}</p>
      <a class="btn" href="{{ route('login') }}">{{ __('Se connecter pour commencer') }}</a>
      <a class="fm-link" href="{{ route('register') }}">{{ __('Créer un compte gratuit') }}</a>
    @elseif ($free)
      <p class="fm-price-big">{{ __('Gratuit') }}</p>
      <form method="POST" action="{{ route('formations.enroll', $c['slug']) }}">@csrf<button class="btn" type="submit">{{ __('Commencer la formation') }}</button></form>
    @else
      <p class="fm-price-big">{{ number_format($c['price'], 0, ',', ' ') }} GNF <small>{{ __('paiement unique, accès illimité') }}</small></p>
      @if ($e && $e->status === 'attente_paiement')
        <p class="fm-small">{{ __('Ton paiement n’est pas encore confirmé. Tu peux réessayer ci-dessous.') }}</p>
      @endif
      <form method="POST" action="{{ route('formations.enroll', $c['slug']) }}" class="fm-pay">@csrf
        <fieldset class="pickchips"><legend>{{ __('Moyen de paiement') }}</legend>
          @foreach (['om' => 'Orange Money', 'momo' => 'MTN MoMo', 'card' => __('Carte bancaire')] as $k => $label)
            <label class="chip"><input type="radio" name="method" value="{{ $k }}" @checked(old('method', 'om') === $k)>{{ $label }}</label>
          @endforeach
        </fieldset>
        <label for="fm-phone">{{ __('Ton numéro de téléphone') }}</label>
        <input id="fm-phone" class="input" name="phone" type="tel" inputmode="tel" autocomplete="tel" value="{{ old('phone') }}" placeholder="6XX XX XX XX" required>
        @error('phone')<p class="field-error" role="alert">{{ $message }}</p>@enderror
        @error('method')<p class="field-error" role="alert">{{ $message }}</p>@enderror
        <button class="btn" type="submit">{{ __('Payer et commencer') }}</button>
      </form>
    @endif
  </section>

  @if ($c['intro'] !== '')
    <section class="fm-prose">{!! Courses::html($c['intro']) !!}</section>
  @endif

  @if ($c['skills'])
    <section>
      <h2>{{ __('Ce que tu sauras faire') }}</h2>
      <ul class="fm-skills">@foreach ($c['skills'] as $s)<li><x-ico name="check" />{{ $s }}</li>@endforeach</ul>
    </section>
  @endif

  <section>
    <h2>{{ __('Programme') }}</h2>
    <ol class="fm-program">
      @foreach ($c['lessons'] as $l)
        <li class="{{ in_array($l['n'], $done, true) ? 'done' : '' }}">
          @if ($access)<a href="{{ route('formations.lesson', [$c['slug'], $l['n']]) }}">@endif
          <span class="n">{{ in_array($l['n'], $done, true) ? '✓' : $l['n'] }}</span>
          <span class="t">{{ $l['title'] }}</span>
          <span class="d">{{ __(':m min', ['m' => $l['minutes']]) }}</span>
          @if ($access)</a>@endif
        </li>
      @endforeach
      <li class="quiz"><span class="n">★</span><span class="t">{{ __('Quiz final et certificat (:p % de bonnes réponses pour réussir)', ['p' => Courses::PASS]) }}</span></li>
    </ol>
  </section>

  <section class="fm-certinfo">
    <h2>{{ __('Le certificat') }}</h2>
    <p>{{ __('Une fois le quiz réussi, tu reçois un certificat FootProWorld à ton nom, avec un code unique que les clubs et recruteurs peuvent vérifier sur le site.') }}</p>
    @if ($c['recognition'] !== '')
      <p class="fm-recog"><b>{{ __('Reconnaissance :') }}</b> {{ $c['recognition'] }}</p>
    @else
      <p class="fm-small">{{ __('Certificat de réussite FootProWorld. Il ne remplace pas un diplôme délivré par une fédération.') }}</p>
    @endif
  </section>
</div>
@endsection
