@extends('layouts.web')

@section('title', __('Vérifier un certificat').' – '.config('terrain.app_name'))
@section('description', __('Vérifiez l’authenticité d’un certificat FootProWorld avec son code.'))

@section('content')
<div class="page gut fm">
  <h1>{{ __('Vérifier un certificat') }}</h1>
  <p class="fm-lead">{{ __('Entrez le code inscrit en bas du certificat (exemple : FPW-AB12-CD34).') }}</p>
  <form method="GET" action="{{ route('certificates.verify') }}" class="fm-verify-form">
    <label for="code" class="visually-hidden">{{ __('Code du certificat') }}</label>
    <input id="code" class="input" name="code" value="{{ $code }}" placeholder="FPW-XXXX-XXXX" autocapitalize="characters" required>
    <button class="btn" type="submit">{{ __('Vérifier') }}</button>
  </form>
  @if ($notFound)
    <p class="msg err" role="alert">{{ __('Aucun certificat ne correspond à ce code. Vérifiez la saisie : ce certificat pourrait ne pas être authentique.') }}</p>
  @endif
</div>
@endsection
