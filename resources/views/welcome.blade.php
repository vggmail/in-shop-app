<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
    <title>{{ $tenant_info->name ?? 'Fast Food Hub' }} - Fresh Burgers, Pizza & More | Order Online</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Outfit:wght@300;400;600;800&display=swap" rel="stylesheet">
    <meta name="theme-color" content="#ffffff">
    <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}">
    <link rel="manifest" href="{{ asset('manifest.json') }}">

    <style>
        /* ─── DESIGN TOKENS ─── */
        :root {
            --brand: #D4145A; --brand-600: #B30F4B; --brand-50: #FDEEF3; --brand-rgb: 212, 20, 90;
            --ink: #18181D; --muted: #8B8B96; --line: #E8E8EE; --bg: #F6F6F9; --surface: #FFFFFF;
            --radius-lg: 18px; --radius-md: 14px;
            --nav-h: 68px;
            --bs-primary: #D4145A; --bs-primary-rgb: 212, 20, 90;
            --bs-link-color: #D4145A; --bs-link-hover-color: #B30F4B;
        }
        .btn-primary {
            --bs-btn-bg: var(--brand); --bs-btn-border-color: var(--brand);
            --bs-btn-hover-bg: var(--brand-600); --bs-btn-hover-border-color: var(--brand-600);
            --bs-btn-active-bg: var(--brand-600); --bs-btn-active-border-color: var(--brand-600);
            --bs-btn-disabled-bg: var(--brand); --bs-btn-disabled-border-color: var(--brand);
            --bs-btn-focus-shadow-rgb: var(--brand-rgb);
        }
        body { font-family: "Inter", system-ui, -apple-system, sans-serif; background: var(--bg); color: var(--ink); overflow-x: hidden; padding-bottom: calc(var(--nav-h) + 96px); -webkit-font-smoothing: antialiased; }
        .no-scrollbar { scrollbar-width: none; }
        .no-scrollbar::-webkit-scrollbar { display: none; }
        @media (max-width: 767.98px) { .app-shell { padding: 0 16px; } }

        /* ─── HEADER ─── */
        .app-header { padding: 18px 0 4px; }
        .brand-mark { font-weight: 800; font-style: italic; color: var(--brand); font-size: 20px; letter-spacing: -0.5px; line-height: 1; }
        .brand-logo { height: 34px; max-width: 140px; object-fit: contain; border-radius: 8px; }
        .steps { display: flex; align-items: center; }
        .steps .dot { width: 9px; height: 9px; border-radius: 50%; background: #CACAD3; }
        .steps .bar { width: 26px; height: 2px; background: #CACAD3; }
        .steps .on { background: var(--brand); }
        .page-greet { font-size: 13px; font-weight: 600; color: var(--brand); margin: 20px 0 4px; }
        .page-title { font-size: 30px; font-weight: 800; letter-spacing: -1px; line-height: 1.12; margin: 0; }
        .page-sub { color: var(--muted); font-size: 13px; margin: 6px 0 0; }
        .info-card { margin-top: 18px; border: 1.5px solid var(--line); background: var(--surface); border-radius: var(--radius-lg); padding: 12px 12px 12px 16px; display: flex; align-items: center; justify-content: space-between; gap: 12px; }
        .info-label { font-size: 12px; color: var(--muted); font-weight: 500; }
        .info-value { font-size: 18px; font-weight: 700; letter-spacing: -0.3px; }
        .chip-action { color: var(--brand); background: var(--brand-50); font-weight: 700; font-size: 13px; padding: 9px 14px; border-radius: 999px; text-decoration: none; border: 0; white-space: nowrap; display: inline-flex; align-items: center; gap: 6px; }
        .chip-action:hover { color: var(--brand-600); }

        /* ─── SECTIONS ─── */
        .section-head { display: flex; align-items: baseline; justify-content: space-between; gap: 8px; margin: 26px 0 12px; }
        .section-title { font-size: 20px; font-weight: 700; letter-spacing: -0.4px; margin: 0; }
        .section-meta { font-size: 12px; color: var(--brand); font-weight: 600; }
        .h-scroll { display: flex; gap: 12px; overflow-x: auto; margin: 0 -16px; padding: 0 16px 4px; scroll-snap-type: x mandatory; }
        .h-scroll > * { scroll-snap-align: start; }

        /* ─── CATEGORY BAR ─── */
        .cat-bar { position: sticky; top: 0; z-index: 20; background: var(--bg); margin: 0 -16px; padding: 8px 16px 10px; display: flex; gap: 8px; overflow-x: auto; }
        body.banner-active .cat-bar { top: 56px; }
        .category-pill { background: var(--surface); border: 1.5px solid var(--line); padding: 8px 16px; border-radius: 999px; white-space: nowrap; cursor: pointer; transition: background .2s, color .2s, border-color .2s; font-weight: 600; color: #4A4A55; font-size: 13px; user-select: none; }
        .category-pill.active { background: var(--brand); color: #fff; border-color: var(--brand); }

        /* ─── PRODUCT CARDS ─── */
        .food-card { background: var(--surface); border: 1.5px solid var(--line); border-radius: var(--radius-lg); padding: 8px; height: 100%; display: flex; flex-direction: column; cursor: pointer; transition: transform .15s ease, box-shadow .2s ease; }
        .food-card:active { transform: scale(0.97); }
        @media (hover: hover) { .food-card:hover { box-shadow: 0 10px 28px rgba(20,20,30,.08); } }
        .food-img { aspect-ratio: 4 / 3.2; border-radius: 12px; overflow: hidden; position: relative; background: #F0F0F4; display: flex; align-items: center; justify-content: center; color: #CDCDD5; flex-shrink: 0; }
        .food-badge { position: absolute; top: 8px; left: 8px; background: #fff; color: var(--ink); font-size: 11px; font-weight: 700; padding: 4px 9px; border-radius: 999px; box-shadow: 0 2px 8px rgba(0,0,0,.12); display: inline-flex; align-items: center; gap: 4px; }
        .food-badge i { color: var(--brand); font-size: 10px; }
        .food-share { position: absolute; top: 8px; right: 8px; width: 30px; height: 30px; border-radius: 50%; background: rgba(255,255,255,.95); color: #1FAF5A; display: flex; align-items: center; justify-content: center; font-size: 15px; text-decoration: none; box-shadow: 0 2px 8px rgba(0,0,0,.12); }
        .food-body { padding: 10px 4px 2px; display: flex; flex-direction: column; flex: 1; }
        .food-name { font-size: 15px; font-weight: 600; margin: 0 0 2px; line-height: 1.3; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
        .food-desc { font-size: 12px; color: var(--muted); margin: 0 0 8px; display: -webkit-box; -webkit-line-clamp: 1; -webkit-box-orient: vertical; overflow: hidden; }
        .food-foot { margin-top: auto; display: flex; align-items: center; justify-content: space-between; gap: 6px; }
        .price { font-size: 16px; font-weight: 700; letter-spacing: -0.3px; white-space: nowrap; }
        .price-old { font-size: 11px; color: var(--muted); text-decoration: line-through; font-weight: 500; margin-left: 3px; }
        .add-fab { width: 34px; height: 34px; border-radius: 50%; background: var(--brand); color: #fff; border: 0; display: flex; align-items: center; justify-content: center; flex-shrink: 0; font-size: 14px; box-shadow: 0 4px 12px rgba(var(--brand-rgb), .3); }
        .deal-card { flex: 0 0 172px; }
        .deal-card .food-img { aspect-ratio: 4 / 3; }

        /* ─── COUPONS ─── */
        .coupon-pill { flex: 0 0 auto; min-width: 170px; background: var(--brand-50); border: 1.5px dashed rgba(var(--brand-rgb), .45); border-radius: var(--radius-md); padding: 10px 14px; cursor: pointer; }
        .coupon-off { font-size: 12px; font-weight: 700; color: var(--brand); }
        .coupon-code { font-weight: 800; letter-spacing: 1px; font-size: 15px; }
        .coupon-min { font-size: 10px; color: var(--muted); }

        /* ─── BOTTOM NAV ─── */
        .bottom-nav { position: fixed; bottom: 0; left: 0; right: 0; margin: 0 auto; max-width: 640px; background: var(--surface); height: calc(var(--nav-h) + env(safe-area-inset-bottom)); padding-bottom: env(safe-area-inset-bottom); display: flex; align-items: center; justify-content: space-around; border-top: 1px solid var(--line); z-index: 1040; }
        .nav-item { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 4px; color: #A0A0AB; text-decoration: none; font-size: 11px; font-weight: 600; min-width: 72px; height: 56px; position: relative; transition: color .2s; }
        .nav-item i { font-size: 18px; }
        .nav-item.active { color: var(--brand); }
        .nav-item.active::before { content: ""; position: absolute; top: -6px; width: 22px; height: 3px; border-radius: 0 0 3px 3px; background: var(--brand); }

        /* ─── CART BAR ─── */
        .cart-float { position: fixed; left: 0; right: 0; bottom: calc(var(--nav-h) + env(safe-area-inset-bottom)); margin: 0 auto; max-width: 640px; background: var(--surface); padding: 12px 16px; display: none; align-items: center; justify-content: space-between; gap: 12px; z-index: 1039; cursor: pointer; border-radius: 22px 22px 0 0; box-shadow: 0 -10px 30px rgba(20,20,30,.08); }
        .cart-label { font-size: 13px; color: var(--muted); font-weight: 500; }
        .cart-count-line { font-size: 20px; font-weight: 700; letter-spacing: -0.4px; line-height: 1.2; }
        .cart-count-line i { font-size: 12px; color: var(--muted); margin-left: 4px; }
        .btn-brand { background: var(--brand); color: #fff; border: 0; border-radius: 999px; padding: 14px 22px; font-weight: 700; font-size: 15px; box-shadow: 0 8px 20px rgba(var(--brand-rgb), .28); white-space: nowrap; transition: background .2s, transform .15s; }
        .btn-brand:hover { background: var(--brand-600); color: #fff; }
        .btn-brand:active { transform: scale(.97); }

        .whatsapp-float { position: fixed; bottom: calc(var(--nav-h) + 96px); right: 16px; background: #25d366; color: white; width: 48px; height: 48px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 26px; box-shadow: 0 6px 16px rgba(0,0,0,0.2); z-index: 1000; text-decoration: none; transition: transform .2s; }
        .whatsapp-float:hover { transform: scale(1.08); color: white; }

        /* ─── MODALS (bottom sheet on mobile) ─── */
        .modal-content { border-radius: 26px; border: none; overflow: hidden; }
        @media (max-width: 575.98px) {
            .modal.sheet .modal-dialog { margin: 0; max-width: 100%; min-height: 100%; height: 100%; display: flex; align-items: flex-end; }
            .modal.sheet.fade .modal-dialog { transform: translateY(100%); transition: transform .32s cubic-bezier(.16,1,.3,1); }
            .modal.sheet.show .modal-dialog { transform: none; }
            .modal.sheet .modal-content { border-radius: 26px 26px 0 0; max-height: 94vh; width: 100%; padding-bottom: env(safe-area-inset-bottom); }
            .sheet-handle { position: absolute; top: 8px; left: 50%; transform: translateX(-50%); width: 40px; height: 5px; border-radius: 3px; background: rgba(0,0,0,.18); z-index: 5; }
        }
        .modal .form-control, .modal .form-select { background: #fff !important; border: 1.5px solid var(--line) !important; border-radius: var(--radius-md) !important; box-shadow: none !important; }
        .modal .form-control:focus, .modal .form-select:focus { border-color: var(--brand) !important; box-shadow: 0 0 0 3px rgba(var(--brand-rgb), .12) !important; }
        .modal .btn.rounded-pill.btn-primary { padding-top: 12px !important; padding-bottom: 12px !important; }

        .icon-btn { width: 40px; height: 40px; border-radius: 50%; border: 0; background: transparent; color: var(--ink); display: inline-flex; align-items: center; justify-content: center; font-size: 18px; margin-left: -8px; }
        .icon-btn:hover { background: #F1F1F5; }

        /* Food modal */
        .modal-food-img { aspect-ratio: 4 / 3; max-height: 320px; width: 100%; }
        .modal-close-btn { position: absolute; top: 14px; right: 14px; z-index: 1060; background-color: rgba(255,255,255,.95); border-radius: 50%; padding: 10px; opacity: 1; box-shadow: 0 4px 12px rgba(0,0,0,.15); }
        .m-title { font-weight: 800; letter-spacing: -0.6px; font-size: 1.5rem; padding-right: 40px; margin-bottom: 6px; }
        .m-desc { color: var(--muted); font-size: 14px; margin-bottom: 0; line-height: 1.5; }
        .modal-section-label { font-size: 14px; font-weight: 700; color: var(--ink); margin-bottom: 10px; display: block; }
        .food-tags { display: flex; flex-wrap: wrap; gap: 4px; margin: 2px 0 4px; }
        .food-tags span { font-size: 10px; font-weight: 600; line-height: 1.6; padding: 0 6px; border-radius: 6px; background: var(--brand-50); color: var(--brand); }
        .variant-btn, .extra-btn { transition: all .15s ease; border: 1.5px solid var(--line) !important; background: #fff !important; color: #44444E !important; font-weight: 600 !important; font-size: 13px !important; }
        .btn-check:checked + .variant-btn, .btn-check:checked + .extra-btn { border-color: var(--brand) !important; background: var(--brand-50) !important; color: var(--brand) !important; }
        .sheet-footer { border-top: 1px solid var(--line); padding: 12px 16px; flex-wrap: nowrap; gap: 12px; }
        .sheet-footer > * { margin: 0; }
        .qty-stepper { display: flex; align-items: center; gap: 14px; flex-shrink: 0; }
        .qty-stepper .q-val { font-weight: 700; font-size: 17px; min-width: 18px; text-align: center; }
        .q-btn { width: 38px; height: 38px; border-radius: 50%; border: 1.5px solid #D5D5DD; background: #fff; color: var(--ink); display: flex; align-items: center; justify-content: center; font-size: 13px; padding: 0; transition: transform .1s; }
        .q-btn.plus { border-color: var(--brand); color: var(--brand); }
        .q-btn:active { transform: scale(.9); }
        .add-to-cart-btn { background: var(--brand); color: #fff !important; border: none; padding: 14px; border-radius: 999px !important; font-weight: 700 !important; font-size: 15px; box-shadow: 0 8px 20px rgba(var(--brand-rgb), .28) !important; transition: background .2s; }
        .add-to-cart-btn:hover { background: var(--brand-600); }
        .add-to-cart-btn:disabled { background: #C9C9D1; box-shadow: none !important; opacity: 1; }

        /* Checkout */
        .co-header { padding: 18px 20px 6px; }
        .co-title { font-size: 28px; font-weight: 800; letter-spacing: -1px; margin: 14px 0 0; }
        .info-row { border: 1.5px solid var(--line); border-radius: var(--radius-md); padding: 13px 16px; display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 10px; }
        .info-row .info-label { font-size: 14px; color: #55555F; }
        .info-row .info-val { font-size: 15px; font-weight: 700; }
        .field-box { border: 1.5px solid var(--line); border-radius: var(--radius-md); padding: 8px 16px 6px; background: #fff; transition: border-color .2s, box-shadow .2s; }
        .field-box:focus-within { border-color: var(--brand); box-shadow: 0 0 0 3px rgba(var(--brand-rgb), .12); }
        .field-box:has(.is-invalid) { border-color: #dc3545; }
        .field-box label { font-size: 11px; color: var(--muted); font-weight: 600; display: block; margin: 0; }
        .modal .field-box .form-control, .modal .field-box .form-select { border: 0 !important; padding: 2px 0 !important; background-color: transparent !important; box-shadow: none !important; font-size: 15px; font-weight: 600; border-radius: 0 !important; }
        .co-section { font-size: 18px; font-weight: 700; letter-spacing: -0.3px; margin: 22px 0 10px; }
        .co-item { position: relative; display: flex; gap: 12px; border: 1.5px solid var(--line); border-radius: var(--radius-lg); padding: 10px; margin-bottom: 10px; background: #fff; }
        .co-item.is-out { opacity: .55; }
        .co-thumb { width: 76px; height: 76px; border-radius: 12px; overflow: hidden; background: #F0F0F4; flex-shrink: 0; display: flex; align-items: center; justify-content: center; color: #C5C5CF; font-size: 22px; }
        .co-thumb img { width: 100%; height: 100%; object-fit: cover; }
        .co-info { flex: 1; min-width: 0; display: flex; flex-direction: column; }
        .co-name { font-weight: 600; font-size: 15px; padding-right: 24px; line-height: 1.3; }
        .co-variant { font-size: 12px; color: var(--muted); margin-top: 2px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .co-foot { margin-top: auto; padding-top: 6px; display: flex; align-items: center; justify-content: space-between; }
        .co-price { font-weight: 700; font-size: 16px; }
        .qty-mini { display: flex; align-items: center; gap: 10px; }
        .qty-mini span { font-weight: 600; font-size: 14px; min-width: 14px; text-align: center; }
        .qty-mini .q-btn { width: 30px; height: 30px; font-size: 11px; }
        .co-remove { position: absolute; top: 8px; right: 8px; border: 0; background: transparent; color: #B0B0BA; font-size: 13px; width: 26px; height: 26px; border-radius: 50%; }
        .co-remove:hover { background: #F3F3F6; color: var(--brand); }
        .co-out { font-size: 11px; font-weight: 700; color: #dc3545; margin-top: 4px; }
        .co-empty { text-align: center; color: var(--muted); font-size: 14px; padding: 18px 0; }
        .seg { background: #F0F0F4; border-radius: var(--radius-md); padding: 4px; display: flex; gap: 4px; }
        .seg .btn { flex: 1; border: 0; border-radius: 11px !important; font-weight: 600; color: #5A5A66; font-size: 13px; padding: 10px 6px; }
        .seg .btn-check:checked + .btn { background: #fff; color: var(--brand); box-shadow: 0 2px 8px rgba(20,20,30,.08); }
        .pay-opt { width: 100%; border: 1.5px solid var(--line) !important; border-radius: var(--radius-md) !important; background: #fff; color: #44444E; font-weight: 600; padding: 14px 10px; }
        .btn-check:checked + .pay-opt { border-color: var(--brand) !important; background: var(--brand-50); color: var(--brand); }
        .addr-chip { flex: 0 0 auto; background: #fff; border: 1.5px solid var(--line); border-radius: 999px; padding: 8px 14px; font-size: 13px; font-weight: 600; cursor: pointer; white-space: nowrap; }
        .addr-chip.active { border-color: var(--brand); background: var(--brand-50); color: var(--brand); }
        .co-footer { border-top: 1px solid var(--line); padding: 14px 20px 16px; }
        .co-footer > * { margin: 0; }
        .sum-line { display: flex; justify-content: space-between; font-size: 14px; color: var(--muted); margin-bottom: 6px; }
        .sum-line.total { color: var(--ink); font-size: 17px; font-weight: 700; margin-bottom: 12px; }
        .place-order-btn { background: var(--brand); border: none; padding: 15px; border-radius: 999px !important; font-weight: 700 !important; font-size: 16px; letter-spacing: 0.2px; box-shadow: 0 8px 20px rgba(var(--brand-rgb), .28) !important; color: white !important; transition: background .2s; }
        .place-order-btn:hover { background: var(--brand-600); }
        #placeOrderBtn.btn-secondary { border-radius: 999px !important; padding: 15px; font-weight: 700; font-size: 14px; }

        /* ─── TOP INSTALL BANNER ─── */
        .install-banner { position: fixed; top: 0; left: 0; right: 0; background: #18181D; color: white; padding: 12px 16px; z-index: 1060; display: flex; align-items: center; justify-content: space-between; gap: 12px; transform: translateY(-100%); transition: transform 0.4s cubic-bezier(0.16, 1, 0.3, 1); box-shadow: 0 4px 12px rgba(0,0,0,0.1); }
        .install-banner.show { transform: translateY(0); }
        .banner-content { display: flex; align-items: center; gap: 10px; flex: 1; }
        .banner-icon { width: 32px; height: 32px; border-radius: 8px; }
        .banner-text { font-size: 13px; font-weight: 600; line-height: 1.2; }
        .banner-actions { display: flex; align-items: center; gap: 12px; }
        .btn-banner-install { background: var(--brand); color: white; border: none; padding: 7px 14px; border-radius: 999px; font-size: 12px; font-weight: 700; }
        .btn-banner-close { background: transparent; color: rgba(255,255,255,0.5); border: none; font-size: 18px; padding: 0; cursor: pointer; }
        body.banner-active { padding-top: 56px; }

        /* ─── SKELETON SHIMMER LOADER ─── */
        @keyframes shimmer { 0% { background-position: -200% 0; } 100% { background-position: 200% 0; } }
        .skeleton { background: linear-gradient(90deg, #EFEFF3 25%, #E3E3E9 50%, #EFEFF3 75%); background-size: 200% 100%; animation: shimmer 1.5s infinite linear; }
        #app-loader { position: fixed; inset: 0; background: var(--bg); z-index: 9999; transition: opacity 0.3s ease-in-out; overflow-y: auto; padding-bottom: 90px; }
        .skeleton-pill { flex-shrink: 0; }
        .skeleton-card-wrapper { background: white; border: 1.5px solid var(--line); border-radius: var(--radius-lg); height: 100%; }
        .skeleton-text { border-radius: 6px; }

        /* ─── NATIVE IMAGE FADE IN ─── */
        .skeleton-img-container { position: relative; background: #E8E8EE; overflow: hidden; }
        .fade-in-on-load { opacity: 0; transition: opacity 0.4s cubic-bezier(0.25, 0.46, 0.45, 0.94); }
        .fade-in-on-load.loaded { opacity: 1; }

        @include('partials.item-art-css')

        /* ─── DESKTOP (≥768px): same shell as the /customer/orders page ─── */
        @media (min-width: 768px) {
            :root {
                --brand: #ff4757; --brand-600: #ff3848; --brand-50: #fff1f2; --brand-rgb: 255, 71, 87;
                --bs-primary: #ff4757; --bs-primary-rgb: 255, 71, 87; --bs-link-color: #ff4757; --bs-link-hover-color: #ff3848;
                --ink: #2f3542; --bg: #f8f9fa; --nav-h: 75px;
            }
            body { font-family: "Outfit", sans-serif; background: #f8f9fa; padding-bottom: 90px; }
            .app-header { padding-top: 1.5rem; }
            .app-header .steps, .app-header .info-card { display: none !important; }
            .page-greet { margin-top: 18px; }
            .page-title { font-size: 2rem; letter-spacing: -1px; }
            .h-scroll { margin: 0; padding: 0 0 6px; }
            .cat-bar { margin: 0; padding: 8px 0 12px; }
            .food-card { border: none; border-radius: 20px; padding: 0; overflow: hidden; box-shadow: 0 5px 15px rgba(0,0,0,0.05); transition: 0.3s; }
            .food-card:hover { transform: translateY(-3px); box-shadow: 0 8px 25px rgba(0,0,0,0.1); }
            .food-img { border-radius: 0; }
            .food-body { padding: 14px 16px 16px; }
            .bottom-nav { max-width: none; height: 75px; padding: 0 10px; background: rgba(255,255,255,0.95); backdrop-filter: blur(10px); border-radius: 30px 30px 0 0; box-shadow: 0 -5px 25px rgba(0,0,0,0.05); }
            .nav-item { width: 60px; min-width: 0; height: 60px; gap: 0; color: #999; font-size: 11px; transition: 0.3s; }
            .nav-item i { margin-bottom: 4px; }
            .nav-item.active::before { display: none; }
            .cart-float { bottom: 85px; max-width: 560px; border-radius: 50px; padding: 10px 10px 10px 26px; box-shadow: 0 10px 30px rgba(0,0,0,0.15); }
            .cart-label { font-size: 12px; }
            .cart-count-line { font-size: 17px; }
            .whatsapp-float { bottom: 155px; right: 20px; width: 50px; height: 50px; font-size: 28px; }
        }
    </style>
</head>
<body>
    <!-- App Loader (Native Skeleton Shell) -->
    <div id="app-loader">
        <div class="container app-shell pt-3">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div class="skeleton skeleton-text" style="width: 90px; height: 22px;"></div>
                <div class="skeleton skeleton-text" style="width: 70px; height: 8px;"></div>
            </div>
            <div class="skeleton skeleton-text mb-2" style="width: 45%; height: 12px;"></div>
            <div class="skeleton skeleton-text mb-4" style="width: 80%; height: 30px;"></div>
            <div class="skeleton mb-4" style="height: 64px; border-radius: 18px;"></div>
            <div class="d-flex overflow-hidden gap-2 mb-4">
                <div class="skeleton skeleton-pill" style="width: 80px; height: 36px; border-radius: 30px;"></div>
                <div class="skeleton skeleton-pill" style="width: 100px; height: 36px; border-radius: 30px;"></div>
                <div class="skeleton skeleton-pill" style="width: 90px; height: 36px; border-radius: 30px;"></div>
                <div class="skeleton skeleton-pill" style="width: 110px; height: 36px; border-radius: 30px;"></div>
            </div>
            <div class="row g-3">
                @for ($k = 0; $k < 4; $k++)
                <div class="col-6 col-md-4 col-lg-3">
                    <div class="skeleton-card-wrapper p-2">
                        <div class="skeleton mb-3" style="aspect-ratio: 4 / 3.2; border-radius: 12px;"></div>
                        <div class="skeleton skeleton-text mb-2" style="width: 70%; height: 14px;"></div>
                        <div class="d-flex justify-content-between align-items-center mt-3">
                            <div class="skeleton skeleton-text" style="width: 40%; height: 16px;"></div>
                            <div class="skeleton rounded-circle" style="width: 34px; height: 34px;"></div>
                        </div>
                    </div>
                </div>
                @endfor
            </div>
        </div>
        <div class="bg-white d-flex align-items-center justify-content-around border-top" style="position: fixed; bottom: 0; left: 0; right: 0; height: 68px; z-index: 10000;">
            <div class="skeleton rounded-circle" style="width: 28px; height: 28px;"></div>
            <div class="skeleton rounded-circle" style="width: 28px; height: 28px;"></div>
            <div class="skeleton rounded-circle" style="width: 28px; height: 28px;"></div>
        </div>
    </div>
    <script>
        window.addEventListener('DOMContentLoaded', function() {
            var loader = document.getElementById('app-loader');
            if (loader) {
                loader.style.opacity = '0';
                setTimeout(function() {
                    loader.remove();
                }, 350);
            }
        });
    </script>

    <!-- Custom Top Install Banner -->
    <div id="installBanner" class="install-banner">
        <div class="banner-content">
            <img src="{{ asset('in_shop_app_icon.png') }}" alt="Icon" class="banner-icon">
            <div class="banner-text">Install In-Shop App for better experience</div>
        </div>
        <div class="banner-actions">
            <button id="btnBannerInstall" class="btn-banner-install">Install</button>
            <button id="btnBannerClose" class="btn-banner-close">&times;</button>
        </div>
    </div>

    @php
        $hour = now()->hour;
        if($hour < 12) $greet = "Good Morning";
        elseif($hour < 17) $greet = "What's for lunch";
        elseif($hour < 21) $greet = "Good Evening";
        else $greet = "Late Night Cravings";

        $name = isset($customer) ? explode(' ', $customer->name)[0] : '';
    @endphp

    <!-- Bottom App Navigation -->
    <nav class="bottom-nav">
        <a href="{{ url('/') }}" class="nav-item active">
            <i class="fas fa-utensils"></i>
            <span>Menu</span>
        </a>
        <a href="{{ route('customer.orders') }}" class="nav-item">
            <i class="fas fa-receipt"></i>
            <span>My Orders</span>
        </a>
        @if(isset($customer))
            <a href="{{ route('customer.profile') }}" class="nav-item">
                <i class="fas fa-user-circle"></i>
                <span>Profile</span>
            </a>
        @else
            <a href="javascript:void(0)" class="nav-item" onclick="new bootstrap.Modal(document.getElementById('loginModal')).show()">
                <i class="fas fa-sign-in-alt"></i>
                <span>Login</span>
            </a>
        @endif
    </nav>

    <main class="container app-shell">
        <!-- Header -->
        <header class="app-header">
            <div class="d-flex justify-content-between align-items-center">
                @if(!empty($tenant_info->logo))
                    <img src="{{ asset($tenant_info->logo) }}" class="brand-logo" alt="{{ $tenant_info->name ?? 'Logo' }}">
                @else
                    <span class="brand-mark">{{ $tenant_info->name ?? 'Fast Food Hub' }}</span>
                @endif
                <div class="steps" aria-hidden="true">
                    <span class="dot on"></span><span class="bar"></span><span class="dot"></span><span class="bar"></span><span class="dot"></span>
                </div>
            </div>

            <p class="page-greet">{{ $greet }}{{ $name ? ', ' . $name : '' }}! 👋</p>
            <h1 class="page-title">What would you like to eat today?</h1>
            <p class="page-sub">{{ $tenant_info->tagline ?? 'Fresh • Fast • Delicious' }}</p>

            <div class="info-card">
                <div class="min-w-0">
                    <div class="info-label">Ordering as</div>
                    <div class="info-value text-truncate">{{ isset($customer) ? $customer->name : 'Guest' }}</div>
                </div>
                @if(isset($customer))
                    <a href="{{ route('customer.profile') }}" class="chip-action">Profile <i class="fas fa-chevron-right" style="font-size: 10px;"></i></a>
                @else
                    <button type="button" class="chip-action" onclick="new bootstrap.Modal(document.getElementById('loginModal')).show()">Login <i class="fas fa-sign-in-alt"></i></button>
                @endif
            </div>
        </header>

        @if($qrTable)
        <form action="{{ route('table.leave', [], false) }}" method="POST" id="qr-table" class="d-flex align-items-center justify-content-between gap-2 rounded-4 px-3 py-2 my-3" style="background: var(--brand-50);">
            @csrf
            <div class="fw-bold"><i class="fas fa-chair me-2"></i>You are at {{ $qrTable->label }} <span class="text-muted fw-normal small">· {{ $qrTable->section }}</span></div>
            <button type="submit" class="btn btn-link btn-sm text-muted p-0 text-nowrap">Not here?</button>
        </form>
        @endif

        @if(isset($recentItems) && $recentItems->count() > 0)
        <section>
            <div class="section-head">
                <h2 class="section-title">Ready for seconds?</h2>
                <span class="section-meta">Ordered before</span>
            </div>
            <div class="h-scroll no-scrollbar">
                @foreach($recentItems as $ri)
                <div class="food-card deal-card" data-food="{{ $ri->food_type }}" onclick="openFoodModal({{ $ri->id }}, '{{ addslashes($ri->name) }}', '{{ addslashes($ri->description) }}', {{ $ri->price }}, {{ json_encode($ri->variants) }}, {{ json_encode($ri->extras) }}, '{{ $ri->feature_image }}', '{{ addslashes($ri->default_size) }}')">
                    <div class="food-img skeleton-img-container {{ ($ri->image || $ri->feature_image) ? 'skeleton' : 'no-photo' }}">
                        @if($ri->image || $ri->feature_image)
                            <img src="data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7" data-src="{{ asset('storage/'.$ri->feature_thumb) }}" class="w-100 h-100 object-fit-cover fade-in-on-load lazy-load" alt="{{ $ri->name }}">
                        @endif
                    </div>
                    <div class="food-body">
                        <h3 class="food-name"><span><x-food-mark :type="$ri->food_type" /> {{ $ri->name }}</span></h3>
                        <div class="food-foot">
                            <span class="price">₹{{ number_format($ri->price, 2) }}</span>@if($ri->on_happy_hour) <span class="price-old">₹{{ number_format($ri->mrp, 2) }}</span>@endif
                            <span class="add-fab" aria-hidden="true"><i class="fas fa-plus"></i></span>
                        </div>
                    </div>
                </div>
                @endforeach
            </div>
        </section>
        @endif

        @if(count($coupons) > 0)
        <section>
            <div class="section-head">
                <h2 class="section-title">Hot Deals Now!</h2>
                <span class="section-meta">{{ count($coupons) }} {{ Str::plural('offer', count($coupons)) }}</span>
            </div>
            <div class="h-scroll no-scrollbar">
                @foreach($coupons as $cpn)
                <div class="coupon-pill" onclick="copyCoupon('{{ $cpn->code }}')">
                    <div class="coupon-off"><i class="fas fa-tag me-1"></i>{{ $cpn->discount_percentage }}% OFF</div>
                    <div class="coupon-code">{{ $cpn->code }}</div>
                    <div class="coupon-min">Min order: ₹{{ $cpn->min_bill_amount }}</div>
                </div>
                @endforeach
            </div>
        </section>
        @endif

        <section>
            <div class="section-head mb-1">
                <h2 class="section-title">Menu</h2>
                <span class="section-meta">{{ count($items) }} items</span>
            </div>

            <x-food-filter :items="$items" class="mt-2" />

            <div class="cat-bar no-scrollbar">
                <div class="category-pill active" onclick="filterCat('all')">All</div>
                @foreach($categories as $c)<div class="category-pill" onclick="filterCat('{{ Str::slug($c->name) }}')">{{ $c->name }}</div>@endforeach
            </div>

            <div class="row g-3 mt-0" id="menu-grid">
                @foreach($items as $i)
                <div class="col-6 col-md-4 col-lg-3 food-item-box" data-food="{{ $i->food_type }}" data-cat="{{ Str::slug($i->category->name) }}">
                    <div class="food-card" onclick="openFoodModal({{ $i->id }}, '{{ addslashes($i->name) }}', '{{ addslashes($i->description) }}', {{ $i->price }}, {{ json_encode($i->variants) }}, {{ json_encode($i->extras) }}, '{{ $i->feature_image }}', '{{ addslashes($i->default_size) }}')">
                        <div class="food-img skeleton-img-container {{ ($i->image || $i->feature_image) ? 'skeleton' : 'no-photo' }}">
                            @if($i->image || $i->feature_image)
                                <img src="data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7" data-src="{{ asset('storage/'.$i->feature_thumb) }}" class="w-100 h-100 object-fit-cover fade-in-on-load lazy-load" alt="{{ $i->name }}">
                            @endif
                            @if($i->mrp && $i->mrp > $i->price)
                                <span class="food-badge"><i class="fas fa-bolt"></i>{{ round((($i->mrp - $i->price) / $i->mrp) * 100) }}% OFF</span>
                            @endif
                            @if(!empty($tenant_info->whatsapp_number))
                                <a href="https://wa.me/?text={{ urlencode('Check out this ' . $i->name . ' at ' . $tenant_info->name . ': ' . url('/')) }}" target="_blank" class="food-share" aria-label="Share on WhatsApp" onclick="event.stopPropagation();">
                                    <i class="fab fa-whatsapp"></i>
                                </a>
                            @endif
                        </div>
                        <div class="food-body">
                            <h3 class="food-name"><span><x-food-mark :type="$i->food_type" /> {{ $i->name }} {{ $i->default_size ? '- ' . $i->default_size : '' }}</span></h3>
                            @if($i->tags)<div class="food-tags">@foreach($i->tags as $tag)<span>{{ \App\Models\Item::TAGS[$tag] ?? $tag }}</span>@endforeach</div>@endif
                            <p class="food-desc">{{ $i->description ?? 'Delicious recipe prepared with fresh ingredients and special authentic spices.' }}</p>
                            <div class="food-foot">
                                <div class="text-truncate">
                                    <span class="price">₹{{ number_format($i->price, 2) }}</span>
                                    @if($i->mrp && $i->mrp > $i->price)
                                        <span class="price-old">₹{{ number_format($i->mrp, 2) }}</span>
                                    @endif
                                </div>
                                <span class="add-fab" aria-hidden="true"><i class="fas fa-plus"></i></span>
                            </div>
                        </div>
                    </div>
                </div>
                @endforeach
            </div>
        </section>
    </main>

    @include('partials.item-art')

    <!-- Cart Bar -->
    <div class="cart-float" id="cart-float" data-bs-toggle="modal" data-bs-target="#checkoutModal" style="display: none;">
        <div>
            <div class="cart-label">You've added</div>
            <div class="cart-count-line"><span id="cart-count">0</span> items <i class="fas fa-chevron-up"></i></div>
        </div>
        <button type="button" class="btn-brand">Continue · ₹<span id="cart-total-float">0.00</span></button>
    </div>

    <!-- Login Modal -->
    <div class="modal fade sheet" id="loginModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content shadow-lg"><div class="modal-body p-4">
        <button type="button" class="btn-close float-end" data-bs-dismiss="modal"></button>
        <h5 class="fw-bold mb-4">Customer Login</h5>
        <div style="display:none !important;"><input type="text" id="hp_login" name="honey_pot_field" tabindex="-1" autocomplete="off"></div>
        <div id="login-error-tag" class="alert alert-danger py-2 small fw-bold d-none mb-3 border-0 rounded-3"></div>
        <div id="login-phone-section">
            <label class="small fw-bold text-muted mb-2" style="font-size: 11px;">MOBILE NUMBER</label>
            <input type="tel" id="login-phone" maxlength="10" oninput="this.value = this.value.replace(/[^0-9]/g, '')" class="form-control form-control-lg border-0 bg-light rounded-3 mb-3" style="font-size: 16px;" placeholder="10-digit number">
            <button class="btn btn-primary w-100 rounded-pill fw-bold py-2" onclick="checkPhoneExists()"><i class="fas fa-arrow-right me-2"></i> Continue</button>
        </div>
        <div id="login-pin-section" class="d-none text-center">
            <p class="text-muted small mb-1" id="pin-modal-subtitle"></p>
            <h4 class="fw-bold mb-4" id="pin-modal-title"></h4>
            <div id="setup-name-box" class="mb-3 text-start d-none">
                <label class="small fw-bold text-muted mb-2" style="font-size: 11px;">YOUR NAME</label>
                <input type="text" id="login-name" class="form-control form-control-lg border-0 bg-light rounded-3" placeholder="Enter your full name">
            </div>
            <div class="mb-3 position-relative">
                <label id="pin-label" class="small fw-bold text-muted d-block mb-2"></label>
                <input type="password" id="login-pin" maxlength="4" class="form-control form-control-lg text-center fw-bold border-0 bg-light rounded-3" style="letter-spacing: 15px; font-size: 24px;" placeholder="****">
                <button type="button" class="btn btn-sm position-absolute top-50 end-0 translate-middle-y me-2 mt-2 text-muted border-0 shadow-none" onclick="togglePinVisibility('login-pin', 'pin-eye-icon')">
                    <i class="fas fa-eye" id="pin-eye-icon"></i>
                </button>
            </div>
            <div id="confirm-pin-box" class="mb-3 position-relative d-none">
                <label class="small fw-bold text-muted d-block mb-2">CONFIRM PIN</label>
                <input type="password" id="login-pin-confirm" maxlength="4" class="form-control form-control-lg text-center fw-bold border-0 bg-light rounded-3" style="letter-spacing: 15px; font-size: 24px;" placeholder="****">
                <button type="button" class="btn btn-sm position-absolute top-50 end-0 translate-middle-y me-2 mt-2 text-muted border-0 shadow-none" onclick="togglePinVisibility('login-pin-confirm', 'pin-eye-icon-confirm')">
                    <i class="fas fa-eye" id="pin-eye-icon-confirm"></i>
                </button>
            </div>
            <button class="btn btn-primary w-100 rounded-pill fw-bold py-2" id="login-submit-btn" onclick="processPinLogin()"><i class="fas fa-lock-open me-2"></i> Verify & Login</button>
            <div class="mt-2">
                @php
                    $wa_number = $tenant_info->whatsapp_number ?? $tenant_info->phone ?? '';
                    $wa_msg = "Hello, I forgot my PIN for " . ($tenant_info->name ?? 'the shop') . ". My registered phone number is: ";
                @endphp
                @if($wa_number)
                    <a id="wa-forgot-link" href="https://wa.me/{{ preg_replace('/[^0-9]/', '', $wa_number) }}?text={{ urlencode($wa_msg) }}" target="_blank" class="btn btn-link btn-sm text-success text-decoration-none small fw-bold">
                        <i class="fab fa-whatsapp me-1"></i> Forgot PIN? Contact Support
                    </a>
                @endif
            </div>
            <button class="btn btn-link btn-sm mt-1 text-muted text-decoration-none" onclick="goBackToLoginPhone()">Back</button>
        </div>
        <div id="forgot-otp-section" class="d-none text-center">
            <p class="text-muted small mb-1">Enter 4-digit OTP sent to</p>
            <h5 class="fw-bold mb-4" id="otp-phone-display"></h5>
            <div class="mb-3">
                <input type="password" id="forgot-otp" maxlength="4" oninput="this.value = this.value.replace(/[^0-9]/g, '')" class="form-control form-control-lg text-center fw-bold border-0 bg-light rounded-3" style="letter-spacing: 15px; font-size: 24px;" placeholder="****">
            </div>
            <button class="btn btn-primary w-100 rounded-pill fw-bold py-2" onclick="verifyForgotOtp()"><i class="fas fa-check-circle me-2"></i> Verify OTP</button>
            <button class="btn btn-link btn-sm mt-3 text-muted text-decoration-none" onclick="goBackToPinSection()">Back</button>
        </div>
        <div id="forgot-reset-section" class="d-none text-center">
            <h5 class="fw-bold mb-4">Reset Your PIN</h5>
            <div class="mb-3 text-start">
                <label class="small fw-bold text-muted d-block mb-2">NEW 4-DIGIT PIN</label>
                <input type="password" id="new-forgot-pin" maxlength="4" oninput="this.value = this.value.replace(/[^0-9]/g, '')" class="form-control form-control-lg text-center fw-bold border-0 bg-light rounded-3" style="letter-spacing: 15px; font-size: 24px;" placeholder="****">
            </div>
            <div class="mb-4 text-start">
                <label class="small fw-bold text-muted d-block mb-2">CONFIRM NEW PIN</label>
                <input type="password" id="new-forgot-pin-confirm" maxlength="4" oninput="this.value = this.value.replace(/[^0-9]/g, '')" class="form-control form-control-lg text-center fw-bold border-0 bg-light rounded-3" style="letter-spacing: 15px; font-size: 24px;" placeholder="****">
            </div>
            <button class="btn btn-primary w-100 rounded-pill fw-bold py-2" onclick="resetForgotPin()"><i class="fas fa-save me-2"></i> Save PIN & Login</button>
        </div>
    </div></div></div></div>

    <!-- Food Modal -->
    <div class="modal fade sheet" id="foodModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
        <div class="sheet-handle d-sm-none"></div>
        <button type="button" class="btn-close modal-close-btn" data-bs-dismiss="modal" aria-label="Close"></button>
        <div class="modal-body p-0">
            <div id="m-image-box" class="modal-food-img d-none skeleton-img-container skeleton">
                <img src="" id="m-food-image" class="w-100 h-100 object-fit-cover fade-in-on-load" alt="" onload="this.classList.add('loaded'); this.parentElement.classList.remove('skeleton');">
            </div>
            <div class="px-4 pt-4 pb-2">
                <h3 class="m-title" id="m-food-name">Food Name</h3>
                <p class="m-desc mb-4" id="m-food-desc"></p>

                <div id="m-variants-box" class="mb-4 d-none">
                    <label class="modal-section-label">Choose size</label>
                    <div id="m-variants-list" class="d-flex flex-nowrap overflow-auto gap-2 pb-1 no-scrollbar"></div>
                </div>

                <div id="m-modifiers"></div>

                <div id="m-extras-box" class="mb-3 d-none">
                    <label class="modal-section-label">Add extras</label>
                    <div id="m-extras-list" class="d-flex flex-nowrap overflow-auto gap-2 pb-1 no-scrollbar"></div>
                </div>
            </div>
        </div>
        <div class="modal-footer sheet-footer">
            <div class="qty-stepper">
                <button type="button" class="q-btn" onclick="updateModalQty(-1)" aria-label="Decrease"><i class="fas fa-minus"></i></button>
                <span class="q-val" id="m-qty">1</span>
                <button type="button" class="q-btn plus" onclick="updateModalQty(1)" aria-label="Increase"><i class="fas fa-plus"></i></button>
            </div>
            <button class="btn add-to-cart-btn flex-grow-1" onclick="addToCart()"><i class="fas fa-cart-plus me-2"></i> Add - ₹<span id="m-total">0.00</span></button>
        </div>
    </div></div></div>

    <!-- Checkout Modal -->
    <div class="modal fade sheet" id="checkoutModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
        <div class="co-header">
            <div class="d-flex justify-content-between align-items-center">
                <button type="button" class="icon-btn" data-bs-dismiss="modal" aria-label="Back to menu"><i class="fas fa-arrow-left"></i></button>
                <div class="steps" aria-hidden="true">
                    <span class="dot on"></span><span class="bar on"></span><span class="dot on"></span><span class="bar"></span><span class="dot"></span>
                </div>
            </div>
            <h4 class="co-title">Review &amp; Order!</h4>
        </div>
        <div class="modal-body px-4 pt-3">
            <div style="display:none !important;"><input type="text" id="hp_checkout" name="honey_pot_field" tabindex="-1" autocomplete="off"></div>

            @if(!isset($customer))
                <div class="field-box mb-2">
                    <label for="cust_name">Your name</label>
                    <input type="text" id="cust_name" class="form-control" value="" placeholder="Enter your name">
                    <div class="invalid-feedback fw-semibold" id="err-name" style="display:none;"></div>
                </div>
                <div class="field-box">
                    <label for="cust_phone">Mobile number</label>
                    <input type="tel" id="cust_phone" maxlength="10" oninput="this.value = this.value.replace(/[^0-9]/g, '')" class="form-control" value="" placeholder="10-digit number">
                    <div class="invalid-feedback fw-semibold" id="err-phone" style="display:none;"></div>
                </div>
            @else
                <div class="info-row">
                    <span class="info-label">Your name</span>
                    <span class="info-val text-truncate">{{ $customer->name }} <i class="fas fa-check-circle text-success ms-1" title="Verified"></i></span>
                </div>
                <div class="info-row mb-0">
                    <span class="info-label">Mobile</span>
                    <span class="info-val">{{ str_repeat('*', strlen($customer->phone) - 4) . substr($customer->phone, -4) }}</span>
                </div>
                <input type="hidden" id="cust_name" value="{{ $customer->name }}">
                <input type="hidden" id="cust_phone" value="{{ $customer->phone }}">
            @endif

            <div class="co-section">Your order</div>
            <div id="checkout-list"></div>

            <div class="co-section">Order type</div>
            @php
                $first_option = null;
                if ($tenant_info->dine_in_enabled) $first_option = 'Dine-in';
                elseif ($tenant_info->takeaway_enabled) $first_option = 'Takeaway';
                elseif ($tenant_info->home_delivery_enabled) $first_option = 'Home Delivery';
            @endphp
            <div class="seg mb-3">
                @if($tenant_info->dine_in_enabled)
                <input type="radio" class="btn-check" name="order_type" id="t-dine" value="Dine-in" {{ $first_option == 'Dine-in' ? 'checked' : '' }}>
                <label class="btn" for="t-dine"><i class="fas fa-chair me-1"></i> Dine-In</label>
                @endif

                @if($tenant_info->takeaway_enabled)
                <input type="radio" class="btn-check" name="order_type" id="t-away" value="Takeaway" {{ $first_option == 'Takeaway' ? 'checked' : '' }}>
                <label class="btn" for="t-away"><i class="fas fa-walking me-1"></i> Takeaway</label>
                @endif

                @if($tenant_info->home_delivery_enabled)
                <input type="radio" class="btn-check" name="order_type" id="t-delivery" value="Home Delivery" {{ $first_option == 'Home Delivery' ? 'checked' : '' }}>
                <label class="btn" for="t-delivery"><i class="fas fa-motorcycle me-1"></i> Delivery</label>
                @endif
            </div>

            <div class="mb-3" id="delivery-address-box" style="display: none;">
                @if(isset($customer) && $customer->addresses->count() > 0)
                    @php $default_addr = $customer->addresses->where('is_default', 1)->first() ?? $customer->addresses->first(); @endphp
                    <div class="d-flex overflow-auto gap-2 pb-2 mb-2 no-scrollbar" id="saved-addresses-list">
                        @foreach($customer->addresses as $addr)
                            <div class="addr-chip address-chip {{ $addr->id == $default_addr->id ? 'active' : '' }}" onclick="setSavedAddress('{{ addslashes($addr->street_address) }}', '{{ addslashes($addr->city) }}', '{{ addslashes($addr->state) }}', '{{ $addr->pincode }}', this)">
                                <i class="fas {{ $addr->label == 'Home' ? 'fa-home' : ($addr->label == 'Work' ? 'fa-briefcase' : 'fa-map-marker-alt') }} me-1"></i> {{ $addr->label }}
                            </div>
                        @endforeach
                        <div class="addr-chip address-chip {{ !$default_addr ? 'active' : '' }}" onclick="setSavedAddress('', '', '', '', this)">
                            <i class="fas fa-plus me-1"></i> New Address
                        </div>
                    </div>
                @endif

                <div id="new-address-fields" class="{{ isset($default_addr) ? 'd-none' : '' }}">
                    <div class="field-box mb-2">
                        <label for="street_address">Street address / Building</label>
                        <input type="text" id="street_address" class="form-control" placeholder="House no, street, area" value="{{ $default_addr->street_address ?? '' }}">
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <div class="field-box">
                                <label for="city">City</label>
                                <input type="text" id="city" class="form-control" placeholder="City" value="{{ $default_addr->city ?? '' }}">
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="field-box">
                                <label for="pincode">Pincode</label>
                                <input type="text" id="pincode" class="form-control" placeholder="Pincode" value="{{ $default_addr->pincode ?? '' }}">
                            </div>
                        </div>
                    </div>
                    <div class="field-box mb-2">
                        <label for="state">State</label>
                        <select id="state" class="form-select">
                            <option value="">Select State</option>
                            @php $states = ["Andhra Pradesh","Arunachal Pradesh","Assam","Bihar","Chhattisgarh","Goa","Gujarat","Haryana","Himachal Pradesh","Jharkhand","Karnataka","Kerala","Madhya Pradesh","Maharashtra","Manipur","Meghalaya","Mizoram","Nagaland","Odisha","Punjab","Rajasthan","Sikkim","Tamil Nadu","Telangana","Tripura","Uttar Pradesh","Uttarakhand","West Bengal","Delhi"]; @endphp
                            @foreach($states as $s)
                                <option value="{{ $s }}" {{ (isset($default_addr) && $default_addr->state == $s) ? 'selected' : '' }}>{{ $s }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                @if(isset($customer))
                    <div class="form-check mt-2 small" id="save-address-check-box">
                        <input class="form-check-input" type="checkbox" id="save_address" value="1">
                        <label class="form-check-label text-muted fw-semibold" for="save_address">Save this address</label>
                        <input type="text" id="address_label" class="form-control form-control-sm mt-2 d-none" style="font-size: 12px; width: 170px;" placeholder="Label (Home/Work)">
                    </div>
                @endif
            </div>

            <div class="field-box mb-3">
                <label for="table_number">{{ $qrTable ? 'Your table' : 'Table number (optional)' }}</label>
                <input type="text" id="table_number" class="form-control" maxlength="30" placeholder="e.g. 02" @if($qrTable) value="{{ $qrTable->name }}" readonly @endif>
            </div>

            @php
                $payMethods = $tenant_info->onlineMenuPaymentMethods(in_array('PayU', $activeGateways)); // the server accepts exactly these
            @endphp

            @if($payMethods)
            <div class="co-section">Payment</div>
            <div class="row g-2 mb-2">
                @if(in_array('Cash', $payMethods))
                <div class="col-6"><input type="radio" class="btn-check" name="payment_method" id="p-cash" value="Cash" checked><label class="btn pay-opt" for="p-cash"><i class="fas fa-money-bill-wave me-2"></i> Cash</label></div>
                @endif

                @if(in_array('UPI', $payMethods))
                {{-- Shown on phones (UPI apps); everywhere when it is the only way to pay --}}
                <div class="col-6 {{ $payMethods === ['UPI'] ? '' : 'd-none' }}" id="upi-option"><input type="radio" class="btn-check" name="payment_method" id="p-upi" value="UPI" @checked($payMethods === ['UPI'])><label class="btn pay-opt" for="p-upi"><i class="fas fa-mobile-alt me-2"></i> UPI</label></div>
                @endif
                @if(in_array('PayU', $payMethods))
                <div class="col-6"><input type="radio" class="btn-check" name="payment_method" id="p-payu" value="PayU" @checked(! in_array('Cash', $payMethods))><label class="btn pay-opt" for="p-payu"><i class="fas fa-credit-card me-2"></i> Online</label></div>
                @endif
            </div>
            @endif
        </div>
        <div class="modal-footer co-footer d-block">
            <div class="sum-line"><span>Total item(s)</span><span id="checkout-count">0</span></div>
            <div class="sum-line d-none" id="checkout-subtotal-row"><span>Subtotal</span><span>₹<span id="checkout-subtotal">0.00</span></span></div>
            <div class="sum-line d-none" id="checkout-gst"><span data-gst-label>GST</span><span data-gst-amount></span></div>
            <div class="sum-line total"><span>Total</span><span>₹<span id="checkout-total">0.00</span></span></div>
            @if(!$tenant_info->dine_in_enabled && !$tenant_info->takeaway_enabled && !$tenant_info->home_delivery_enabled)
                <div class="alert alert-warning rounded-4 text-center fw-bold mb-0">
                    <i class="fas fa-exclamation-triangle me-2"></i> Ordering is currently disabled for this branch.
                </div>
            @else
                <div id="checkout-error-msg" class="alert alert-danger rounded-4 fw-semibold small py-2 mb-2 d-none" role="alert"></div>
                <button class="btn place-order-btn w-100" id="placeOrderBtn" onclick="submitOrder()"><i class="fas fa-check-circle me-2"></i> PLACE ORDER</button>
            @endif
        </div>
    </div></div></div>

    <!-- Payment Status Polling Modal -->
    <div class="modal fade" id="paymentPendingModal" data-bs-backdrop="static" data-bs-keyboard="false">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg rounded-4">
                <div class="modal-body p-5 text-center">
                    <div class="mb-4">
                        <div class="spinner-grow text-primary" role="status" style="width: 3rem; height: 3rem;">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                    </div>
                    <h4 class="fw-bold mb-2">Waiting for Payment...</h4>
                    <p class="text-muted mb-4">Please complete the transaction in your UPI app. Do not close this window.</p>
                    <div class="d-grid gap-2">
                        <button class="btn btn-light rounded-pill fw-bold py-2" onclick="cancelPolling()">Cancel & Return</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @if(!empty($tenant_info->whatsapp_number))
        <a href="https://wa.me/{{ $tenant_info->whatsapp_number }}?text=Hi, I have a query regarding your products." class="whatsapp-float shadow-lg" target="_blank">
            <i class="fab fa-whatsapp"></i>
        </a>
    @endif

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="{{ asset('js/idempotency.js') }}?v={{ @filemtime(public_path('js/idempotency.js')) }}"></script>
    <script src="{{ asset('js/modifiers.js') }}?v={{ @filemtime(public_path('js/modifiers.js')) }}"></script>
    <script>window.itemModifiers = {{ Js::from($items->concat($recentItems)->mapWithKeys(fn($x) => [$x->id => $x->modifierMenu()])->filter()) }};</script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    @include('partials.gst-script', ['items' => $items->concat($recentItems)])
    <script>
        let cart = JSON.parse(localStorage.getItem('cart') || '[]');
        let currentItem = null;
        const qrTable = {{ Js::from($qrTable ? ['name' => $qrTable->name, 'token' => $qrTable->qr_token] : null) }}; // scanned QR code
        let modalQty = 1;
        const availableItemIds = {!! json_encode($items->pluck('id')->merge($recentItems->pluck('id'))->unique()->values()) !!};
        const itemStockMap = {!! json_encode($items->pluck('stock_quantity', 'id')->union($recentItems->pluck('stock_quantity', 'id'))->all()) !!};
        
        $(document).ready(function() {
            renderCart();
            
            // Blur focused element inside modal when closing to prevent WAI-ARIA active-focus warnings
            $('.modal').on('hide.bs.modal', function() {
                if (document.activeElement && typeof document.activeElement.blur === 'function') {
                    document.activeElement.blur();
                }
            });
        });
        function saveCart() { localStorage.setItem('cart', JSON.stringify(cart)); renderCart(); }
        function filterCat(slug) { $(".category-pill").removeClass("active"); $(event.target).addClass("active"); if(slug==='all') $(".food-item-box").show(); else { $(".food-item-box").hide(); $(`.food-item-box[data-cat="${slug}"]`).show(); } }
        function updateOrderTypeUI() {
            let val = $('input[name="order_type"]:checked').val();
            if(val === 'Home Delivery') { 
                $('#delivery-address-box').slideDown(); 
                $('#table_number').val('').parent().hide(); 
            } else if(val === 'Takeaway') {
                $('#delivery-address-box').slideUp();
                $('#table_number').val('').parent().hide();
            } else if(val === 'Dine-in') { 
                $('#delivery-address-box').slideUp(); 
                if (qrTable) $('#table_number').val(qrTable.name);
                $('#table_number').parent().show(); 
            } else {
                $('#delivery-address-box').hide();
                $('#table_number').parent().hide();
            }
        }
        $(document).on('change', 'input[name="order_type"]', updateOrderTypeUI);
        $('#checkoutModal').on('shown.bs.modal', updateOrderTypeUI);
        $(document).on('change', '#save_address', function() { if($(this).is(':checked')) $('#address_label').removeClass('d-none'); else $('#address_label').addClass('d-none'); });
        function setSavedAddress(street, city, state, pin, el) {
            $('.address-chip').removeClass('active'); $(el).addClass('active');
            $('#street_address').val(street); $('#city').val(city); $('#state').val(state); $('#pincode').val(pin);
            if(street) { $('#save-address-check-box, #new-address-fields').addClass('d-none'); } 
            else { $('#save-address-check-box, #new-address-fields').removeClass('d-none'); }
        }
        function openFoodModal(id, name, description, price, variants, extras, image = null, defaultSize = '') {
            currentItem = { id, name, price, variants, extras, defaultSize };
            modalQty = 1;
            $("#m-qty").text(modalQty);
            $("#m-food-name").text(name + (defaultSize ? ' - ' + defaultSize : ''));
            $("#m-food-desc").text(description || 'Fresh ingredients & special sauces.');
            $("#m-variants-list, #m-extras-list").empty();
            if(image && image !== 'null' && image !== '') {
                $("#m-image-box").addClass("skeleton").removeClass("d-none");
                $("#m-food-image").removeClass("loaded").attr("src", "/storage/" + image);
            } else {
                $("#m-image-box").addClass("d-none");
                $("#m-food-image").removeClass("loaded").attr("src", "");
            }
            if(variants.length) { 
                $("#m-variants-box").removeClass("d-none"); 
                let defLabel = defaultSize || 'Standard';
                $("#m-variants-list").append(`<div class="flex-shrink-0"><input type="radio" class="btn-check" name="f_var" id="v_def" value="" data-price="${price}" data-name="${defLabel}" checked><label class="btn variant-btn rounded-pill px-4 py-2" for="v_def">${defLabel} ₹${price}</label></div>`); 
                variants.forEach(v => { $("#m-variants-list").append(`<div class="flex-shrink-0"><input type="radio" class="btn-check" name="f_var" id="v_${v.id}" value="${v.id}" data-price="${v.price}" data-name="${v.name}"><label class="btn variant-btn rounded-pill px-4 py-2" for="v_${v.id}">${v.name} ₹${v.price}</label></div>`); }); 
            } else { $("#m-variants-box").addClass("d-none"); }
            if(extras.length) { $("#m-extras-box").removeClass("d-none"); extras.forEach(e => { $("#m-extras-list").append(`<div class="flex-shrink-0"><input type="checkbox" class="btn-check m-extra-cb" id="e_${e.id}" value="${e.id}" data-price="${e.price}" data-name="${e.name}"><label class="btn extra-btn rounded-pill px-4 py-2" for="e_${e.id}">${e.name} (+₹${e.price})</label></div>`); }); } else { $("#m-extras-box").addClass("d-none"); }
            AppModifiers.render("#m-modifiers", itemModifiers[id], { title: "modal-section-label", list: "d-flex flex-wrap gap-2", option: "flex-shrink-0", label: "btn extra-btn rounded-pill px-4 py-2" }, updateMTotal);
            let isAvailable = availableItemIds.includes(parseInt(id));
            if(!isAvailable) {
                $("#foodModal button.add-to-cart-btn").prop("disabled", true).text("SOLD OUT");
            } else {
                $("#foodModal button.add-to-cart-btn").prop("disabled", false).html('<i class="fas fa-cart-plus me-2"></i> Add - ₹<span id="m-total">0.00</span>');
                updateMTotal();
            }
            new bootstrap.Modal(document.getElementById("foodModal")).show();
        }
        function updateModalQty(delta) {
            let maxStock = itemStockMap[currentItem.id] || 0;
            let newQty = modalQty + delta;
            if(newQty < 1) return;
            if(newQty > maxStock) return alert("Only " + maxStock + " units available in stock.");
            modalQty = newQty;
            $("#m-qty").text(modalQty);
            updateMTotal();
        }
        function updateMTotal() { 
            if(!currentItem) return;
            let size = $("input[name='f_var']:checked"); // a size has its full price
            let t = parseFloat((size.length ? size.data("price") : currentItem.price) || 0);
            let e = 0; 
            $(".m-extra-cb:checked").each(function(){ e += parseFloat($(this).data("price") || 0); }); 
            $("#m-total").text(((t + e + AppModifiers.total()) * modalQty).toFixed(2)); 
        }
        $(document).on("change", "#foodModal .btn-check, #foodModal .m-extra-cb", updateMTotal);
        function addToCart() {
            if(!AppModifiers.valid()) return;
            let v = $("input[name='f_var']:checked"); let ex = []; $(".m-extra-cb:checked").each(function(){ ex.push({ id: $(this).val(), price: parseFloat($(this).data("price")), name: $(this).data("name") }); });
            ex = AppModifiers.selected().concat(ex);
            let p = parseFloat((v.length ? v.data("price") : currentItem.price) || 0) + ex.reduce((a, b) => a + b.price, 0);
            let finalName = currentItem.name;
            let vName = v.data("name") || 'Standard';
            if(vName && vName !== 'Standard') { finalName += ' - ' + vName; }
            else if(currentItem.defaultSize) { finalName += ' - ' + currentItem.defaultSize; }
            cart.push({ item_id: currentItem.id, variant_id: v.val() || null, price: p, qty: modalQty, name: finalName, variant_name: vName, extras: ex });
            saveCart(); bootstrap.Modal.getInstance(document.getElementById("foodModal")).hide();
        }
        const itemThumbMap = {!! json_encode($items->concat($recentItems)->mapWithKeys(fn($x) => [$x->id => ($x->image || $x->feature_image) ? asset('storage/'.$x->feature_thumb) : null])) !!};
        function escHtml(s) { return $('<div>').text(s == null ? '' : String(s)).html(); }
        function renderCart() {
            let c = $("#cart-float"); let count = cart.reduce((a, b) => a + b.qty, 0); let total = cart.reduce((a, b) => a + (b.price * b.qty), 0);
            $("#cart-count").text(count); $("#cart-total-float").text(total.toFixed(2));
            count > 0 ? c.fadeIn().css("display", "flex") : c.fadeOut();

            let list = $("#checkout-list").empty();
            let hasOutOfStock = false;
            if(!cart.length) list.append('<div class="co-empty">Your cart is empty.</div>');
            cart.forEach((item, i) => {
                let isAvailable = availableItemIds.includes(parseInt(item.item_id));
                if(!isAvailable) hasOutOfStock = true;
                let thumb = itemThumbMap[item.item_id];
                let notes = [item.variant_name].concat((item.extras || []).map(e => e.name)).filter(Boolean).map(escHtml).join(', ');
                list.append(`<div class="co-item ${!isAvailable ? 'is-out' : ''}">
                    <div class="co-thumb">${thumb ? `<img src="${thumb}" alt="" loading="lazy">` : '<i class="fas fa-utensils"></i>'}</div>
                    <div class="co-info">
                        <div class="co-name">${escHtml(item.name)}</div>
                        <div class="co-variant">${notes}</div>
                        <div class="co-foot">
                            <span class="co-price">₹${(item.price * item.qty).toFixed(2)}</span>
                            <div class="qty-mini">
                                <button type="button" class="q-btn" onclick="updateCartQty(${i}, -1)" aria-label="Decrease"><i class="fas fa-minus"></i></button>
                                <span>${item.qty}</span>
                                <button type="button" class="q-btn plus" onclick="updateCartQty(${i}, 1)" aria-label="Increase"><i class="fas fa-plus"></i></button>
                            </div>
                        </div>
                        ${!isAvailable ? '<div class="co-out">OUT OF STOCK - REMOVE</div>' : ''}
                    </div>
                    <button type="button" class="co-remove" onclick="removeFromCart(${i})" aria-label="Remove item"><i class="fas fa-times"></i></button>
                </div>`);
            });
            $("#checkout-count").text(count);
            const gstLines = cart.map(c => ({ id: c.item_id, total: c.price * c.qty }));
            $("#checkout-subtotal").text(total.toFixed(2));
            $("#checkout-subtotal-row").toggleClass("d-none", !AppGst.added());
            AppGst.show(document.getElementById("checkout-gst"), gstLines, 0);
            $("#checkout-total").text(AppGst.total(gstLines, 0).toFixed(2));

            if(hasOutOfStock) {
                $("#placeOrderBtn").prop("disabled", true).addClass("btn-secondary").removeClass("place-order-btn").html('<i class="fas fa-exclamation-triangle me-2"></i> REMOVE OUT OF STOCK ITEMS');
            } else {
                $("#placeOrderBtn").prop("disabled", false).addClass("place-order-btn").removeClass("btn-secondary").html('<i class="fas fa-check-circle me-2"></i> PLACE ORDER');
            }
        }
        function removeFromCart(i) { cart.splice(i, 1); saveCart(); }
        function updateCartQty(idx, delta) {
            let item = cart[idx];
            let maxStock = itemStockMap[item.item_id] || 0;
            let newQty = item.qty + delta;
            
            if(newQty <= 0) {
                removeFromCart(idx);
            } else if(newQty > maxStock) {
                alert("Only " + maxStock + " units available in stock.");
            } else {
                item.qty = newQty;
                saveCart();
            }
        }
        function clearFormErrors() {
            ['#cust_name','#cust_phone','#street_address','#city','#pincode','#state'].forEach(function(id) {
                $(id).removeClass('is-invalid border-danger');
            });
            ['#err-name','#err-phone'].forEach(function(id) {
                $(id).hide().text('');
            });
            $('#checkout-error-msg').addClass('d-none').text('');
        }
        function showFieldError(inputId, errId, msg) {
            $(inputId).addClass('is-invalid border-danger');
            $(errId).text(msg).css('display', 'block');
            $(inputId)[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
        function showCheckoutError(msg) {
            $('#checkout-error-msg').removeClass('d-none').html('<i class="fas fa-exclamation-circle me-2"></i>' + msg);
            document.getElementById('checkout-error-msg').scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
        function submitOrder() {
            clearFormErrors();
            @if(!isset($customer))
                let phone = $("#cust_phone").val().trim(); 
                let name = $("#cust_name").val().trim();

                if(!name) {
                    showFieldError('#cust_name', '#err-name', 'Please enter your beautiful name.');
                    return;
                }

                if(!phone || !/^[6-9]\d{9}$/.test(phone)) {
                    showFieldError('#cust_phone', '#err-phone', 'Please enter a valid 10-digit mobile number starting with 6-9.');
                    return;
                }
                
                // Save checkout preferences before login-reload
                localStorage.setItem('pending_name', name); 
                localStorage.setItem('checkout_after_login', 'true'); 
                localStorage.setItem('pending_order_type', $("input[name='order_type']:checked").val());
                localStorage.setItem('pending_street', $("#street_address").val() || '');
                localStorage.setItem('pending_city', $("#city").val() || '');
                localStorage.setItem('pending_state', $("#state").val() || '');
                localStorage.setItem('pending_pincode', $("#pincode").val() || '');
                localStorage.setItem('pending_table_number', $("#table_number").val());
                localStorage.setItem('pending_payment_method', $("input[name='payment_method']:checked").val());

                $("#checkoutModal").modal("hide"); 
                $("#login-phone").val(phone); 
                checkPhoneExists(); 
                $("#loginModal").modal("show"); 
                return;
            @endif
            let items = cart.map(c => ({ 
                item_id: c.item_id, 
                variant_id: c.variant_id, 
                price: c.price, 
                quantity: c.qty, 
                total: (c.price || 0) * (c.qty || 1), 
                extras: AppModifiers.payload(c.extras) 
            }));
            $("#placeOrderBtn").prop("disabled", true).html('<i class="fas fa-spinner fa-spin me-2"></i> Processing...');
            
            let s_addr = $("#street_address").val() || '';
            let c_addr = $("#city").val() || '';
            let st_addr = $("#state").val() || '';
            let p_addr = $("#pincode").val() || '';
            let full_addr = s_addr ? (s_addr + ', ' + c_addr + ', ' + st_addr + ' - ' + p_addr) : '';

            $.post("{{ route('home.store', [], false) }}", { 
                _token: "{{ csrf_token() }}", 
                idempotency_key: AppIdempotency.key('checkout'), // a double tap or retry returns the same order
                honey_pot_field: $("#hp_checkout").val(),
                customer_name: $("#cust_name").val(), 
                customer_phone: $("#cust_phone").val(), 
                order_type: $("input[name='order_type']:checked").val() || "Takeaway", 
                payment_method: $("input[name='payment_method']:checked").val() || "Cash", 
                table_number: $("#table_number").val(), 
                table_token: qrTable ? qrTable.token : '',
                delivery_address: full_addr, 
                street_address: s_addr,
                city: c_addr,
                state: st_addr,
                pincode: p_addr,
                save_address: $("#save_address").is(':checked') ? 1 : 0,
                address_label: $("#address_label").val(),
                items: JSON.stringify(items), 
                total_amount: parseFloat($("#checkout-subtotal").text()), 
                grand_total: parseFloat($("#checkout-total").text()) 
            }, function(res) {
                if(res.status) { 
                    AppIdempotency.reset('checkout');
                    localStorage.removeItem('cart'); 
                    if(res.redirect_url) {
                        window.location.href = res.redirect_url;
                    } 
                    else window.location.href = "{{ url('/order') }}/" + res.order_number + "/success"; 
                } else {
                    showCheckoutError(res.message || 'Error placing order. Please try again.');
                    $("#placeOrderBtn").prop("disabled", false).html('<i class="fas fa-check-circle me-2"></i> PLACE ORDER');
                }
            }).fail(function(xhr) {
                if (xhr.status === 409) AppIdempotency.reset('checkout');
                // The menu changed since this cart was filled: show the new prices, the customer decides
                if (xhr.responseJSON && xhr.responseJSON.code === 'price_changed') {
                    AppGst.learn(cart.map(c => c.item_id), xhr.responseJSON.data);
                    xhr.responseJSON.data.lines.forEach((line, i) => { if (cart[i]) cart[i].price = line.price; });
                    saveCart();
                }
                let msg = 'Error placing order. Please try again.';
                if(xhr.responseJSON && xhr.responseJSON.message) msg = xhr.responseJSON.message;
                if(xhr.responseJSON && xhr.responseJSON.errors) {
                    let errs = xhr.responseJSON.errors;
                    msg = Object.values(errs).flat().join(' ');
                }
                showCheckoutError(msg);
                $("#placeOrderBtn").prop("disabled", false).html('<i class="fas fa-check-circle me-2"></i> PLACE ORDER');
            });
        }
        function checkPhoneExists() {
            let p = $("#login-phone").val().trim(); if(!/^[6-9]\d{9}$/.test(p)) return showLoginError("Please enter a valid 10-digit mobile number.");
            $.post("{{ route('customer.checkPhone', [], false) }}", { _token: "{{ csrf_token() }}", phone: p, honey_pot_field: $("#hp_login").val() }, function(res) {
                if(res.status) { 
                    $("#login-phone-section").addClass("d-none"); 
                    $("#login-pin-section").removeClass("d-none"); 
                    $("#pin-modal-title").text(res.exists ? "Enter PIN" : "Setup Secure PIN"); 
                    $("#pin-modal-subtitle").text(p);
                    
                    // Update WhatsApp Link with phone number
                    let waMsg = "Hello, I forgot my PIN for {{ $tenant_info->name ?? 'the shop' }}. My registered phone number is: " + p;
                    $("#wa-forgot-link").attr("href", "https://wa.me/{{ $wa_number }}?text=" + encodeURIComponent(waMsg));

                    if(!res.exists) {
                        $("#confirm-pin-box").removeClass("d-none");
                        $("#setup-name-box").removeClass("d-none");
                        if(localStorage.getItem('pending_name')) { $("#login-name").val(localStorage.getItem('pending_name')); }
                        $("#pin-label").text("CREATE 4-DIGIT PIN");
                    } else {
                        $("#confirm-pin-box").addClass("d-none");
                        $("#setup-name-box").addClass("d-none");
                        $("#pin-label").text("ENTER PIN");
                    }
                }
            });
        }
        function processPinLogin() {
            let p = $("#login-phone").val().trim(); 
            let pin = $("#login-pin").val().trim();
            let pinConfirm = $("#login-pin-confirm").val().trim();
            let name = $("#login-name").val() ? $("#login-name").val().trim() : (localStorage.getItem('pending_name') || '');
            
            // Check if confirm box is visible
            if(!$("#confirm-pin-box").hasClass("d-none")) {
                if(!name) return showLoginError("Please enter your name!");
                if(pin !== pinConfirm) return showLoginError("PINs do not match!");
            }

            $.post("{{ route('customer.login', [], false) }}", { _token: "{{ csrf_token() }}", phone: p, pin: pin, name: name, honey_pot_field: $("#hp_login").val() }, function(res) {
                if(res.status) { if(res.device_token) localStorage.setItem('customer_device_token', res.device_token); sessionStorage.setItem('just_logged_in', '1'); location.reload(); } else showLoginError(res.message || "Invalid PIN");
            }).fail(function(xhr) {
                let msg = "Invalid PIN!";
                if(xhr.responseJSON && xhr.responseJSON.message) msg = xhr.responseJSON.message;
                showLoginError(msg);
                $("#login-pin, #login-pin-confirm").val(""); // Clear on fail
            });
        }
        $(document).on("keyup", "#login-pin, #login-pin-confirm, #forgot-otp, #new-forgot-pin, #new-forgot-pin-confirm", function() {
            if($(this).val().length === 4) {
                $(this).blur();
                if($(this).attr('id') === 'login-pin' || $(this).attr('id') === 'login-pin-confirm') {
                    if(!$("#confirm-pin-box").hasClass("d-none")) {
                        if($("#login-pin").val().length === 4 && $("#login-pin-confirm").val().length === 4) processPinLogin();
                    } else {
                        processPinLogin();
                    }
                }
            }
        });
        function goBackToLoginPhone() {
            $("#login-pin-section").addClass("d-none");
            $("#login-phone-section").removeClass("d-none");
            $("#login-pin, #login-pin-confirm, #login-name").val("");
            $("#login-error-tag").addClass("d-none");
        }
        function showLoginError(msg) {
            const err = $("#login-error-tag");
            err.text(msg).removeClass("d-none");
            setTimeout(() => { err.addClass("d-none"); }, 3000);
        }
        function togglePinVisibility(id, iconId) {
            const input = document.getElementById(id);
            const icon = document.getElementById(iconId);
            if (input.type === 'password') {
                input.type = 'text';
                icon.classList.replace('fa-eye', 'fa-eye-slash');
            } else {
                input.type = 'password';
                icon.classList.replace('fa-eye-slash', 'fa-eye');
            }
        }

        // ─── PWA INSTALLATION LOGIC ───
        let deferredPrompt;
        
        window.addEventListener('beforeinstallprompt', (e) => {
            e.preventDefault();
            deferredPrompt = e;
            
            const installBanner = document.getElementById('installBanner');
            const navInstallBtn = document.getElementById('navInstallBtn');
            
            if (navInstallBtn) navInstallBtn.classList.remove('d-none');

            setTimeout(() => {
                if (installBanner && !localStorage.getItem('pwa_banner_dismissed')) {
                    installBanner.classList.add('show');
                    document.body.classList.add('banner-active');
                }
            }, 2000);
        });

        const triggerInstall = async () => {
            const installBanner = document.getElementById('installBanner');
            const navInstallBtn = document.getElementById('navInstallBtn');
            
            if (deferredPrompt) {
                if (installBanner) installBanner.classList.remove('show');
                document.body.classList.remove('banner-active');
                deferredPrompt.prompt();
                const { outcome } = await deferredPrompt.userChoice;
                if (outcome === 'accepted' && navInstallBtn) {
                    navInstallBtn.classList.add('d-none');
                }
                deferredPrompt = null;
            }
        };

        document.addEventListener('DOMContentLoaded', () => {
            const btnBannerInstall = document.getElementById('btnBannerInstall');
            const btnBannerClose = document.getElementById('btnBannerClose');
            const navInstallBtn = document.getElementById('navInstallBtn');
            const installBanner = document.getElementById('installBanner');

            if (btnBannerInstall) btnBannerInstall.addEventListener('click', triggerInstall);
            if (navInstallBtn) navInstallBtn.addEventListener('click', triggerInstall);

            if (btnBannerClose) {
                btnBannerClose.addEventListener('click', () => {
                    if (installBanner) installBanner.classList.remove('show');
                    document.body.classList.remove('banner-active');
                    localStorage.setItem('pwa_banner_dismissed', 'true');
                });
            }
        });

        if ('serviceWorker' in navigator) {
            window.addEventListener('load', () => {
                navigator.serviceWorker.register("{{ asset('sw.js') }}")
                    .then(reg => console.log('SW Registered'))
                    .catch(err => console.log('SW Registration Failed', err));
            });
        }
    </script>



    <script>
        // Forgot PIN Logic
        function sendForgotPinOtp() {
            let p = $("#login-phone").val().trim();
            $("#otp-phone-display").text(p);
            $.post("{{ route('customer.forgot-pin.send-otp', [], false) }}", { _token: "{{ csrf_token() }}", phone: p }, function(res) {
                if(res.status) {
                    $("#login-pin-section").addClass("d-none");
                    $("#forgot-otp-section").removeClass("d-none");
                } else {
                    showLoginError(res.message || "Error sending OTP");
                }
            });
        }
        function verifyForgotOtp() {
            let p = $("#login-phone").val().trim();
            let otp = $("#forgot-otp").val().trim();
            if(otp.length !== 4) return showLoginError("Please enter 4-digit OTP");
            $.post("{{ route('customer.forgot-pin.verify-otp', [], false) }}", { _token: "{{ csrf_token() }}", phone: p, otp: otp }, function(res) {
                if(res.status) {
                    $("#forgot-otp-section").addClass("d-none");
                    $("#forgot-reset-section").removeClass("d-none");
                } else {
                    showLoginError(res.message || "Invalid OTP");
                }
            });
        }
        function resetForgotPin() {
            let p = $("#login-phone").val().trim();
            let pin = $("#new-forgot-pin").val().trim();
            let pinConfirm = $("#new-forgot-pin-confirm").val().trim();
            let otp = $("#forgot-otp").val().trim();
            if(pin !== pinConfirm) return showLoginError("PINs do not match!");
            if(pin.length !== 4) return showLoginError("PIN must be 4 digits!");
            
            $.post("{{ route('customer.forgot-pin.reset', [], false) }}", { _token: "{{ csrf_token() }}", phone: p, pin: pin, pin_confirmation: pinConfirm, otp: otp }, function(res) {
                if(res.status) {
                    alert('PIN reset successfully!');
                    processPinLogin(); // Auto login
                } else {
                    showLoginError(res.message || "Error resetting PIN");
                }
            });
        }
        function goBackToPinSection() {
            $("#forgot-otp-section").addClass("d-none");
            $("#login-pin-section").removeClass("d-none");
        }
            $(document).ready(function() {
                @if(session('reorder_cart')) 
                    localStorage.setItem('cart', @json(session('reorder_cart'))); 
                    cart = JSON.parse(localStorage.getItem('cart')); 
                    renderCart(); 
                    @php session()->forget('reorder_cart'); @endphp 
                @endif
                
                // Continue checkout after login if flag is set
                if(localStorage.getItem('checkout_after_login') === 'true') {
                    localStorage.removeItem('checkout_after_login');
                    @if(isset($customer))
                        // Restore pending checkout preferences
                        let pType = localStorage.getItem('pending_order_type');
                        let pStreet = localStorage.getItem('pending_street');
                        let pCity = localStorage.getItem('pending_city');
                        let pState = localStorage.getItem('pending_state');
                        let pPin = localStorage.getItem('pending_pincode');
                        let pTable = localStorage.getItem('pending_table_number');
                        let pPay = localStorage.getItem('pending_payment_method');
                        
                        if(pType) {
                            $(`input[name='order_type'][value='${pType}']`).prop('checked', true).change();
                            if(pType === 'Home Delivery') $('#delivery-address-box').show(); 
                        }
                        if(pStreet) $("#street_address").val(pStreet);
                        if(pCity) $("#city").val(pCity);
                        if(pState) $("#state").val(pState);
                        if(pPin) $("#pincode").val(pPin);
                        if(pTable && !qrTable) $("#table_number").val(pTable);
                        if(pPay) $(`input[name='payment_method'][value='${pPay}']`).prop('checked', true);

                        // Clean up
                        localStorage.removeItem('pending_order_type');
                        localStorage.removeItem('pending_street');
                        localStorage.removeItem('pending_city');
                        localStorage.removeItem('pending_state');
                        localStorage.removeItem('pending_pincode');
                        localStorage.removeItem('pending_table_number');
                        localStorage.removeItem('pending_payment_method');
                        // Open the modal first so user sees progress
                        let coModal = new bootstrap.Modal(document.getElementById("checkoutModal"));
                        coModal.show();

                        setTimeout(() => { submitOrder(); }, 800);
                    @endif
                }

                let t = localStorage.getItem('customer_device_token');

                // PHP tells JS definitively whether the server session has a logged-in customer.
                // This is the authoritative source — NOT sessionStorage (which is wiped on mobile refresh).
                const serverKnowsCustomer = {{ isset($customer) ? 'true' : 'false' }};

                if (serverKnowsCustomer) {
                    // Server already has the session — no need for autoLogin or any reload.
                    // Just ensure the device_token is stored for future visits.
                    sessionStorage.removeItem('just_logged_in');
                } else if (t) {
                    // Server does NOT know this customer, but we have a device_token.
                    // Only attempt autoLogin if we haven't just done a login-triggered reload.
                    let justLoggedIn = sessionStorage.getItem('just_logged_in');
                    if (justLoggedIn) {
                        // We just reloaded after login — clear flag, don't loop.
                        sessionStorage.removeItem('just_logged_in');
                    } else {
                        $.post("{{ route('customer.autoLogin', [], false) }}", { _token: "{{ csrf_token() }}", device_token: t }, function(res) {
                            if (res.status) {
                                sessionStorage.setItem('just_logged_in', '1');
                                location.reload();
                            } else {
                                localStorage.removeItem('customer_device_token');
                            }
                        });
                    }
                }

            // Device Detection for UPI Intent
            const isMobile = /Android|iPhone|iPad|iPod/i.test(navigator.userAgent);
            if(isMobile) {
                $("#upi-option").removeClass('d-none');
            }
        });

        let pollInterval = null;
        function startPolling(orderNumber) {
            if(pollInterval) clearInterval(pollInterval);
            pollInterval = setInterval(() => {
                $.get(`/order/${orderNumber}/check-status`, function(res) {
                    if(res.status && res.payment_status === 'Paid') {
                        clearInterval(pollInterval);
                        window.location.href = `/order/${orderNumber}/success`;
                    }
                });
            }, 3000);

            // Stop polling after 10 minutes (safety)
            setTimeout(() => { if(pollInterval) clearInterval(pollInterval); }, 600000);
        }

        function cancelPolling() {
            if(pollInterval) clearInterval(pollInterval);
            bootstrap.Modal.getInstance(document.getElementById('paymentPendingModal')).hide();
            location.reload(); // Refresh to clear state
        }

        // Restro loaders and placeholders: the one the cafe chose, or a random one per box, never the same twice in a row
        function artPicker(templateId, chosen) {
            const all = [...document.getElementById(templateId).content.children];
            const picked = all.filter(art => art.dataset.art === chosen);
            const options = picked.length ? picked : all;
            let last = -1;
            return () => {
                let n;
                do { n = Math.floor(Math.random() * options.length); } while (options.length > 1 && n === last);
                last = n;
                return options[n].cloneNode(true);
            };
        }
        const nextLoader = artPicker('item-loaders', @json($tenant_info->item_loader ?? 'random'));
        const nextPlaceholder = artPicker('item-placeholders', @json($tenant_info->item_placeholder ?? 'random'));
        document.querySelectorAll('.food-img.skeleton').forEach(box => box.prepend(nextLoader()));
        document.querySelectorAll('.food-img.no-photo').forEach(box => box.prepend(nextPlaceholder()));
        function startItemLoader(image) {
            const loader = image.parentElement.querySelector('.item-loader');
            if (loader) loader.classList.add('run');
        }
        function finishItemLoader(image) {
            const loader = image.parentElement.querySelector('.item-loader');
            image.parentElement.classList.remove('skeleton');
            if (loader) setTimeout(() => loader.remove(), 400);
        }
        function failItemLoader(image) {
            const box = image.parentElement;
            finishItemLoader(image);
            box.classList.add('no-photo');
            box.prepend(nextPlaceholder());
            image.remove();
        }

        // Lazy Load Images on Scroll
        document.addEventListener("DOMContentLoaded", function() {
            const lazyImages = document.querySelectorAll('img.lazy-load');
            if ('IntersectionObserver' in window) {
                const imageObserver = new IntersectionObserver((entries, observer) => {
                    entries.forEach(entry => {
                        if (entry.isIntersecting) {
                            const image = entry.target;
                            image.onload = () => {
                                image.classList.add('loaded');
                                finishItemLoader(image);
                            };
                            image.onerror = () => {
                                failItemLoader(image);
                            };
                            startItemLoader(image);
                            image.src = image.dataset.src;
                            imageObserver.unobserve(image);
                        }
                    });
                }, {
                    rootMargin: "0px 0px 200px 0px"
                });
                lazyImages.forEach(image => imageObserver.observe(image));
            } else {
                // Fallback for browsers that don't support IntersectionObserver
                lazyImages.forEach(image => {
                    image.onload = () => {
                        image.classList.add('loaded');
                        finishItemLoader(image);
                    };
                    image.onerror = () => failItemLoader(image);
                    startItemLoader(image);
                    image.src = image.dataset.src;
                });
            }
        });
    </script>
</body>
</html>