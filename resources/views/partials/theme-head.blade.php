{{--
    Admin panel theme: include first in <head>, before any stylesheet.
    1. Applies the saved theme before the first paint (no light/dark flash).
    2. Loads the colour tokens (public/css/theme.css).
    3. Sets the tenant's brand colour. Kept separate from the theme: switching
       light/dark never changes it. (No per-tenant colour is stored yet, so this
       is the default brand red unless the tenant record gains a brand_color.)
--}}
<meta name="color-scheme" content="light dark">
<script>
    (function () {
        var pref = 'system';
        try { pref = localStorage.getItem('app-theme') || 'system'; } catch (e) {}
        var dark = pref === 'dark' || (pref === 'system' && window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);
        var root = document.documentElement;
        root.setAttribute('data-bs-theme', dark ? 'dark' : 'light');
        root.setAttribute('data-theme-pref', pref);
    })();
</script>
<link href="{{ asset('css/theme.css') }}?v={{ @filemtime(public_path('css/theme.css')) }}" rel="stylesheet">
@php
    $brandPrimary = isset($tenant_info) ? ($tenant_info->brand_color ?? null) : null;
    $brandPrimary = is_string($brandPrimary) && preg_match('/^#[0-9a-fA-F]{6}$/', $brandPrimary) ? $brandPrimary : null;
@endphp
@if($brandPrimary)
    <style>:root { --brand-primary: {{ $brandPrimary }}; }</style>
@endif
