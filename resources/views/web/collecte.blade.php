@extends('layouts.web')

@section('title', $p->title.' – '.config('terrain.app_name'))
@section('description', $p->summary)

@section('content')
@php
  use App\Terrain\Growth\Funding as F;
  $pct = $p->goal > 0 ? min(100, (int) floor($raised / $p->goal * 100)) : 0;
  $presets = F::PRESETS[$p->currency] ?? F::PRESETS['GNF'];
@endphp
<div class="page gut fm ev cf">
  <p class="fm-crumb"><a href="{{ route('funding') }}">{{ __('Collectes') }}</a> › {{ __(F::KINDS[$p->kind] ?? $p->kind) }}</p>
  @if ($p->cover)<div class="cf-cover big" style="background-image:url('{{ asset($p->cover) }}')"><span class="cf-status s-{{ $p->status }}">{{ __(F::STATUSES[$p->status] ?? $p->status) }}</span></div>@endif
  <span class="fm-aud">{{ __(F::KINDS[$p->kind] ?? $p->kind) }} · {{ $p->city }}, {{ $p->country }}</span>
  <h1>{{ $p->title }}</h1>
  <p class="fm-lead">{{ $p->summary }}</p>

  <section class="fm-cta cf-box">
    <div class="cf-nums big"><b>{{ F::money($raised, $p->currency) }}</b><span>{{ __('collectés sur :g', ['g' => F::money((int) $p->goal, $p->currency)]) }}</span></div>
    <div class="fm-bar big"><i style="width: {{ $pct }}%"></i></div>
    <p class="fm-small">{{ $pct }} % · {{ trans_choice(':n donateur|:n donateurs', $donors, ['n' => $donors]) }}@if ($p->beneficiaries) · {{ __(':n jeunes concernés', ['n' => number_format($p->beneficiaries, 0, ',', ' ')]) }}@endif @if ($p->deadline) · {{ __('jusqu’au :d', ['d' => \Illuminate\Support\Carbon::parse($p->deadline)->locale(app()->getLocale())->isoFormat('LL')]) }}@endif</p>

    @if ($p->status !== 'collecte')
      <p class="fm-status ok">{{ __(F::STATUSES[$p->status] ?? $p->status) }} — {{ __('merci à tous les donateurs !') }}</p>
    @elseif (! $me)
      <a class="btn" href="{{ route('login') }}">{{ __('Se connecter pour faire un don') }}</a>
      <a class="fm-link" href="{{ route('register') }}">{{ __('Créer un compte gratuit') }}</a>
    @else
      <form method="POST" action="{{ route('funding.donate', $p->slug) }}" class="fm-pay cf-donate">@csrf
        <fieldset class="pickchips"><legend>{{ __('Montant du don') }}</legend>
          @foreach ($presets as $v)<label class="chip"><input type="radio" name="preset" value="{{ $v }}" @checked((int) old('amount', $presets[1]) === $v)>{{ F::money($v, $p->currency) }}</label>@endforeach
        </fieldset>
        <label for="cf-amount">{{ __('Ou un autre montant (:c)', ['c' => $p->currency === 'XOF' ? 'FCFA' : $p->currency]) }}</label>
        <input id="cf-amount" class="input" type="number" name="amount" min="{{ F::MINIMUM[$p->currency] ?? 1000 }}" step="500" required value="{{ old('amount', $presets[1]) }}">
        <fieldset class="pickchips"><legend>{{ __('Moyen de paiement') }}</legend>
          @foreach (['om' => 'Orange Money', 'momo' => 'MTN MoMo', 'card' => __('Carte bancaire')] as $k => $label)
            <label class="chip"><input type="radio" name="method" value="{{ $k }}" @checked(old('method', 'om') === $k)>{{ $label }}</label>
          @endforeach
        </fieldset>
        <label for="cf-phone">{{ __('Ton numéro de téléphone') }}</label>
        <input id="cf-phone" class="input" type="tel" name="phone" required maxlength="30" value="{{ old('phone') }}">
        <label for="cf-msg">{{ __('Un mot d’encouragement (facultatif)') }}</label>
        <input id="cf-msg" class="input" name="message" maxlength="300" value="{{ old('message') }}">
        <label class="check"><input type="checkbox" name="anonymous" value="1" @checked(old('anonymous'))><span>{{ __('Ne pas afficher mon nom') }}</span></label>
        @if ($errors->any())<div class="msg err su-errors" role="alert">@foreach ($errors->all() as $err)<div>• {{ $err }}</div>@endforeach</div>@endif
        <button class="btn" type="submit">{{ __('Faire un don') }}</button>
        <p class="fm-small">{{ __(F::FEES_NOTE) }}</p>
      </form>
    @endif
  </section>

  @if ($p->verified_note)
    <p class="ev-onsite"><span class="ev-proof p-verifie">{{ __('Projet vérifié') }}</span> {{ $p->verified_note }}</p>
  @endif
  @if ($p->partner)<p class="fm-small">{{ __('Terrain géré par :') }} <b>{{ $p->partner }}</b></p>@endif

  <section class="fm-prose">{!! \Illuminate\Support\Str::markdown((string) $p->description, ['html_input' => 'escape', 'allow_unsafe_links' => false]) !!}</section>

  @if ($budget)
    <section>
      <h2>{{ __('Budget détaillé') }}</h2>
      <div class="fm-prose"><table>
        <tbody>@foreach ($budget as [$line, $amount])<tr><td>{{ $line }}</td><td style="text-align:right;white-space:nowrap">{{ F::money($amount, $p->currency) }}</td></tr>@endforeach</tbody>
        <tfoot><tr><th>{{ __('Total') }}</th><th style="text-align:right;white-space:nowrap">{{ F::money(array_sum(array_column($budget, 1)), $p->currency) }}</th></tr></tfoot>
      </table></div>
    </section>
  @endif

  <section>
    <h2>{{ __('Transparence') }}</h2>
    <div class="cf-stats small">
      <span><b>{{ F::money($raised, $p->currency) }}</b>{{ __('collectés') }}</span>
      <span><b>{{ F::money($spent, $p->currency) }}</b>{{ __('dépensés et justifiés') }}</span>
      <span><b>{{ F::money(max(0, $raised - $spent), $p->currency) }}</b>{{ __('restant à engager') }}</span>
    </div>
  </section>

  <section>
    <h2>{{ __('Nouvelles du projet') }}</h2>
    @forelse ($updates as $u)
      <article class="cf-update">
        <small class="fm-small">{{ \Illuminate\Support\Carbon::parse($u->created_at)->locale(app()->getLocale())->isoFormat('LL') }}@if ($u->spent) · {{ __('dépense justifiée : :m', ['m' => F::money((int) $u->spent, $p->currency)]) }}@endif</small>
        <h3>{{ $u->title }}</h3>
        @if ($u->image)<img src="{{ asset($u->image) }}" alt="" loading="lazy">@endif
        <p>{!! nl2br(e($u->body)) !!}</p>
      </article>
    @empty
      <p class="fm-empty">{{ __('Les premières nouvelles arriveront dès le début des travaux.') }}</p>
    @endforelse
  </section>

  @if ($recent->isNotEmpty())
    <section>
      <h2>{{ __('Derniers donateurs') }}</h2>
      <ul class="cf-donors">
        @foreach ($recent as $d)
          <li><b>{{ $d->anonymous || ! $d->donor_name ? __('Anonyme') : $d->donor_name }}</b> <span>{{ F::money((int) $d->amount, $d->currency) }}</span>@if ($d->message)<em>« {{ $d->message }} »</em>@endif</li>
        @endforeach
      </ul>
    </section>
  @endif
</div>
@endsection

@push('scripts')
<script>
document.querySelectorAll('.cf-donate [name=preset]').forEach(function (r) { r.addEventListener('change', function () { var a = document.getElementById('cf-amount'); if (a) a.value = r.value; }); });
</script>
@endpush
