@extends('layouts.web')

@section('title', __('Proposer un projet de terrain').' – '.config('terrain.app_name'))

@section('content')
@php use App\Terrain\Growth\Funding as F; @endphp
<div class="page gut fm ev">
  <p class="fm-crumb"><a href="{{ route('funding') }}">{{ __('Collectes') }}</a> › {{ __('Proposer un projet') }}</p>
  <h1>{{ __('Proposer un projet de terrain') }}</h1>
  <p class="fm-lead">{{ __('Club, mairie, école ou association : présentez le terrain à rénover. L’équipe FootProWorld vérifie le projet (terrain, gestionnaire, devis) avant de l’ouvrir aux dons.') }}</p>

  @if ($errors->any())<div class="msg err su-errors" role="alert"><b>{{ __('À corriger :') }}</b>@foreach ($errors->all() as $err)<div>• {{ $err }}</div>@endforeach</div>@endif
  <form method="POST" action="{{ route('funding.propose.store') }}" class="ev-form ev-support">@csrf
    <label for="p-kind">{{ __('Type de projet') }}</label>
    <select id="p-kind" class="input" name="kind" required>@foreach (F::KINDS as $k => $l)<option value="{{ $k }}" @selected(old('kind') === $k)>{{ __($l) }}</option>@endforeach</select>
    <label for="p-site">{{ __('Nom du terrain ou du quartier') }}</label>
    <input id="p-site" class="input" name="site_name" required maxlength="160" value="{{ old('site_name') }}">
    <label for="p-country">{{ __('Pays') }}</label>
    <input id="p-country" class="input" name="country" required maxlength="60" value="{{ old('country', 'Guinée') }}">
    <label for="p-city">{{ __('Ville') }}</label>
    <input id="p-city" class="input" name="city" required maxlength="100" value="{{ old('city') }}">
    <label for="p-owner">{{ __('Propriétaire ou gestionnaire du terrain') }}</label>
    <input id="p-owner" class="input" name="owner" required maxlength="160" value="{{ old('owner') }}" placeholder="{{ __('ex. Mairie de Ratoma, AS Kaloum…') }}">
    <label for="p-youths">{{ __('Nombre de jeunes qui utiliseraient le terrain') }}</label>
    <input id="p-youths" class="input" type="number" name="youths" min="1" max="100000" value="{{ old('youths') }}">
    <label for="p-desc">{{ __('Description : état actuel, besoins, coût estimé si vous le connaissez') }}</label>
    <textarea id="p-desc" class="input" name="description" rows="5" required minlength="30" maxlength="3000">{{ old('description') }}</textarea>
    <label for="p-contact">{{ __('Votre nom') }}</label>
    <input id="p-contact" class="input" name="contact_name" required maxlength="120" value="{{ old('contact_name', $me['name'] ?? '') }}">
    <label for="p-phone">{{ __('Téléphone / WhatsApp') }}</label>
    <input id="p-phone" class="input" type="tel" name="phone" required maxlength="30" value="{{ old('phone') }}">
    <label for="p-email">{{ __('E-mail (facultatif)') }}</label>
    <input id="p-email" class="input" type="email" name="email" maxlength="160" value="{{ old('email', $me['email'] ?? '') }}">
    <button class="btn" type="submit">{{ __('Envoyer la proposition') }}</button>
    <p class="fm-small">{{ __('Aucun projet n’est mis en ligne sans vérification. Ne versez jamais d’argent à une personne qui se présente au nom de FootProWorld en dehors du site.') }}</p>
  </form>
</div>
@endsection
