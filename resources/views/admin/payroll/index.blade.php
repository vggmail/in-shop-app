@extends('layouts.admin')

@section('content')
@php $money = fn ($v) => '₹'.number_format((float) $v, 2); $num = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.'); @endphp
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h2 class="mb-0">Salary</h2>
        <p class="text-muted small mb-0">Worked out from the attendance. One day of a monthly salary is the salary ÷ 30.</p>
    </div>
    <form method="GET" class="d-flex flex-wrap gap-2">
        <input type="month" name="month" value="{{ $month }}" class="form-control w-auto" aria-label="Month" onchange="this.form.submit()">
        <button class="btn btn-outline-dark text-nowrap" name="export" value="csv"><i class="fas fa-download me-1"></i>Excel (CSV)</button>
        <button type="button" class="btn btn-light border text-nowrap" data-bs-toggle="modal" data-bs-target="#rulesModal"><i class="fas fa-gear me-1"></i>Rules</button>
    </form>
</div>

<div class="row g-3 mb-4">
    @foreach(['Salary of the month' => $money($totals['net']), 'Paid' => $money($totals['paid']), 'Approved, still to pay' => $money($totals['due']), 'Not approved yet' => $totals['waiting'].' staff'] as $label => $value)
    <div class="col-6 col-lg-3"><div class="stat-card stat-card--kpi h-100"><div class="stat-label">{{ $label }}</div><div class="stat-value">{{ $value }}</div></div></div>
    @endforeach
</div>

<div class="card border-0 shadow-sm"><div class="card-body"><div class="table-responsive">
    <table class="table table-hover align-middle mb-0" id="salary-list">
        <thead class="bg-light"><tr><th>Name</th><th>Salary</th><th class="text-end">Paid for</th><th class="text-end">Earned</th><th class="text-end">Deducted</th><th class="text-end">To pay</th><th>Status</th><th></th></tr></thead>
        <tbody>
        @forelse($lines as $l)
            <tr>
                <td><a href="{{ route('payroll.show', [$l->employee, $month]) }}" class="fw-bold text-dark text-decoration-none">{{ $l->employee->name }}</a><div class="small text-muted">{{ $l->employee->designation }}</div></td>
                <td class="small text-nowrap">{{ $money($l->sheet['basic_salary']) }}<div class="text-muted">{{ ['Monthly' => 'per month', 'Daily' => 'per day', 'Hourly' => 'per hour'][$l->sheet['salary_type']] }}</div></td>
                <td class="text-end">{{ $num($l->sheet['units']) }} {{ $l->sheet['unit'] }}</td>
                <td class="text-end">{{ $money($l->sheet['gross']) }}</td>
                <td class="text-end">{{ $money($l->sheet['deduction'] + $l->sheet['advance']) }}</td>
                <td class="text-end fw-bold">{{ $money($l->sheet['net']) }}</td>
                <td>@if($l->slip)<span class="badge {{ \App\Models\SalarySlip::BADGES[$l->slip->status] }}">{{ $l->slip->status }}</span>@elseif($l->sheet['blockers'])<span class="badge bg-secondary-subtle text-secondary-emphasis" title="{{ implode(' ', $l->sheet['blockers']) }}">Not complete</span>@else<span class="badge bg-info-subtle text-info-emphasis">Ready to approve</span>@endif</td>
                <td class="text-end"><a href="{{ route('payroll.show', [$l->employee, $month]) }}" class="btn btn-sm btn-light border">Open</a></td>
            </tr>
        @empty
            <tr><td colspan="8" class="text-center text-muted py-4">Nobody was working here in this month.</td></tr>
        @endforelse
        </tbody>
    </table>
</div></div></div>

<div class="modal fade" id="rulesModal" tabindex="-1"><div class="modal-dialog"><form method="POST" action="{{ route('payroll.settings') }}" class="modal-content">
    @csrf
    <div class="modal-header"><h5 class="modal-title">Working hours and overtime</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
    <div class="modal-body row g-3">
        <div class="col-6"><label class="form-label" for="r-hours">Normal hours a day</label><input type="number" step="0.25" min="1" max="24" id="r-hours" name="standard_hours" class="form-control" required value="{{ $settings->standard_hours }}"><div class="form-text">Used when a person has no own hours.</div></div>
        <div class="col-6"><label class="form-label" for="r-x">Overtime pay</label><div class="input-group"><input type="number" step="0.05" min="0" max="10" id="r-x" name="overtime_multiplier" class="form-control" required value="{{ $settings->overtime_multiplier }}"><span class="input-group-text">× normal hour</span></div><div class="form-text">1 = same as a normal hour, 2 = double.</div></div>
        <div class="col-6"><label class="form-label" for="r-after">Overtime from (minutes)</label><input type="number" min="0" max="600" id="r-after" name="overtime_after_minutes" class="form-control" required value="{{ $settings->overtime_after_minutes }}"><div class="form-text">Less than this is not overtime.</div></div>
        <div class="col-6"><label class="form-label" for="r-late">Late after (minutes)</label><input type="number" min="0" max="600" id="r-late" name="late_after_minutes" class="form-control" required value="{{ $settings->late_after_minutes }}"><div class="form-text">Late is only shown, nothing is deducted.</div></div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button><button class="btn btn-primary">Save</button></div>
</form></div></div>
@endsection
