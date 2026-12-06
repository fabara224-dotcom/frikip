@extends('layouts.web')

@section('title', __('Quiz final').' – '.$c['title'])
@section('description', $c['summary'])

@section('content')
@php use App\Terrain\Growth\Courses; @endphp
<div class="page gut fm">
  <p class="fm-crumb"><a href="{{ route('formations.show', $c['slug']) }}">{{ $c['title'] }}</a> › {{ __('Quiz final') }}</p>
  <h1>{{ __('Quiz final') }}</h1>

  @if ($cert)
    <p class="fm-status ok">{{ __('Tu as déjà ton certificat (:s %). Tu peux repasser le quiz pour améliorer ton score.', ['s' => $cert->score]) }}
      <a href="{{ route('certificates.show', $cert->code) }}">{{ __('Voir mon certificat') }}</a></p>
  @endif

  @if (! $ready)
    <div class="fm-box">
      <b>{{ __('Termine d’abord toutes les leçons.') }}</b>
      <a class="btn" href="{{ route('formations.show', $c['slug']) }}">{{ __('Retour au programme') }}</a>
    </div>
  @else
    <p class="fm-lead">{{ __(':n questions. Il faut :p % de bonnes réponses pour obtenir le certificat.', ['n' => count($c['quiz']), 'p' => Courses::PASS]) }}</p>

    @error('quiz')<p class="msg err" role="alert">{{ $message }}</p>@enderror
    @if ($result)
      <div class="fm-box fail" role="alert">
        <b>{{ __('Score : :s % (:c sur :t). Il faut :p % : relis les leçons et réessaie !', ['s' => $result['score'], 'c' => $result['correct'], 't' => $result['total'], 'p' => Courses::PASS]) }}</b>
        <span>{{ __('Les questions à revoir sont marquées en rouge. Tu as 3 essais par jour.') }}</span>
      </div>
    @endif

    @php $seed = $c['slug'].'#'.($e->id ?? 0); @endphp
    <form method="POST" action="{{ route('formations.quiz.submit', $c['slug']) }}" class="fm-quiz">@csrf
      @foreach ($c['quiz'] as $i => $q)
        @php $d = $result['details'][$i] ?? null; @endphp
        <fieldset class="fm-q {{ $d ? ($d['ok'] ? 'ok' : 'ko') : '' }}">
          <legend><span>{{ $i + 1 }}.</span> {{ $q['q'] }}</legend>
          @php
            // ordre des réponses mélangé pour chaque membre (stable d'un affichage à l'autre) ; la valeur envoyée reste l'index d'origine
            $order = array_keys($q['options']);
            usort($order, fn ($x, $y) => crc32($seed.$i.'-'.$x) <=> crc32($seed.$i.'-'.$y));
          @endphp
          @foreach ($order as $k)
            @php $opt = $q['options'][$k]; @endphp
            <label class="fm-opt"><input type="radio" name="a[{{ $i }}]" value="{{ $k }}" required @checked(isset($answers[$i]) && $answers[$i] === $k)> <span>{{ $opt }}</span></label>
          @endforeach
          @if ($d && ! $d['ok'])
            <p class="fm-why">{{ __('À revoir : relis la leçon qui traite de ce point.') }}</p>
          @endif
        </fieldset>
      @endforeach
      <button class="btn" type="submit">{{ __('Valider mes réponses') }}</button>
    </form>
  @endif
</div>
@endsection
