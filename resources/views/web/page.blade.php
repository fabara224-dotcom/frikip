@extends('layouts.web')

@section('title', $page->name.' – '.config('terrain.app_name'))
@section('description', $page->description ?: __('Page FootProWorld'))

@section('content')
@php use App\Terrain\Growth\Pages; @endphp
<div class="page gut actu pg">
  @if (! empty($page->cover))<div class="pg-cover" style="background-image:url('{{ asset($page->cover) }}')"></div>@endif
  <header class="pg-head @if (! empty($page->cover)) has-cover @endif" style="--pg: {{ $page->color }}">
    @include('web.partials.page-avatar', ['page' => $page, 'size' => 'pg-av-lg'])
    <div class="grow">
      <h1>{{ $page->name }}</h1>
      <p class="pg-badges">
        <span class="pg-badge"><x-ico name="check" />{{ __('Page FootProWorld') }}</span>
        @if (Pages::isFanClub($page))<span class="pg-badge off">{{ __('Fan club non officiel') }}</span>@endif
        <span class="meta">{{ trans_choice(':n abonné|:n abonnés', $page->followers, ['n' => $page->followers]) }}</span>
      </p>
      @if ($page->description)<p>{{ $page->description }}</p>@endif
      <p class="meta pg-note">{{ Pages::isFanClub($page)
          ? __('Page de supporters tenue par l’équipe FootProWorld. Elle n’a aucun lien officiel avec le club ou le joueur.')
          : __('Page tenue par l’équipe FootProWorld.') }}@if ($page->auto) {{ __('Les scores, programmes et classements sont publiés automatiquement à partir des résultats officiels.') }}@endif</p>
    </div>
    @if ($me)
      <form method="POST" action="{{ route('pages.follow', $page->slug) }}">@csrf
        <button class="btn {{ $isFollowing ? 'ghost' : '' }}" type="submit">{{ $isFollowing ? __('Suivi') : __('Suivre') }}</button>
      </form>
    @else
      <a class="btn" href="{{ route('phone.login') }}">{{ __('Suivre') }}</a>
    @endif
  </header>
  <p><a href="{{ route('pages') }}">← {{ __('Toutes les pages') }}</a>
    @if ($page->kind === 'selection' && ($code = array_search($page->team, \App\Terrain\RealScores::SEARCH, true)) && in_array($code, \App\Terrain\Growth\Abroad::nations(), true))
      · <a href="{{ route('abroad', ['pays' => $code]) }}">{{ __('Évaluation des internationaux à l’étranger') }} →</a>
    @endif
  </p>

  @forelse ($posts as $post)
    @include('web.partials.post-card', ['post' => $post])
  @empty
    <div class="post post-empty"><b>{{ __('Pas encore de publication.') }}</b><p class="meta">{{ __('Abonne-toi pour ne rien manquer.') }}</p></div>
  @endforelse

  @if ($posts->hasPages())
    <div class="pager">
      @if ($posts->previousPageUrl())<a class="btn ghost sm" href="{{ $posts->previousPageUrl() }}">← {{ __('Plus récentes') }}</a>@endif
      @if ($posts->nextPageUrl())<a class="btn ghost sm" href="{{ $posts->nextPageUrl() }}">{{ __('Plus anciennes') }} →</a>@endif
    </div>
  @endif
</div>
@include('web.partials.post-scripts')
@endsection
