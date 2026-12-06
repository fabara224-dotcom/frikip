@extends('layouts.web')

@section('title', __('Évaluation sur place').' – '.config('terrain.app_name'))
@section('description', __('Faites venir l’équipe d’évaluateurs FootProWorld dans votre club ou académie : tous vos joueurs évalués et notés dans l’application.'))

@section('content')
<div class="page gut fm ev">
  <p class="fm-crumb"><a href="{{ route('evaluations') }}">{{ __('Évaluations') }}</a> › {{ __('Sur place') }}</p>
  <header class="fm-head">
    <span class="fm-ico" aria-hidden="true"><x-ico name="stadium" /></span>
    <div>
      <h1>{{ __('Faites venir nos évaluateurs') }}</h1>
      <p>{{ __('Notre équipe se déplace dans votre club, votre académie ou votre ville, fait passer les tests à vos joueurs et les note dans l’application avec le niveau de preuve le plus élevé : « Évalué sur place ».') }}</p>
    </div>
  </header>

  <section class="ev-steps">
    <h2>{{ __('Comment ça se passe') }}</h2>
    <ol>
      <li><b>{{ __('Vous faites la demande') }}</b> {{ __('avec le nombre de joueurs et la période souhaitée.') }}</li>
      <li><b>{{ __('Nous envoyons un devis') }}</b> {{ __('pour le service. Le voyage et l’hébergement de l’équipe sont à la charge de la structure qui invite.') }}</li>
      <li><b>{{ __('Journée d’évaluation') }}</b> : {{ __('tests physiques et techniques chronométrés, observation en match, entretien.') }}</li>
      <li><b>{{ __('Résultats dans l’application') }}</b> : {{ __('chaque joueur reçoit son rapport et décide de le publier (accord parental pour les mineurs).') }}</li>
    </ol>
    <div class="ev-legend"><span class="ev-proof p-sur_place">{{ __('Évalué sur place') }}</span><span class="fm-small">{{ __('Le niveau de preuve le plus fiable pour les recruteurs.') }}</span></div>
    <p class="fm-small">{{ __('Vous payez le travail d’évaluation, jamais le résultat : les notes restent calculées avec la grille publique, même si elles sont basses.') }}</p>
  </section>

  <section class="fm-cta" id="demande">
    <h2>{{ __('Demander une mission') }}</h2>
    @if ($errors->any())<div class="msg err su-errors" role="alert"><b>{{ __('À corriger :') }}</b>@foreach ($errors->all() as $err)<div>• {{ $err }}</div>@endforeach</div>@endif
    <form method="POST" action="{{ route('missions.store') }}" class="ev-form ev-support">@csrf
      <label for="m-name">{{ __('Nom de la structure') }}</label>
      <input id="m-name" class="input" name="structure_name" required maxlength="160" value="{{ old('structure_name', $org->name ?? '') }}">
      <label for="m-type">{{ __('Type') }}</label>
      <select id="m-type" class="input" name="structure_type" required>
        @foreach (['club' => __('Club'), 'academie' => __('Académie'), 'federation' => __('Fédération / ligue'), 'autre' => __('Autre')] as $k => $l)
          <option value="{{ $k }}" @selected(old('structure_type', in_array($org->type ?? '', ['club', 'academie'], true) ? $org->type : 'club') === $k)>{{ $l }}</option>
        @endforeach
      </select>
      <label for="m-country">{{ __('Pays') }}</label>
      <input id="m-country" class="input" name="country" required maxlength="60" value="{{ old('country', $org->country ?? 'Guinée') }}">
      <label for="m-city">{{ __('Ville') }}</label>
      <input id="m-city" class="input" name="city" required maxlength="80" value="{{ old('city', $org->city ?? '') }}">
      <label for="m-players">{{ __('Nombre de joueurs à évaluer') }}</label>
      <input id="m-players" class="input" type="number" name="players" min="5" max="2000" required value="{{ old('players') }}">
      <label for="m-dates">{{ __('Période souhaitée') }}</label>
      <input id="m-dates" class="input" name="dates" maxlength="120" value="{{ old('dates') }}" placeholder="{{ __('ex. deuxième quinzaine de janvier') }}">
      <label for="m-contact">{{ __('Votre nom') }}</label>
      <input id="m-contact" class="input" name="contact_name" required maxlength="120" value="{{ old('contact_name', $me['name'] ?? '') }}">
      <label for="m-phone">{{ __('Téléphone / WhatsApp') }}</label>
      <input id="m-phone" class="input" type="tel" name="phone" required maxlength="30" value="{{ old('phone') }}">
      <label for="m-email">{{ __('E-mail (facultatif)') }}</label>
      <input id="m-email" class="input" type="email" name="email" maxlength="160" value="{{ old('email', $me['email'] ?? '') }}">
      <label for="m-needs">{{ __('Précisions (catégories d’âge, terrain disponible…)') }}</label>
      <textarea id="m-needs" class="input" name="needs" rows="3" maxlength="2000">{{ old('needs') }}</textarea>
      <button class="btn" type="submit">{{ __('Envoyer la demande') }}</button>
    </form>
  </section>
</div>
@endsection
