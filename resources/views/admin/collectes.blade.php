@extends('layouts.admin')
@section('title', 'Collectes – '.config('terrain.app_name'))
@section('noindex', '1')
@section('content')
@php use App\Terrain\Growth\Funding as F; @endphp
<div class="doc gut"><div class="wrap">
  @include('admin._nav', ['title' => 'Collectes pour les terrains', 'lead' => 'Un projet n’est ouvert aux dons qu’après vérification (visite, gestionnaire du terrain, devis). Publiez des nouvelles avec les dépenses justifiées.'])
  <p><a class="btn sm" href="{{ route('admin.funding.create') }}">Nouveau projet</a></p>
  <div class="tbl admin-tbl"><table>
    <thead><tr><th>Projet</th><th>Statut</th><th>Collecté</th><th>Dépensé</th><th></th></tr></thead>
    <tbody>
    @forelse ($rows as $p)
      <tr><td><b>{{ $p->title }}</b><br><span class="meta">{{ F::KINDS[$p->kind] ?? $p->kind }} · {{ $p->city }}, {{ $p->country }}</span></td>
        <td>{{ F::STATUSES[$p->status] ?? $p->status }}</td>
        <td>{{ F::money($p->raised, $p->currency) }} / {{ F::money((int) $p->goal, $p->currency) }}<br><span class="meta">{{ $p->donors }} donateur(s)</span></td>
        <td>{{ F::money($p->spent, $p->currency) }}</td>
        <td><a class="btn ghost sm" href="{{ route('admin.funding.edit', $p->id) }}">Gérer</a> @if ($p->status !== 'brouillon')<a class="meta" href="{{ route('funding.show', $p->slug) }}" target="_blank">voir</a>@endif</td></tr>
    @empty
      <tr><td colspan="5" class="meta">Aucun projet.</td></tr>
    @endforelse
    </tbody></table></div>

  <h2 style="margin-top:28px">Propositions reçues</h2>
  <div class="tbl admin-tbl"><table>
    <thead><tr><th>Reçue</th><th>Terrain</th><th>Contact</th><th>Description</th><th>Suivi</th></tr></thead>
    <tbody>
    @forelse ($proposals as $r)
      <tr><td>{{ \Illuminate\Support\Carbon::parse($r->created_at)->format('d/m/Y') }}<br><span class="meta">{{ $r->reference }}</span></td>
        <td><b>{{ $r->site_name }}</b><br><span class="meta">{{ F::KINDS[$r->kind] ?? $r->kind }} · {{ $r->city }}, {{ $r->country }} · {{ $r->owner }} · {{ $r->youths }} jeunes</span></td>
        <td>{{ $r->contact_name }}<br><span class="meta">{{ $r->phone }} {{ $r->email }}</span></td>
        <td style="max-width:300px">{{ $r->description }}</td>
        <td><form method="POST" action="{{ route('admin.funding.proposal', $r->id) }}" class="row" style="gap:6px">@csrf
          <select name="status" aria-label="Statut">@foreach (['nouvelle' => 'Nouvelle', 'etude' => 'À l’étude', 'retenue' => 'Retenue', 'refusee' => 'Refusée'] as $k => $l)<option value="{{ $k }}" @selected($r->status === $k)>{{ $l }}</option>@endforeach</select>
          <button class="btn ghost sm">OK</button></form></td></tr>
    @empty
      <tr><td colspan="5" class="meta">Aucune proposition.</td></tr>
    @endforelse
    </tbody></table></div>

  <h2 style="margin-top:28px">Derniers dons</h2>
  <div class="tbl admin-tbl"><table>
    <thead><tr><th>Date</th><th>Projet</th><th>Donateur</th><th>Montant</th><th>État</th></tr></thead>
    <tbody>
    @forelse ($donations as $d)
      <tr><td>{{ \Illuminate\Support\Carbon::parse($d->created_at)->format('d/m/Y H:i') }}</td><td>{{ $titles[$d->project_id] ?? '—' }}</td>
        <td>{{ $d->donor_name }}{{ $d->anonymous ? ' (anonyme en public)' : '' }}</td><td>{{ F::money((int) $d->amount, $d->currency) }}<br><span class="meta">{{ $d->payment_ref }}</span></td>
        <td>{{ $d->status === 'accepted' ? 'Payé' : 'En attente' }}</td></tr>
    @empty
      <tr><td colspan="5" class="meta">Aucun don.</td></tr>
    @endforelse
    </tbody></table></div>
</div></div>
@endsection
