{{-- Avatar d'une page FootProWorld : sa photo, sinon ses initiales sur sa couleur, avec un petit symbole (drapeau, trophée…). --}}
@php $pgAvSize = $size ?? ''; $pgAvTag = isset($href) ? 'a' : 'span'; @endphp
<{{ $pgAvTag }} @isset($href) href="{{ $href }}" @endisset class="av pg-av {{ $pgAvSize }}" style="background:{{ $page->color }}" aria-label="{{ $page->name }}">
  @if (! empty($page->avatar))<img src="{{ asset($page->avatar) }}" alt="" loading="lazy">@else{{ \App\Terrain\Growth\Pages::initials($page->name) }}@endif
  <span class="pg-badge-ico" aria-hidden="true">{{ \App\Terrain\Growth\Pages::badge($page) }}</span>
</{{ $pgAvTag }}>
