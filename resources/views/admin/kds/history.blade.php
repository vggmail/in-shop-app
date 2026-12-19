@extends('layouts.kds')
@section('page_title', 'Order history')
@section('brand_text', 'Order history')

@section('content')
<div class="kds-filters">
    <a class="kds-filter-btn" href="{{ route('kds.index') }}"><i class="fas fa-arrow-left me-1"></i> Back to kitchen</a>
    <form method="GET" class="d-flex align-items-center gap-2 ms-auto">
        <label for="history-date" class="small fw-bold text-muted mb-0">Day</label>
        <input type="date" id="history-date" name="date" value="{{ $date }}" class="form-control form-control-sm" onchange="this.form.submit()">
    </form>
</div>

<div class="p-3">
    <div class="table-responsive rounded-3 border" style="background: var(--app-surface);">
        <table class="table table-sm align-middle mb-0">
            <thead>
                <tr class="small text-uppercase text-muted">
                    <th class="ps-3">Order</th>
                    <th>Type</th>
                    <th>Placed</th>
                    <th>Started</th>
                    <th>Ready</th>
                    <th>Closed</th>
                    <th>Cooking</th>
                    <th>Placed to ready</th>
                    <th>Stations ready</th>
                </tr>
            </thead>
            <tbody>
            @forelse($rows as $row)
                @php $order = $row['order']; @endphp
                <tr>
                    <td class="ps-3">
                        <div class="fw-bold">{{ $order->token_number ? 'Token #'.$order->token_number : $order->order_number }}</div>
                        <div class="small text-muted">{{ $order->order_number }}{{ $order->table_number ? ' · Table '.$order->table_number : '' }}</div>
                    </td>
                    <td class="small">{{ $order->order_type }}@if($order->source === 'Online') · Online @endif</td>
                    <td>{{ $row['placed']->format('h:i A') }}</td>
                    <td>{{ $row['started']?->format('h:i A') ?? '—' }}</td>
                    <td>{{ $row['ready']?->format('h:i A') ?? '—' }}</td>
                    <td>
                        {{ $row['closed']?->format('h:i A') ?? '—' }}
                        <div class="small text-muted">{{ $order->status_label }}</div>
                    </td>
                    <td>{{ $row['cook_minutes'] !== null ? $row['cook_minutes'].' min' : '—' }}</td>
                    <td class="{{ ($row['wait_minutes'] ?? 0) >= 20 ? 'text-danger fw-bold' : '' }}">{{ $row['wait_minutes'] !== null ? $row['wait_minutes'].' min' : '—' }}</td>
                    <td class="small">
                        @forelse($row['stations'] as $station => $time)
                            <div>{{ \App\Models\Item::STATIONS[$station] ?? ucfirst($station) }}: {{ $time?->format('h:i A') ?? 'not yet' }}</div>
                        @empty
                            —
                        @endforelse
                    </td>
                </tr>
            @empty
                <tr><td colspan="9" class="text-center text-muted py-4">No orders were cooked on this day.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <p class="small text-muted mt-2 mb-0">Cooking = from "Start Cooking" to ready. Placed to ready is what the guest waited for the food.</p>
</div>
@endsection
