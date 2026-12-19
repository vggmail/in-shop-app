@extends('layouts.admin')

@section('content')
@php $today = now()->toDateString(); @endphp
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h2 class="mb-0">Attendance</h2>
        <p class="text-muted small mb-0">Mark everyone, then press Save once.</p>
    </div>
    <a href="{{ route('attendance.month', ['month' => $date->format('Y-m')]) }}" class="btn btn-outline-dark"><i class="fas fa-calendar-alt me-2"></i>Monthly report</a>
</div>

<form method="GET" class="d-flex align-items-center gap-2 mb-3">
    <a class="btn btn-light border" href="{{ route('attendance.index', ['date' => $date->copy()->subDay()->toDateString()]) }}" aria-label="Day before"><i class="fas fa-chevron-left"></i></a>
    <input type="date" name="date" class="form-control w-auto" value="{{ $date->toDateString() }}" max="{{ $today }}" aria-label="Date" onchange="this.form.submit()">
    @if($date->toDateString() < $today)<a class="btn btn-light border" href="{{ route('attendance.index', ['date' => $date->copy()->addDay()->toDateString()]) }}" aria-label="Next day"><i class="fas fa-chevron-right"></i></a>@endif
    <span class="text-muted small">{{ $date->format('l') }}</span>
</form>

<form method="POST" action="{{ route('attendance.store') }}" id="attendance-form">
    @csrf
    <input type="hidden" name="date" value="{{ $date->toDateString() }}">
    <div class="card border-0 shadow-sm"><div class="card-body">
        @if($employees->isNotEmpty())
        <button type="button" class="btn btn-sm btn-outline-success mb-3" id="mark-rest"><i class="fas fa-check-double me-1"></i>Everyone else is present</button>
        @endif
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="bg-light"><tr><th>Name</th><th>Status</th><th>In</th><th>Out</th><th title="Hours beyond the normal day. Leave empty to work it out from the times.">Overtime (h)</th><th>Note</th></tr></thead>
                <tbody>
                @forelse($employees as $e)
                    @php $row = $rows->get($e->id); $n = "rows[{$e->id}]"; $isOff = $off[$e->id]; @endphp
                    <tr data-staff="{{ $e->id }}">
                        <td><div class="fw-bold">{{ $e->name }}</div><div class="small text-muted">{{ $e->designation }}@if($isOff) <span class="badge bg-info-subtle text-info-emphasis">{{ $isOff }}</span>@endif @if($row?->is_late)<span class="badge bg-danger-subtle text-danger-emphasis">Late</span>@endif</div></td>
                        @if($row?->status === 'Leave')
                        <td colspan="5">@include('admin.staff.partials.state', ['state' => 'Leave']) <span class="small text-muted">Approved leave. Change it under Leaves &amp; Holidays.</span></td>
                        @else
                        <td>
                            <select name="{{ $n }}[status]" class="form-select form-select-sm att-status" style="min-width: 120px" aria-label="Status of {{ $e->name }}" data-off="{{ $isOff ? 1 : 0 }}">
                                <option value="">{{ $isOff ? 'Day off' : 'Not marked' }}</option>
                                @foreach($isOff ? ['Present', 'Half day'] : ['Present', 'Half day', 'Absent'] as $s)<option @selected($row?->status === $s)>{{ $s }}</option>@endforeach
                                @if($row)<option value="clear">Remove the mark</option>@endif
                            </select>
                        </td>
                        <td><input type="time" name="{{ $n }}[check_in]" class="form-control form-control-sm" aria-label="Check-in of {{ $e->name }}" value="{{ substr((string) $row?->check_in, 0, 5) }}"></td>
                        <td><input type="time" name="{{ $n }}[check_out]" class="form-control form-control-sm" aria-label="Check-out of {{ $e->name }}" value="{{ substr((string) $row?->check_out, 0, 5) }}"></td>
                        <td><input type="number" step="0.25" min="0" max="24" name="{{ $n }}[overtime]" class="form-control form-control-sm" style="width: 90px" aria-label="Overtime of {{ $e->name }}" placeholder="{{ $row ? round($row->overtime_minutes / 60, 2) : 'Auto' }}" value="{{ $row?->overtime_manual ? round($row->overtime_minutes / 60, 2) : '' }}"></td>
                        <td><input name="{{ $n }}[note]" class="form-control form-control-sm" style="min-width: 120px" maxlength="255" aria-label="Note for {{ $e->name }}" value="{{ $row?->note }}"></td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-4">Nobody was working here on this day. Add people under Staff Profiles.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if($employees->isNotEmpty())<button class="btn btn-primary mt-3 px-4">Save</button>@endif
    </div></div>
</form>
@endsection

@section('scripts')
<script>
    document.getElementById('mark-rest')?.addEventListener('click', function () {
        document.querySelectorAll('.att-status').forEach(function (select) {
            if (!select.value && select.dataset.off === '0') { select.value = 'Present'; }
        });
    });
    // Typing a time means the person came
    document.getElementById('attendance-form').addEventListener('input', function (e) {
        if (e.target.type !== 'time' || !e.target.value) { return; }
        var select = e.target.closest('tr').querySelector('.att-status');
        if (!select.value) { select.value = 'Present'; }
    });
</script>
@endsection
