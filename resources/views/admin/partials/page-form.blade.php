@php use App\Terrain\Growth\Pages as P; @endphp
<form method="POST" enctype="multipart/form-data" action="{{ $p ? route('admin.pages.update', $p->id) : route('admin.pages.store') }}" style="display:grid;gap:8px;max-width:620px;margin-top:8px">@csrf
  <label>Nom <input class="input" name="name" required maxlength="120" value="{{ $p->name ?? '' }}" placeholder="FPW Ligue 1 Guinée / Fan Club Naby Keïta"></label>
  <div class="row" style="gap:8px">
    <label style="flex:2">Type <select class="input" name="kind">@foreach (P::KINDS as $k => $l)<option value="{{ $k }}" @selected(($p->kind ?? 'actu') === $k)>{{ $l }}</option>@endforeach</select></label>
    <label style="flex:1">Couleur <input class="input" type="color" name="color" value="{{ $p->color ?? '#1F7A4A' }}"></label>
    <label style="flex:1">Pays <input class="input" name="country" maxlength="60" value="{{ $p->country ?? '' }}" placeholder="Guinée"></label>
  </div>
  <label>Description <input class="input" name="description" maxlength="400" value="{{ $p->description ?? '' }}"></label>
  <div class="row" style="gap:8px">
    <label style="flex:1">Publications automatiques <select class="input" name="auto">@foreach (P::AUTO as $k => $l)<option value="{{ $k }}" @selected(($p->auto ?? '') === $k)>{{ $l }}</option>@endforeach</select></label>
    <label style="flex:1">Compétition <select class="input" name="competition"><option value="">—</option>@foreach ($competitions as $c)<option @selected(($p->competition ?? '') === $c)>{{ $c }}</option>@endforeach
      @if (($p->competition ?? '') !== '' && ! in_array($p->competition, $competitions, true))<option selected>{{ $p->competition }}</option>@endif</select></label>
    <label style="flex:1">Équipe (nom API-Football) <input class="input" name="team" maxlength="120" value="{{ $p->team ?? '' }}" placeholder="Guinea, Real Madrid…"></label>
  </div>
  <div class="row" style="gap:8px;flex-wrap:wrap">
    <label style="flex:1">Photo de profil (carrée) <input type="file" name="avatar" accept="image/jpeg,image/png,image/webp">
      @if (! empty($p->avatar))<span class="meta"><input type="checkbox" name="remove_avatar" value="1"> retirer la photo actuelle</span>@endif</label>
    <label style="flex:1">Photo de couverture (large) <input type="file" name="cover" accept="image/jpeg,image/png,image/webp">
      @if (! empty($p->cover))<span class="meta"><input type="checkbox" name="remove_cover" value="1"> retirer la couverture actuelle</span>@endif</label>
  </div>
  <p class="meta" style="margin:0">Utilisez vos propres images (affiche FootProWorld, photo d’un terrain, d’un match local…). Pas de logo officiel de club ou de compétition ni de photo de joueur prise sur Internet : ce sont des images protégées, et un fan club non officiel ne doit pas ressembler à la page du club.</p>
  <button class="btn sm">{{ $p ? 'Enregistrer' : 'Créer la page' }}</button>
</form>
