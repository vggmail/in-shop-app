{{-- Today, refreshed by itself. Orders and money are kept apart: see SalesReport. --}}
@php $today = app(\App\Services\Reports\SalesReport::class)->today(); @endphp
<div class="card border-0 shadow-sm mb-4" id="live-income">
    <div class="card-body">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
            <h5 class="mb-0 fw-bold"><i class="fas fa-circle text-success fs-2xs me-2" aria-hidden="true"></i>Today, live</h5>
            <span class="small text-muted">{{ now()->format('D, d M Y') }} · updated <span id="live-income-time">{{ now()->format('h:i A') }}</span></span>
        </div>
        <div class="row g-3">
            @foreach([
                'Orders placed today' => [['orders', 'Orders'], ['gross', 'Order value'], ['discount', 'Discount'], ['net', 'Net sales'], ['pending', 'Still to collect'], ['cancelled', 'Cancelled']],
                'Money today' => [['collected', 'Collected'], ['cash', 'Cash'], ['upi', 'UPI'], ['other', 'Other'], ['refunded', 'Refunded'], ['tax', 'Tax (GST not set up)']],
            ] as $group => $figures)
            <div class="col-lg-6">
                <div class="small fw-bold text-muted text-uppercase mb-2">{{ $group }}</div>
                <div class="row g-2">
                    @foreach($figures as [$key, $label])
                    <div class="col-4"><div class="stat-card p-2 h-100">
                        <div class="stat-label">{{ $label }}</div>
                        <div class="fw-bold text-truncate" data-live="{{ $key }}">{{ in_array($key, ['orders', 'cancelled']) ? (int) $today[$key] : '₹'.number_format($today[$key], 2) }}</div>
                    </div></div>
                    @endforeach
                </div>
            </div>
            @endforeach
        </div>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    if (!window.AppRealtime) { return; }
    AppRealtime.subscribe('dashboard', {
        url: @json(route('income.live')),
        onData: function (data) {
            document.querySelectorAll('#live-income [data-live]').forEach(function (el) {
                var key = el.dataset.live, value = Number(data[key] || 0);
                el.textContent = (key === 'orders' || key === 'cancelled') ? value
                    : '₹' + value.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            });
            document.getElementById('live-income-time').textContent = new Date().toLocaleTimeString('en-IN', { hour: '2-digit', minute: '2-digit' });
        }
    });
});
</script>
