@props(['href', 'label', 'active' => false])
<a href="{{ $href }}"
   {{ $attributes->class(['sb-sublink', 'active' => $active]) }}
   @if($active) aria-current="page" @endif>{{ $label }}</a>
