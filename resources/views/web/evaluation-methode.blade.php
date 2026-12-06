@extends('layouts.web')

@section('title', __('Méthode d’évaluation').' – '.config('terrain.app_name'))
@section('description', __('Comment FootProWorld calcule les notes des joueurs, clubs et académies : grille fixe, niveaux de preuve, contrôles de cohérence.'))

@section('content')
@php use App\Terrain\Growth\EvaluationGrid as G; @endphp
<div class="page gut fm">
  <p class="fm-crumb"><a href="{{ route('evaluations') }}">{{ __('Évaluations') }}</a> › {{ __('Méthode') }}</p>
  <h1>{{ __('Comment la note est calculée') }}</h1>
  <p class="fm-lead">{{ __('Les évaluations sont gratuites et calculées automatiquement par FootProWorld, avec la même grille pour tout le monde. Personne ne peut acheter une note.') }}</p>

  <section class="fm-prose">
    <h2>{{ __('1. Une grille fixe') }}</h2>
    <p>{{ __('Chaque type de profil a ses critères, pondérés :') }}</p>
    @foreach (G::TYPES as $t => $label)
      <p><b>{{ __($label) }}</b> : {{ collect(G::criteria($t))->map(fn ($c) => $c['label'].' ('.$c['weight'].' %)')->implode(', ') }}.</p>
    @endforeach

    <h2>{{ __('2. La note est plafonnée par les preuves') }}</h2>
    <ul>
      <li><b>{{ __('Déclaré') }}</b> — {{ __('la personne l’affirme seulement : le critère ne peut pas dépasser 50/100.') }}</li>
      <li><b>{{ __('Justifié') }}</b> — {{ __('photo, document ou vidéo fournis : 80/100 au maximum.') }}</li>
      <li><b>{{ __('Vérifié') }}</b> — {{ __('confirmé par les données du site (vidéos publiées, joueurs inscrits liés au club, certificats FootProWorld, identité ou licence vérifiée) : jusqu’à 100/100.') }}</li>
    </ul>
    <p>{{ __('Ces plafonds sont appliqués par le programme lui-même, pas par l’intelligence artificielle.') }}</p>

    <h2>{{ __('3. Des contrôles de cohérence') }}</h2>
    <p>{{ __('Valeurs impossibles pour l’âge, réponses contradictoires, chiffres qui ne correspondent pas aux données du site, faux codes de certificat : chaque anomalie retire des points et apparaît dans le rapport.') }}</p>

    <h2>{{ __('4. Une relecture par l’IA') }}</h2>
    <p>{{ __('L’intelligence artificielle relit chaque demande comme un vérificateur : elle regarde les photos fournies, cherche les contradictions et peut seulement baisser une note, jamais la monter.') }}</p>

    <h2>{{ __('5. Un indice de confiance et une durée de validité') }}</h2>
    <p>{{ __('Chaque rapport affiche le niveau de preuve, un indice de confiance et sa date. Une évaluation est valable 6 mois pour un joueur et 12 mois pour un club ou une académie. Une nouvelle demande n’est possible qu’après 30 jours. En cas de fraude prouvée, l’évaluation est retirée publiquement.') }}</p>

    <h2>{{ __('6. Vie privée') }}</h2>
    <p>{{ __('Les photos de preuve ne sont jamais publiées. Un joueur choisit de rendre son évaluation publique ou non ; pour un mineur, l’accord d’un parent est obligatoire.') }}</p>

    <blockquote><p>{{ __('L’évaluation FootProWorld est un outil d’aide à la décision. Elle ne remplace pas l’observation d’un joueur en match ou la visite d’une structure.') }}</p></blockquote>
  </section>
</div>
@endsection
