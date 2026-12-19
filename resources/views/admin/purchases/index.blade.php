@extends('layouts.admin')

@section('content')
@php
    $money = fn ($v) => '₹'.number_format((float) $v, 2);
@endphp
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h2 class="mb-0">Purchase Bills</h2>
        <p class="text-muted small mb-0">Bills from suppliers. Each bill puts its items into stock.</p>
    </div>
    <div class="d-flex gap-2">
        <a href="{{ route('suppliers.index') }}" class="btn btn-outline-dark"><i class="fas fa-truck me-2"></i>Suppliers</a>
        <a href="{{ route('purchases.create') }}" class="btn btn-primary"><i class="fas fa-plus me-2"></i>New Bill</a>
    </div>
</div>

<form method="GET" class="card border-0 shadow-sm mb-4">
    <div class="card-body row g-2 align-items-end">
        <div class="col-md-5">
            <label class="form-label small fw-bold">Supplier</label>
            <select name="supplier" class="form-select">
                <option value="">All suppliers</option>
                @foreach($suppliers as $s)
                    <option value="{{ $s->id }}" @selected(request('supplier') == $s->id)>{{ $s->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label small fw-bold">Status</label>
            <select name="status" class="form-select">
                <option value="">Any status</option>
                @foreach(['Unpaid', 'Partly paid', 'Paid', 'Cancelled'] as $status)
                    <option value="{{ $status }}" @selected(request('status') === $status)>{{ $status }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-3 d-flex gap-2">
            <button class="btn btn-dark flex-fill">Filter</button>
            <a href="{{ route('purchases.index') }}" class="btn btn-light border">Reset</a>
        </div>
    </div>
</form>

<div class="card border-0 shadow-sm">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" id="bill-list">
                <thead class="bg-light">
                    <tr>
                        <th>Bill no.</th>
                        <th>Supplier</th>
                        <th>Date</th>
                        <th class="text-end">Total</th>
                        <th class="text-end">Due</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                @forelse($invoices as $bill)
                    <tr>
                        <td><a href="{{ route('purchases.show', $bill->id) }}" class="fw-bold text-decoration-none">{{ $bill->invoice_number }}</a></td>
                        <td>{{ $bill->supplier->name }}</td>
                        <td>{{ $bill->invoice_date->format('d M Y') }}</td>
                        <td class="text-end">{{ $money($bill->total_amount) }}</td>
                        <td class="text-end fw-bold {{ $bill->due_amount > 0 ? 'text-danger' : '' }}">{{ $money($bill->due_amount) }}</td>
                        <td><span class="badge {{ $bill->badge }}">{{ $bill->status }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-4">No bills yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $invoices->links("pagination::bootstrap-5") }}</div>
    </div>
</div>
@endsection
