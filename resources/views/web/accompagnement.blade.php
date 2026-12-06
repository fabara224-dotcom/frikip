@extends('layouts.web')

@section('title', __('Accompagnement des clubs et académies').' – '.config('terrain.app_name'))
@section('description', __('Plan d’accompagnement et de coaching pour les clubs formateurs et les académies : diagnostic, plan d’action, coaching des éducateurs, réévaluation.'))

@section('content')
<div class="page gut fm ev">
  <header class="fm-head">
    <span class="fm-ico" aria-hidden="true"><x-ico name="handshake" /></span>
    <div>
      <h1>{{ __('Accompagnement des clubs formateurs et académies') }}</h1>
      <p>{{ __('Un plan d’action et un coaching pour mieux former vos joueurs, structurer votre club et progresser dans l’évaluation FootProWorld.') }}</p>
    </div>
  </header>

  <section class="ev-steps">
    <h2>{{ __('Comment ça se passe') }}</h2>
    <ol>
      <li><b>{{ __('Évaluer') }}</b> {{ __('votre structure avec la grille FootProWorld (encadrement, programme, infrastructures, sécurité, scolarité, gouvernance, joueurs formés).') }}</li>
      <li><b>{{ __('Planifier') }}</b> {{ __('3 à 5 priorités sur 6 mois, avec des objectifs mesurables.') }}</li>
      <li><b>{{ __('Accompagner') }}</b> {{ __('la direction et les éducateurs : coaching régulier, plans de séances, formations certifiantes, Coach IA.') }}</li>
      <li><b>{{ __('Mesurer') }}</b> {{ __('les progrès par une réévaluation, visible publiquement si vous le souhaitez.') }}</li>
    </ol>
    <p class="fm-small">{{ __('L’accompagnement aide à progresser, mais il n’achète pas la note : l’évaluation reste calculée avec la même grille que pour tous.') }}</p>
  </section>

  <div class="ev-formulas">
    @foreach ($formulas as $k => $f)
      <article class="ev-formula {{ $k === 'accompagnement' ? 'star' : '' }}">
        @if ($k === 'accompagnement')<span class="ev-tag">{{ __('Le plus choisi') }}</span>@endif
        <h3>{{ __($f[0]) }}</h3>
        <p class="ev-price">{{ number_format($f[1], 0, ',', ' ') }} GNF <small>{{ __($f[2]) }}</small></p>
        <ul class="fm-skills">@foreach ($f[3] as $item)<li><x-ico name="check" />{{ __($item) }}</li>@endforeach</ul>
        <a class="btn {{ $k === 'accompagnement' ? '' : 'ghost' }}" href="#demande" data-formula="{{ $k }}">{{ __('Choisir') }}</a>
      </article>
    @endforeach
    <article class="ev-formula">
      <h3>{{ __('Sur devis') }}</h3>
      <p class="ev-price">{{ __('Sur mesure') }}</p>
      <ul class="fm-skills"><li><x-ico name="check" />{{ __('Fédérations, ligues, réseaux d’académies') }}</li><li><x-ico name="check" />{{ __('Plusieurs structures ou un besoin précis') }}</li><li><x-ico name="check" />{{ __('Interventions sur place') }}</li></ul>
      <a class="btn ghost" href="#demande" data-formula="devis">{{ __('Demander un devis') }}</a>
    </article>
  </div>

  <section id="demande" class="fm-cta">
    <h2>{{ __('Votre demande') }}</h2>
    @if ($errors->any())<div class="msg err su-errors" role="alert"><b>{{ __('À corriger :') }}</b>@foreach ($errors->all() as $err)<div>• {{ $err }}</div>@endforeach</div>@endif
    <form method="POST" action="{{ route('support.store') }}" class="ev-form ev-support">@csrf
      <label for="s-formula">{{ __('Formule') }}</label>
      <select id="s-formula" class="input" name="formula" required>
        @foreach ($formulas as $k => $f)<option value="{{ $k }}" @selected(old('formula', 'accompagnement') === $k)>{{ __($f[0]) }} – {{ number_format($f[1], 0, ',', ' ') }} GNF</option>@endforeach
        <option value="devis" @selected(old('formula') === 'devis')>{{ __('Sur devis') }}</option>
      </select>
      <label for="s-name">{{ __('Nom de la structure') }}</label>
      <input id="s-name" class="input" name="structure_name" required maxlength="160" value="{{ old('structure_name', $org->name ?? '') }}">
      <label for="s-type">{{ __('Type') }}</label>
      <select id="s-type" class="input" name="structure_type" required>
        <option value="club" @selected(old('structure_type', ($org->type ?? '') === 'academie' ? 'academie' : 'club') === 'club')>{{ __('Club') }}</option>
        <option value="academie" @selected(old('structure_type', ($org->type ?? '') === 'academie' ? 'academie' : 'club') === 'academie')>{{ __('Académie') }}</option>
      </select>
      <label for="s-city">{{ __('Ville') }}</label>
      <input id="s-city" class="input" name="city" maxlength="80" value="{{ old('city', $org->city ?? '') }}">
      <label for="s-players">{{ __('Nombre de joueurs') }}</label>
      <input id="s-players" class="input" type="number" name="players" min="1" max="5000" value="{{ old('players') }}">
      <label for="s-contact">{{ __('Votre nom') }}</label>
      <input id="s-contact" class="input" name="contact_name" required maxlength="120" value="{{ old('contact_name', $me['name'] ?? '') }}">
      <label for="s-phone">{{ __('Téléphone / WhatsApp') }}</label>
      <input id="s-phone" class="input" type="tel" name="phone" required maxlength="30" value="{{ old('phone') }}">
      <label for="s-email">{{ __('E-mail (facultatif)') }}</label>
      <input id="s-email" class="input" type="email" name="email" maxlength="160" value="{{ old('email', $me['email'] ?? '') }}">
      <label for="s-needs">{{ __('Vos besoins et objectifs') }}</label>
      <textarea id="s-needs" class="input" name="needs" rows="4" required minlength="10" maxlength="2000">{{ old('needs') }}</textarea>
      <button class="btn" type="submit">{{ __('Envoyer la demande') }}</button>
      <p class="fm-small">{{ __('Sans engagement. L’équipe vous contacte sous 72 h pour confirmer le programme et le paiement.') }}</p>
    </form>
  </section>

  <p><a href="{{ route('evaluations.create', ($org->type ?? '') === 'academie' ? 'academie' : 'club') }}">{{ __('Commencer par une évaluation gratuite') }} →</a></p>
  <p><a href="{{ route('missions.form') }}">{{ __('Faire évaluer tous vos joueurs sur place par notre équipe') }} →</a></p>
</div>
@endsection

@push('scripts')
<script>
document.querySelectorAll('[data-formula]').forEach(function (a) { a.addEventListener('click', function () { var s = document.getElementById('s-formula'); if (s) s.value = a.dataset.formula; }); });
</script>
@endpush
