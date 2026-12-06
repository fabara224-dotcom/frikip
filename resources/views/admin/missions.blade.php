@extends('layouts.admin')
@section('title', 'Missions d’évaluation – '.config('terrain.app_name'))
@section('noindex', '1')
@section('content')
<div class="doc gut"><div class="wrap">
  @include('admin._nav', ['title' => 'Missions d’évaluation sur place', 'lead' => 'Demandes des clubs et académies. Le voyage et l’hébergement sont à la charge de la structure ; le devis porte sur le service.'])
  <div class="tbl admin-tbl"><table>
    <thead><tr><th>Reçue</th><th>Structure</th><th>Contact</th><th>Détails</th><th>Suivi</th></tr></thead>
    <tbody>
    @forelse ($rows as $m)
      <tr><td>{{ \Illuminate\Support\Carbon::parse($m->created_at)->format('d/m/Y') }}<br><span class="meta">{{ $m->reference }}</span></td>
        <td><b>{{ $m->structure_name }}</b><br><span class="meta">{{ $m->structure_type }} · {{ $m->city }}, {{ $m->country }}</span></td>
        <td>{{ $m->contact_name }}<br><span class="meta">{{ $m->phone }} {{ $m->email }}</span></td>
        <td style="max-width:280px">{{ $m->players }} joueurs · {{ $m->dates }}<br><span class="meta">{{ $m->needs }}</span></td>
        <td><form method="POST" action="{{ route('admin.missions.update', $m->id) }}" style="display:grid;gap:6px;min-width:220px">@csrf
          <select name="status" aria-label="Statut">@foreach (['demande' => 'Demande', 'devis' => 'Devis envoyé', 'confirmee' => 'Confirmée', 'realisee' => 'Réalisée', 'annulee' => 'Annulée'] as $k => $l)<option value="{{ $k }}" @selected($m->status === $k)>{{ $l }}</option>@endforeach</select>
          <input class="input" name="quote" type="number" min="0" value="{{ $m->quote }}" placeholder="Devis (GNF)">
          <select name="evaluators[]" multiple size="3" aria-label="Évaluateurs">@foreach ($evaluators as $ev)<option value="{{ $ev->id }}" @selected(in_array((string) $ev->id, explode(',', (string) $m->evaluator_ids), true))>{{ $ev->name }}</option>@endforeach</select>
          <textarea class="input" name="admin_notes" rows="2" placeholder="Notes internes">{{ $m->admin_notes }}</textarea>
          <button class="btn ghost sm">Enregistrer</button></form></td></tr>
    @empty
      <tr><td colspan="5" class="meta">Aucune demande.</td></tr>
    @endforelse
    </tbody></table></div>
</div></div>
@endsection
