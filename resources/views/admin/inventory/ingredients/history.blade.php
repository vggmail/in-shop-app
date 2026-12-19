@extends('layouts.admin')

@section('content')
@php
    $fmt = fn ($value) => rtrim(rtrim(number_format((float) $value, 3, '.', ''), '0'), '.') ?: '0';
    $kinds = [
        'Opening' => ['Opening', 'bg-secondary'],
        'Purchase' => ['Stock in', 'bg-success'],
        'Wastage' => ['Wastage', 'bg-warning text-dark'],
        'Adjustment' => ['Adjustment', 'bg-info text-dark'],
        'Order' => ['Used by order', 'bg-light text-dark border'],
    ];
@endphp

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <a href="{{ route('ingredients.index') }}" class="text-decoration-none small"><i class="fas fa-arrow-left me-1"></i>Ingredient Master</a>
        <h2 class="mb-0 mt-1">{{ $ingredient->name }} <span class="text-muted fs-6">stock history ({{ strtoupper($ingredient->unit) }})</span></h2>
    </div>
</div>

<div class="row g-3 mb-4" id="stock-summary">
    @foreach([
        ['Opening stock', $summary['opening'], 'text-dark'],
        ['Stock in', $summary['purchased'], 'text-success'],
        ['Used by orders', $summary['used'], 'text-dark'],
        ['Wastage', $summary['wastage'], 'text-warning'],
        ['Adjusted', $summary['adjusted'], 'text-info'],
        ['Available now', $summary['available'], $summary['available'] < 0 ? 'text-danger' : 'text-primary'],
    ] as [$label, $value, $class])
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="small text-muted text-uppercase fw-bold">{{ $label }}</div>
                <div class="fs-4 fw-bold {{ $class }}">{{ $fmt($value) }}</div>
            </div>
        </div>
    </div>
    @endforeach
</div>

<div class="card border-0 shadow-sm">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" id="stock-history">
                <thead class="bg-light">
                    <tr>
                        <th>When</th>
                        <th>Kind</th>
                        <th class="text-end">Change</th>
                        <th class="text-end">Stock after</th>
                        <th>Detail</th>
                        <th>By</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($rows as $row)
                    @php [$kindLabel, $kindClass] = $kinds[$row->reason] ?? [$row->reason, 'bg-light text-dark border']; @endphp
                    <tr>
                        <td class="small text-nowrap">{{ $row->created_at?->format('d M Y, h:i A') ?? '-' }}</td>
                        <td><span class="badge {{ $kindClass }}">{{ $kindLabel }}</span></td>
                        <td class="text-end fw-bold {{ $row->quantity < 0 ? 'text-danger' : 'text-success' }}">
                            {{ $row->quantity > 0 ? '+' : '' }}{{ $fmt($row->quantity) }}
                        </td>
                        <td class="text-end">{{ $fmt($row->balance) }}</td>
                        <td class="small">
                            @if($row->order)
                                Order {{ $row->order->order_number }}
                                @if($row->note) <span class="text-muted">· {{ $row->note }}</span> @endif
                            @else
                                {{ $row->note ?: '-' }}
                            @endif
                        </td>
                        <td class="small text-muted">{{ $row->user?->name ?? ($row->order_id ? 'Customer / system' : '-') }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="text-center text-muted py-4">No stock movements yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
