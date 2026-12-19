@extends('layouts.admin')

@section('content')
@php
    $money = fn ($v) => '₹'.number_format((float) $v, 2);
    $due = $invoice->due_amount;
@endphp
<div class="mb-3">
    <a href="{{ route('purchases.index') }}" class="text-decoration-none small"><i class="fas fa-arrow-left me-1"></i>Purchase Bills</a>
</div>
<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-4">
    <div>
        <h2 class="mb-0">Bill {{ $invoice->invoice_number }} <span class="badge {{ $invoice->badge }} align-middle fs-6">{{ $invoice->status }}</span></h2>
        <div class="small text-muted">
            <a href="{{ route('suppliers.show', $invoice->supplier_id) }}" class="text-decoration-none">{{ $invoice->supplier->name }}</a>
            · {{ $invoice->invoice_date->format('d M Y') }}
        </div>
        @if($invoice->notes)<div class="small text-muted">{{ $invoice->notes }}</div>@endif
    </div>
    @if($invoice->status !== 'Cancelled' && $invoice->paid_amount == 0)
    <form method="POST" action="{{ route('purchases.cancel', $invoice->id) }}" onsubmit="return confirm('Cancel this bill? Its items go out of stock again.')">
        @csrf
        <button type="submit" class="btn btn-outline-danger btn-sm">Cancel bill</button>
    </form>
    @endif
</div>

<div class="row g-4">
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white fw-bold">Items</div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table align-middle mb-0" id="bill-items">
                        <thead class="bg-light"><tr><th>Ingredient</th><th class="text-end">Quantity</th><th class="text-end">Unit price</th><th class="text-end">Amount</th></tr></thead>
                        <tbody>
                        @foreach($invoice->items as $line)
                            <tr>
                                <td>{{ $line->ingredient->name ?? 'Removed ingredient' }}</td>
                                <td class="text-end">{{ rtrim(rtrim(number_format($line->quantity, 3, '.', ''), '0'), '.') }} {{ $line->ingredient->unit ?? '' }}</td>
                                <td class="text-end">{{ $money($line->unit_price) }}</td>
                                <td class="text-end">{{ $money($line->line_total) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-bold">Payments</div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table align-middle mb-0" id="bill-payments">
                        <thead class="bg-light"><tr><th>Paid on</th><th>Method</th><th>Reference</th><th>Note</th><th class="text-end">Amount</th><th></th></tr></thead>
                        <tbody>
                        @forelse($invoice->payments as $payment)
                            <tr>
                                <td>{{ $payment->paid_on->format('d M Y') }}</td>
                                <td>{{ $payment->method }}</td>
                                <td class="small">{{ $payment->reference ?: '-' }}</td>
                                <td class="small text-muted">{{ $payment->note ?: '-' }}</td>
                                <td class="text-end fw-bold">{{ $money($payment->amount) }}</td>
                                <td class="text-end">
                                    <form method="POST" action="{{ route('purchases.payments.remove', [$invoice->id, $payment->id]) }}" onsubmit="return confirm('Remove this payment? The amount is due again.')">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-light border" title="Remove payment entered by mistake"><i class="fas fa-times text-danger"></i></button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted py-3">No payments yet.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card border-0 shadow-sm mb-4" id="bill-totals">
            <div class="card-body">
                <div class="d-flex justify-content-between small"><span>Items subtotal</span><span>{{ $money($invoice->subtotal) }}</span></div>
                <div class="d-flex justify-content-between small"><span>Tax</span><span>{{ $money($invoice->tax_amount) }}</span></div>
                <div class="d-flex justify-content-between small"><span>Charges</span><span>{{ $money($invoice->additional_charges) }}</span></div>
                <hr>
                <div class="d-flex justify-content-between fw-bold"><span>Total payable</span><span>{{ $money($invoice->total_amount) }}</span></div>
                <div class="d-flex justify-content-between small text-success"><span>Paid so far</span><span>{{ $money($invoice->paid_amount) }}</span></div>
                <div class="d-flex justify-content-between fs-5 fw-bold {{ $due > 0 ? 'text-danger' : 'text-success' }}"><span>Due</span><span>{{ $money($due) }}</span></div>
            </div>
        </div>

        @if($due > 0)
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-bold">Record a payment</div>
            <div class="card-body">
                <form method="POST" action="{{ route('purchases.pay', $invoice->id) }}" id="pay-form">
                    @csrf
                    <div class="mb-2">
                        <label class="form-label small fw-bold">Amount (₹)</label>
                        <input type="number" step="0.01" min="0.01" max="{{ $due }}" name="amount" class="form-control" value="{{ $due }}" required>
                        <div class="form-text">Up to {{ $money($due) }}. Part payments are fine.</div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-bold">Paid on</label>
                        <input type="date" name="paid_on" class="form-control" max="{{ now()->toDateString() }}" value="{{ now()->toDateString() }}" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-bold">Method</label>
                        <select name="method" class="form-select" required>
                            @foreach(\App\Models\SupplierPayment::METHODS as $method)
                                <option value="{{ $method }}">{{ $method }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-bold">Reference <span class="text-muted">(UTR, cheque no.)</span></label>
                        <input type="text" name="reference" class="form-control" maxlength="100">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Note</label>
                        <input type="text" name="note" class="form-control" maxlength="255">
                    </div>
                    <button type="submit" class="btn btn-dark w-100 fw-bold">Record payment</button>
                </form>
            </div>
        </div>
        @endif
    </div>
</div>
@endsection
