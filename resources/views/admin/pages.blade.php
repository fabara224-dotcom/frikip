@extends('layouts.admin')
@section('title', 'Pages FootProWorld – '.config('terrain.app_name'))
@section('noindex', '1')
@section('content')
@php use App\Terrain\Growth\Pages as P; @endphp
<div class="doc gut"><div class="wrap">
  @include('admin._nav', ['title' => 'Pages FootProWorld', 'lead' => 'Des pages tenues par l’équipe pour animer l’Actu : scores et programmes publiés automatiquement, et vos propres publications (mercato, records, sondages). Chaque page affiche « Page FootProWorld » ; les fan clubs sont marqués « non officiel ».'])

  <div class="row" style="gap:8px;flex-wrap:wrap;margin-bottom:12px">
    <form method="POST" action="{{ route('admin.pages.seed') }}">@csrf<button class="btn sm">Créer les {{ count(P::PRESETS) }} pages de départ</button></form>
    <form method="POST" action="{{ route('admin.pages.run') }}">@csrf<button class="btn ghost sm">Lancer le robot des scores maintenant</button></form>
    <a class="btn sm" href="{{ route('admin.pages.drafts') }}">Brouillons IA ({{ \App\Terrain\Growth\Drafts::counts()['brouillon'] ?? 0 }} à relire)</a>
    <a class="btn ghost sm" href="{{ route('pages') }}" target="_blank">Voir les pages publiques</a>
  </div>
  @unless ($apiOn)<div class="msg err">Le robot a besoin de la clé API-Football (variable <code>API_FOOTBALL_KEY</code>) : sans elle, seules vos publications à la main apparaissent.</div>@endunless
  <p class="meta">Le robot passe toutes les heures : résultats des matchs terminés, programme du jour (à partir de 7 h), classement le lundi. Règles : écrire avec nos mots, citer la source d’une info (« selon L’Équipe… »), ne jamais reprendre les vidéos ou photos des autres médias, ne jamais parler au nom d’un joueur ou d’un club.</p>

  <h2 style="margin-top:20px">Publier au nom d’une page</h2>
  <form method="POST" action="{{ route('admin.pages.publish') }}" enctype="multipart/form-data" style="display:grid;gap:8px;max-width:720px">@csrf
    <label>Page <select class="input" name="page_id" required>
      @foreach ($pages->where('active', true) as $p)<option value="{{ $p->id }}" @selected((int) old('page_id') === $p->id)>{{ $p->name }}</option>@endforeach
    </select></label>
    <label>Texte <textarea class="input" name="body" rows="5" maxlength="2000" placeholder="🔥 Record : … (source : …)&#10;&#10;Qu’en penses-tu ? 👇">{{ old('body') }}</textarea></label>
    <label>Photo (la vôtre ou libre de droits) <input type="file" name="photo" accept="image/jpeg,image/png,image/webp"></label>
    <button class="btn">Publier dans l’Actu</button>
    @if (session('published'))<p><a href="{{ route('posts.show', session('published')) }}" target="_blank">Voir la publication →</a></p>@endif
  </form>

  <h2 style="margin-top:28px">Les pages ({{ $pages->count() }})</h2>
  <div class="tbl admin-tbl"><table>
    <thead><tr><th>Page</th><th>Automatique</th><th>Abonnés</th><th>Publications</th><th></th></tr></thead>
    <tbody>
    @forelse ($pages as $p)
      <tr @if (! $p->active) style="opacity:.55" @endif>
        <td><span class="av pg-av" style="background:{{ $p->color }};width:28px;height:28px;font-size:11px;display:inline-grid;place-items:center;border-radius:50%;color:#fff;vertical-align:middle">{{ P::initials($p->name) }}</span>
          <b>{{ $p->name }}</b><br><span class="meta">{{ P::KINDS[$p->kind] ?? $p->kind }}{{ $p->country ? ' · '.$p->country : '' }}{{ $p->active ? '' : ' · désactivée' }}</span></td>
        <td>{{ P::AUTO[$p->auto ?? ''] ?? '—' }}<br><span class="meta">{{ $p->competition ?: $p->team }}</span></td>
        <td>{{ $p->followers }}</td>
        <td>{{ $counts[$p->id]->n ?? 0 }}<br><span class="meta">{{ isset($counts[$p->id]) ? \Illuminate\Support\Carbon::parse($counts[$p->id]->last)->diffForHumans() : '' }}</span></td>
        <td>
          <details><summary class="btn ghost sm">Modifier</summary>
            @include('admin.partials.page-form', ['p' => $p])
          </details>
          <form method="POST" action="{{ route('admin.pages.toggle', $p->id) }}" style="margin-top:4px">@csrf<button class="btn ghost sm">{{ $p->active ? 'Désactiver' : 'Réactiver' }}</button></form>
          @if ($p->active)<a class="meta" href="{{ route('pages.show', $p->slug) }}" target="_blank">voir</a>@endif
        </td>
      </tr>
    @empty
      <tr><td colspan="5" class="meta">Aucune page. Cliquez sur « Créer les pages de départ ».</td></tr>
    @endforelse
    </tbody></table></div>

  <h2 style="margin-top:28px">Nouvelle page</h2>
  @include('admin.partials.page-form', ['p' => null])

  <h2 style="margin-top:28px">Dernières publications des pages</h2>
  <div class="tbl admin-tbl"><table>
    <thead><tr><th>Date</th><th>Page</th><th>Texte</th><th></th></tr></thead>
    <tbody>
    @forelse ($recent as $r)
      <tr><td>{{ \Illuminate\Support\Carbon::parse($r->created_at)->format('d/m H:i') }}</td><td>{{ $r->author_name }}</td>
        <td style="max-width:380px;white-space:pre-line">{{ \Illuminate\Support\Str::limit($r->body, 220) }}</td>
        <td><a class="meta" href="{{ route('posts.show', $r->id) }}" target="_blank">voir</a>
          <form method="POST" action="{{ route('admin.actu.post', $r->id) }}" onsubmit="return confirm('Supprimer cette publication ?')">@csrf<input type="hidden" name="do" value="supprimer"><button class="btn ghost sm">Supprimer</button></form></td></tr>
    @empty
      <tr><td colspan="4" class="meta">Rien pour l’instant.</td></tr>
    @endforelse
    </tbody></table></div>
</div></div>
@endsection
