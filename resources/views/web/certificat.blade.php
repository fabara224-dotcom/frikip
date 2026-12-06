@extends('layouts.web')

@section('title', __('Certificat').' '.$cert->code.' – '.config('terrain.app_name'))
@section('description', __('Certificat :c délivré à :n par FootProWorld.', ['c' => $cert->course_title, 'n' => $cert->holder_name]))

@section('content')
@php $issued = \Illuminate\Support\Carbon::parse($cert->issued_at)->locale(app()->getLocale()); @endphp
<div class="page gut fm">
  <div class="fm-cert-tools no-print">
    <span class="fm-status ok"><x-ico name="check" /> {{ __('Certificat authentique, vérifié par :app.', ['app' => config('terrain.app_name')]) }}</span>
    <button class="btn ghost sm" type="button" onclick="window.print()">{{ __('Imprimer / enregistrer en PDF') }}</button>
  </div>

  <article class="fm-certificate" aria-label="{{ __('Certificat') }}">
    <div class="fm-cert-brand">{{ config('terrain.app_name') }}</div>
    <p class="fm-cert-kicker">{{ __('Certificat de réussite') }}</p>
    <p class="fm-cert-small">{{ __('décerné à') }}</p>
    <p class="fm-cert-name">{{ $cert->holder_name }}</p>
    <p class="fm-cert-small">{{ __('pour avoir suivi et réussi la formation') }}</p>
    <p class="fm-cert-course">{{ $cert->course_title }}</p>
    <p class="fm-cert-score">{{ __('Score au quiz final : :s %', ['s' => $cert->score]) }}</p>
    @if ($c && ($c['recognition'] ?? '') !== '')
      <p class="fm-cert-recog">{{ $c['recognition'] }}</p>
    @endif
    <div class="fm-cert-foot">
      <span>{{ __('Délivré le :d', ['d' => $issued->isoFormat('LL')]) }}</span>
      <span>{{ __('Code :') }} <b>{{ $cert->code }}</b></span>
    </div>
    <p class="fm-cert-verify">{{ __('Vérification :') }} {{ route('certificates.show', $cert->code) }}</p>
  </article>

  <p class="fm-small no-print">{{ __('Certificat de réussite délivré par :app. Il atteste la réussite de la formation en ligne et ne remplace pas un diplôme délivré par une fédération.', ['app' => config('terrain.app_name')]) }}</p>
  @if ($c)<p class="no-print"><a href="{{ route('formations.show', $c['slug']) }}">{{ __('Découvrir cette formation') }} →</a></p>@endif
</div>
@endsection
