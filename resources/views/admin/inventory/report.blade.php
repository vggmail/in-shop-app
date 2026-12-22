@extends('layouts.admin')

@section('content')
@php
    $q = fn ($v) => (float) $v == 0 ? '-' : rtrim(rtrim(number_format((float) $v, 3), '0'), '.');
    $today = $to->isToday();
@endphp
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4 mt-2">
    <h2 class="mb-0"><i class="fas fa-boxes-stacked text-primary me-2"></i>Stock Report</h2>
    <span class="text-muted">{{ $from->format('d M Y') }} to {{ $to->format('d M Y') }}</span>
</div>

<form method="GET" class="row g-2 align-items-end mb-3 no-print">
    <div class="col-6 col-md-auto"><label class="form-label small mb-1" for="from">From</label><input type="date" id="from" name="from" class="form-control" value="{{ $from->toDateString() }}" max="{{ now()->toDateString() }}"></div>
    <div class="col-6 col-md-auto"><label class="form-label small mb-1" for="to">To</label><input type="date" id="to" name="to" class="form-control" value="{{ $to->toDateString() }}" max="{{ now()->toDateString() }}"></div>
    <div class="col-auto"><button class="btn btn-primary">Show</button></div>
    <div class="col-auto"><button class="btn btn-outline-dark" name="export" value="csv"><i class="fas fa-download me-1"></i>Excel (CSV)</button></div>
    <div class="col-auto"><button type="button" class="btn btn-light border" onclick="window.print()"><i class="fas fa-print me-1"></i>Print</button></div>
</form>

<div class="card border-0 shadow-sm mb-4"><div class="card-body">
    <h5 class="fw-bold mb-3">Ingredients</h5>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 text-nowrap" id="stock-report">
            <thead class="bg-light">
                <tr>
                    <th>Ingredient</th><th class="text-end">Opening</th><th class="text-end">Stock in</th>
                    <th class="text-end border-start">Available</th><th class="text-end">Consumed</th><th class="text-end">Wasted</th><th class="text-end">Adjusted</th>
                    <th class="text-end border-start">Remaining</th><th class="text-end">Value</th>
                </tr>
            </thead>
            <tbody>
            @forelse($rows as $i)
                @php $low = $today && $i->is_active && $i->remaining <= (float) $i->min_stock_level; @endphp
                <tr>
                    <td><a href="{{ route('ingredients.history', $i->id) }}" class="fw-bold text-decoration-none">{{ $i->name }}</a> <span class="text-muted small">{{ $i->unit }}</span></td>
                    <td class="text-end">{{ $q($i->opening) }}</td><td class="text-end">{{ $q($i->received) }}</td>
                    <td class="text-end border-start">{{ $q($i->available) }}</td><td class="text-end fw-bold">{{ $q($i->consumed) }}</td><td class="text-end">{{ $q($i->wasted) }}</td><td class="text-end">{{ $q($i->adjusted) }}</td>
                    <td class="text-end border-start fw-bold {{ $low ? 'text-danger' : '' }}">{{ $i->remaining == 0 ? '0' : $q($i->remaining) }}@if($low) <span class="badge bg-danger ms-1">Low</span>@endif</td>
                    <td class="text-end">₹{{ number_format($i->value, 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="9" class="text-center text-muted py-4">No ingredients yet. <a href="{{ route('ingredients.index') }}">Add ingredients</a> and their recipes: then every order takes its stock by itself.</td></tr>
            @endforelse
            </tbody>
            @if($rows->isNotEmpty())
                <tfoot class="fw-bold"><tr><td colspan="8">Value of the remaining stock</td><td class="text-end">₹{{ number_format($rows->sum('value'), 2) }}</td></tr></tfoot>
            @endif
        </table>
    </div>
    <p class="text-muted small mb-0 mt-2">Available = opening + stock in. Consumed = used by orders, less what cancelled orders gave back. Remaining = available less consumed and wasted, corrected by physical counts.</p>
</div></div>

<div class="card border-0 shadow-sm"><div class="card-body">
    <h5 class="fw-bold mb-3">Menu items (pieces)</h5>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0" id="item-stock">
            <thead class="bg-light"><tr><th>Item</th><th class="text-end">Sold in this period</th><th class="text-end">In stock now</th></tr></thead>
            <tbody>
            @forelse($items as $i)
                @php $low = $i->stock_quantity <= $i->low_stock_limit; @endphp
                <tr><td>{{ $i->name }}</td><td class="text-end fw-bold">{{ $q($i->sold) }}</td><td class="text-end {{ $low ? 'text-danger fw-bold' : '' }}">{{ (int) $i->stock_quantity }}@if($low) <span class="badge bg-danger ms-1">Low</span>@endif</td></tr>
            @empty
                <tr><td colspan="3" class="text-center text-muted py-4">No menu items yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div></div>
@endsection
