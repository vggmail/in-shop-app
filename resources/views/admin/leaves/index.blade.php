@extends('layouts.admin')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h2 class="mb-0">Leaves &amp; Holidays</h2>
        <p class="text-muted small mb-0">Weekly offs and holidays inside a leave are not counted.</p>
    </div>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#leaveModal"><i class="fas fa-plus me-2"></i>Add Leave</button>
</div>

<ul class="nav nav-tabs flex-nowrap overflow-auto mb-3" style="overflow-y: hidden !important">
    @foreach(['requests' => 'Requests'.($pending->count() ? " ({$pending->count()})" : ''), 'balances' => 'Balances', 'holidays' => 'Holidays', 'types' => 'Leave types'] as $key => $label)
    <li class="nav-item"><a class="nav-link text-nowrap {{ $tab === $key ? 'active fw-bold' : '' }}" href="{{ route('leaves.index', ['tab' => $key]) }}">{{ $label }}</a></li>
    @endforeach
</ul>

@if($tab === 'requests')
<div class="card border-0 shadow-sm mb-4"><div class="card-header bg-white fw-bold">Waiting for an answer</div><div class="card-body" id="pending-leaves">
    @forelse($pending as $r)
    <form method="POST" action="{{ route('leaves.decide', $r) }}" class="d-flex flex-wrap align-items-center justify-content-between gap-2 border-bottom py-2">
        @csrf
        <div><span class="fw-bold">{{ $r->employee->name }}</span> · {{ $r->period }} · {{ $r->days }} day(s)<div class="small text-muted">{{ $r->type->name }}{{ $r->reason ? ': '.$r->reason : '' }}</div></div>
        <div class="d-flex gap-2"><input name="note" class="form-control form-control-sm" maxlength="255" placeholder="Note (optional)" aria-label="Note"><button class="btn btn-sm btn-success" name="decision" value="approve">Approve</button><button class="btn btn-sm btn-outline-danger" name="decision" value="reject">Reject</button></div>
    </form>
    @empty
    <span class="text-muted">No requests are waiting.</span>
    @endforelse
</div></div>
<div class="card border-0 shadow-sm"><div class="card-header bg-white fw-bold">History</div><div class="card-body">
    <div class="table-responsive"><table class="table align-middle mb-0"><thead class="bg-light"><tr><th>Name</th><th>Dates</th><th>Days</th><th>Leave</th><th>Status</th><th></th></tr></thead><tbody>
    @forelse($decided as $r)
        <tr><td class="fw-bold">{{ $r->employee->name }}</td><td class="text-nowrap">{{ $r->period }}</td><td>{{ $r->days }}</td><td class="small">{{ $r->type->name }}<div class="text-muted">{{ $r->reason }}</div></td>
            <td><span class="badge {{ \App\Models\LeaveRequest::BADGES[$r->status] }}">{{ $r->status }}</span><div class="small text-muted">{{ $r->decider?->name }}{{ $r->decision_note ? ': '.$r->decision_note : '' }}</div></td>
            <td class="text-end">@if($r->status === 'Approved')<form method="POST" action="{{ route('leaves.decide', $r) }}" onsubmit="return confirm('Cancel this leave? Its days will have to be marked again.')">@csrf<button class="btn btn-sm btn-light border" name="decision" value="cancel">Cancel leave</button></form>@endif</td></tr>
    @empty
        <tr><td colspan="6" class="text-center text-muted py-4">No leaves yet.</td></tr>
    @endforelse
    </tbody></table></div>
    <div class="mt-3">{{ $decided->links() }}</div>
</div></div>
@elseif($tab === 'balances')
<div class="card border-0 shadow-sm"><div class="card-body">
    @include('admin.leaves.partials.year')
    @php $shown = $types->filter(fn ($t) => $t->is_active); @endphp
    <div class="table-responsive"><table class="table align-middle mb-0" id="all-balances"><thead class="bg-light"><tr><th>Name</th>@foreach($shown as $t)<th class="text-end">{{ $t->name }}</th>@endforeach</tr></thead><tbody>
    @foreach($employees as $e)<tr><td class="fw-bold">{{ $e->name }}</td>@foreach($shown as $t) @php $b = $balances[$e->id][$t->id]; @endphp <td class="text-end">{{ $b['used'] }} used<div class="small text-muted">{{ $b['left'] === null ? 'No limit' : $b['left'].' left' }}</div></td>@endforeach</tr>@endforeach
    </tbody></table></div>
</div></div>
@elseif($tab === 'holidays')
<div class="card border-0 shadow-sm"><div class="card-body">
    <form method="POST" action="{{ route('holidays.store') }}" class="row g-2 align-items-end mb-4">@csrf
        <div class="col-auto"><label class="form-label small mb-1" for="h-date">Date</label><input type="date" id="h-date" name="date" class="form-control" required></div>
        <div class="col"><label class="form-label small mb-1" for="h-name">Holiday</label><input id="h-name" name="name" class="form-control" maxlength="100" placeholder="Diwali" required></div>
        <div class="col-auto"><button class="btn btn-primary">Add</button></div>
    </form>
    @include('admin.leaves.partials.year')
    <table class="table align-middle mb-0"><tbody>
    @forelse($holidays as $h)<tr><td class="text-nowrap">{{ $h->date->format('D, d M Y') }}</td><td class="fw-bold">{{ $h->name }}</td><td class="text-end"><form method="POST" action="{{ route('holidays.destroy', $h) }}" onsubmit="return confirm('Remove this holiday? It becomes a working day.')">@csrf @method('DELETE')<button class="btn btn-sm btn-light border" title="Remove {{ $h->name }}"><i class="fas fa-trash text-danger"></i></button></form></td></tr>
    @empty <tr><td class="text-center text-muted py-4">No holidays in {{ $year }}.</td></tr> @endforelse
    </tbody></table>
    <p class="small text-muted mb-0 mt-2">Holidays are paid for monthly staff. Months with an approved salary do not change.</p>
</div></div>
@else
<div class="card border-0 shadow-sm"><div class="card-body">
    @foreach($types->push(new \App\Models\LeaveType(['is_paid' => true, 'is_active' => true])) as $t)
    <form method="POST" action="{{ $t->exists ? route('leave-types.update', $t) : route('leave-types.store') }}" class="row g-2 align-items-center border-bottom py-2">@csrf @if($t->exists) @method('PUT') @endif
        <div class="col-12 col-md"><input name="name" class="form-control" maxlength="60" required placeholder="New leave type" aria-label="Name of the leave" value="{{ $t->name }}"></div>
        <div class="col-6 col-md-2"><input type="number" name="days_per_year" min="0" max="366" class="form-control" placeholder="No limit" aria-label="Days a year" title="Days a year" value="{{ $t->days_per_year }}"></div>
        <div class="col-auto"><label class="small"><input type="checkbox" class="form-check-input me-1" name="is_paid" value="1" @checked($t->is_paid)>Paid</label></div>
        <div class="col-auto"><label class="small"><input type="checkbox" class="form-check-input me-1" name="is_active" value="1" @checked($t->is_active)>In use</label></div>
        <div class="col-auto"><button class="btn btn-sm {{ $t->exists ? 'btn-light border' : 'btn-primary' }}">{{ $t->exists ? 'Save' : 'Add' }}</button></div>
    </form>
    @endforeach
    <p class="small text-muted mb-0 mt-2">The number is the days a person may take in a calendar year.</p>
</div></div>
@endif

<div class="modal fade" id="leaveModal" tabindex="-1"><div class="modal-dialog"><form method="POST" action="{{ route('leaves.store') }}" class="modal-content">
    @csrf
    <div class="modal-header"><h5 class="modal-title">Add Leave</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
    <div class="modal-body">
        <div class="mb-3"><label class="form-label" for="l-staff">Staff</label><select id="l-staff" name="employee_id" class="form-select" required><option value="">Choose</option>@foreach($employees as $e)<option value="{{ $e->id }}" @selected(old('employee_id') == $e->id)>{{ $e->name }}</option>@endforeach</select></div>
        @include('admin.leaves.partials.fields', ['types' => $types->filter(fn ($t) => $t->exists && $t->is_active)])
        <label><input type="checkbox" class="form-check-input me-1" name="approve" value="1" checked>Approve now</label>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button><button class="btn btn-primary">Save</button></div>
</form></div></div>
@endsection
