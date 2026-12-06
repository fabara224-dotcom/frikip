@extends('layouts.web')

@section('title', $l['title'].' – '.$c['title'])
@section('description', $c['summary'])

@section('content')
@php use App\Terrain\Growth\Courses; $isDone = in_array($l['n'], $done, true); @endphp
<div class="page gut fm fm-lesson">
  <p class="fm-crumb"><a href="{{ route('formations.show', $c['slug']) }}">{{ $c['title'] }}</a> › {{ __('Leçon :n sur :t', ['n' => $l['n'], 't' => $total]) }}</p>
  <div class="fm-bar" aria-label="{{ __('Progression : :p %', ['p' => $progress]) }}"><i style="width: {{ $progress }}%"></i></div>

  <article class="fm-prose">
    <h1>{{ $l['title'] }}</h1>
    <p class="fm-small">{{ __(':m min de lecture', ['m' => $l['minutes']]) }}</p>
    {!! Courses::html($l['body']) !!}
  </article>

  <a class="fm-tutor" href="{{ route('coach.ia', ['q' => __('J’ai une question sur la leçon « :l » de la formation « :c » : ', ['l' => $l['title'], 'c' => $c['title']])]) }}">
    <span class="fm-ico sm" aria-hidden="true"><x-ico name="whistle" /></span>
    <span><b>{{ __('Une question sur cette leçon ?') }}</b>{{ __('Demande à ton Coach IA de t’expliquer ou de te donner un exemple.') }}</span>
  </a>

  <div class="fm-nav">
    @if ($l['n'] > 1)
      <a class="btn ghost" href="{{ route('formations.lesson', [$c['slug'], $l['n'] - 1]) }}">← {{ __('Précédente') }}</a>
    @else<span></span>@endif
    <form method="POST" action="{{ route('formations.done', [$c['slug'], $l['n']]) }}">@csrf
      <button class="btn" type="submit">{{ $l['n'] < $total ? ($isDone ? __('Leçon suivante') : __('J’ai terminé, leçon suivante')) : __('Terminer et passer au quiz') }} →</button>
    </form>
  </div>

  <details class="fm-toc">
    <summary>{{ __('Toutes les leçons') }}</summary>
    <ol class="fm-program">
      @foreach ($c['lessons'] as $x)
        <li class="{{ in_array($x['n'], $done, true) ? 'done' : '' }} {{ $x['n'] === $l['n'] ? 'cur' : '' }}">
          <a href="{{ route('formations.lesson', [$c['slug'], $x['n']]) }}" @if ($x['n'] === $l['n']) aria-current="page" @endif>
            <span class="n">{{ in_array($x['n'], $done, true) ? '✓' : $x['n'] }}</span><span class="t">{{ $x['title'] }}</span></a>
        </li>
      @endforeach
    </ol>
  </details>
</div>
@endsection
