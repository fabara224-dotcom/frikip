@extends('layouts.admin')
@section('title', 'Brouillons IA – Pages FootProWorld')
@section('noindex', '1')
@section('content')
@php use App\Terrain\Growth\Drafts as D; $tabs = ['brouillon' => 'À relire', 'valide' => 'Validés (en attente)', 'publie' => 'Publiés', 'rejete' => 'Rejetés']; @endphp
<div class="doc gut"><div class="wrap">
  @include('admin._nav', ['title' => 'Brouillons IA des pages', 'lead' => 'L’IA prépare des quiz, sondages, débats, « Le savais-tu ? », conseils et défis. Rien n’est publié sans votre validation. Elle n’écrit jamais d’actualité, de transfert ni de score : vérifiez quand même chaque fait avant de valider.'])
  <p><a href="{{ route('admin.pages') }}">← Pages FootProWorld</a></p>
  @unless ($aiOn)<div class="msg err">Aucune clé d’IA : ajoutez ANTHROPIC_API_KEY (ou GEMINI_API_KEY) sur Laravel Cloud.</div>@endunless

  <div class="row" style="gap:16px;flex-wrap:wrap;align-items:flex-end;margin-bottom:10px">
    <form method="POST" action="{{ route('admin.pages.drafts.settings') }}" class="row" style="gap:8px;align-items:flex-end;flex-wrap:wrap">@csrf
      <label>Demander des brouillons <input class="input" type="number" name="add" min="0" max="2000" value="" placeholder="500" style="width:110px"></label>
      <label>Publier par heure (7 h–23 h) <input class="input" type="number" name="per_hour" min="0" max="20" value="{{ $perHour }}" style="width:90px"></label>
      <button class="btn sm">Enregistrer</button>
    </form>
    <form method="POST" action="{{ route('admin.pages.drafts.now') }}">@csrf<button class="btn ghost sm">Préparer 10 brouillons maintenant</button></form>
  </div>
  <p class="meta">Encore à préparer : <b>{{ $goal }}</b> (le robot en prépare environ 40 par heure) · À relire : <b>{{ $counts['brouillon'] ?? 0 }}</b> · Validés en attente : <b>{{ $counts['valide'] ?? 0 }}</b> · Publiés : <b>{{ $counts['publie'] ?? 0 }}</b>
    @if ($perHour > 0 && ($counts['valide'] ?? 0) > 0) · File d’attente ≈ {{ (int) ceil(($counts['valide'] ?? 0) / ($perHour * 16)) }} jour(s) @endif</p>

  <nav class="chips" style="margin:10px 0">
    @foreach ($tabs as $k => $l)<a class="chip" href="{{ route('admin.pages.drafts', ['onglet' => $k, 'page' => $pageId ?: null]) }}" @if ($tab === $k) aria-current="true" @endif>{{ $l }} ({{ $counts[$k] ?? 0 }})</a>@endforeach
  </nav>
  <form method="GET" class="row" style="gap:6px;margin-bottom:10px"><input type="hidden" name="onglet" value="{{ $tab }}">
    <select class="input" name="page" onchange="this.form.submit()"><option value="">Toutes les pages</option>@foreach ($pages as $p)<option value="{{ $p->id }}" @selected($pageId === $p->id)>{{ $p->name }}</option>@endforeach</select>
  </form>

  <form method="POST" action="{{ route('admin.pages.drafts.action') }}" id="drafts-form">@csrf
    @if ($rows->count() && $tab !== 'publie')
      <div class="row" style="gap:6px;flex-wrap:wrap;margin-bottom:8px">
        <button type="button" class="btn ghost sm" onclick="document.querySelectorAll('.dr-ck').forEach(c => c.checked = true)">Tout cocher</button>
        @if ($tab !== 'valide')<button class="btn sm" name="do" value="valider">Valider la sélection</button>@endif
        @if ($tab !== 'rejete')<button class="btn ghost sm" name="do" value="rejeter">Rejeter la sélection</button>@endif
        @if ($tab !== 'brouillon')<button class="btn ghost sm" name="do" value="remettre">Remettre à relire</button>@endif
      </div>
    @endif
    @forelse ($rows as $d)
      @php $p = $pages[$d->page_id] ?? null; @endphp
      <div class="card" style="padding:12px;margin-bottom:10px;border:1px solid #e5e5e5;border-radius:12px">
        <div class="row" style="gap:8px;align-items:center;justify-content:space-between">
          <div style="display:flex;gap:8px;align-items:center">@if ($tab !== 'publie')<input type="checkbox" class="dr-ck" name="ids[]" value="{{ $d->id }}" aria-label="Sélectionner" style="width:18px;height:18px;margin:0">@endif
            <b>{{ $p->name ?? 'Page supprimée' }}</b> <span class="meta">· {{ D::KINDS[$d->kind] ?? $d->kind }}</span></div>
          @if ($tab === 'publie' && $d->post_id)<a class="meta" href="{{ route('posts.show', $d->post_id) }}" target="_blank">voir</a>@endif
        </div>
        @if ($tab === 'publie')
          <p style="white-space:pre-line;margin:8px 0 0">{{ $d->body }}</p>
        @else
          <textarea class="input" name="body[{{ $d->id }}]" rows="{{ min(10, substr_count($d->body, "\n") + 2) }}" style="width:100%;margin-top:8px">{{ $d->body }}</textarea>
          <div class="row" style="gap:6px;margin-top:6px">
            @if ($tab !== 'valide')<button class="btn sm" name="act" value="valider-{{ $d->id }}">Valider</button>@endif
            @if ($tab !== 'rejete')<button class="btn ghost sm" name="act" value="rejeter-{{ $d->id }}">Rejeter</button>@endif
            @if ($tab !== 'brouillon')<button class="btn ghost sm" name="act" value="remettre-{{ $d->id }}">Remettre à relire</button>@endif
          </div>
        @endif
      </div>
    @empty
      <p class="meta">Rien ici pour l’instant.</p>
    @endforelse
  </form>
  {{ $rows->links() }}
</div></div>
@endsection
