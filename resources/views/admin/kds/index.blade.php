@extends('layouts.kds')

@section('content')

{{-- Filter Tabs --}}
<div class="kds-filters">
    <button class="kds-filter-btn active" onclick="filterKDS('all', this)">
        <i class="fas fa-th-large me-1"></i> All Active
    </button>
    <button class="kds-filter-btn" onclick="filterKDS('New', this)">
        <i class="fas fa-bell me-1"></i> New <span id="kds-new-count"></span>
    </button>
    <button class="kds-filter-btn" onclick="filterKDS('Preparing', this)">
        <i class="fas fa-fire me-1"></i> Preparing
    </button>
    <button class="kds-filter-btn" onclick="filterKDS('Ready', this)">
        <i class="fas fa-check me-1"></i> Ready
    </button>
    <button class="kds-filter-btn" onclick="filterKDS('Dine-in', this)" data-type="Dine-in">
        <i class="fas fa-chair me-1"></i> Dine-In
    </button>
    <button class="kds-filter-btn" onclick="filterKDS('Takeaway', this)" data-type="Takeaway">
        <i class="fas fa-shopping-bag me-1"></i> Takeaway
    </button>
    <button class="kds-filter-btn" onclick="filterKDS('Delivery', this)" data-type="Delivery">
        <i class="fas fa-motorcycle me-1"></i> Delivery
    </button>
</div>

{{-- KDS Board: the cards are drawn by renderOrderCard() below --}}
<div class="kds-board" id="kds-board"></div>

@endsection

@section('scripts')
<script>
    const CSRF = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    let currentFilter = 'all';
    let knownOrderIds = new Set();
    const dismissedIds = new Set();

    // The one button of a card: what the kitchen does next
    function nextStep(status, orderType) {
        if (status === 'Pending' || status === 'Accepted') return { to: 'Preparing', icon: 'fa-fire', text: 'Start Cooking', color: '#f97316,#ea580c' };
        if (status === 'Preparing') return { to: 'Ready', icon: 'fa-bell', text: 'Mark Ready', color: '#22c55e,#16a34a' };
        const text = { 'Takeaway': 'Handed Over', 'Home Delivery': 'Out for Delivery' }[orderType] || 'Served';
        return { to: 'Served', icon: 'fa-check-double', text: text, color: '#6366f1,#4f46e5' };
    }

    function updateCounters(data) {
        document.getElementById('kds-preparing-count').textContent = data.preparing_count;
        document.getElementById('kds-ready-count').textContent     = data.ready_count;
        document.getElementById('kds-new-count').textContent       = data.new_count ? '(' + data.new_count + ')' : '';
    }

    // Mark order status via AJAX
    function markKDSStatus(orderId, newStatus, btn) {
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Updating...';

        fetch(`/cp/kds/${orderId}/status`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': CSRF,
                'Accept': 'application/json'
            },
            body: JSON.stringify({ status: newStatus })
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                playChime({ Ready: 'ready', Served: 'done' }[newStatus]);
                kdsFeed.refresh(); // redraws the card, here and (with the next poll) on every other screen
            } else {
                btn.disabled = false;
                btn.innerHTML = '<i class="fas fa-exclamation-triangle"></i> ' + esc(data.message || 'Failed. Retry');
                setTimeout(() => kdsFeed.refresh(), 1500); // another screen was faster: show what it is now
            }
        })
        .catch(() => {
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-exclamation-triangle"></i> Failed. Retry';
        });
    }

    // Dismiss (remove) card from view
    function dismissCard(orderId) {
        const card = document.getElementById(`kds-card-${orderId}`);
        if (card) {
            card.style.transition = 'opacity 0.3s, transform 0.3s';
            card.style.opacity = '0';
            card.style.transform = 'scale(0.9)';
            setTimeout(() => {
                card.remove();
                dismissedIds.add(orderId); // stays hidden on this screen; the live sync will not bring it back
                checkEmptyState();
            }, 320);
        }
    }

    // Show empty state if no cards
    function checkEmptyState() {
        const board = document.getElementById('kds-board');
        const cards = board.querySelectorAll('.kds-card');
        const empty = document.getElementById('kds-empty-state');
        if (cards.length === 0 && !empty) {
            board.innerHTML = `
                <div class="kds-empty" id="kds-empty-state" style="grid-column:1/-1;">
                    <div class="empty-icon">🍽️</div>
                    <h3>Kitchen is clear!</h3>
                    <p>No active orders right now. New orders will appear automatically.</p>
                </div>`;
        }
    }

    // Filter orders
    function filterKDS(filter, btn) {
        currentFilter = filter;
        document.querySelectorAll('.kds-filter-btn').forEach(b => b.classList.remove('active'));
        if (btn) btn.classList.add('active');
        applyFilter(filter);
    }

    function applyFilter(filter) {
        document.querySelectorAll('.kds-card').forEach(card => {
            const status = card.getAttribute('data-status');
            const type   = card.getAttribute('data-type') || '';
            let show = true;
            if (filter === 'New') show = status === 'Pending' || status === 'Accepted';
            else if (filter === 'Preparing') show = status === 'Preparing';
            else if (filter === 'Ready') show = status === 'Ready';
            else if (filter === 'Dine-in')  show = type === 'Dine-in';
            else if (filter === 'Takeaway') show = type === 'Takeaway';
            else if (filter === 'Delivery') show = type === 'Home Delivery';
            card.style.display = show ? '' : 'none';
        });
    }

    // Live sync with the server (shared poller, see public/js/realtime.js):
    // new orders appear, and orders changed or closed on another screen
    // (counter, POS, order list) update or leave this one.
    const drawn = new Map(); // order id => what its card shows
    function fingerprint(o) { return JSON.stringify([o.status, o.items, o.note]); }

    function syncKDS(data, firstTime = false) {
        updateCounters(data);

        const board = document.getElementById('kds-board');
        const live  = new Map(data.orders.map(o => [String(o.id), o]));

        document.querySelectorAll('#kds-board .kds-card[id^="kds-card-"]').forEach(card => {
            const id = card.id.replace('kds-card-', '');
            const order = live.get(id);
            if (!order) {
                card.remove();                                   // completed / cancelled elsewhere
            } else if (drawn.get(id) !== fingerprint(order)) {
                const itemsChanged = card.getAttribute('data-status') === order.status;
                card.outerHTML = renderOrderCard(order, itemsChanged);  // e.g. marked Ready elsewhere, or the customer changed it
                if (itemsChanged) playChime('new');
            }
        });

        data.orders.forEach(order => {
            if (!document.getElementById('kds-card-' + order.id) && !dismissedIds.has(order.id)) {
                const isNews = !firstTime && !knownOrderIds.has(order.id); // not one that was only handed back
                knownOrderIds.add(order.id);
                const empty = document.getElementById('kds-empty-state');
                if (empty) empty.remove();
                // First the oldest; an order that comes in while the screen is open jumps to the front
                board.insertAdjacentHTML(firstTime ? 'beforeend' : 'afterbegin', renderOrderCard(order, !firstTime));
                if (isNews) playChime('new');
            }
        });

        checkEmptyState();
        updateTimers();
        applyFilter(currentFilter);
    }
    syncKDS(@json($board), true);
    const kdsFeed = AppRealtime.subscribe('kds', { url: @json(route('kds.poll', [], false)), onData: syncKDS });

    // Live wait timers
    function updateTimers() {
        document.querySelectorAll('.order-timer').forEach(el => {
            const created = parseInt(el.getAttribute('data-created'));
            const mins = Math.floor((Date.now() / 1000 - created) / 60);
            el.textContent = mins + 'm ago';

            const card   = el.closest('.kds-card');
            const timerDiv = el.parentElement;
            timerDiv.className = 'wait-timer ' + (mins >= 20 ? 'timer-urgent' : mins >= 10 ? 'timer-warn' : 'timer-ok');
            if (card.getAttribute('data-status') !== 'Ready') {
                card.classList.remove('urgent', 'warning');
                if (mins >= 20) card.classList.add('urgent');
                else if (mins >= 10) card.classList.add('warning');
            }
        });
    }
    function updateEditTimers() {
        document.querySelectorAll('.kds-edit-timer').forEach(el => {
            const left = Math.ceil((el.dataset.until - Date.now()) / 1000);
            if (left > 0) el.textContent = 'Customer can still change this · ' + left + 's'; else el.remove();
        });
    }
    setInterval(updateEditTimers, 1000);
    updateEditTimers();
    setInterval(updateTimers, 30000);
    updateTimers();

    // Text from orders (names, notes) is escaped: a customer note must never run as code here
    function esc(v) {
        return String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    }

    // Render an order card from poll data (isNew: animate it in)
    function renderOrderCard(o, isNew = true) {
        const id = parseInt(o.id, 10);
        const isReady = o.status === 'Ready', isNewOrder = o.status === 'Pending' || o.status === 'Accepted';
        const ageM = Math.floor((Date.now() / 1000 - o.created_at_ts) / 60);
        const urgency = isReady ? 'ready' : (ageM >= 20 ? 'urgent' : (ageM >= 10 ? 'warning' : ''));
        const timerCls = ageM >= 20 ? 'timer-urgent' : (ageM >= 10 ? 'timer-warn' : 'timer-ok');
        const typeSlug = (o.order_type || '').toLowerCase().replace(/\s/g,'');
        const badgeCls = typeSlug === 'homedelivery' ? 'badge-delivery'
                       : (typeSlug === 'takeaway' ? 'badge-takeaway'
                       : (o.source === 'Online' ? 'badge-online' : 'badge-dinein'));

        let itemsHtml = (o.items || []).map(item => `
            <div class="kds-item">
                <div class="item-qty">${esc(item.quantity)}</div>
                <div class="item-info">
                    <div class="item-name">${esc(item.name)}${item.variant ? ' · <span style="color:var(--app-text-4);">' + esc(item.variant) + '</span>' : ''}</div>
                    ${item.extras ? '<div class="item-extras"><i class="fas fa-plus-circle me-1"></i>' + esc(item.extras) + '</div>' : ''}
                </div>
            </div>`).join('');

        let noteHtml = o.note ? `<div class="kds-note"><i class="fas fa-sticky-note me-2"></i>${esc(o.note)}</div>` : '';

        drawn.set(String(id), fingerprint(o));
        const changedHtml = o.changed ? '<div style="font-size:var(--fs-xs); color:#ef4444; font-weight:700; margin-top:4px;"><i class="fas fa-pen me-1"></i>CHANGED</div>' : '';
        // The customer may still change or cancel it; starting to cook ends that
        const waitHtml = isNewOrder && o.seconds_left > 0 ? `<div class="kds-edit-timer" data-until="${Date.now() + o.seconds_left * 1000}" style="padding:0 16px 10px; font-size:var(--fs-xs); color:var(--app-text-4);"></div>` : '';

        const step = nextStep(o.status, o.order_type);
        const actionBtn = `<button class="btn-kds-ready" style="background:linear-gradient(135deg,${step.color});" onclick="markKDSStatus(${id}, '${step.to}', this)">
                    <i class="fas ${step.icon}"></i> ${step.text}
               </button>`;
        const stateHtml = isReady ? '<div style="font-size:var(--fs-xs); color:#22c55e; font-weight:700; margin-top:4px;"><i class="fas fa-check-circle me-1"></i>READY</div>'
                        : (isNewOrder ? '<div style="font-size:var(--fs-xs); color:#f97316; font-weight:700; margin-top:4px;"><i class="fas fa-bell me-1"></i>NEW</div>' : '');

        return `
        <div class="kds-card ${urgency} ${isNew ? 'new-order' : ''}" id="kds-card-${id}"
             data-status="${esc(o.status)}" data-type="${esc(o.order_type)}"
             data-created="${parseInt(o.created_at_ts, 10)}">
            <div class="kds-card-header">
                <div>
                    <div class="order-number">
                        <span class="token-badge ${!o.token_number ? 'token-na' : ''}">Token #${esc(o.token_number || 'N/A')}</span>
                        <div style="font-size:var(--fs-xs); color:var(--app-text-4); font-weight:500; margin-top:2px;">
                            ORD #${esc(o.order_number)}
                            ${o.table_number ? ' · Table ' + esc(o.table_number) : ''}
                        </div>
                    </div>
                    <div class="wait-timer ${timerCls}">
                        <i class="fas fa-clock"></i>
                        <span class="order-timer" data-created="${parseInt(o.created_at_ts, 10)}">${ageM}m ago</span>
                    </div>
                    ${o.customer ? '<div style="font-size:var(--fs-xs);color:var(--app-text-3);margin-top:3px;"><i class="fas fa-user me-1"></i>' + esc(o.customer) + '</div>' : ''}
                </div>
                <div class="text-end">
                    <span class="order-type-badge ${badgeCls}">${esc(o.order_type === 'Home Delivery' ? 'Delivery' : o.order_type)}${o.source === 'Online' ? ' · Online' : ''}</span>
                    ${stateHtml}${changedHtml}
                </div>
            </div>
            <div class="kds-items">${itemsHtml}</div>
            ${noteHtml}${waitHtml}
            <div class="kds-card-footer">
                ${actionBtn}
                <button class="btn-kds-done" onclick="dismissCard(${id})" title="Dismiss">
                    <i class="fas fa-times"></i>
                </button>
            </div>
        </div>`;
    }

    // Chime sounds
    function playChime(type) {
        const urls = {
            new:   'https://assets.mixkit.co/active_storage/sfx/2869/2869-preview.mp3',
            ready: 'https://assets.mixkit.co/active_storage/sfx/2867/2867-preview.mp3',
            done:  'https://assets.mixkit.co/active_storage/sfx/2863/2863-preview.mp3'
        };
        new Audio(urls[type] || urls.new).play().catch(() => {});
    }
</script>
@endsection
