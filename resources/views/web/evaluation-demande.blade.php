@extends('layouts.web')

@section('title', __('Demander une évaluation').' – '.config('terrain.app_name'))

@section('content')
@php use App\Terrain\Growth\EvaluationGrid as G; $minor = $type === 'joueur' && $age !== null && $age < 18; @endphp
<div class="page gut fm ev">
  <p class="fm-crumb"><a href="{{ route('evaluations', ['type' => $type]) }}">{{ __('Évaluations') }}</a> › {{ __(G::TYPES[$type]) }}</p>
  <h1>{{ __('Évaluation FootProWorld') }} – {{ __(G::TYPES[$type]) }}</h1>

  @if ($problem === 'no_athlete')
    <div class="fm-box"><b>{{ __('Il faut un profil de joueur pour être évalué.') }}</b>
      <a class="btn" href="{{ route('register') }}">{{ __('Créer mon profil de joueur') }}</a></div>
  @elseif ($problem === 'no_org')
    <div class="fm-box"><b>{{ __('Créez d’abord la page de votre structure sur FootProWorld.') }}</b>
      <a class="btn" href="{{ route('clubs.edit') }}">{{ __('Créer la page de mon club / académie') }}</a></div>
  @elseif ($problem && str_starts_with($problem, 'wrong_type:'))
    <div class="fm-box"><b>{{ __('Votre structure « :n » est enregistrée comme :t.', ['n' => $subjectName, 't' => substr($problem, 11)]) }}</b>
      @if (in_array(substr($problem, 11), ['club', 'academie'], true))<a class="btn" href="{{ route('evaluations.create', substr($problem, 11)) }}">{{ __('Faire l’évaluation correspondante') }}</a>@endif</div>
  @elseif ($wait > 0)
    <div class="fm-box"><b>{{ __('Une évaluation a déjà été faite il y a moins de :d jours.', ['d' => G::COOLDOWN_DAYS]) }}</b>
      <span>{{ __('Nouvelle évaluation possible dans :w jour(s). Profitez-en pour rassembler des preuves.', ['w' => $wait]) }}</span>
      <a class="btn" href="{{ route('evaluations.show', $last->code) }}">{{ __('Voir la dernière évaluation') }}</a></div>
  @else
    <p class="fm-lead">{{ __('Profil évalué :') }} <b>{{ $subjectName }}</b>. {{ __('Réponds honnêtement : chaque critère est plafonné selon les preuves, et les incohérences font perdre des points.') }}
      <a href="{{ route('evaluations.method') }}">{{ __('Voir la méthode') }}</a></p>

    <div class="ev-legend">
      <span class="ev-proof p-declare">{{ __('Déclaré') }} ≤ 50</span>
      <span class="ev-proof p-justifie">{{ __('Justifié') }} ≤ 80</span>
      <span class="ev-proof p-verifie">{{ __('Vérifié') }} ≤ 100</span>
    </div>

    @if ($errors->any())
      <div class="msg err su-errors" role="alert"><b>{{ __('À corriger :') }}</b>@foreach ($errors->all() as $err)<div>• {{ $err }}</div>@endforeach</div>
    @endif

    <form method="POST" action="{{ route('evaluations.store', $type) }}" enctype="multipart/form-data" class="ev-form" id="ev-form">@csrf
      @foreach ($grid as $ck => $c)
        <fieldset class="ev-crit">
          <legend>{{ $c['label'] }} <small>{{ $c['weight'] }} %</small></legend>
          <p class="fm-small">{{ $c['about'] }}</p>
          @foreach ($c['questions'] as $qk => $q)
            <div class="ev-q">
              <label for="q-{{ $qk }}">{{ $q[0] }}</label>
              @if ($q[1] === 'number')
                <input id="q-{{ $qk }}" class="input" type="number" inputmode="decimal" name="a[{{ $qk }}]" value="{{ old('a.'.$qk) }}" min="{{ $q[2][0] }}" max="{{ $q[2][1] }}" step="{{ $q[2][2] }}">
              @elseif ($q[1] === 'select')
                <select id="q-{{ $qk }}" class="input" name="a[{{ $qk }}]"><option value="">{{ __('Choisir…') }}</option>
                  @foreach ($q[2] as $ok => $ol)<option value="{{ $ok }}" @selected(old('a.'.$qk) === $ok)>{{ $ol }}</option>@endforeach</select>
              @elseif ($q[1] === 'bool')
                <select id="q-{{ $qk }}" class="input" name="a[{{ $qk }}]"><option value="">{{ __('Choisir…') }}</option>
                  <option value="1" @selected(old('a.'.$qk) === '1')>{{ __('Oui') }}</option><option value="0" @selected(old('a.'.$qk) === '0')>{{ __('Non') }}</option></select>
              @else
                <textarea id="q-{{ $qk }}" class="input" name="a[{{ $qk }}]" rows="2" maxlength="{{ $q[2][1] ?? 300 }}">{{ old('a.'.$qk) }}</textarea>
              @endif
              @if ($q[3])<small class="fm-small">{{ $q[3] }}</small>@endif
            </div>
          @endforeach
          @php $auto = ['joueur' => ['videos' => 'Calculé à partir des vidéos publiées sur ton profil FootProWorld.', 'formation' => 'Tes certificats FootProWorld sont comptés automatiquement.'], 'club' => ['resultats' => 'Les joueurs inscrits sur FootProWorld avec le nom de votre club sont comptés automatiquement.'], 'academie' => ['resultats' => 'Les joueurs inscrits sur FootProWorld avec le nom de votre académie sont comptés automatiquement.']][$type][$ck] ?? null; @endphp
          @if ($auto)<p class="ev-auto"><x-ico name="check" /> {{ __($auto) }}</p>@endif
          @unless ($type === 'joueur' && in_array($ck, ['videos'], true))
            <div class="ev-proofs">
              <span class="ev-proofs-t">{{ __('Preuves (facultatif, mais nécessaires pour dépasser 50)') }}</span>
              <label class="ev-file"><input type="file" name="photos[{{ $ck }}][]" accept="image/jpeg,image/png,image/webp" multiple> <span>{{ __('Ajouter jusqu’à 3 photos') }}</span></label>
              <input class="input" type="url" name="links[{{ $ck }}]" value="{{ old('links.'.$ck) }}" placeholder="{{ __('ou un lien vidéo (FootProWorld, YouTube…)') }}">
            </div>
          @endunless
        </fieldset>
      @endforeach

      <fieldset class="ev-crit">
        <legend>{{ __('Publication') }}</legend>
        <label class="check"><input type="checkbox" name="public" value="1" @checked(old('public', $type !== 'joueur' ? '1' : null)) id="ev-public">
          <span>{{ __('Rendre l’évaluation publique (visible par les clubs, recruteurs et visiteurs). Les photos de preuve ne sont jamais publiées.') }}</span></label>
        @if ($minor)
          <div class="ev-guardian">
            <p class="fm-small">{{ __('Tu as moins de 18 ans : pour publier, un parent doit donner son accord.') }}</p>
            <label for="guardian_name">{{ __('Nom du parent ou tuteur') }}</label>
            <input id="guardian_name" class="input" name="guardian_name" value="{{ old('guardian_name') }}" maxlength="120">
            <label class="check"><input type="checkbox" name="guardian_ok" value="1" @checked(old('guardian_ok'))><span>{{ __('Je suis le parent ou tuteur et j’accepte la publication de cette évaluation.') }}</span></label>
          </div>
        @endif
        <label class="check"><input type="checkbox" name="honest" value="1" required @checked(old('honest'))>
          <span>{{ __('Je certifie que mes réponses sont exactes. Je sais qu’une fraude prouvée entraîne le retrait public de l’évaluation.') }}</span></label>
      </fieldset>

      <button class="btn" type="submit" id="ev-submit">{{ __('Lancer l’évaluation') }}</button>
      <p class="fm-small">{{ __('L’analyse prend environ une minute.') }}</p>
    </form>
  @endif
</div>
@endsection

@push('scripts')
<script>
(function () {
  var f = document.getElementById('ev-form'); if (!f) return;
  f.addEventListener('submit', function () { var b = document.getElementById('ev-submit'); b.disabled = true; b.textContent = @json(__('Analyse en cours… ne ferme pas la page')); });
  f.querySelectorAll('input[type=file]').forEach(function (i) { i.addEventListener('change', function () {
    if (i.files.length > 3) { alert(@json(__('3 photos maximum par critère.'))); i.value = ''; return; }
    i.nextElementSibling.textContent = i.files.length ? i.files.length + ' ' + @json(__('photo(s) choisie(s)')) : @json(__('Ajouter jusqu’à 3 photos'));
  }); });
})();
</script>
@endpush
