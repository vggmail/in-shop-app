@extends('layouts.admin')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h2 class="mb-0">Extra Duty</h2>
        <p class="text-muted small mb-0">Work outside the normal day, such as a party or a double shift. Only what is marked done goes into the salary.</p>
    </div>
    <form method="GET"><input type="month" name="month" value="{{ $month }}" class="form-control w-auto" aria-label="Month" onchange="this.form.submit()"></form>
</div>

<div class="card border-0 shadow-sm mb-4"><div class="card-body">
    <form method="POST" action="{{ route('duties.store') }}" class="row g-2 align-items-end" id="duty-form">@csrf
        <div class="col-md-3"><label class="form-label small mb-1" for="d-staff">Staff</label><select id="d-staff" name="employee_id" class="form-select" required><option value="">Choose</option>@foreach($employees as $e)<option value="{{ $e->id }}" data-rate="{{ $rates[$e->id] }}" @selected(old('employee_id') == $e->id)>{{ $e->name }}</option>@endforeach</select></div>
        <div class="col-6 col-md-2"><label class="form-label small mb-1" for="d-date">Date</label><input type="date" id="d-date" name="date" class="form-control" required value="{{ old('date', now()->toDateString()) }}"></div>
        <div class="col-6 col-md-1"><label class="form-label small mb-1" for="d-hours">Hours</label><input type="number" step="0.25" min="0.25" max="24" id="d-hours" name="hours" class="form-control" required value="{{ old('hours') }}"></div>
        <div class="col-6 col-md-2"><label class="form-label small mb-1" for="d-rate">₹ per hour</label><input type="number" step="0.01" min="0" id="d-rate" name="rate" class="form-control" value="{{ old('rate') }}"></div>
        <div class="col-md-3"><label class="form-label small mb-1" for="d-reason">Work</label><input id="d-reason" name="reason" class="form-control" maxlength="255" required placeholder="Birthday party" value="{{ old('reason') }}"></div>
        <div class="col-md-1"><button class="btn btn-primary w-100">Add</button></div>
    </form>
    <p class="small text-muted mb-0 mt-2">Do not enter the same hours as overtime in the attendance too, or they are paid twice.</p>
</div></div>

<div class="card border-0 shadow-sm"><div class="card-body"><div class="table-responsive">
    <table class="table align-middle mb-0" id="duty-list"><thead class="bg-light"><tr><th>Date</th><th>Name</th><th>Work</th><th class="text-end">Hours</th><th class="text-end">Amount</th><th>Status</th><th></th></tr></thead><tbody>
    @forelse($duties as $d)
        <tr class="{{ $d->status === 'Cancelled' ? 'text-muted' : '' }}"><td class="text-nowrap">{{ $d->date->format('d M Y') }}</td><td class="fw-bold">{{ $d->employee->name }}</td><td>{{ $d->reason }}</td><td class="text-end">{{ $d->hours }}</td><td class="text-end text-nowrap">₹{{ number_format($d->amount, 2) }}<div class="small text-muted">₹{{ number_format($d->rate, 2) }} per hour</div></td>
            <td><span class="badge {{ ['Assigned' => 'bg-warning text-dark', 'Done' => 'bg-success', 'Cancelled' => 'bg-secondary'][$d->status] }}">{{ $d->status }}</span></td>
            <td class="text-end"><form method="POST" action="{{ route('duties.status', $d) }}" class="d-flex gap-1 justify-content-end">@csrf
                @if($d->status === 'Assigned')<button class="btn btn-sm btn-success" name="status" value="Done">Done</button><button class="btn btn-sm btn-light border" name="status" value="Cancelled">Cancel</button>
                @else<button class="btn btn-sm btn-light border" name="status" value="Assigned">Undo</button>@endif</form></td></tr>
    @empty
        <tr><td colspan="7" class="text-center text-muted py-4">No extra duty in this month.</td></tr>
    @endforelse
    </tbody></table>
</div></div></div>
@endsection

@section('scripts')
<script>
    document.getElementById('d-staff').addEventListener('change', function () {
        document.getElementById('d-rate').value = this.selectedOptions[0].dataset.rate || '';
    });
</script>
@endsection
