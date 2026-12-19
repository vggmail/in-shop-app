@extends('layouts.admin')

@section('content')
<div class="mb-3">
    <a href="{{ route('purchases.index') }}" class="text-decoration-none small"><i class="fas fa-arrow-left me-1"></i>Purchase Bills</a>
</div>
<h2 class="mb-1">New Purchase Bill</h2>
<p class="text-muted small mb-4">The items are added to stock when you save the bill.</p>

@if($suppliers->isEmpty())
    <div class="alert alert-warning">Add an active supplier first. <a href="{{ route('suppliers.index') }}">Go to Suppliers</a></div>
@endif

<form method="POST" action="{{ route('purchases.store') }}" id="bill-form">
    @csrf
    <div class="row g-4">
        <div class="col-lg-8">
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-bold small">Supplier</label>
                            <select name="supplier_id" class="form-select" required>
                                <option value="">Choose supplier</option>
                                @foreach($suppliers as $s)
                                    <option value="{{ $s->id }}" @selected(old('supplier_id') == $s->id)>{{ $s->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-bold small">Bill number</label>
                            <input type="text" name="invoice_number" class="form-control" maxlength="100" required value="{{ old('invoice_number') }}">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-bold small">Bill date</label>
                            <input type="date" name="invoice_date" class="form-control" required max="{{ now()->toDateString() }}" value="{{ old('invoice_date', now()->toDateString()) }}">
                        </div>
                    </div>
                </div>
            </div>

            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <span class="fw-bold">Items</span>
                    <button type="button" class="btn btn-sm btn-outline-dark" id="add-line"><i class="fas fa-plus me-1"></i>Add item</button>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table align-middle mb-0" id="lines">
                            <thead class="bg-light">
                                <tr><th>Ingredient</th><th style="width:140px">Quantity</th><th style="width:150px">Unit price (₹)</th><th class="text-end" style="width:130px">Line total</th><th style="width:50px"></th></tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label fw-bold small">Tax (₹)</label>
                        <input type="number" step="0.01" min="0" name="tax_amount" id="tax_amount" class="form-control" value="{{ old('tax_amount', 0) }}">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold small">Delivery or other charges (₹)</label>
                        <input type="number" step="0.01" min="0" name="additional_charges" id="additional_charges" class="form-control" value="{{ old('additional_charges', 0) }}">
                    </div>
                    <div class="mb-0">
                        <label class="form-label fw-bold small">Note</label>
                        <textarea name="notes" rows="2" class="form-control" maxlength="1000">{{ old('notes') }}</textarea>
                    </div>
                </div>
            </div>
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="d-flex justify-content-between small"><span>Items subtotal</span><span id="subtotal">₹0.00</span></div>
                    <div class="d-flex justify-content-between small"><span>Tax</span><span id="tax_show">₹0.00</span></div>
                    <div class="d-flex justify-content-between small"><span>Charges</span><span id="charges_show">₹0.00</span></div>
                    <hr>
                    <div class="d-flex justify-content-between fs-5 fw-bold"><span>Total payable</span><span id="total_show">₹0.00</span></div>
                    <button type="submit" class="btn btn-primary w-100 mt-3 py-2 fw-bold" {{ $suppliers->isEmpty() ? 'disabled' : '' }}>Save bill and add stock</button>
                </div>
            </div>
        </div>
    </div>
</form>

<template id="line-template">
    <tr>
        <td>
            <select class="form-select form-select-sm line-ingredient">
                <option value="">Choose ingredient</option>
                @foreach($ingredients as $ing)
                    <option value="{{ $ing->id }}" data-unit="{{ $ing->unit }}" data-cost="{{ $ing->cost_per_unit }}">{{ $ing->name }} ({{ $ing->unit }})</option>
                @endforeach
            </select>
        </td>
        <td><input type="number" step="0.001" min="0.001" class="form-control form-control-sm line-qty"><span class="small text-muted line-unit"></span></td>
        <td><input type="number" step="0.01" min="0" class="form-control form-control-sm line-price"></td>
        <td class="text-end fw-bold line-total">₹0.00</td>
        <td class="text-end"><button type="button" class="btn btn-sm btn-light border remove-line" title="Remove"><i class="fas fa-times text-danger"></i></button></td>
    </tr>
</template>
@endsection

@section('scripts')
<script>
    const OLD_LINES = @json(old('lines', []));

    function money(v) { return '₹' + (Math.round(v * 100) / 100).toFixed(2); }

    // Rows post as lines[n][field]; names are renumbered on submit, so blank rows are skipped by the server.
    function addLine(line) {
        const row = $($('#line-template').html());
        if (line) {
            row.find('.line-ingredient').val(line.ingredient_id);
            row.find('.line-qty').val(line.quantity);
            row.find('.line-price').val(line.unit_price);
        }
        $('#lines tbody').append(row);
        refreshLine(row);
    }

    function refreshLine(row) {
        const opt = row.find('.line-ingredient option:selected');
        row.find('.line-unit').text(opt.data('unit') || '');
        if (opt.val() && row.find('.line-price').val() === '') {
            row.find('.line-price').val(opt.data('cost'));
        }
        const qty = parseFloat(row.find('.line-qty').val()) || 0;
        const price = parseFloat(row.find('.line-price').val()) || 0;
        row.find('.line-total').text(money(qty * price));
        totals();
    }

    function totals() {
        let subtotal = 0;
        $('#lines tbody tr').each(function () {
            subtotal += (parseFloat($(this).find('.line-qty').val()) || 0) * (parseFloat($(this).find('.line-price').val()) || 0);
        });
        const tax = parseFloat($('#tax_amount').val()) || 0;
        const charges = parseFloat($('#additional_charges').val()) || 0;
        $('#subtotal').text(money(subtotal));
        $('#tax_show').text(money(tax));
        $('#charges_show').text(money(charges));
        $('#total_show').text(money(subtotal + tax + charges));
    }

    $(function () {
        if (OLD_LINES.length) {
            OLD_LINES.forEach(addLine);
        } else {
            addLine();
        }

        $('#add-line').on('click', function () { addLine(); });
        $('#lines').on('change input', 'select, input', function () { refreshLine($(this).closest('tr')); });
        $('#lines').on('click', '.remove-line', function () {
            if ($('#lines tbody tr').length > 1) {
                $(this).closest('tr').remove();
                totals();
            }
        });
        $('#tax_amount, #additional_charges').on('input', totals);

        $('#bill-form').on('submit', function () {
            $('#lines tbody tr').each(function (i) {
                $(this).find('.line-ingredient').attr('name', 'lines[' + i + '][ingredient_id]');
                $(this).find('.line-qty').attr('name', 'lines[' + i + '][quantity]');
                $(this).find('.line-price').attr('name', 'lines[' + i + '][unit_price]');
            });
        });
    });
</script>
@endsection
