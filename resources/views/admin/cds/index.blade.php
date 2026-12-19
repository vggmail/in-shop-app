@extends('layouts.kds')
@section('page_title', 'Counter Display')
@section('brand_text', 'Counter Display')

@section('styles')
<style>
    .cds-topbar { background: var(--app-surface); border-bottom: 1px solid var(--app-border); }
    .badge-ready { background: var(--app-success-muted); color: var(--app-success-text); animation: pulse-green 1.5s infinite; }
    @keyframes pulse-green { 0% { box-shadow: 0 0 0 0 rgba(34, 197, 94, 0.2); } 70% { box-shadow: 0 0 0 10px rgba(34, 197, 94, 0); } 100% { box-shadow: 0 0 0 0 rgba(34, 197, 94, 0); } }
    .card-ready { border-color: var(--app-success) !important; background: var(--app-success-subtle) !important; }
    .btn-pay { background: var(--app-warning-muted); color: var(--app-warning-text); border: 1px solid color-mix(in srgb, var(--app-warning) 45%, transparent); padding: 10px; border-radius: 8px; font-weight: bold; flex: 1; transition: 0.2s; }
    .btn-pay:hover { background: var(--app-warning-solid); color: #fff; transform: translateY(-1px); }
    .btn-complete { background: var(--app-success-solid); color: #fff; border: none; padding: 10px; border-radius: 8px; font-weight: bold; flex: 1; transition: 0.2s; }
    .btn-complete:hover { background: #15803d; transform: translateY(-1px); }
    .payment-badge { font-size: var(--fs-2xs); padding: 2px 6px; border-radius: 4px; font-weight: bold; margin-left: 5px; }
    .payment-paid { background: var(--app-success-muted); color: var(--app-success-text); }
    .payment-pending { background: var(--app-danger-muted); color: var(--app-danger-text); }
    .text-white { color: var(--app-text-1) !important; }
    .cds-bill { background: var(--app-surface); border: 1px solid var(--app-border); border-radius: 12px; padding: 12px 14px; min-width: 240px; }
    .cds-bill-btn { background: var(--app-surface-2); color: var(--app-text-1); border: 1px solid var(--app-border); border-radius: 8px; padding: 6px 12px; font-size: var(--fs-sm); font-weight: 700; text-decoration: none; }
    .cds-bill-btn:hover { background: var(--app-primary); color: #fff; }
    .cds-bill-btn:disabled { opacity: .5; }
</style>
@endsection

@section('content')
<div class="kds-filters">
    <button class="kds-filter-btn active" onclick="filterCDS('all', this)">All active</button>
    <button class="kds-filter-btn" onclick="filterCDS('Pending', this)">New</button>
    <button class="kds-filter-btn" onclick="filterCDS('Ready', this)">Ready to Handover</button>
    <button class="kds-filter-btn" onclick="filterCDS('Preparing', this)">Preparing</button>
    <button class="kds-filter-btn" onclick="filterCDS('Served', this)">Served, bill open</button>
</div>

{{-- One bill per table: all its unpaid orders are paid together --}}
@if($tableBills->isNotEmpty())
<div class="px-3 pt-3" id="cds-table-bills">
    <div class="small fw-bold text-uppercase text-muted mb-2">Table bills</div>
    <div class="d-flex flex-wrap gap-3">
        @foreach($tableBills as $bill)
            <div class="cds-bill">
                <div class="d-flex justify-content-between align-items-start gap-3">
                    <div>
                        <div class="fw-bold text-white">{{ $bill['label'] }}</div>
                        <div class="small text-muted">{{ $bill['count'] }} {{ Str::plural('order', $bill['count']) }} to pay</div>
                    </div>
                    <div class="fs-5 fw-bold text-white">₹{{ number_format($bill['due'], 2) }}</div>
                </div>
                <div class="d-flex flex-wrap gap-2 mt-2">
                    @can('payments.collect')
                        @foreach(\App\Services\Orders\TableBill::METHODS as $method)
                            <button type="button" class="cds-bill-btn" onclick="payTable(this, {{ Js::from($bill['query']) }}, '{{ $method }}', '₹{{ number_format($bill['due'], 2) }}')">{{ $method }}</button>
                        @endforeach
                    @endcan
                    @can('orders.view')
                        <a class="cds-bill-btn" href="{{ route('cds.table.bill', $bill['query']) }}" target="_blank"><i class="fas fa-print"></i> Bill</a>
                    @endcan
                </div>
            </div>
        @endforeach
    </div>
</div>
@endif

<div class="kds-board" id="cds-board">
    @forelse($orders as $order)
        @php
            $isReady = $order->status === 'Ready';
            $isPaid = $order->payment_status === 'Paid';
        @endphp
        <div class="kds-card {{ $isReady ? 'card-ready' : '' }}" 
             id="cds-card-{{ $order->id }}" 
             data-status="{{ $order->status }}"
             data-payment="{{ $order->payment_status }}">
            
            <div class="kds-card-header">
                <div>
                    <div class="order-number">
                        <span class="token-badge {{ !$order->token_number ? 'token-na' : '' }}">Token #{{ $order->token_number ?? 'N/A' }}</span>
                    </div>
                    <div class="small text-muted">ORD #{{ $order->order_number }}</div>
                </div>
                <div class="text-end">
                    <span class="order-type-badge {{ $isReady ? 'badge-ready' : 'badge-dinein' }}">
                        {{ $order->status === 'Pending' ? 'New' : $order->status_label }}
                    </span>
                    <br>
                    <span class="payment-badge {{ $isPaid ? 'payment-paid' : 'payment-pending' }}">
                        {{ $isPaid ? 'PAID' : 'UNPAID' }} ({{ $order->payment_method }})
                    </span>
                </div>
            </div>

            <div class="kds-items" style="min-height: 80px;">
                <div class="fw-bold text-white">{{ $order->customer?->name ?? 'Guest' }}</div>
                <div class="text-muted small">{{ (int) $order->items_count }} {{ Str::plural('item', (int) $order->items_count) }} | ₹{{ number_format($order->grand_total, 2) }}</div>
                @if($order->table_number)
                    <div class="mt-2 text-info fw-bold">Table: {{ $order->table_number }}</div>
                @endif
            </div>

            <div class="kds-card-footer gap-2">
                @if(!$isPaid)
                    @can('payments.collect')
                    <button class="btn-pay" onclick="updateCDS({{ $order->id }}, 'pay', {}, this)">
                        <i class="fas fa-money-bill me-1"></i> Paid
                    </button>
                    @endcan
                @endif
                @can('orders.update_status')
                    @if($order->status === 'Pending')
                        <button class="btn-complete" onclick="updateCDS({{ $order->id }}, 'handover', {status: 'Accepted'}, this)">
                            <i class="fas fa-check me-1"></i> Accept
                        </button>
                    @elseif($order->status !== 'Served')
                        <button class="btn-complete" onclick="updateCDS({{ $order->id }}, 'handover', {status: 'Served'}, this)">
                            <i class="fas fa-check-double me-1"></i> {{ ['Dine-in' => 'Served', 'Home Delivery' => 'Out for delivery'][$order->order_type] ?? 'Handover' }}
                        </button>
                    @elseif($isPaid)
                        <button class="btn-complete" onclick="updateCDS({{ $order->id }}, 'handover', {status: 'Completed'}, this)">
                            <i class="fas fa-check-double me-1"></i> Delivered
                        </button>
                    @endif
                @endcan
            </div>
        </div>
    @empty
        <div class="kds-empty" id="cds-empty-state" style="grid-column: 1/-1;">
            <div class="empty-icon">🛋️</div>
            <h3>Queue is empty!</h3>
            <p>New orders and orders ready for handover appear here.</p>
        </div>
    @endforelse
</div>
@endsection

@section('scripts')
<script>
    const CSRF = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    
    // action: 'pay' or 'handover' (with the new status)
    function updateCDS(orderId, action, data, btn) {
        const label = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';

        fetch(`/cp/cds/${action}/${orderId}`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': CSRF,
                'Accept': 'application/json'
            },
            body: JSON.stringify(data)
        })
        .then(r => r.json())
        .then(res => {
            if (res.success) {
                location.reload(); // cards are rendered by the server; the filter is kept below
            } else {
                alert(res.message || 'This could not be saved.');
                location.reload();
            }
        })
        .catch(() => {
            btn.disabled = false;
            btn.innerHTML = label;
            alert('No connection. Please try again.');
        });
    }

    // Settles the whole bill of one table, then the screen is drawn again
    function payTable(btn, query, method, amount) {
        if (!confirm(`Collect ${amount} as ${method} for this table? All its unpaid orders will be marked paid.`)) return;
        btn.disabled = true;
        fetch(@json(route('cds.table.pay', [], false)), {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' },
            body: JSON.stringify({ ...query, method: method })
        })
        .then(r => r.json().then(data => ({ ok: r.ok, data: data })))
        .then(res => {
            if (res.ok && res.data.success) location.reload();
            else { alert(res.data.message || 'This could not be saved.'); location.reload(); }
        })
        .catch(() => { btn.disabled = false; alert('No connection. Please try again.'); });
    }

    function checkEmpty() {
        if (document.querySelectorAll('.kds-card').length === 0) {
            location.reload();
        }
    }

    function filterCDS(filter, btn) {
        sessionStorage.setItem('cds-filter', filter);
        document.querySelectorAll('.kds-filter-btn').forEach(b => b.classList.remove('active'));
        btn.classList.add('active');
        document.querySelectorAll('.kds-card').forEach(card => {
            if (filter === 'all') card.style.display = 'block';
            else card.style.display = card.getAttribute('data-status') === filter ? 'block' : 'none';
        });
    }

    // Live sync (shared poller, see public/js/realtime.js). Before, the counter
    // only reloaded when the number of orders grew, so an order marked Ready in
    // the kitchen, paid or cancelled elsewhere did not show here.
    function showCounts(data) {
        document.getElementById('kds-preparing-count').textContent = data.preparing_count;
        document.getElementById('kds-ready-count').textContent = data.ready_count;
    }
    function syncCDS(data) {
        showCounts(data);
        const live = new Map(data.orders.map(o => [String(o.id), o]));
        let needsReload = false, removed = 0;

        document.querySelectorAll('.kds-card[id^="cds-card-"]').forEach(card => {
            const order = live.get(card.id.replace('cds-card-', ''));
            if (!order) {
                card.remove(); // handed over / cancelled elsewhere
                removed++;
            } else if (card.getAttribute('data-status') !== order.status
                    || card.getAttribute('data-payment') !== order.payment_status) {
                needsReload = true; // e.g. kitchen marked it Ready
            }
        });
        data.orders.forEach(o => {
            if (!document.getElementById('cds-card-' + o.id)) needsReload = true; // new order
        });

        if (needsReload) {
            location.reload(); // cards are rendered by the server; the filter is kept below
        } else if (removed > 0) {
            checkEmpty(); // last card gone: show the empty state once
        }
    }
    showCounts({ preparing_count: {{ $orders->where('status', 'Preparing')->count() }}, ready_count: {{ $orders->where('status', 'Ready')->count() }} });
    const cdsFeed = AppRealtime.subscribe('cds', { url: @json(route('cds.poll', [], false)), onData: syncCDS });

    // Keep the chosen filter across the reloads above
    (function () {
        const saved = sessionStorage.getItem('cds-filter');
        const btn = saved && [...document.querySelectorAll('.kds-filter-btn')].find(b => b.getAttribute('onclick').includes("'" + saved + "'"));
        if (btn) filterCDS(saved, btn);
    })();
</script>
@endsection
