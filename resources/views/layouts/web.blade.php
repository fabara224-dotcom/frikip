{{-- Mise en page de l'application web : barre du haut, onglets en bas sur téléphone. --}}
@php
    $app = config('terrain.app_name');
    $isRecruiter = ($me['role'] ?? null) === 'recruiter';
    $isFan = ($me['role'] ?? null) === 'fan';
    // Même barre que l'application (/app) : Accueil, Explorer, [+], Matchs, Messages, Profil
    $appUrl = fn ($screen) => route('app.v2').'#'.$screen;
    $tabs = [
        ['accueil', __('Accueil'), 'home', '', $appUrl('accueil')],
        ['explorer', __('Explorer'), 'search', '', $appUrl('explorer')],
        ['publier', __('Publier'), 'plus', 'pub', $me ? (($me['role'] ?? null) === 'athlete' ? $appUrl('publier') : route('create')) : route('register')],
        ['reels', __('Reels'), 'reels', '', $appUrl('reels')],
        ['matchs', __('Matchs'), 'ball', '', $appUrl('matchs')],
        ['profil', $me ? __('Profil') : __('Connexion'), 'user', '', $me ? $appUrl('profil') : route('login')],
    ];
    $more = [
        ['live', __('Matchs en direct'), 'live'], ['matches', __('Matchs et scores'), 'score'], ['posts', __('Actu'), 'news'], ['pages', __('Pages à suivre'), 'megaphone'], ['abroad', __('Internationaux'), 'star'], ['challenges', __('Défis'), 'trophy'], ['coaching', __('Coaching'), 'coach'], ['coach.ia', __('Coach IA'), 'whistle'], ['formations', __('Formations'), 'grad'], ['evaluations', __('Évaluations'), 'star'], ['support', __('Accompagnement clubs'), 'handshake'], ['funding', __('Collectes terrains'), 'gift'], ['rankings', __('Meilleurs joueurs'), 'star'], ['events', __('Détections'), 'calendar'],
        ['clubs', __('Clubs et académies'), 'stadium'], ['stories', __('Ils ont été recrutés'), 'party'],
    ];
    if ($me) {
        $more[] = ['referral', __('Inviter mes amis'), 'gift'];
        $more[] = ['notifications', __('Notifications'), 'bell'];
        $more[] = ['videos.saved', __('Vidéos enregistrées'), 'star'];
        if ($isRecruiter) {
            $more[] = ['alerts', __('Mes alertes'), 'megaphone'];
            $more[] = ['shortlists', __('Mes listes de joueurs'), 'star'];
            $more[] = ['contacts', __('Historique de mes contacts'), 'doc'];
            $more[] = ['clubs.edit', __('Ma page club'), 'tag'];
        } elseif (! $isFan) {
            $more[] = ['stats', __('Mes statistiques'), 'stats'];
        }
        if (! $isFan) {
            $more[] = ['verification', __('Vérifier mon compte'), 'check'];
        }
        if ($realAccounts ?? false) {
            $more[] = ['profile.edit', __('Modifier mon profil'), 'pencil'];
        }
        $more[] = ['offers', $isRecruiter ? __('Mes offres') : __('Offres'), 'tag'];
        $more[] = ['coaching.follow', __('Mon coaching'), 'coach'];
        $more[] = ['payments.history', __('Mes paiements'), 'receipt'];
        $more[] = ['premium', __('FootProWorld sans pub'), 'ad', ['product' => 'sans_pub']];
    }
    $more[] = ['video.services', __('Montage vidéo'), 'film'];
    $more[] = ['structure.offer', __('Offre Structure Pro'), 'stadium'];
    $more[] = ['partners', __('Devenir partenaire'), 'handshake'];
    $more[] = ['audio-help', __('Aide audio'), 'sound'];
    $icons = [
        'home' => '<path class="fillable" d="M3 10.4 12 3l9 7.4V21h-6.2v-6.6H9.2V21H3z"/>',
        'reels' => '<rect x="3" y="3" width="18" height="18" rx="5"/><path d="M3 8.5h18M9.2 3l3 5.5M15.2 3l3 5.5"/><path d="M10.2 12.2v5.6l4.8-2.8z"/>',
        'heart' => '<path d="M16.8 3.5c-1.9 0-3.6 1-4.8 2.7-1.2-1.7-2.9-2.7-4.8-2.7C4.3 3.5 2 5.9 2 8.9c0 5.9 8.6 11.1 10 11.6 1.4-.5 10-5.7 10-11.6 0-3-2.3-5.4-5.2-5.4z"/>',
        'messenger' => '<path d="M12 2.8c-5.2 0-9.2 3.8-9.2 8.8 0 2.7 1.1 5 3 6.6V21l2.8-1.5c1 .3 2.2.5 3.4.5 5.2 0 9.2-3.8 9.2-8.8S17.2 2.8 12 2.8z"/><path d="m7 14 3.5-3.8 2.3 2L17 8.3l-3.5 3.8-2.3-2z"/>',
        'score' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M12 5v14M7 10v4M15.5 10h2v4h-2z"/>',
        'search' => '<circle cx="10.5" cy="10.5" r="7.5"/><path d="M16.2 16.2 21 21"/>',
        'plus' => '<rect x="3" y="3" width="18" height="18" rx="5"/><path d="M12 7.5v9M7.5 12h9"/>',
        'work' => '<rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2M3 13h18"/>',
        'user' => '<circle cx="12" cy="12" r="9.5"/><circle cx="12" cy="10" r="3.2"/><path d="M6.4 18.4c1.3-2.2 3.3-3.3 5.6-3.3s4.3 1.1 5.6 3.3"/>',
        'msg' => '<path d="M4 5h16v11H8l-4 4z"/>',
        'bell' => '<path d="M6 16V11a6 6 0 0 1 12 0v5l2 2H4z"/><path d="M10 20a2 2 0 0 0 4 0"/>',
        'trophy' => '<path d="M7 4h10v5a5 5 0 0 1-10 0z"/><path d="M7 6H4a3 3 0 0 0 3 4M17 6h3a3 3 0 0 1-3 4M12 14v4M8 21h8"/>',
        'compass' => '<circle cx="12" cy="12" r="9"/><path d="M15.5 8.5l-2 5-5 2 2-5z"/>',
        'star' => '<path d="M12 3.5l2.6 5.3 5.9.9-4.3 4.1 1 5.8-5.2-2.7-5.2 2.7 1-5.8-4.3-4.1 5.9-.9z"/>',
        'coach' => '<circle cx="9" cy="7" r="3.2"/><path d="M3 21c.5-4 2.8-6.3 6-6.3 1.5 0 2.9.5 4 1.5"/><path d="m14.5 14.5 2.2 2.2 4.3-4.7"/>',
        'ball' => '<circle cx="12" cy="12" r="9"/><path d="M12 7l4 3-1.5 5h-5L8 10z"/><path d="M12 3v4M16 10l4.5-1.5M14.5 15l2.5 4M9.5 15L7 19M8 10L3.5 8.5"/>',
    ];
    $current = request()->route()?->getName();
    // Onglet allumé : Explorer pour les pages qu'il ouvre, Matchs pour les matchs et les directs, Profil pour le reste du compte
    $tabOn = function (string $tab) use ($current) {
        $c = (string) $current;
        return match ($tab) {
            'accueil' => in_array($c, ['feed', 'app.v2'], true),
            'explorer' => (bool) preg_match('/^(explore|pages|abroad|challenges|coaching|coach\.ia|formations|certificates|evaluations|support|missions|funding|evaluator|rankings|events|clubs|actors|discover|stories|offers|search|compare|athletes)/', $c),
            'matchs' => (bool) preg_match('/^(matches|live|watch)/', $c),
            'messages' => str_starts_with($c, 'messages') || str_starts_with($c, 'calls'),
            'publier' => in_array($c, ['publish', 'create'], true) || str_starts_with($c, 'live.go') || str_starts_with($c, 'live.studio'),
            'profil' => (bool) preg_match('/^(me|profile|settings|stats|verification|payments|premium|notifications|referral|blocks|shortlists|alerts|contacts|videos\.saved|coaching\.follow)/', $c),
            default => false,
        };
    };
    $active = fn ($name) => $current === $name || ($name === 'matches' && str_starts_with((string) $current, 'matches')) || ($name === 'search' && $current === 'compare')
        || ($name === 'challenges' && str_starts_with((string) $current, 'challenges')) || ($name === 'coaching' && str_starts_with((string) $current, 'coaching'))
        // Explorer reste allumé sur toutes les pages qu'il ouvre
        || ($name === 'explore' && preg_match('/^(matches|pages|abroad|challenges|coaching|coach\.ia|formations|certificates|evaluations|support|missions|funding|evaluator|live|rankings|events|clubs|actors|discover|stories|offers|search|compare|athletes)/', (string) $current))
        || ($name === 'messages' && str_starts_with((string) $current, 'messages'))
        || ($name === 'publish' && in_array($current, ['publish', 'create'], true));
@endphp
<!doctype html>
<html lang="{{ app()->getLocale() }}" data-theme="light">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>@yield('title', $app)</title>
@stack('meta')
<meta name="description" content="@yield('description', $app.' : compilations vidéo de sportifs, recrutement et scores en direct.')">
<link rel="preload" href="{{ asset('fonts/archivo-var.woff') }}" as="font" type="font/woff" crossorigin>
<link rel="stylesheet" href="{{ asset('css/terrain.css') }}">
<link rel="stylesheet" href="{{ asset('css/web.css') }}">
<link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
<meta name="theme-color" content="#FFFFFF">
<link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
<link rel="icon" href="{{ asset('icons/favicon-32.png') }}" type="image/png" sizes="32x32">
<link rel="apple-touch-icon" href="{{ asset('icons/apple-touch-icon.png') }}">
<meta name="apple-mobile-web-app-capable" content="yes">
<link rel="stylesheet" href="{{ asset('css/frikip.css') }}?v=2">
<link rel="stylesheet" href="{{ asset('css/frikip-plus.css') }}?v=3">
<link rel="stylesheet" href="{{ asset('css/frikip-pro.css') }}?v=1">
{{-- Design FootProWorld (noir, vert vif, blanc) : le même que l'application /app --}}
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Jost:wght@700;800&family=Nunito:wght@400;500;600;700;800;900&display=swap">
<link rel="stylesheet" href="{{ asset('css/frikip-v5.css') }}?v={{ @filemtime(public_path('css/frikip-v5.css')) }}">
</head>
<body class="webapp @yield('body-class') {{ $lite ? 'lite' : '' }} {{ \App\Terrain\InApp::active() ? 'in-app in-app-'.\App\Terrain\InApp::platform() : '' }}">
<header class="apptop">
  <div class="apptop-in gut">
    <a class="brand" href="{{ route('app.v2') }}" aria-label="{{ $app }}"><span><b class="ig-logo" role="img" aria-label="{{ $app }}"><span aria-hidden="true">F<svg class="lb" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10.4" fill="#fff" stroke="currentColor" stroke-width="2.2"/><path d="M12 7.4l4.4 3.2-1.7 5.1H9.3l-1.7-5.1z" fill="currentColor"/><path d="M12 7.4V2.4M16.4 10.6l4.8-1.7M14.7 15.7l2.9 4.3M9.3 15.7l-2.9 4.3M7.6 10.6 2.8 8.9" stroke="currentColor" stroke-width="1.7" fill="none" stroke-linecap="round"/></svg><svg class="lb" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10.4" fill="#fff" stroke="currentColor" stroke-width="2.2"/><path d="M12 7.4l4.4 3.2-1.7 5.1H9.3l-1.7-5.1z" fill="currentColor"/><path d="M12 7.4V2.4M16.4 10.6l4.8-1.7M14.7 15.7l2.9 4.3M9.3 15.7l-2.9 4.3M7.6 10.6 2.8 8.9" stroke="currentColor" stroke-width="1.7" fill="none" stroke-linecap="round"/></svg>tPr<svg class="lb" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10.4" fill="#fff" stroke="currentColor" stroke-width="2.2"/><path d="M12 7.4l4.4 3.2-1.7 5.1H9.3l-1.7-5.1z" fill="currentColor"/><path d="M12 7.4V2.4M16.4 10.6l4.8-1.7M14.7 15.7l2.9 4.3M9.3 15.7l-2.9 4.3M7.6 10.6 2.8 8.9" stroke="currentColor" stroke-width="1.7" fill="none" stroke-linecap="round"/></svg>W<svg class="lb" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10.4" fill="#fff" stroke="currentColor" stroke-width="2.2"/><path d="M12 7.4l4.4 3.2-1.7 5.1H9.3l-1.7-5.1z" fill="currentColor"/><path d="M12 7.4V2.4M16.4 10.6l4.8-1.7M14.7 15.7l2.9 4.3M9.3 15.7l-2.9 4.3M7.6 10.6 2.8 8.9" stroke="currentColor" stroke-width="1.7" fill="none" stroke-linecap="round"/></svg>rld</span></b></span></a>
    <nav class="appnav" aria-label="Application">
      @foreach ($tabs as $t)
        @continue(($t[3] ?? '') === 'pub')
        <a href="{{ $t[4] }}" @if ($tabOn($t[0])) aria-current="page" @endif>{{ $t[1] }}</a>
      @endforeach
    </nav>
    <div class="apptop-actions">
      <details class="moremenu">
        <summary class="iconbtn" aria-label="{{ __('Plus') }}" title="{{ __('Plus') }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 6h16M4 12h16M4 18h16"/></svg></summary>
        <nav class="card" aria-label="{{ __('Plus') }}">
          @foreach ($more as $item)
            <a href="{{ route($item[0], $item[3] ?? []) }}"><x-ico :name="$item[2]" />{{ $item[1] }}</a>
          @endforeach
          <a href="{{ rtrim(config('terrain.shop_url'), '/') }}/?utm_source=frikip&utm_medium=menu" target="_blank" rel="noopener"><x-ico name="tag" />{{ __('Boutique :shop (impression, maillots)', ['shop' => config('terrain.shop_name', 'Fabara')]) }}</a>
          <label class="countrysel"><x-ico name="stadium" /><span>{{ __('Pays') }}</span>
            <select aria-label="{{ __('Pays') }}" onchange="location.href=@js(url('/pays')) + '/' + encodeURIComponent(this.value)">
              @foreach (\App\Terrain\Region::names() as $c)<option value="{{ $c }}" @selected(\App\Terrain\Region::viewer() === $c)>{{ \App\Terrain\DataLang::t($c) }}</option>@endforeach
            </select></label>
          <div class="langs">
            @foreach (config('terrain.locales') as $code => $label)
              <a href="{{ route('locale', $code) }}" @if (app()->getLocale() === $code) aria-current="true" @endif>{{ $label }}</a>
            @endforeach
          </div>
          <label class="check litetoggle"><input type="checkbox" id="lite-toggle" @checked($lite)> {{ __('Économie de données (3G)') }}</label>
        </nav>
      </details>
      @if ($me)
        <a class="iconbtn msgbtn" href="{{ route('notifications') }}" aria-label="{{ __('Notifications') }}" title="{{ __('Notifications') }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">{!! $icons['heart'] !!}</svg><span class="badge" id="bell-badge" @unless ($bell ?? 0) hidden @endunless>{{ $bell ?? 0 }}</span></a>
        <a class="iconbtn msgbtn" href="{{ route('messages') }}" aria-label="Messages{{ ($unread ?? 0) ? ' ('.$unread.' non lus)' : '' }}" title="Messages"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">{!! $icons['messenger'] !!}</svg><span class="badge" id="unread-badge" @unless ($unread ?? 0) hidden @endunless>{{ $unread ?? 0 }}</span></a>
        <span class="rolechip">{{ \App\Terrain\Roles::labelFor($me) }}@if ($demo) · démo @endif</span>
      @else
        <a class="btn sm" href="{{ route('phone.login') }}">{{ __('Créer un compte') }}</a>
      @endif
    </div>
  </div>
</header>

@if (session('status'))
  <div class="flash gut" role="status"><span>{{ session('status') }}</span></div>
@endif

<main class="appmain @yield('main-class')">
@yield('content')
</main>

@unless (View::hasSection('fullbleed'))
<footer class="appfoot gut">
  <a href="{{ route('home') }}">{{ __('Accueil') }}</a>
  <a href="{{ route('stories') }}">{{ __('Ils ont été recrutés') }}</a>
  <a href="{{ route('partners') }}">{{ __('Partenaires') }}</a>
  <a href="{{ route('privacy') }}">{{ __('Confidentialité') }}</a>
  <a href="{{ route('terms') }}">{{ __('Conditions') }}</a>
  <a href="{{ route('child-safety') }}">{{ __('Sécurité des enfants') }}</a>
  <a href="{{ route('support') }}">{{ __('Aide') }}</a>
  <a href="{{ route('audio-help') }}">{{ __('Aide audio') }}</a>
  <span class="footcontact"><a href="mailto:{{ config('terrain.email') }}">{{ config('terrain.email') }}</a> · <x-phones /></span>
  @foreach (config('terrain.locales') as $code => $label)<a href="{{ route('locale', $code) }}" @if (app()->getLocale() === $code) aria-current="true" @endif>{{ strtoupper($code) }}</a>@endforeach
  @if ($demo)<span>{{ __('Mode démo : données d\'exemple') }}</span>@endif
</footer>
@endunless

<nav class="tabbar v5tabs" aria-label="Onglets">
  @foreach ($tabs as $t)
    @php
      [$name, $label, $icon, $kind, $href] = $t;
    @endphp
    @if ($kind === 'pub')
      <a href="{{ $href }}" class="v5plus" aria-label="{{ $label }}" @if ($tabOn($name)) aria-current="page" @endif><span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $icons['plus'] !!}</svg></span></a>
    @else
      <a href="{{ $href }}" aria-label="{{ $label }}" title="{{ $label }}" @if ($tabOn($name)) aria-current="page" @endif>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">{!! $icons[$icon] !!}</svg><span class="sr-only">{{ $label }}</span>
        @if ($kind === 'msgs' && ($unread ?? 0))<span class="tbadge">{{ $unread }}</span>@endif
      </a>
    @endif
  @endforeach
</nav>

<script>
  window.Terrain = {
    csrf: document.querySelector('meta[name="csrf-token"]').content,
    loggedIn: {{ $me ? 'true' : 'false' }},
    loginUrl: @json(route('login')),
    post: function (url, body) {
      return fetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': window.Terrain.csrf },
        body: JSON.stringify(body || {})
      }).then(function (r) {
        if (r.status === 401) { location.href = window.Terrain.loginUrl; throw new Error('login'); }
        if (!r.ok) throw new Error('http ' + r.status);
        return r.json();
      });
    },
    lite: {{ $lite ? 'true' : 'false' }},
    pushKey: @json(\App\Terrain\Growth\WebPush::configured() ? config('terrain.push.public_key') : null),
    pushUrl: @json($me ? route('push.subscribe') : null),
    toast: function (text) {
      var d = document.createElement('div'); d.className = 'toast'; d.setAttribute('role', 'status'); d.textContent = text;
      document.body.appendChild(d); setTimeout(function () { d.remove(); }, 2200);
    }
  };
</script>
<script>
// Économie de données : coché à la main, ou proposé automatiquement sur une connexion lente (2G/3G, mode « économiseur »)
(function () {
  var t = document.getElementById('lite-toggle');
  function set(on) { location.href = @json(route('lite', '__ON__')).replace('__ON__', on ? '1' : '0'); }
  if (t) t.addEventListener('change', function () { set(t.checked); });
  var c = navigator.connection;
  var asked = false; try { asked = localStorage.getItem('terrain_lite_asked') === '1'; localStorage.setItem('terrain_lite_asked', '1'); } catch (e) {}
  if (!window.Terrain.lite && !asked && c && (c.saveData || /2g|3g/.test(c.effectiveType || ''))) {
    var d = document.createElement('div'); d.className = 'toast'; d.style.pointerEvents = 'auto';
    d.innerHTML = 'Connexion lente détectée. <button type="button" class="linkbtn" style="color:#fff;text-decoration:underline">Activer l\'économie de données</button>';
    d.querySelector('button').onclick = function () { set(true); };
    document.body.appendChild(d); setTimeout(function () { d.remove(); }, 9000);
  }
})();
</script>
@if ($me && ! request()->routeIs('calls.show'))
<div class="ringing" id="ringing" hidden role="alertdialog" aria-label="Appel entrant">
  <div class="ringcard">
    <div class="ringpulse"></div>
    <b id="ring-name"></b><span id="ring-kind" class="meta"></span>
    <div class="row" style="gap:14px;justify-content:center;margin-top:14px">
      <button class="cbtn red" type="button" id="ring-decline">Refuser</button>
      <a class="cbtn green" id="ring-accept" href="#">Répondre</a>
    </div>
  </div>
</div>
<script>
// Appel entrant et messages non lus, vérifiés toutes les 4 s sur toutes les pages
(function () {
  var box = document.getElementById('ringing'), badge = document.getElementById('unread-badge'), current = null;
  var incomingUrl = @json(route('calls.incoming')), statusUrl = @json(route('calls.status', '__ID__'));
  var lastNotif = -1, ringTimer = null, audio = null;
  // Petits sons sans fichier : « ding » pour un message, sonnerie pour un appel (après un premier toucher sur la page)
  function beep(freqs, len) {
    try {
      audio = audio || new (window.AudioContext || window.webkitAudioContext)();
      freqs.forEach(function (f, i) {
        var o = audio.createOscillator(), g = audio.createGain(), t = audio.currentTime + i * len;
        o.frequency.value = f; o.type = 'sine'; g.gain.setValueAtTime(0.0001, t); g.gain.exponentialRampToValueAtTime(0.25, t + 0.02);
        g.gain.exponentialRampToValueAtTime(0.0001, t + len); o.connect(g); g.connect(audio.destination); o.start(t); o.stop(t + len);
      });
    } catch (e) {}
  }
  function ring(on) {
    clearInterval(ringTimer); ringTimer = null;
    if (on) { beep([660, 880], 0.35); ringTimer = setInterval(function () { beep([660, 880], 0.35); }, 2200); }
  }
  function alertBox(n) {
    var a = document.createElement('a'); a.className = 'ntoast'; a.href = n.url || @json(route('notifications')); a.setAttribute('role', 'alert');
    var ico = { message: '💬', comment: '💭', offer: '📩', call_missed: '📞', payment: '✅', star: 'star' }[n.type] || 'bell';
    a.innerHTML = '<i></i><span><b></b><small></small></span>';
    a.querySelector('i').textContent = ico; a.querySelector('b').textContent = n.title; a.querySelector('small').textContent = n.body || '';
    document.body.appendChild(a); setTimeout(function () { a.classList.add('out'); setTimeout(function () { a.remove(); }, 400); }, 6000);
    beep([880, 1320], 0.12);
    if (navigator.vibrate) navigator.vibrate(80);
  }
  function check() {
    if (document.hidden) return;
    fetch(incomingUrl + '?apres=' + lastNotif, { headers: { Accept: 'application/json' } }).then(function (r) { return r.ok ? r.json() : null; }).then(function (d) {
      if (!d) return;
      // nouvelle notification depuis la dernière vérification (pas pour l'appel : il a sa propre fenêtre)
      if (d.notif && d.notif.type !== 'call' && !(d.notif.type === 'message' && location.pathname.indexOf(new URL(d.notif.url || '/', location.href).pathname) === 0)) alertBox(d.notif);
      if (d.notif_max != null) lastNotif = Math.max(lastNotif, d.notif_max);
      if (badge) { badge.hidden = !d.unread; badge.textContent = d.unread; }
      var bell = document.getElementById('bell-badge'); if (bell && d.bell != null) { bell.hidden = !d.bell; bell.textContent = d.bell; }
      document.dispatchEvent(new CustomEvent('terrain:unread', { detail: d.unread }));
      if (d.call && (!current || current !== d.call.id)) {
        current = d.call.id;
        document.getElementById('ring-name').textContent = d.call.partner.name;
        document.getElementById('ring-kind').textContent = d.call.kind === 'video' ? 'Appel vidéo entrant…' : 'Appel vocal entrant…';
        document.getElementById('ring-accept').href = d.url; box.hidden = false;
        if (navigator.vibrate) navigator.vibrate([400, 200, 400]);
        ring(true);
      } else if (!d.call && current) { current = null; box.hidden = true; ring(false); }
    }).catch(function () {});
  }
  document.getElementById('ring-decline').onclick = function () {
    if (current) Terrain.post(statusUrl.replace('__ID__', current), { status: 'declined' }).catch(function () {});
    box.hidden = true; ring(false);
  };
  document.getElementById('ring-accept').addEventListener('click', function () { ring(false); });
  document.addEventListener('visibilitychange', function () { if (!document.hidden) check(); });
  setInterval(check, 4000); setTimeout(check, 800);
})();
</script>
<div class="pushbar" id="pushbar" hidden>
  <span>🔔 {{ __('Sois prévenu des messages et des appels, même quand le site est fermé.') }}</span>
  <button class="btn sm" type="button" id="push-on">{{ __('Activer') }}</button>
  <button class="linkbtn" type="button" id="push-later" aria-label="{{ __('Plus tard') }}">{{ __('Plus tard') }}</button>
</div>
<script>
// Notifications sur le téléphone (Web Push) : enregistrement du service worker et abonnement de l'appareil
(function () {
  var T = window.Terrain;
  if (!('serviceWorker' in navigator)) return;
  navigator.serviceWorker.register(@json(asset('sw.js'))).catch(function () {});
  if (!T.pushKey || !('PushManager' in window) || !('Notification' in window)) return;
  function key(b64) {
    var pad = '='.repeat((4 - b64.length % 4) % 4), raw = atob((b64 + pad).replace(/-/g, '+').replace(/_/g, '/'));
    var out = new Uint8Array(raw.length); for (var i = 0; i < raw.length; i++) out[i] = raw.charCodeAt(i); return out;
  }
  T.pushSubscribe = function () {
    return Notification.requestPermission().then(function (p) {
      if (p !== 'granted') throw new Error('refus');
      return navigator.serviceWorker.ready;
    }).then(function (reg) {
      return reg.pushManager.getSubscription().then(function (sub) {
        return sub || reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: key(T.pushKey) });
      });
    }).then(function (sub) { return T.post(T.pushUrl, sub.toJSON()); });
  };
  var bar = document.getElementById('pushbar'), later = false;
  try { later = localStorage.getItem('terrain_push_later') > Date.now() - 7 * 864e5; } catch (e) {}
  if (Notification.permission === 'granted') { T.pushSubscribe().catch(function () {}); }   // garde l'abonnement à jour
  else if (Notification.permission === 'default' && !later) { setTimeout(function () { bar.hidden = false; }, 2500); }
  document.getElementById('push-on').onclick = function () {
    bar.hidden = true;
    T.pushSubscribe().then(function () { T.toast(@json(__('Notifications activées'))); }, function () { T.toast(@json(__('Notifications refusées : tu peux les activer dans les réglages du navigateur.'))); });
  };
  document.getElementById('push-later').onclick = function () { bar.hidden = true; try { localStorage.setItem('terrain_push_later', Date.now()); } catch (e) {} };
})();
</script>
@endif
<script>
/* Pastilles de choix (poste, pied fort…) : marque la pastille choisie, aussi sur les anciens téléphones */
(function () {
  function sync(root) {
    (root || document).querySelectorAll('.pickchips input[type=radio], .pickchips input[type=checkbox]').forEach(function (i) {
      var l = i.closest('.chip'); if (l) l.classList.toggle('is-on', i.checked);
    });
  }
  document.addEventListener('change', function (e) { if (e.target.closest && e.target.closest('.pickchips')) sync(); });
  sync();
})();
</script>
@stack('scripts')
</body>
</html>
