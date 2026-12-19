<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('page_title', 'Kitchen Display') — {{ (app()->bound('tenant') ? app('tenant')->name : null) ?? 'Restaurant' }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    {{-- Same theme as the admin panel (follows the choice made there) --}}
    @include('partials.theme-head')
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800;900&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        html, body { height: 100%; margin: 0; padding: 0; }
        body {
            background: var(--app-bg);
            font-family: 'Inter', sans-serif;
            color: var(--app-text-2);
            -webkit-font-smoothing: antialiased;
            overflow-x: hidden;
        }
        .kds-topbar {
            background: var(--app-surface);
            border-bottom: 1px solid var(--app-border);
            padding: 10px 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            position: sticky;
            top: 0;
            z-index: 100;
        }
        .kds-topbar .brand { font-size: var(--fs-2xl); font-weight: 800; color: var(--app-text-1); letter-spacing: -0.03em; }
        .kds-topbar .kds-clock { font-size: var(--fs-3xl); font-weight: 700; color: var(--app-text-1); font-variant-numeric: tabular-nums; }
        .kds-topbar .stats-pill {
            background: var(--app-surface-2);
            border: 1px solid var(--app-border);
            border-radius: 999px;
            padding: 6px 16px;
            font-size: var(--fs-sm);
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 14px;
            color: var(--app-text-3);
        }
        .kds-topbar .stats-pill span { color: var(--app-text-1); }
        .btn-exit {
            background: var(--app-surface-2);
            color: var(--app-text-3);
            border: 1px solid var(--app-border);
            border-radius: 8px;
            padding: 6px 14px;
            font-size: var(--fs-md);
            font-weight: 600;
            text-decoration: none;
            transition: all 0.2s;
        }
        .btn-exit:hover { background: #475569; color: #fff; }
        .kds-board {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(290px, 1fr));
            gap: 16px;
            padding: 20px 20px 40px;
            align-items: start;
        }
        .kds-card {
            background: var(--app-surface);
            border-radius: 16px;
            border: 1px solid var(--app-border);
            overflow: hidden;
            box-shadow: 0 4px 12px rgba(0,0,0,0.03);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }
        .kds-card.urgent { border-color: #ef4444; box-shadow: 0 0 0 2px rgba(239,68,68,0.2); }
        .kds-card.warning { border-color: #f59e0b; box-shadow: 0 0 0 2px rgba(245,158,11,0.15); }
        .kds-card.ready  { border-color: #22c55e; box-shadow: 0 0 0 2px rgba(34,197,94,0.1); opacity: 0.7; }
        .kds-card:hover { transform: translateY(-3px); box-shadow: 0 12px 32px rgba(0,0,0,0.08); }
        .kds-card-header {
            padding: 14px 16px 10px;
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            border-bottom: 1px solid var(--app-border);
        }
        .order-number { font-size: var(--fs-xl); font-weight: 800; color: var(--app-text-1); }
        .token-badge { 
            background: var(--app-warning-muted);
            color: var(--app-warning-text);
            padding: 4px 10px;
            border-radius: 6px;
            border: 1px solid color-mix(in srgb, var(--app-warning) 35%, transparent);
            font-size: var(--fs-2xl);
            display: inline-block;
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
        }
        .token-badge.token-na {
            background: var(--app-danger-muted);
            color: var(--app-danger-text);
            border-color: color-mix(in srgb, var(--app-danger) 30%, transparent);
        }
        .order-type-badge {
            font-size: var(--fs-2xs);
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            white-space: nowrap;
            padding: 3px 9px;
            border-radius: 999px;
        }
        .badge-dinein   { background: var(--app-secondary-subtle); color: var(--app-secondary-text); }
        .badge-takeaway { background: var(--app-success-muted); color: var(--app-success-text); }
        .badge-delivery { background: var(--app-danger-muted); color: var(--app-danger-text); }
        .badge-online   { background: var(--app-info-muted); color: var(--app-info-text); }
        .wait-timer { font-size: var(--fs-xs); font-weight: 600; margin-top: 4px; display: flex; align-items: center; gap: 5px; }
        .timer-ok     { color: #22c55e; }
        .timer-warn   { color: #f59e0b; }
        .timer-urgent { color: #ef4444; animation: pulse-red 1.2s ease-in-out infinite; }
        @keyframes pulse-red { 0%,100% { opacity:1; } 50% { opacity:0.5; } }
        .kds-items { padding: 12px 16px; }
        .kds-item {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            padding: 8px 0;
            border-bottom: 1px solid var(--app-border);
        }
        .kds-item:last-child { border-bottom: none; }
        .item-qty {
            background: var(--app-bg);
            border: 1px solid var(--app-border);
            border-radius: 8px;
            width: 32px;
            height: 32px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: var(--fs-base);
            font-weight: 800;
            color: var(--app-text-1);
            flex-shrink: 0;
        }
        .item-name    { font-size: var(--fs-base); font-weight: 700; color: var(--app-text-1); line-height: 1.3; }
        .item-variant { font-size: var(--fs-xs); color: var(--app-text-4); margin-top: 2px; }
        .item-extras  { font-size: var(--fs-xs);  color: #f59e0b; margin-top: 3px; }
        .kds-note {
            margin: 0 12px 12px;
            background: #451a03;
            border: 1px solid #78350f;
            border-radius: 8px;
            padding: 8px 12px;
            font-size: var(--fs-sm);
            color: #fbbf24;
        }
        .kds-card-footer {
            padding: 10px 16px;
            border-top: 1px solid var(--app-border);
            display: flex;
            gap: 8px;
        }
        .btn-kds-ready {
            flex: 1;
            background: linear-gradient(135deg, #22c55e 0%, #16a34a 100%);
            color: #fff;
            border: none;
            border-radius: 10px;
            padding: 10px;
            font-size: var(--fs-base);
            font-weight: 700;
            cursor: pointer;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
        }
        .btn-kds-ready:hover { transform: scale(1.02); box-shadow: 0 4px 16px rgba(34,197,94,0.3); }
        .btn-kds-ready:disabled { opacity: 0.5; cursor: not-allowed; transform: none; }
        .btn-kds-done {
            background: var(--app-bg);
            border: 1px solid var(--app-border);
            color: var(--app-text-3);
            border-radius: 10px;
            padding: 10px 12px;
            font-size: var(--fs-md);
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
        }
        .btn-kds-done:hover { border-color: #4ade80; color: #4ade80; }
        .kds-empty {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            height: calc(100vh - 120px);
            color: var(--app-text-2);
            text-align: center;
        }
        .kds-empty .empty-icon { font-size: 5rem; margin-bottom: 20px; opacity: 0.3; }
        .kds-empty h3 { font-size: var(--fs-5xl); color: var(--app-text-3); margin-bottom: 8px; }
        @keyframes slideIn {
            from { opacity: 0; transform: scale(0.85) translateY(20px); }
            to   { opacity: 1; transform: scale(1) translateY(0); }
        }
        .kds-card.new-order { animation: slideIn 0.4s ease-out; }
        .kds-filters { display: flex; gap: 8px; padding: 14px 20px 0; flex-wrap: wrap; }
        .kds-filter-btn {
            background: var(--app-surface);
            border: 1px solid var(--app-border);
            color: var(--app-text-3);
            border-radius: 999px;
            padding: 5px 16px;
            font-size: var(--fs-sm);
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
            box-shadow: 0 2px 4px rgba(0,0,0,0.02);
        }
        .kds-filter-btn.active, .kds-filter-btn:hover { background: var(--app-primary); border-color: var(--app-primary); color: #fff; }
    </style>
    @yield('styles')
</head>
<body>
    <div class="kds-topbar">
        <div class="d-flex align-items-center gap-3">
            <div class="brand"><i class="fas fa-fire-alt me-2" style="color:#f97316;"></i>@yield('brand_text', 'Kitchen Display')</div>
            <div class="stats-pill">
                <i class="fas fa-circle-notch fa-spin text-warning small"></i>
                Preparing: <span id="kds-preparing-count">—</span>
                &nbsp;|&nbsp;
                Ready: <span id="kds-ready-count">—</span>
            </div>
        </div>
        <div class="kds-clock" id="kds-clock"></div>
        <a href="{{ route('dashboard') }}" class="btn-exit"><i class="fas fa-arrow-left me-1"></i> Exit KDS</a>
    </div>

    @yield('content')

    <script src="https://code.jquery.com/jquery-3.6.4.min.js"></script>
    @include('partials.realtime-scripts')
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function updateClock() {
            const now = new Date();
            document.getElementById('kds-clock').textContent =
                now.toLocaleTimeString('en-IN', { hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: true });
        }
        setInterval(updateClock, 1000);
        updateClock();
    </script>
    @yield('scripts')
@include('partials.theme-script')
</body>
</html>
