@props(['type' => null])
{{-- Standard Indian food mark: green dot = veg, brown triangle = non-veg, yellow dot = egg --}}
@php
    $label = \App\Models\Item::FOOD_TYPES[$type] ?? null;
    $color = ['veg' => '#0a8a3a', 'non_veg' => '#a5371c', 'egg' => '#d99a00'][$type] ?? null;
@endphp
@if($label)
<svg {{ $attributes }} width="14" height="14" viewBox="0 0 16 16" role="img" aria-label="{{ $label }}" style="flex-shrink:0; vertical-align:-2px;">
    <title>{{ $label }}</title>
    <rect x="1" y="1" width="14" height="14" rx="2" fill="#fff" stroke="{{ $color }}" stroke-width="1.6"/>
    @if($type === 'non_veg')<path d="M8 4l4.2 7.6H3.8z" fill="{{ $color }}"/>@else<circle cx="8" cy="8" r="3.6" fill="{{ $color }}"/>@endif
</svg>
@endif
