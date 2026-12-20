<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('page_title', 'Admin Panel') - {{ (app()->bound('tenant') ? app('tenant')->name : null) ?? 'Restaurant POS' }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    @include('partials.theme-head')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        /* Legacy names, kept for pages that use them; values come from public/css/theme.css */
        :root, [data-bs-theme] {
            --primary-dark: var(--app-text-1);
            --accent-color: var(--app-primary);
            --text-main: var(--app-text-2);
            --text-muted: var(--app-text-3);
            --bg-body: var(--app-bg);
        }
        body { 
            background-color: var(--bg-body); 
            font-family: 'Inter', sans-serif; 
            color: var(--text-main);
            font-size: var(--fs-base);
            -webkit-font-smoothing: antialiased;
            letter-spacing: -0.01em;
        }
        h1, h2, h3, h4, h5, h6 { 
            font-weight: 700; 
            color: var(--app-text-1); 
            letter-spacing: -0.025em; 
        }
        /* Heading scale: tokens live in public/css/theme.css */
        h1 { font-size: var(--fs-5xl); }
        h2 { font-size: var(--fs-4xl); }
        h3 { font-size: var(--fs-3xl); }
        h4 { font-size: var(--fs-2xl); }
        h5 { font-size: var(--fs-xl); }
        h6 { font-size: var(--fs-lg); }
        
        /* ---------------------------------------------------------------
           Sidebar (layouts/admin). Markup: components/sidebar/*.blade.php
           --------------------------------------------------------------- */
        :root, [data-bs-theme] {
            --sb-w: 252px;
            --sb-w-collapsed: 72px;
            --sb-bg: var(--app-sidebar-bg);
            --sb-border: var(--app-sidebar-border);
            --sb-text: var(--app-sidebar-text);
            --sb-text-strong: var(--app-sidebar-text-strong);
            --sb-muted: var(--app-sidebar-muted);
            --sb-hover: var(--app-sidebar-hover);
            --sb-active-bg: var(--app-sidebar-active);
            --sb-accent: var(--app-primary);
            --sb-focus: #93c5fd;
            --sb-speed: 180ms;
        }
        .sidebar {
            width: var(--sb-w); min-width: var(--sb-w); height: 100vh; height: 100dvh;
            position: sticky; top: 0; z-index: 1000;
            display: flex; flex-direction: column;
            background: var(--sb-bg); color: var(--sb-text);
            border-right: 1px solid var(--sb-border);
        }
        .sidebar.sb-ready { transition: width var(--sb-speed) ease, min-width var(--sb-speed) ease, transform var(--sb-speed) ease; }
        .main-content { min-width: 0; }

        /* Brand */
        .sb-brand { display: flex; align-items: center; gap: 8px; padding: 14px 12px 14px 14px; min-height: 68px; border-bottom: 1px solid var(--sb-border); }
        .sb-brand-link { display: flex; align-items: center; gap: 11px; flex: 1; min-width: 0; color: inherit; text-decoration: none; border-radius: 8px; padding: 2px; }
        .sb-logo { width: 36px; height: 36px; min-width: 36px; border-radius: 9px; object-fit: cover; background: #1e293b; }
        .sb-logo--initial { display: flex; align-items: center; justify-content: center; background: var(--sb-accent); color: #fff; font-weight: 700; font-size: var(--fs-lg); }
        .sb-brand-text { display: flex; flex-direction: column; min-width: 0; }
        .sb-brand-name { color: #f8fafc; font-weight: 600; font-size: var(--fs-base); line-height: 1.3; letter-spacing: -0.01em;
            display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; overflow-wrap: anywhere; }
        .sb-brand-sub { color: var(--sb-muted); font-size: var(--fs-xs); line-height: 1.4; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .sb-icon-btn { display: inline-flex; align-items: center; justify-content: center; width: 32px; height: 32px; flex-shrink: 0;
            border: 1px solid var(--sb-border); border-radius: 8px; background: transparent; color: var(--sb-text);
            transition: background-color var(--sb-speed) ease, color var(--sb-speed) ease; }
        .sb-icon-btn:hover { background: var(--sb-hover); color: #fff; }

        /* Scrollable navigation */
        .sb-nav { flex: 1; min-height: 0; overflow-y: auto; overflow-x: hidden; padding: 6px 10px 14px; overscroll-behavior: contain;
            scrollbar-width: thin; scrollbar-color: rgba(148, 163, 184, 0.25) transparent; }
        .sb-nav::-webkit-scrollbar { width: 6px; }
        .sb-nav::-webkit-scrollbar-thumb { background: rgba(148, 163, 184, 0.25); border-radius: 3px; }
        .sb-section { margin-top: 10px; }
        .sb-section-label { padding: 8px 10px 6px; font-size: var(--fs-2xs); font-weight: 600; letter-spacing: 0.08em; text-transform: uppercase; color: var(--sb-muted); white-space: nowrap; }

        /* Items */
        .sb-link { position: relative; display: flex; align-items: center; gap: 12px; width: 100%; height: 40px; margin: 1px 0; padding: 0 10px;
            border: 0; border-radius: 8px; background: transparent; color: var(--sb-text);
            font: inherit; font-size: var(--fs-md); font-weight: 500; line-height: 1; text-align: left; text-decoration: none; white-space: nowrap; cursor: pointer;
            transition: background-color var(--sb-speed) ease, color var(--sb-speed) ease; }
        .sb-link:hover { background: var(--sb-hover); color: var(--sb-text-strong); }
        .sb-link.active { background: var(--sb-active-bg); color: #fff; }
        .sb-link.active::before { content: ""; position: absolute; left: -10px; top: 9px; bottom: 9px; width: 3px; border-radius: 0 3px 3px 0; background: var(--sb-accent); }
        .sb-link.active .sb-icon { color: var(--sb-accent); }
        .sb-icon { width: 20px; min-width: 20px; font-size: var(--fs-xl); text-align: center; color: inherit; }
        .sb-label { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; }
        .sb-badge { display: inline-flex; align-items: center; justify-content: center; min-width: 20px; height: 18px; padding: 0 6px; flex-shrink: 0;
            border-radius: 9px; background: var(--sb-accent); color: #fff; font-size: var(--fs-xs); font-weight: 600; font-variant-numeric: tabular-nums; }
        .sb-dot { width: 7px; height: 7px; flex-shrink: 0; border-radius: 50%; }
        .sb-dot--green { background: #22c55e; box-shadow: 0 0 0 3px rgba(34, 197, 94, 0.16); }
        .sb-dot--blue { background: #3b82f6; box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.18); }
        .sb-ext { font-size: var(--fs-2xs); opacity: 0.4; flex-shrink: 0; transition: opacity var(--sb-speed) ease; }
        .sb-link:hover .sb-ext, .sb-link:focus-visible .sb-ext { opacity: 0.8; }
        .sb-chevron { font-size: var(--fs-2xs); color: var(--sb-muted); flex-shrink: 0; transition: transform var(--sb-speed) ease; }
        .sb-toggle[aria-expanded="true"] { color: var(--sb-text-strong); }
        .sb-toggle[aria-expanded="true"] .sb-chevron { transform: rotate(180deg); }
        .sb-toggle.has-active { color: var(--sb-text-strong); }
        .sb-toggle.has-active .sb-icon { color: var(--sb-accent); }

        /* Sub items */
        .sb-sub.collapsing { transition: height var(--sb-speed) ease; }
        .sb-sub-inner { margin: 2px 0 6px 19px; padding-left: 12px; border-left: 1px solid var(--sb-border); }
        .sb-sublink { position: relative; display: flex; align-items: center; height: 34px; margin: 1px 0; padding: 0 10px; border-radius: 6px;
            color: var(--sb-text); font-size: var(--fs-md); font-weight: 500; text-decoration: none; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
            transition: background-color var(--sb-speed) ease, color var(--sb-speed) ease; }
        .sb-sublink:hover { background: var(--sb-hover); color: var(--sb-text-strong); }
        .sb-sublink.active { background: var(--sb-active-bg); color: #fff; font-weight: 600; }
        .sb-sublink.active::before { content: ""; position: absolute; left: -13px; top: 8px; bottom: 8px; width: 2px; border-radius: 2px; background: var(--sb-accent); }

        /* Footer */
        .sb-footer { padding: 8px 10px 10px; border-top: 1px solid var(--sb-border); }

        /* Keyboard focus */
        .sb-link:focus-visible, .sb-sublink:focus-visible, .sb-icon-btn:focus-visible, .sb-brand-link:focus-visible {
            outline: 2px solid var(--sb-focus); outline-offset: -2px; }

        /* Collapsed: icons only (desktop) */
        @media (min-width: 992px) {
            .sidebar.collapsed { width: var(--sb-w-collapsed); min-width: var(--sb-w-collapsed); }
            .sidebar.collapsed .sb-brand { justify-content: center; padding: 14px 8px; }
            .sidebar.collapsed .sb-brand-text,
            .sidebar.collapsed .sb-label,
            .sidebar.collapsed .sb-chevron,
            .sidebar.collapsed .sb-ext { display: none; }
            .sidebar.collapsed .sb-brand-link { flex: 0 0 auto; }
            .sidebar.collapsed .sb-section { margin-top: 6px; }
            .sidebar.collapsed .sb-section-label { height: 1px; padding: 0; margin: 8px 10px; overflow: hidden; font-size: 0; background: var(--sb-border); }
            .sidebar.collapsed .sb-link { justify-content: center; gap: 0; padding: 0; }
            .sidebar.collapsed .sb-sub { display: none !important; }
            .sidebar.collapsed .sb-toggle.has-active { background: var(--sb-active-bg); color: #fff; }
            .sidebar.collapsed .sb-badge { position: absolute; top: 3px; right: 6px; min-width: 16px; height: 16px; padding: 0 4px; font-size: var(--fs-2xs); }
            .sidebar.collapsed .sb-dot { position: absolute; top: 9px; right: 13px; }
            .sidebar.collapsed .sb-collapse-btn .sb-icon { transform: rotate(180deg); }
        }

        /* Mobile / tablet: off-canvas drawer */
        .sidebar-overlay { position: fixed; inset: 0; z-index: 1040; background: rgba(15, 23, 42, 0.55); opacity: 0; visibility: hidden;
            transition: opacity var(--sb-speed) ease, visibility var(--sb-speed) ease; }
        @media (max-width: 991.98px) {
            .sidebar { position: fixed; left: 0; top: 0; z-index: 1050; width: min(288px, 86vw); min-width: 0; transform: translateX(-100%);
                box-shadow: 0 20px 50px rgba(0, 0, 0, 0.35); visibility: hidden; }
            .sidebar.active-mobile { transform: none; visibility: visible; }
            .sidebar.sb-ready { transition: transform var(--sb-speed) ease, visibility var(--sb-speed) ease; }
            .sidebar-overlay.show { opacity: 1; visibility: visible; }
            body.sb-drawer-open { overflow: hidden; }
            .sb-footer { display: none; } /* only holds the collapse button */
        }
        @media (prefers-reduced-motion: reduce) {
            .sidebar, .sidebar *, .sidebar-overlay { transition: none !important; }
        }
        /* Short screens (laptops at 1366x768 or less): tighter rows, so a whole group such as Catalog fits without scrolling */
        @media (max-height: 800px) {
            .sb-brand { min-height: 56px; padding-top: 10px; padding-bottom: 10px; }
            .sb-section { margin-top: 6px; }
            .sb-section-label { padding: 6px 10px 4px; }
            .sb-link { height: 34px; }
            .sb-sublink { height: 29px; }
            .sb-nav { padding-top: 2px; }
        }
        .main-content { min-height: 100vh; display: flex; flex-direction: column; transition: all 0.3s; }
        .top-navbar { background: var(--app-surface); padding: 10px 30px; border-bottom: 1px solid var(--app-border); }
        .content-area { padding: 25px; flex-grow: 1; }
        .card { border: none; border-radius: 12px; box-shadow: var(--app-shadow); }
        
        /* Compact Button System */
        .btn { font-weight: 600; border-radius: 6px; padding: 6px 16px; font-size: var(--fs-md); transition: all 0.2s ease; }
        .btn-lg { padding: 8px 20px; font-size: var(--fs-lg); }
        .btn-sm { padding: 4px 10px; font-size: var(--fs-sm); }
        .btn-primary { background-color: var(--accent-color); border-color: var(--accent-color); }
        .btn-primary:hover { background-color: var(--app-primary-hover); border-color: var(--app-primary-hover); box-shadow: 0 4px 12px rgba(255, 71, 87, 0.15); }
        
        .notification-bell { position: relative; cursor: pointer; padding: 8px; border-radius: 10px; transition: all 0.2s; background: var(--app-bg); border: 1px solid var(--app-border); }
        .notification-bell:hover { background: var(--app-surface-2); }
        .bell-badge { position: absolute; top: 6px; right: 6px; width: 7px; height: 7px; border-radius: 50%; border: 2px solid var(--app-surface); background: #ef4444; display: none; }
        .avatar-circle { width: 32px; height: 32px; background: linear-gradient(135deg, #6366f1 0%, #a855f7 100%); color: white; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: bold; font-size: var(--fs-lg); }
        @keyframes blink { 0% { opacity: 1; } 50% { opacity: 0.4; } 100% { opacity: 1; } }
    </style>
    @yield("styles")
</head>
<body>
    <div class="sidebar-overlay" id="sidebar-overlay" aria-hidden="true"></div>
    <div class="row g-0 flex-nowrap min-vh-100">
        <aside class="col-auto sidebar {{ request()->has('fullscreen') ? 'd-none' : '' }}" id="admin-sidebar" aria-label="Sidebar">
            @php
                // Every main menu has a switch per cafe (Tenant::MENUS, set on the Super Admin's tenant page).
                // The Super Admin always sees all menus.
                $canSeeMenu   = fn(string $key) => \App\Models\Tenant::menuOpen($key);
                // A link shows only if the menu is enabled for this cafe AND the user has a permission for it
                // admin.ovinfinity.com is only for tenant management: no cafe links there.
                // The Tenants link shows only where its pages exist (admin host, or before domains are set up).
                $hostContext  = app()->bound('tenancy.context') ? app('tenancy.context') : 'legacy';
                $onAdminHost  = $hostContext === 'admin';
                $tenantsLink  = in_array($hostContext, ['admin', 'legacy', 'fallback'], true) && auth()->user()->isSuperAdmin();
                $authUser = auth()->user();
                $show = fn(string $key, string ...$perms) => ! $onAdminHost && $canSeeMenu($key) && $authUser->canAny($perms);

                $nav = [
                    'dashboard'     => $show('dashboard', 'dashboard.view'),
                    'pos'           => $show('pos', 'pos.use'),
                    'express_pos'   => $show('express_pos', 'pos.use'),
                    'table_view'    => $show('table_view', 'tables.view'),
                    'tables'        => $show('tables', 'tables.manage'),
                    'kds'           => $show('kds', 'kds.view'),
                    'cds'           => $show('cds', 'cds.view'),
                    'orders'        => $show('orders', 'orders.view'),
                    'catalog'       => $show('catalog', 'menu.manage'),
                    'relationships' => $show('relationships', 'customers.manage', 'coupons.manage'),
                    'inventory'     => $show('inventory', 'inventory.manage', 'suppliers.manage'),
                    'bar'           => $show('bar', 'bar.manage'),
                    'shifts'        => $show('shifts', 'shifts.use'),
                    'staff'         => $show('staff', 'staff.manage'),
                    'attendance'    => $show('attendance', 'attendance.manage'),
                    'leaves'        => $show('attendance', 'leaves.manage'),
                    'payroll'       => $show('payroll', 'payroll.manage'),
                    'my_work'       => ! $onAdminHost && $canSeeMenu('my_work') && \App\Models\Employee::where('user_id', $authUser->id)->exists(),
                    'financials'    => $show('financials', 'expenses.manage', 'payments.view', 'reports.view'),
                    'settings'      => $show('settings', 'settings.manage', 'users.manage', 'roles.manage', 'logs.view'),
                ];
                $any = fn(string ...$keys) => collect($keys)->contains(fn ($k) => $nav[$k]);

                $brandName  = $tenant_info->name ?? 'Fast Food';
                $brandLogo  = isset($tenant_info) && $tenant_info->logo ? asset($tenant_info->logo) : null;
                $homeRoute  = $onAdminHost ? route('super-admin.tenants.index') : route('dashboard');
                $pendingCount = (int) ($pending_orders_count ?? 0);

                $catalogOpen    = request()->routeIs('items.*', 'categories.*', 'modifier-groups.*');
                $crmOpen        = request()->routeIs('customers.*') || request()->routeIs('coupons.*');
                $inventoryOpen  = request()->is('cp/inventory*') || request()->is('cp/purchases*') || request()->is('cp/suppliers*');
                $financialsOpen = request()->routeIs('payments.*') || request()->routeIs('reports.*') || request()->routeIs('expenses.*');
                $staffOpen      = request()->routeIs('staff.*', 'attendance.*', 'leaves.*', 'payroll.*', 'duties.*');
                $settingsOpen   = request()->routeIs('settings.*') || request()->routeIs('users.*') || request()->routeIs('roles.*') || request()->routeIs('logs.*') || (! $onAdminHost && request()->routeIs('super-admin.tenants.*'));
            @endphp

            {{-- Brand: tenant logo + name (from the tenant record, never hard-coded) --}}
            <div class="sb-brand">
                <a href="{{ $homeRoute }}" class="sb-brand-link" data-title="{{ $brandName }}">
                    @if($brandLogo)
                        <img src="{{ $brandLogo }}" class="sb-logo" alt="">
                    @else
                        <span class="sb-logo sb-logo--initial" aria-hidden="true">{{ mb_strtoupper(mb_substr($brandName, 0, 1)) }}</span>
                    @endif
                    <span class="sb-brand-text">
                        <span class="sb-brand-name" title="{{ $brandName }}">{{ $brandName }}</span>
                        <span class="sb-brand-sub">{{ $onAdminHost ? 'Platform admin' : request()->getHost() }}</span>
                    </span>
                </a>
                <button type="button" class="sb-icon-btn d-lg-none" id="sidebar-close" aria-label="Close menu">
                    <i class="fas fa-xmark" aria-hidden="true"></i>
                </button>
            </div>

            <nav class="sb-nav" aria-label="Main navigation">
                @if($onAdminHost)
                    <x-sidebar.section label="Platform">
                        <x-sidebar.link :href="route('super-admin.tenants.index')" icon="fas fa-building" label="Tenants" :active="request()->routeIs('super-admin.tenants.*')" />
                    </x-sidebar.section>
                @endif

                @if($nav['dashboard'])
                    <x-sidebar.section label="Overview">
                        <x-sidebar.link :href="route('dashboard')" icon="fas fa-house" label="Dashboard" :active="request()->routeIs('dashboard')" />
                    </x-sidebar.section>
                @endif

                @if($any('pos', 'express_pos', 'table_view', 'kds', 'cds', 'orders'))
                    <x-sidebar.section label="Operations">
                        @if($nav['pos'])
                            <x-sidebar.link :href="route('pos.index')" icon="fas fa-cash-register" label="POS Screen" :active="request()->routeIs('pos.index')" />
                        @endif
                        @if($nav['express_pos'])
                            <x-sidebar.link :href="route('pos.express')" icon="fas fa-bolt" label="Express POS" :active="request()->routeIs('pos.express')" new-window />
                        @endif
                        @if($nav['table_view'])
                            <x-sidebar.link :href="route('tables.index').'?fullscreen=1'" icon="fas fa-table-cells-large" label="Table View" :active="request()->routeIs('tables.index')" new-window
                                onclick="window.open(this.href, 'TableView', 'width='+screen.width+',height='+screen.height+',top=0,left=0,resizable=yes,scrollbars=yes,menubar=no,toolbar=no,location=no,status=no'); return false;" />
                        @endif
                        @if($nav['kds'])
                            <x-sidebar.link :href="route('kds.index')" icon="fas fa-fire-flame-curved" label="Kitchen Display" :active="request()->routeIs('kds.*')" new-window>
                                <span class="sb-dot sb-dot--green" title="Live" aria-hidden="true"></span>
                            </x-sidebar.link>
                        @endif
                        @if($nav['cds'])
                            <x-sidebar.link :href="route('cds.index')" icon="fas fa-desktop" label="Counter Display" :active="request()->routeIs('cds.*')" new-window>
                                <span class="sb-dot sb-dot--blue" title="Live" aria-hidden="true"></span>
                            </x-sidebar.link>
                        @endif
                        @if($nav['orders'])
                            <x-sidebar.link :href="route('orders.index')" icon="fas fa-receipt" label="Orders" :active="request()->routeIs('orders.*')">
                                <span class="sb-badge" id="sidebar-pending-count" aria-label="{{ $pendingCount }} pending orders" @if($pendingCount <= 0) style="display:none" @endif>{{ $pendingCount > 99 ? '99+' : ($pendingCount ?: '') }}</span>
                            </x-sidebar.link>
                        @endif
                    </x-sidebar.section>
                @endif

                @if($any('catalog', 'tables', 'relationships', 'inventory', 'bar'))
                    <x-sidebar.section label="Management">
                        @if($nav['catalog'])
                            <x-sidebar.group id="catalogSubmenu" icon="fas fa-book-open" label="Catalog" :active="$catalogOpen">
                                <x-sidebar.sublink :href="route('items.index')" label="Menu Items" :active="request()->routeIs('items.*')" />
                                <x-sidebar.sublink :href="route('categories.index')" label="Categories" :active="request()->routeIs('categories.*')" />
                                <x-sidebar.sublink :href="route('modifier-groups.index')" label="Add-on Groups" :active="request()->routeIs('modifier-groups.*')" />
                            </x-sidebar.group>
                        @endif
                        @if($nav['tables'])
                            <x-sidebar.link :href="route('tables.manage')" icon="fas fa-qrcode" label="Tables & QR Codes" :active="request()->routeIs('tables.manage')" />
                        @endif
                        @if($nav['relationships'])
                            <x-sidebar.group id="crmSubmenu" icon="fas fa-user-group" label="Relationships" :active="$crmOpen">
                                @can('customers.manage')
                                    <x-sidebar.sublink :href="route('customers.index')" label="Customers" :active="request()->routeIs('customers.*')" />
                                @endcan
                                @can('coupons.manage')
                                    <x-sidebar.sublink :href="route('coupons.index')" label="Coupons" :active="request()->routeIs('coupons.*')" />
                                @endcan
                            </x-sidebar.group>
                        @endif
                        @if($nav['inventory'])
                            <x-sidebar.group id="inventorySubmenu" icon="fas fa-boxes-stacked" label="Inventory" :active="$inventoryOpen">
                                @can('inventory.manage')
                                    <x-sidebar.sublink :href="route('ingredients.index')" label="Ingredient Master" :active="request()->is('cp/inventory/ingredients*')" />
                                    <x-sidebar.sublink :href="route('inventory.report')" label="Stock Report" :active="request()->is('cp/inventory/report')" />
                                    <x-sidebar.sublink :href="route('recipes.index')" label="Recipes Builder" :active="request()->is('cp/inventory/recipes*')" />
                                @endcan
                                @can('suppliers.manage')
                                    <x-sidebar.sublink :href="route('purchases.index')" label="Purchase Bills" :active="request()->is('cp/purchases*')" />
                                    <x-sidebar.sublink :href="route('suppliers.index')" label="Suppliers" :active="request()->is('cp/suppliers*')" />
                                @endcan
                            </x-sidebar.group>
                        @endif
                        @if($nav['bar'])
                            <x-sidebar.link :href="route('bar.wastage.index')" icon="fas fa-martini-glass" label="Bar Console" :active="request()->is('cp/bar*')" />
                        @endif
                    </x-sidebar.section>
                @endif

                @if($any('staff', 'attendance', 'leaves', 'payroll', 'my_work'))
                    <x-sidebar.section label="Staff">
                        @if($any('staff', 'attendance', 'leaves', 'payroll'))
                            <x-sidebar.group id="staffSubmenu" icon="fas fa-id-badge" label="Staff & Salary" :active="$staffOpen">
                                @if($nav['staff'])
                                    <x-sidebar.sublink :href="route('staff.index')" label="Staff Profiles" :active="request()->routeIs('staff.*')" />
                                @endif
                                @if($nav['attendance'])
                                    <x-sidebar.sublink :href="route('attendance.index')" label="Attendance" :active="request()->routeIs('attendance.*')" />
                                @endif
                                @if($nav['leaves'])
                                    <x-sidebar.sublink :href="route('leaves.index')" label="Leaves & Holidays" :active="request()->routeIs('leaves.*')" />
                                @endif
                                @if($nav['payroll'])
                                    <x-sidebar.sublink :href="route('payroll.index')" label="Salary" :active="request()->routeIs('payroll.*')" />
                                    <x-sidebar.sublink :href="route('duties.index')" label="Extra Duty" :active="request()->routeIs('duties.*')" />
                                @endif
                            </x-sidebar.group>
                        @endif
                        @if($nav['my_work'])
                            <x-sidebar.link :href="route('my-work.index')" icon="fas fa-calendar-check" label="My Work" :active="request()->routeIs('my-work.*')" />
                        @endif
                    </x-sidebar.section>
                @endif

                @if($any('shifts', 'financials'))
                    <x-sidebar.section label="Reports">
                        @if($nav['shifts'])
                            <x-sidebar.link :href="route('shifts.index')" icon="fas fa-clock-rotate-left" label="Shift History" :active="request()->is('cp/shifts*')" />
                        @endif
                        @if($nav['financials'])
                            <x-sidebar.group id="accountSubmenu" icon="fas fa-file-invoice-dollar" label="Financials" :active="$financialsOpen">
                                @can('expenses.manage')
                                    <x-sidebar.sublink :href="route('expenses.index')" label="Expenses" :active="request()->routeIs('expenses.*')" />
                                @endcan
                                @can('payments.view')
                                    <x-sidebar.sublink :href="route('payments.index')" label="Payments" :active="request()->routeIs('payments.*')" />
                                @endcan
                                @can('reports.view')
                                    <x-sidebar.sublink :href="route('reports.index')" label="Reports" :active="request()->routeIs('reports.*')" />
                                @endcan
                            </x-sidebar.group>
                        @endif
                    </x-sidebar.section>
                @endif

                @if($nav['settings'])
                    <x-sidebar.section label="Configuration">
                        <x-sidebar.group id="settingsSubmenu" icon="fas fa-gear" label="System Settings" :active="$settingsOpen">
                            @can('settings.manage')
                                <x-sidebar.sublink :href="route('settings.index')" label="Store Settings" :active="request()->routeIs('settings.index')" />
                                <x-sidebar.sublink :href="route('settings.payments')" label="Payment Settings" :active="request()->routeIs('settings.payments')" />
                            @endcan
                            @can('users.manage')
                                <x-sidebar.sublink :href="route('users.index')" label="Staff Management" :active="request()->routeIs('users.*')" />
                            @endcan
                            @can('roles.manage')
                                <x-sidebar.sublink :href="route('roles.index')" label="Roles & Permissions" :active="request()->routeIs('roles.*')" />
                            @endcan
                            @can('logs.view')
                                <x-sidebar.sublink :href="route('logs.index')" label="Activity Logs" :active="request()->routeIs('logs.*')" />
                            @endcan
                            @if($tenantsLink)
                                <x-sidebar.sublink :href="route('super-admin.tenants.index')" label="Tenants" :active="request()->routeIs('super-admin.tenants.*')" />
                            @endif
                        </x-sidebar.group>
                    </x-sidebar.section>
                @endif
            </nav>

            {{-- Logout is in the profile menu of the top bar --}}
            <div class="sb-footer">
                <button type="button" class="sb-link sb-collapse-btn" id="sidebar-collapse" data-title="Expand sidebar" aria-controls="admin-sidebar" aria-expanded="true">
                    <i class="sb-icon fas fa-angles-left" aria-hidden="true"></i>
                    <span class="sb-label">Collapse sidebar</span>
                </button>
            </div>
        </aside>
        <script>
            // Before first paint: restore collapsed sidebar and remembered open groups (no flicker)
            (function () {
                var sb = document.getElementById('admin-sidebar');
                try {
                    if (window.innerWidth >= 992 && localStorage.getItem('sidebar-collapsed') === 'true') sb.classList.add('collapsed');
                    JSON.parse(localStorage.getItem('sidebar-open-groups') || '[]').forEach(function (id) {
                        var panel = document.getElementById(id), btn = sb.querySelector('[data-bs-target="#' + id + '"]');
                        if (!panel || !btn) return;
                        panel.classList.add('show');
                        btn.classList.remove('collapsed');
                        btn.setAttribute('aria-expanded', 'true');
                    });
                } catch (e) {}
            })();
        </script>
            
            <div class="col main-content">
                <nav class="top-navbar {{ request()->has('fullscreen') ? 'd-none' : '' }} d-flex justify-content-between align-items-center shadow-sm">
                    <div class="d-flex align-items-center">
                        <button class="btn btn-link link-dark d-lg-none p-0 me-3 shadow-none" id="sidebar-toggler"><i class="fas fa-bars fs-4"></i></button>
                        <button class="btn btn-link link-dark d-none d-lg-block p-0 me-3 shadow-none" id="sidebar-toggler-desktop"><i class="fas fa-indent fs-4"></i></button>
                        <h5 class="mb-0 fw-bold text-dark opacity-75">@yield('header_title', 'Control Center')</h5>
                    </div>
                    <div class="d-flex align-items-center">
                        <div class="notification-bell me-3" id="notif-trigger" data-bs-toggle="dropdown">
                            <i class="fas fa-bell text-secondary"></i>
                            <span class="bell-badge" id="bell-dot"></span>
                            <div class="dropdown-menu dropdown-menu-end shadow-lg border-0 p-0" style="width: 320px; border-radius: 15px; overflow: hidden;">
                                <div class="bg-primary p-3 text-white d-flex justify-content-between align-items-center">
                                    <h6 class="mb-0">Notifications</h6>
                                    <span class="badge bg-white text-primary rounded-pill small" id="notif-count-badge">0 New</span>
                                </div>
                                <div id="notif-content" class="p-3 text-center text-muted small bg-white" style="max-height: 400px; overflow-y: auto;">
                                    <div class="py-4">
                                        <i class="fas fa-bell-slash fa-3x mb-3 opacity-25"></i>
                                        <p class="mb-0">No new notifications</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="dropdown">
                            <div class="d-flex align-items-center pointer ms-2" data-bs-toggle="dropdown" data-bs-auto-close="outside" style="cursor: pointer;">
                                <div class="avatar-circle me-2">
                                    {{ substr(auth()->user()->name, 0, 1) }}
                                </div>
                                <div class="d-none d-lg-block">
                                    <div class="fw-bold text-dark small">{{ auth()->user()->name }}</div>
                                    <div class="text-muted small fs-xs">{{ auth()->user()->role->name ?? 'Staff' }}</div>
                                </div>
                            </div>
                            <ul class="dropdown-menu dropdown-menu-end shadow border-0 rounded-4 p-2 mt-2" style="min-width: 240px;">
                                <li>@include('partials.theme-switcher')</li>
                                <li><hr class="dropdown-divider"></li>
                                <li>
                                    <a class="dropdown-item py-2 fw-bold small text-dark" href="{{ route('admin.password') }}">
                                        <i class="fas fa-key me-2 text-muted"></i> Change Password
                                    </a>
                                </li>
                                <li><hr class="dropdown-divider"></li>
                                <li>
                                    <form action="{{ route('logout') }}" method="POST" class="m-0 p-0">
                                        @csrf
                                        <button type="submit" class="dropdown-item py-2 fw-bold small text-danger"><i class="fas fa-sign-out-alt me-2"></i> Logout</button>
                                    </form>
                                </li>
                            </ul>
                        </div>
                    </div>
                </nav>
                
                <div class="content-area {{ request()->has('fullscreen') ? 'p-0' : '' }}">
                    @if(isset($tenant_info) && $tenant_info->expires_at)
                    @php
                        $daysLeft = now()->diffInDays($tenant_info->expires_at, false);
                    @endphp
                    @if($daysLeft >= 0 && $daysLeft <= 15)
                    <div class="alert alert-warning border-0 rounded-4 shadow-sm mb-4 d-flex align-items-center p-4">
                        <div class="bg-warning bg-opacity-10 p-3 rounded-circle me-3">
                            <i class="fas fa-exclamation-triangle text-warning fa-lg"></i>
                        </div>
                        <div>
                            <h6 class="fw-bold mb-1 text-dark">Subscription Expiring Soon!</h6>
                            <p class="mb-0 text-muted small">Your store subscription will expire in <strong>{{ $daysLeft == 0 ? 'today' : ($daysLeft == 1 ? '1 day' : $daysLeft . ' days') }}</strong> (on {{ $tenant_info->expires_at->format('d M Y') }}). Please contact support to renew your plan.</p>
                        </div>
                    </div>
                    @endif
                    @endif

                    <x-flash-messages />
                    @yield("content")
                </div>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.4.min.js"></script>
    @include('partials.realtime-scripts')
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    @include('partials.theme-script')
    <script>
        function showToast(icon, title, text, timer = 3000) {
            Swal.fire({
                icon: icon,
                title: title,
                text: text,
                timer: timer,
                showConfirmButton: false,
                showCloseButton: true,
                toast: true,
                position: 'top-end',
                timerProgressBar: true,
                background: appThemeVar('--app-surface-elevated', '#fff'),
                color: appThemeVar('--app-text-1', '#1e293b'),
                iconColor: icon === 'success' ? '#10b981' : (icon === 'error' ? '#ef4444' : '#f59e0b')
            });
        }

        function showAlert(icon, title, text) {
            Swal.fire({
                icon: icon,
                title: title,
                text: text,
                confirmButtonColor: appThemeVar('--app-primary', '#ff4757'),
                showCloseButton: true,
                borderRadius: '15px'
            });
        }

        function confirmAction(title, text, callback) {
            Swal.fire({
                title: title,
                text: text,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: appThemeVar('--app-primary', '#ff4757'),
                cancelButtonColor: '#64748b',
                confirmButtonText: 'Yes, proceed!',
                borderRadius: '15px'
            }).then((result) => {
                if (result.isConfirmed) {
                    callback();
                }
            });
        }

        let lastOrderId = {{ $latest_order_id ?? 0 }};
        // Called by the live feed only when the pending orders changed
        function handlePendingOrders(data) {
            if (data.count > 0) {
                $('#sidebar-pending-count').text(data.count > 99 ? '99+' : data.count).attr('aria-label', data.count + ' pending orders').show();
                $('#notif-count-badge').text(data.count + ' New');
            } else {
                $('#sidebar-pending-count').hide();
                $('#notif-count-badge').text('0 New');
            }

            if (data.latest_id > lastOrderId) {
                $('#bell-dot').show();
                $('#notif-content').html(`
                    <div class="list-group list-group-flush shadow-sm rounded-3 overflow-hidden">
                        <div class="list-group-item border-0 bg-light-primary p-3">
                            <div class="d-flex align-items-center">
                                <div class="bg-${data.latest_status == 'Payment Failed' ? 'danger' : 'success'} text-white rounded-circle p-2 me-3"><i class="fas fa-shopping-basket"></i></div>
                                <div>
                                    <div class="fw-bold text-dark">${data.latest_status == 'Payment Failed' ? 'Payment Failed!' : 'New Order Received!'}</div>
                                    <div class="small text-muted">${data.latest_order}</div>
                                </div>
                            </div>
                            <button onclick="window.location.href='/cp/orders/${data.latest_id}'" class="btn btn-primary btn-sm w-100 mt-3 rounded-pill shadow-sm">Process Now</button>
                        </div>
                    </div>
                `);
                showToast(data.latest_status == 'Payment Failed' ? 'error' : 'success', data.latest_status == 'Payment Failed' ? 'Order Failed!' : 'Incoming Order!', (data.latest_status == 'Payment Failed' ? 'Payment failed for ' : 'New order ') + data.latest_order);
                new Audio('https://assets.mixkit.co/active_storage/sfx/2869/2869-preview.mp3').play().catch(() => {});
            }
            lastOrderId = data.latest_id;
        }
        @if(! (app()->bound('tenancy.context') && app('tenancy.context') === 'admin'))
        @if(auth()->user()->can('orders.view') && \App\Models\Tenant::menuOpen('orders', 'pos', 'express_pos', 'table_view', 'cds'))
        window.ordersFeed = AppRealtime.subscribe('orders-badge', {
            url: '{{ route("orders.check-pending") }}',
            immediate: true,
            onData: handlePendingOrders,
        });
        @endif
        @endif
        $(document).ready(function() {
            // ---------------- Sidebar ----------------
            var sidebar = document.getElementById('admin-sidebar');
            var overlay = document.getElementById('sidebar-overlay');
            var mobileToggler = document.getElementById('sidebar-toggler');
            var desktopToggler = document.getElementById('sidebar-toggler-desktop');
            var collapseBtn = document.getElementById('sidebar-collapse');
            var desktopQuery = window.matchMedia('(min-width: 992px)');
            var tooltips = [];

            // Tooltips: only while collapsed to icons
            sidebar.querySelectorAll('.sb-nav [data-title], .sb-footer [data-title], .sb-brand-link').forEach(function (el) {
                tooltips.push(bootstrap.Tooltip.getOrCreateInstance(el, {
                    title: el.getAttribute('data-title'), placement: 'right', trigger: 'hover focus', container: 'body'
                }));
            });

            function isCollapsed() { return desktopQuery.matches && sidebar.classList.contains('collapsed'); }

            function syncCollapsedState() {
                var collapsed = isCollapsed();
                tooltips.forEach(function (t) { collapsed ? t.enable() : (t.hide(), t.disable()); });
                collapseBtn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
                collapseBtn.querySelector('.sb-label').textContent = collapsed ? 'Expand sidebar' : 'Collapse sidebar';
                if (desktopToggler) {
                    var icon = desktopToggler.querySelector('i');
                    icon.classList.toggle('fa-outdent', collapsed);
                    icon.classList.toggle('fa-indent', !collapsed);
                    desktopToggler.setAttribute('aria-label', collapsed ? 'Expand sidebar' : 'Collapse sidebar');
                }
            }

            function setCollapsed(collapsed) {
                sidebar.classList.toggle('collapsed', collapsed);
                localStorage.setItem('sidebar-collapsed', collapsed);
                syncCollapsedState();
            }

            // Mobile drawer
            function openDrawer() {
                sidebar.classList.add('active-mobile');
                overlay.classList.add('show');
                document.body.classList.add('sb-drawer-open');
                if (mobileToggler) mobileToggler.setAttribute('aria-expanded', 'true');
                var close = document.getElementById('sidebar-close');
                if (close) close.focus();
            }
            function closeDrawer(returnFocus) {
                if (!sidebar.classList.contains('active-mobile')) return;
                sidebar.classList.remove('active-mobile');
                overlay.classList.remove('show');
                document.body.classList.remove('sb-drawer-open');
                if (mobileToggler) {
                    mobileToggler.setAttribute('aria-expanded', 'false');
                    if (returnFocus) mobileToggler.focus();
                }
            }

            if (mobileToggler) {
                mobileToggler.setAttribute('aria-controls', 'admin-sidebar');
                mobileToggler.setAttribute('aria-expanded', 'false');
                mobileToggler.setAttribute('aria-label', 'Open menu');
                mobileToggler.addEventListener('click', function () {
                    sidebar.classList.contains('active-mobile') ? closeDrawer(true) : openDrawer();
                });
            }
            overlay.addEventListener('click', function () { closeDrawer(true); });
            document.getElementById('sidebar-close').addEventListener('click', function () { closeDrawer(true); });
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape') closeDrawer(true);
            });
            // Close the drawer after choosing a page (not when opening/closing a group)
            sidebar.querySelectorAll('.sb-nav a').forEach(function (a) {
                a.addEventListener('click', function () { if (!desktopQuery.matches) closeDrawer(false); });
            });
            desktopQuery.addEventListener('change', function () { closeDrawer(false); syncCollapsedState(); });

            // Desktop collapse: sidebar button and the existing top-bar button
            collapseBtn.addEventListener('click', function () { setCollapsed(!sidebar.classList.contains('collapsed')); });
            if (desktopToggler) desktopToggler.addEventListener('click', function () { setCollapsed(!sidebar.classList.contains('collapsed')); });

            // Collapsed sidebar: a group icon expands the sidebar and opens that group
            sidebar.querySelectorAll('.sb-toggle').forEach(function (btn) {
                btn.addEventListener('click', function (e) {
                    if (!isCollapsed()) return;
                    e.preventDefault();
                    e.stopPropagation(); // keep Bootstrap from toggling it closed
                    setCollapsed(false);
                    bootstrap.Collapse.getOrCreateInstance(document.querySelector(btn.getAttribute('data-bs-target')), { toggle: false }).show();
                });
            });

            // Remember which groups are open
            function saveOpenGroups() {
                var open = Array.prototype.map.call(sidebar.querySelectorAll('.sb-sub.show'), function (el) { return el.id; });
                localStorage.setItem('sidebar-open-groups', JSON.stringify(open));
            }
            sidebar.querySelectorAll('.sb-sub').forEach(function (panel) {
                panel.addEventListener('shown.bs.collapse', saveOpenGroups);
                panel.addEventListener('hidden.bs.collapse', saveOpenGroups);
            });

            // Keep the current page's link in view in a long menu
            var current = sidebar.querySelector('.sb-nav [aria-current="page"]');
            if (current) current.scrollIntoView({ block: 'nearest' });

            syncCollapsedState();
            // Enable transitions only after the initial state is painted
            requestAnimationFrame(function () { sidebar.classList.add('sb-ready'); });
        });

        $('#notif-trigger').on('click', () => $('#bell-dot').hide());
    </script>
    @yield("scripts")
</body>
</html>