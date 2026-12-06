@extends('layouts.admin')
@section('title', 'Évaluateurs – '.config('terrain.app_name'))
@section('noindex', '1')
@section('content')
<div class="doc gut"><div class="wrap">
  @include('admin._nav', ['title' => 'Évaluateurs agréés', 'lead' => 'Seuls les évaluateurs agréés peuvent saisir des évaluations « sur place ». Ils doivent avoir un compte membre FootProWorld.'])
  <form method="POST" action="{{ route('admin.evaluators.add') }}" class="row" style="gap:8px;flex-wrap:wrap;margin:0 0 18px">@csrf
    <input class="input" name="account" required placeholder="E-mail ou téléphone du compte membre" style="min-width:240px">
    <input class="input" name="title" placeholder="Qualification (ex. Licence CAF B)" style="min-width:220px">
    <input class="input" name="country" placeholder="Pays" style="max-width:140px">
    <button class="btn sm">Agréer</button>
  </form>
  <div class="tbl admin-tbl"><table>
    <thead><tr><th>Évaluateur</th><th>Qualification</th><th>Évaluations</th><th>État</th></tr></thead>
    <tbody>
    @forelse ($rows as $r)
      <tr><td><b>{{ $r->name }}</b><br><span class="meta">{{ $r->user_key }}</span></td><td>{{ $r->title }}<br><span class="meta">{{ $r->country }}</span></td>
        <td>{{ $counts[$r->id] ?? 0 }}</td>
        <td><form method="POST" action="{{ route('admin.evaluators.toggle', $r->id) }}">@csrf<button class="btn ghost sm">{{ $r->active ? 'Retirer l’agrément' : 'Réactiver' }}</button></form></td></tr>
    @empty
      <tr><td colspan="4" class="meta">Aucun évaluateur agréé.</td></tr>
    @endforelse
    </tbody></table></div>
</div></div>
@endsection
