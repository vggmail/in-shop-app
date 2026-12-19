@extends('layouts.admin')

@section('content')
@php
    $money = fn ($v) => '₹'.number_format((float) $v, 2);
@endphp
<div class="mb-3">
    <a href="{{ route('suppliers.index') }}" class="text-decoration-none small"><i class="fas fa-arrow-left me-1"></i>Suppliers</a>
</div>
<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-4">
    <div>
        <h2 class="mb-0">{{ $supplier->name }}</h2>
        <div class="small text-muted">
            {{ $supplier->contact_person ?: 'No contact person' }}
            @if($supplier->phone) · {{ $supplier->phone }} @endif
            @if($supplier->gst_number) · GST {{ $supplier->gst_number }} @endif
        </div>
        @if($supplier->address)<div class="small text-muted">{{ $supplier->address }}</div>@endif
    </div>
    <a href="{{ route('purchases.create') }}" class="btn btn-primary"><i class="fas fa-plus me-2"></i>New Purchase Bill</a>
</div>

<div class="row g-3 mb-4" id="supplier-summary">
    <div class="col-md-4"><div class="card border-0 shadow-sm h-100"><div class="card-body"><div class="small text-muted text-uppercase fw-bold">Total billed</div><div class="fs-4 fw-bold">{{ $money($summary['billed']) }}</div></div></div></div>
    <div class="col-md-4"><div class="card border-0 shadow-sm h-100"><div class="card-body"><div class="small text-muted text-uppercase fw-bold">Total paid</div><div class="fs-4 fw-bold text-success">{{ $money($summary['paid']) }}</div></div></div></div>
    <div class="col-md-4"><div class="card border-0 shadow-sm h-100"><div class="card-body"><div class="small text-muted text-uppercase fw-bold">Outstanding</div><div class="fs-4 fw-bold {{ $summary['outstanding'] > 0 ? 'text-danger' : 'text-dark' }}">{{ $money($summary['outstanding']) }}</div></div></div></div>
</div>

<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white fw-bold">Bills</div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="bg-light"><tr><th>Bill no.</th><th>Date</th><th class="text-end">Total</th><th class="text-end">Paid</th><th class="text-end">Due</th><th>Status</th></tr></thead>
                <tbody>
                @forelse($supplier->invoices as $bill)
                    <tr>
                        <td><a href="{{ route('purchases.show', $bill->id) }}" class="fw-bold text-decoration-none">{{ $bill->invoice_number }}</a></td>
                        <td>{{ $bill->invoice_date->format('d M Y') }}</td>
                        <td class="text-end">{{ $money($bill->total_amount) }}</td>
                        <td class="text-end">{{ $money($bill->paid_amount) }}</td>
                        <td class="text-end fw-bold">{{ $money($bill->due_amount) }}</td>
                        <td><span class="badge {{ $bill->badge }}">{{ $bill->status }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-4">No bills from this supplier yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white fw-bold">Payment history</div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table align-middle mb-0" id="supplier-payments">
                <thead class="bg-light"><tr><th>Paid on</th><th>Bill no.</th><th>Method</th><th>Reference</th><th>Note</th><th class="text-end">Amount</th></tr></thead>
                <tbody>
                @forelse($supplier->payments as $payment)
                    <tr>
                        <td>{{ $payment->paid_on->format('d M Y') }}</td>
                        <td>{{ $payment->invoice?->invoice_number ?? '-' }}</td>
                        <td>{{ $payment->method }}</td>
                        <td class="small">{{ $payment->reference ?: '-' }}</td>
                        <td class="small text-muted">{{ $payment->note ?: '-' }}</td>
                        <td class="text-end fw-bold">{{ $money($payment->amount) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-4">No payments yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
