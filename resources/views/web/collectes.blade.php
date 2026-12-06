@extends('layouts.web')

@section('title', __('Des terrains pour les talents').' – '.config('terrain.app_name'))
@section('description', __('Financez des terrains synthétiques et des stades de proximité là où le football manque d’infrastructures. Projets vérifiés, budget public, suivi du chantier.'))

@section('content')
@php use App\Terrain\Growth\Funding as F; @endphp
<div class="page gut fm ev cf">
  <header class="cf-hero">
    <span class="fm-aud">{{ __('Collectes FootProWorld') }}</span>
    <h1>{{ __('Des terrains pour les talents de demain') }}</h1>
    <p class="fm-lead">{{ __('Dans beaucoup de pays, les futurs grands joueurs s’entraînent sur des terrains de terre, de cailloux ou de sable. Ensemble, finançons des gazons synthétiques et des stades de proximité là où le potentiel est immense et les infrastructures manquent.') }}</p>
    <div class="cf-stats">
      <span><b>{{ $rows->count() }}</b>{{ __('projets') }}</span>
      <span><b>{{ number_format($total, 0, ',', ' ') }}</b>{{ __('GNF collectés') }}</span>
      <span><b>{{ $delivered }}</b>{{ __('terrains livrés') }}</span>
    </div>
  </header>

  <section class="cf-trust">
    <h2>{{ __('Notre engagement de transparence') }}</h2>
    <ul class="fm-skills">
      <li><x-ico name="check" />{{ __('Chaque projet est vérifié par l’équipe FootProWorld avant d’être ouvert aux dons (terrain, gestionnaire, devis).') }}</li>
      <li><x-ico name="check" />{{ __('Budget détaillé, montant collecté et dépenses justifiées affichés publiquement.') }}</li>
      <li><x-ico name="check" />{{ __('Nouvelles du chantier avec photos, jusqu’à la livraison du terrain.') }}</li>
      <li><x-ico name="check" />{{ __(F::FEES_NOTE) }}</li>
    </ul>
  </section>

  <div class="cf-grid">
    @forelse ($rows as $p)
      @php $pct = $p->goal > 0 ? min(100, (int) floor($p->raised / $p->goal * 100)) : 0; @endphp
      <a class="cf-card" href="{{ route('funding.show', $p->slug) }}">
        <div class="cf-cover" @if ($p->cover) style="background-image:url('{{ asset($p->cover) }}')" @endif>
          <span class="cf-status s-{{ $p->status }}">{{ __(F::STATUSES[$p->status] ?? $p->status) }}</span>
        </div>
        <div class="cf-body">
          <span class="fm-aud">{{ __(F::KINDS[$p->kind] ?? $p->kind) }} · {{ $p->city }}, {{ $p->country }}</span>
          <h2>{{ $p->title }}</h2>
          <p>{{ $p->summary }}</p>
          <div class="fm-bar big"><i style="width: {{ $pct }}%"></i></div>
          <div class="cf-nums"><b>{{ F::money($p->raised, $p->currency) }}</b><span>{{ __(':p % de :g', ['p' => $pct, 'g' => F::money((int) $p->goal, $p->currency)]) }}</span></div>
          <small class="fm-small">{{ trans_choice(':n donateur|:n donateurs', $p->donors, ['n' => $p->donors]) }}@if ($p->beneficiaries) · {{ __(':n jeunes concernés', ['n' => number_format($p->beneficiaries, 0, ',', ' ')]) }}@endif</small>
        </div>
      </a>
    @empty
      <p class="fm-empty">{{ __('Les premiers projets arrivent bientôt. Vous connaissez un terrain qui en a besoin ? Proposez-le !') }}</p>
    @endforelse
  </div>

  <aside class="fm-verify">
    <b>{{ __('Vous gérez un terrain qui a besoin d’être rénové ?') }}</b>
    <span>{{ __('Club, mairie, école, association de quartier : proposez votre projet. Après vérification, nous l’ouvrons aux dons.') }}</span>
    <a class="btn ghost sm" href="{{ route('funding.propose') }}">{{ __('Proposer un projet') }}</a>
  </aside>
</div>
@endsection
