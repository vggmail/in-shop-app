{{--
    One sidebar item. The slot holds optional trailing meta (badge, status dot).
    new-window: opens in another tab/window (KDS, CDS, Express POS, Table View).
--}}
@props([
    'href',
    'icon',
    'label',
    'active' => false,
    'newWindow' => false,
])
<a href="{{ $href }}"
   {{ $attributes->class(['sb-link', 'active' => $active]) }}
   data-title="{{ $label }}"
   @if($newWindow && ! $attributes->has('onclick')) target="_blank" rel="noopener" @endif
   @if($active) aria-current="page" @endif>
    <i class="sb-icon {{ $icon }}" aria-hidden="true"></i>
    <span class="sb-label">{{ $label }}</span>
    {{ $slot }}
    @if($newWindow)
        <i class="sb-ext fas fa-arrow-up-right-from-square" aria-hidden="true" title="Opens in a new window"></i>
        <span class="visually-hidden">(opens in a new window)</span>
    @endif
</a>
