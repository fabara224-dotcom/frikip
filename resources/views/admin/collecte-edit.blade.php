@extends('layouts.admin')
@section('title', ($p ? $p->title : 'Nouveau projet').' – Collectes')
@section('noindex', '1')
@section('content')
@php use App\Terrain\Growth\Funding as F; $budgetText = $p ? collect(F::budget($p))->map(fn ($l) => $l[0].' | '.$l[1])->implode("\n") : ''; @endphp
<div class="doc gut"><div class="wrap">
  @include('admin._nav', ['title' => $p ? $p->title : 'Nouveau projet de terrain'])
  <p><a href="{{ route('admin.funding') }}">← Toutes les collectes</a> @if ($p && $p->status !== 'brouillon') · <a href="{{ route('funding.show', $p->slug) }}" target="_blank">Voir la page publique</a>@endif</p>
  <form method="POST" action="{{ $p ? route('admin.funding.update', $p->id) : route('admin.funding.store') }}" enctype="multipart/form-data" style="display:grid;gap:8px;max-width:720px">@csrf
    <label>Titre <input class="input" name="title" required maxlength="160" value="{{ old('title', $p->title ?? '') }}" placeholder="Terrain synthétique de Hamdallaye"></label>
    <label>Type <select class="input" name="kind">@foreach (F::KINDS as $k => $l)<option value="{{ $k }}" @selected(old('kind', $p->kind ?? '') === $k)>{{ $l }}</option>@endforeach</select></label>
    <div class="row" style="gap:8px"><label style="flex:1">Pays <input class="input" name="country" required value="{{ old('country', $p->country ?? 'Guinée') }}"></label>
      <label style="flex:1">Ville <input class="input" name="city" required value="{{ old('city', $p->city ?? '') }}"></label></div>
    <label>Gestionnaire du terrain (club, mairie, école…) <input class="input" name="partner" maxlength="160" value="{{ old('partner', $p->partner ?? '') }}"></label>
    <label>Résumé (une phrase) <input class="input" name="summary" required maxlength="300" value="{{ old('summary', $p->summary ?? '') }}"></label>
    <label>Description (Markdown : état actuel, impact, calendrier) <textarea class="input" name="description" rows="8" required>{{ old('description', $p->description ?? '') }}</textarea></label>
    <label>Budget : une ligne par poste, « poste | montant » <textarea class="input" name="budget" rows="5" placeholder="Gazon synthétique 40 x 20 m | 180000000&#10;Clôture et filets | 25000000">{{ old('budget', $budgetText) }}</textarea></label>
    <div class="row" style="gap:8px"><label style="flex:2">Objectif <input class="input" type="number" name="goal" min="1000" required value="{{ old('goal', $p->goal ?? '') }}"></label>
      <label style="flex:1">Devise <select class="input" name="currency">@foreach (['GNF', 'XOF'] as $c)<option @selected(old('currency', $p->currency ?? 'GNF') === $c)>{{ $c }}</option>@endforeach</select></label>
      <label style="flex:1">Jeunes concernés <input class="input" type="number" name="beneficiaries" min="1" value="{{ old('beneficiaries', $p->beneficiaries ?? '') }}"></label></div>
    <label>Ce que l’équipe a vérifié (obligatoire pour ouvrir la collecte) <input class="input" name="verified_note" maxlength="300" value="{{ old('verified_note', $p->verified_note ?? '') }}" placeholder="Visite du terrain le 12/01, accord écrit de la mairie, 2 devis comparés"></label>
    <div class="row" style="gap:8px"><label style="flex:1">Statut <select class="input" name="status">@foreach (F::STATUSES as $k => $l)<option value="{{ $k }}" @selected(old('status', $p->status ?? 'brouillon') === $k)>{{ $l }}</option>@endforeach</select></label>
      <label style="flex:1">Date limite <input class="input" type="date" name="deadline" value="{{ old('deadline', $p->deadline ?? '') }}"></label></div>
    <label>Photo du terrain actuel <input type="file" name="cover" accept="image/jpeg,image/png,image/webp"></label>
    <button class="btn">Enregistrer</button>
  </form>

  @if ($p)
    <h2 style="margin-top:28px">Publier une nouvelle (avancement, dépense justifiée)</h2>
    <form method="POST" action="{{ route('admin.funding.updates', $p->id) }}" enctype="multipart/form-data" style="display:grid;gap:8px;max-width:720px">@csrf
      <input class="input" name="title" required maxlength="160" placeholder="Titre (ex. Livraison du gazon)">
      <textarea class="input" name="body" rows="4" required placeholder="Ce qui a été fait, ce qui reste…"></textarea>
      <input class="input" type="number" name="spent" min="0" placeholder="Dépense justifiée par cette étape ({{ $p->currency }}), facultatif">
      <input type="file" name="image" accept="image/jpeg,image/png,image/webp">
      <button class="btn ghost">Publier et prévenir les donateurs</button>
    </form>
    @foreach ($updates as $u)
      <p class="meta" style="margin-top:10px"><b>{{ $u->title }}</b> · {{ \Illuminate\Support\Carbon::parse($u->created_at)->format('d/m/Y') }} @if ($u->spent)· {{ F::money((int) $u->spent, $p->currency) }}@endif</p>
    @endforeach
  @endif
</div></div>
@endsection
