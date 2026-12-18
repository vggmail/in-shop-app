{{-- A labelled group of sidebar items. Rendered only when it has visible items (decided by the caller). --}}
@props(['label'])
<div class="sb-section" role="group" aria-label="{{ $label }}">
    <div class="sb-section-label" aria-hidden="true">{{ $label }}</div>
    {{ $slot }}
</div>
