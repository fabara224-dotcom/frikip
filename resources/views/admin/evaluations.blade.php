@extends('layouts.admin')
@section('title', 'Évaluations – '.config('terrain.app_name'))
@section('noindex', '1')
@section('content')
@php use App\Terrain\Growth\EvaluationGrid as G; @endphp
<div class="doc gut"><div class="wrap">
  @include('admin._nav', ['title' => 'Évaluations et accompagnement', 'lead' => 'Retirez une évaluation seulement en cas de fraude prouvée : le motif est affiché publiquement sur le rapport.'])
  <form method="GET" class="row" style="gap:8px;margin:0 0 14px"><input class="input" name="q" value="{{ $q }}" placeholder="Code EV-… ou nom"><button class="btn ghost sm">Chercher</button></form>
  <div class="tbl admin-tbl"><table>
    <thead><tr><th>Date</th><th>Profil</th><th>Note</th><th>Preuve</th><th>Visibilité</th><th>Action</th></tr></thead>
    <tbody>
    @forelse ($rows as $e)
      <tr><td>{{ \Illuminate\Support\Carbon::parse($e->created_at)->format('d/m/Y') }}<br><a class="meta" href="{{ route('evaluations.show', $e->code) }}" target="_blank">{{ $e->code }}</a></td>
        <td><b>{{ $e->subject_name }}</b><br><span class="meta">{{ G::TYPES[$e->type] ?? $e->type }}{{ $e->evaluator_id ? ' · sur place' : '' }}</span></td>
        <td>{{ $e->score }}/100<br><span class="meta">conf. {{ $e->confidence }} % · {{ $e->flags }} alerte(s)</span></td>
        <td>{{ G::PROOF_LABELS[$e->proof] ?? $e->proof }}</td>
        <td>{{ $e->status === 'retiree' ? 'Retirée' : ($e->public ? 'Publique' : 'Privée') }}</td>
        <td><form method="POST" action="{{ route('admin.evaluations.withdraw', $e->id) }}" style="display:grid;gap:6px;min-width:200px">@csrf
          <input type="hidden" name="action" value="{{ $e->status === 'retiree' ? 'retablir' : 'retirer' }}">
          <input class="input" name="reason" required minlength="5" maxlength="300" placeholder="{{ $e->status === 'retiree' ? 'Motif du rétablissement' : 'Motif (fraude prouvée…)' }}" value="{{ $e->status === 'retiree' ? '' : '' }}">
          <button class="btn ghost sm">{{ $e->status === 'retiree' ? 'Rétablir' : 'Retirer' }}</button></form></td></tr>
    @empty
      <tr><td colspan="6" class="meta">Aucune évaluation.</td></tr>
    @endforelse
    </tbody></table></div>

  <h2 style="margin-top:28px">Demandes d’accompagnement</h2>
  <div class="tbl admin-tbl"><table>
    <thead><tr><th>Reçue</th><th>Structure</th><th>Formule</th><th>Contact</th><th>Besoins</th><th>Suivi</th></tr></thead>
    <tbody>
    @forelse ($support as $s)
      <tr><td>{{ \Illuminate\Support\Carbon::parse($s->created_at)->format('d/m/Y') }}<br><span class="meta">{{ $s->reference }}</span></td>
        <td><b>{{ $s->structure_name }}</b><br><span class="meta">{{ $s->structure_type }} · {{ $s->city }} · {{ $s->players }} joueurs</span></td>
        <td>{{ $s->formula }}</td><td>{{ $s->contact_name }}<br><span class="meta">{{ $s->phone }} {{ $s->email }}</span></td>
        <td style="max-width:280px">{{ $s->needs }}</td>
        <td><form method="POST" action="{{ route('admin.support.status', $s->id) }}" class="row" style="gap:6px">@csrf
          <select name="status" aria-label="Statut">@foreach (['nouvelle' => 'Nouvelle', 'contactee' => 'Contactée', 'en_cours' => 'En cours', 'terminee' => 'Terminée'] as $k => $l)<option value="{{ $k }}" @selected($s->status === $k)>{{ $l }}</option>@endforeach</select>
          <button class="btn ghost sm">OK</button></form></td></tr>
    @empty
      <tr><td colspan="6" class="meta">Aucune demande.</td></tr>
    @endforelse
    </tbody></table></div>
</div></div>
@endsection
