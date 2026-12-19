@extends('layouts.admin')

@section('content')
@php
    $money = fn ($v) => '₹'.number_format((float) $v, 2);
@endphp
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h2 class="mb-0">Suppliers</h2>
        <p class="text-muted small mb-0">Who you buy from, what you have billed, and what is still to pay.</p>
    </div>
    <div class="d-flex gap-2">
        <a href="{{ route('purchases.index') }}" class="btn btn-outline-dark"><i class="fas fa-file-invoice me-2"></i>Purchase Bills</a>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addSupplierModal"><i class="fas fa-plus me-2"></i>Add Supplier</button>
    </div>
</div>

<div class="row g-3 mb-4" id="supplier-totals">
    <div class="col-md-4"><div class="card border-0 shadow-sm h-100"><div class="card-body"><div class="small text-muted text-uppercase fw-bold">Total billed</div><div class="fs-4 fw-bold">{{ $money($totals['billed']) }}</div></div></div></div>
    <div class="col-md-4"><div class="card border-0 shadow-sm h-100"><div class="card-body"><div class="small text-muted text-uppercase fw-bold">Total paid</div><div class="fs-4 fw-bold text-success">{{ $money($totals['paid']) }}</div></div></div></div>
    <div class="col-md-4"><div class="card border-0 shadow-sm h-100"><div class="card-body"><div class="small text-muted text-uppercase fw-bold">Outstanding</div><div class="fs-4 fw-bold {{ $totals['outstanding'] > 0 ? 'text-danger' : 'text-dark' }}">{{ $money($totals['outstanding']) }}</div></div></div></div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" id="supplier-list">
                <thead class="bg-light">
                    <tr>
                        <th>Supplier</th>
                        <th>Contact</th>
                        <th>GST</th>
                        <th>Status</th>
                        <th class="text-end">Billed</th>
                        <th class="text-end">Paid</th>
                        <th class="text-end">Outstanding</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                @forelse($suppliers as $supplier)
                    @php $outstanding = round((float) $supplier->billed_total - (float) $supplier->paid_total, 2); @endphp
                    <tr>
                        <td><a href="{{ route('suppliers.show', $supplier) }}" class="fw-bold text-dark text-decoration-none">{{ $supplier->name }}</a></td>
                        <td class="small">
                            {{ $supplier->contact_person ?: '-' }}
                            @if($supplier->phone)<div class="text-muted">{{ $supplier->phone }}</div>@endif
                        </td>
                        <td class="small">{{ $supplier->gst_number ?: '-' }}</td>
                        <td><span class="badge {{ $supplier->status === 'Active' ? 'bg-success' : 'bg-secondary' }}">{{ $supplier->status }}</span></td>
                        <td class="text-end">{{ $money($supplier->billed_total) }}</td>
                        <td class="text-end">{{ $money($supplier->paid_total) }}</td>
                        <td class="text-end fw-bold {{ $outstanding > 0 ? 'text-danger' : '' }}">{{ $money($outstanding) }}</td>
                        <td class="text-end text-nowrap">
                            <button type="button" class="btn btn-sm btn-light border" title="Edit" onclick="editSupplier(@js($supplier))"><i class="fas fa-edit text-primary"></i></button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center text-muted py-4">No suppliers yet. Add your first supplier.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="addSupplierModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('suppliers.store') }}" class="modal-content">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title">Add Supplier</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Supplier name</label>
                    <input type="text" name="name" class="form-control" maxlength="255" required>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Contact person</label>
                        <input type="text" name="contact_person" class="form-control" maxlength="255">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Phone</label>
                        <input type="text" name="phone" class="form-control" maxlength="30">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Address</label>
                    <textarea name="address" rows="2" class="form-control" maxlength="1000"></textarea>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">GST number <span class="text-muted small">(optional)</span></label>
                        <input type="text" name="gst_number" class="form-control" maxlength="20">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-select">
                            <option value="Active">Active</option>
                            <option value="Inactive">Inactive (no new bills)</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="editSupplierModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" action="" class="modal-content" id="editSupplierForm">
            @csrf
            @method('PUT')
            <div class="modal-header">
                <h5 class="modal-title">Edit Supplier</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Supplier name</label>
                    <input type="text" name="name" id="edit_sup_name" class="form-control" maxlength="255" required>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Contact person</label>
                        <input type="text" name="contact_person" id="edit_sup_contact" class="form-control" maxlength="255">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Phone</label>
                        <input type="text" name="phone" id="edit_sup_phone" class="form-control" maxlength="30">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Address</label>
                    <textarea name="address" id="edit_sup_address" rows="2" class="form-control" maxlength="1000"></textarea>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">GST number <span class="text-muted small">(optional)</span></label>
                        <input type="text" name="gst_number" id="edit_sup_gst" class="form-control" maxlength="20">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Status</label>
                        <select name="status" id="edit_sup_status" class="form-select">
                            <option value="Active">Active</option>
                            <option value="Inactive">Inactive (no new bills)</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save</button>
            </div>
        </form>
    </div>
</div>
@endsection

@section('scripts')
<script>
    const SUPPLIERS_URL = @json(route('suppliers.index'));

    function editSupplier(s) {
        $('#editSupplierForm').attr('action', SUPPLIERS_URL + '/' + s.id);
        $('#edit_sup_name').val(s.name);
        $('#edit_sup_contact').val(s.contact_person || '');
        $('#edit_sup_phone').val(s.phone || '');
        $('#edit_sup_address').val(s.address || '');
        $('#edit_sup_gst').val(s.gst_number || '');
        $('#edit_sup_status').val(s.status);
        new bootstrap.Modal(document.getElementById('editSupplierModal')).show();
    }
</script>
@endsection
