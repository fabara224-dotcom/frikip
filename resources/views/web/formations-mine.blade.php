@extends('layouts.web')

@section('title', __('Mes formations').' – '.config('terrain.app_name'))

@section('content')
@php use App\Terrain\Growth\Courses; @endphp
<div class="page gut fm">
  <h1>{{ __('Mes formations') }}</h1>

  @if ($certs->isNotEmpty())
    <section>
      <h2>{{ __('Mes certificats') }}</h2>
      <ul class="fm-certlist">
        @foreach ($certs as $cert)
          <li><x-ico name="grad" /><span><b>{{ $cert->course_title }}</b>{{ __('Score :s % · code :c', ['s' => $cert->score, 'c' => $cert->code]) }}</span>
            <a class="btn ghost sm" href="{{ route('certificates.show', $cert->code) }}">{{ __('Voir') }}</a></li>
        @endforeach
      </ul>
    </section>
  @endif

  <section>
    <h2>{{ __('En cours') }}</h2>
    @php $shown = 0; @endphp
    <div class="fm-grid">
      @foreach ($rows as $r)
        @php $c = Courses::find($r->course); @endphp
        @continue(! $c || isset($certs[$r->course]))
        @php $shown++; $p = Courses::progress($c, $r); @endphp
        <a class="fm-card" href="{{ route('formations.show', $c['slug']) }}">
          <h2>{{ $c['title'] }}</h2>
          @if ($r->status === 'attente_paiement')
            <div class="fm-status">{{ __('Paiement en attente') }}</div>
          @else
            <div class="fm-bar"><i style="width: {{ $p }}%"></i></div>
            <p class="fm-small">{{ $p >= 100 ? __('Leçons terminées : passe le quiz final') : __('Progression : :p %', ['p' => $p]) }}</p>
          @endif
        </a>
      @endforeach
    </div>
    @if ($shown === 0)
      <p class="fm-empty">{{ __('Aucune formation en cours.') }} <a href="{{ route('formations') }}">{{ __('Voir le catalogue') }}</a></p>
    @endif
  </section>
</div>
@endsection
