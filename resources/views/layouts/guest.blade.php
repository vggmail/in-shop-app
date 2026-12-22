{{--
    Login, forgotten password and the other pages before the panel.
    Looks like a kitchen order ticket. Colours: public/css/theme.css (light and dark).
--}}
@php
    $site = app()->bound('tenant') && ! (app()->bound('tenancy.context') && app('tenancy.context') === 'admin') ? app('tenant') : null;
    $siteName = $site?->name ?: config('app.name');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="robots" content="noindex, nofollow">
        <meta name="referrer" content="same-origin">
        <title>{{ $title }} - {{ $siteName }}</title>
        @include('partials.theme-head')
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        <style>
            .gate { min-height: 100vh; min-height: 100dvh; display: flex; align-items: center; justify-content: center; padding: 24px 16px; background: var(--app-bg); color: var(--app-text-2); font-family: 'Inter', system-ui, sans-serif; font-size: 16px; line-height: 1.5; }
            .ticket { --notch: 14px; width: 100%; max-width: 400px; filter: drop-shadow(0 10px 24px rgba(15, 23, 42, .12)); }
            .ticket-head { display: flex; align-items: center; gap: 14px; padding: 22px 28px; background: #0f172a; border-radius: 14px 14px 0 0; }
            [data-bs-theme="dark"] .ticket-head { background: var(--app-surface-3); }
            .ticket-logo { flex: none; width: 48px; height: 48px; border-radius: 10px; object-fit: cover; background: #fff; }
            .ticket-logo--initial { display: flex; align-items: center; justify-content: center; background: var(--app-primary-active); color: #fff; font-size: 22px; font-weight: 700; }
            .ticket-name { min-width: 0; color: #fff; font-size: 18px; font-weight: 600; line-height: 1.3; overflow-wrap: anywhere; }
            .ticket-body { padding: 28px 28px 32px; background: var(--app-surface); }
            /* Torn edge of the ticket */
            .ticket-edge { height: 8px; background: linear-gradient(135deg, var(--app-surface) 50%, transparent 50%) 0 0 / var(--notch) 8px repeat-x, linear-gradient(225deg, var(--app-surface) 50%, transparent 50%) 0 0 / var(--notch) 8px repeat-x; }
            .gate h1 { margin: 0; color: var(--app-text-1); font-size: 24px; font-weight: 700; line-height: 1.25; letter-spacing: -.02em; }
            .gate-hint { margin: 6px 0 0; color: var(--app-text-3); font-size: 15px; }
            .gate form { margin-top: 22px; }
            .field { margin-bottom: 18px; }
            .field label { display: block; margin-bottom: 6px; color: var(--app-text-1); font-size: 14px; font-weight: 600; }
            .field-box { position: relative; }
            .gate .field input { display: block; width: 100%; height: 48px; padding: 0 14px; border: 1px solid var(--app-border-strong); border-radius: 10px; background: var(--app-input-bg); color: var(--app-text-1); font: inherit; box-shadow: none; }
            .gate .field input:focus { outline: none; border-color: var(--app-text-1); box-shadow: 0 0 0 3px var(--app-surface-3); }
            .gate .field input[aria-invalid="true"] { border-color: var(--app-danger); }
            .gate .field .has-toggle { padding-right: 72px; }
            .field-toggle { position: absolute; top: 4px; right: 4px; height: 40px; padding: 0 12px; border: 0; border-radius: 8px; background: transparent; color: var(--app-text-3); font: inherit; font-size: 14px; font-weight: 600; cursor: pointer; }
            .field-toggle:hover { color: var(--app-text-1); }
            .field-error { margin: 6px 0 0; color: var(--app-danger-text); font-size: 14px; }
            .gate-row { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px 16px; margin-bottom: 20px; font-size: 14px; }
            .gate-check { display: inline-flex; align-items: center; gap: 8px; min-height: 32px; cursor: pointer; }
            .gate .gate-check input { width: 18px; height: 18px; margin: 0; border: 1px solid var(--app-border-strong); border-radius: 5px; background-color: var(--app-input-bg); color: var(--app-primary-active); accent-color: var(--app-primary-active); }
            .gate .gate-check input:checked { background-color: currentColor; }
            .gate-link { color: var(--app-text-1); font-size: 14px; font-weight: 600; text-decoration: underline; text-underline-offset: 3px; }
            .gate-button { display: block; width: 100%; height: 50px; border: 0; border-radius: 10px; background: var(--app-primary-active); color: #fff; font: inherit; font-weight: 600; cursor: pointer; }
            .gate-button:hover { filter: brightness(.93); }
            .gate-button:disabled { opacity: .7; cursor: progress; }
            .gate-button:focus-visible, .gate-link:focus-visible, .field-toggle:focus-visible, .gate-check input:focus-visible { outline: 3px solid var(--app-focus-ring); outline-offset: 2px; }
            .gate-foot { margin: 20px 0 0; text-align: center; }
            .gate-status { margin: 18px 0 0; padding: 12px 14px; border-radius: 10px; background: var(--app-success-subtle); color: var(--app-success-text); font-size: 14px; }
            @media (max-width: 420px) { .ticket-head { padding: 18px 20px; } .ticket-body { padding: 24px 20px 28px; } }
        </style>
    </head>
    <body>
        <main class="gate">
            <div class="ticket">
                <div class="ticket-head">
                    @if($site?->logo)
                        <img class="ticket-logo" src="{{ asset($site->logo) }}" alt="">
                    @else
                        <span class="ticket-logo ticket-logo--initial" aria-hidden="true">{{ mb_strtoupper(mb_substr($siteName, 0, 1)) }}</span>
                    @endif
                    <div class="ticket-name">{{ $siteName }}</div>
                </div>
                <div class="ticket-body">
                    <h1>{{ $title }}</h1>
                    @if($hint)<p class="gate-hint">{{ $hint }}</p>@endif
                    @if(session('status') && session('status') !== 'verification-link-sent')<p class="gate-status" role="status">{{ session('status') }}</p>@endif
                    {{ $slot }}
                </div>
                <div class="ticket-edge" aria-hidden="true"></div>
            </div>
        </main>
        <script>
            document.querySelectorAll('.field-toggle').forEach(function (button) {
                button.addEventListener('click', function () {
                    var input = document.getElementById(button.getAttribute('aria-controls'));
                    var show = input.type === 'password';
                    input.type = show ? 'text' : 'password';
                    button.textContent = show ? 'Hide' : 'Show';
                    button.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
                });
            });
            document.querySelectorAll('.gate form').forEach(function (form) {
                form.addEventListener('submit', function () {
                    var button = form.querySelector('.gate-button');
                    if (button) { button.disabled = true; }
                });
            });
            // Back button: the page may come back with the button still switched off
            window.addEventListener('pageshow', function () {
                document.querySelectorAll('.gate-button').forEach(function (button) { button.disabled = false; });
            });
        </script>
    </body>
</html>
