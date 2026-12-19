@extends('layouts.admin')

@section('content')
@php
    $money = fn ($v) => '₹'.number_format((float) $v, 2);
    $cards = [['Net sales', 'net', true], ['Orders', 'orders', false], ['Collected', 'collected', true], ['Discount', 'discount', true]];
@endphp
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4 mt-2 no-print">
    <h2 class="mb-0"><i class="fas fa-calendar-week text-primary me-2"></i>Week-wise report</h2>
    @include('admin.reports.partials.tabs')
</div>

<form method="GET" class="d-flex flex-wrap align-items-center gap-2 mb-3 no-print">
    <a class="btn btn-light border" href="{{ route('reports.weekly', ['date' => $start->copy()->subWeek()->toDateString()]) }}" aria-label="Week before"><i class="fas fa-chevron-left"></i></a>
    <div class="fw-bold">{{ $start->format('d M') }} to {{ $end->format('d M Y') }}</div>
    @unless($running)<a class="btn btn-light border" href="{{ route('reports.weekly', ['date' => $start->copy()->addWeek()->toDateString()]) }}" aria-label="Next week"><i class="fas fa-chevron-right"></i></a>@endunless
    <input type="date" name="date" class="form-control w-auto" value="{{ $start->toDateString() }}" max="{{ now()->toDateString() }}" aria-label="Any day of the week" onchange="this.form.submit()">
    <button class="btn btn-outline-dark" name="export" value="csv"><i class="fas fa-download me-1"></i>Excel (CSV)</button>
</form>

<div class="row g-3 mb-4" id="week-totals">
    @foreach($cards as [$label, $key, $isMoney])
    @php $change = $last[$key] > 0 ? round(($total[$key] - $last[$key]) / $last[$key] * 100) : null; @endphp
    <div class="col-6 col-lg-3"><div class="stat-card stat-card--kpi h-100">
        <div class="stat-label">{{ $label }}</div>
        <div class="stat-value">{{ $isMoney ? $money($total[$key]) : (int) $total[$key] }}</div>
        <div class="stat-meta">{{ $running ? 'Same days last week' : 'Week before' }}: {{ $isMoney ? $money($last[$key]) : (int) $last[$key] }}@if($change !== null) ({{ $change > 0 ? '+' : '' }}{{ $change }}%)@endif</div>
    </div></div>
    @endforeach
</div>

<div class="card border-0 shadow-sm mb-4"><div class="card-body">
    @include('admin.reports.partials.table')
</div></div>

<div class="row g-4">
    <div class="col-lg-4"><div class="card border-0 shadow-sm h-100"><div class="card-header bg-white fw-bold">Best sellers</div><div class="card-body">
        <table class="table table-sm mb-0" id="best-sellers"><tbody>
        @forelse($items as $item)
            <tr><td>{{ $item->name }}</td><td class="text-end">{{ (int) $item->quantity }}</td><td class="text-end text-muted">{{ $money($item->amount) }}</td></tr>
        @empty
            <tr><td class="text-muted">Nothing sold in this week.</td></tr>
        @endforelse
        </tbody></table>
    </div></div></div>
    <div class="col-lg-4"><div class="card border-0 shadow-sm h-100"><div class="card-header bg-white fw-bold">Payment methods</div><div class="card-body">
        <table class="table table-sm mb-0"><tbody>
        @forelse($methods as $method)
            <tr><td>{{ $method->method ?: 'Not noted' }}</td><td class="text-end">{{ $method->count }}</td><td class="text-end text-muted">{{ $money($method->amount) }}</td></tr>
        @empty
            <tr><td class="text-muted">No payments in this week.</td></tr>
        @endforelse
        </tbody></table>
    </div></div></div>
    <div class="col-lg-4"><div class="card border-0 shadow-sm h-100"><div class="card-header bg-white fw-bold">Last 8 weeks</div><div class="card-body">
        <table class="table table-sm mb-0"><thead><tr class="small text-muted"><th>Week from</th><th class="text-end">Orders</th><th class="text-end">Net sales</th></tr></thead><tbody>
        @foreach($weeks as $date => $week)
            <tr><td><a href="{{ route('reports.weekly', ['date' => $date]) }}" class="text-decoration-none">{{ \Carbon\Carbon::parse($date)->format('d M Y') }}</a></td><td class="text-end">{{ (int) $week['orders'] }}</td><td class="text-end">{{ $money($week['net']) }}</td></tr>
        @endforeach
        </tbody></table>
    </div></div></div>
</div>
@endsection
