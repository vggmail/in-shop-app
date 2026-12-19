@extends('layouts.admin')

@section('content')
<div class="mb-3"><a href="{{ route('staff.index') }}" class="text-decoration-none small"><i class="fas fa-arrow-left me-1"></i>Staff Profiles</a></div>
<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-4">
    <div>
        <h2 class="mb-0">{{ $employee->name }} @if($employee->status === 'Inactive')<span class="badge bg-secondary fs-xs align-middle">Left {{ $employee->left_on?->format('d M Y') }}</span>@endif</h2>
        <div class="small text-muted">{{ collect([$employee->designation, $employee->department, $employee->phone])->filter()->implode(' · ') ?: 'No details yet' }}</div>
    </div>
    <a href="{{ route('staff.edit', $employee) }}" class="btn btn-primary"><i class="fas fa-edit me-2"></i>Edit</a>
</div>
<div class="row g-4">
    <div class="col-lg-8"><div class="card border-0 shadow-sm"><div class="card-header bg-white fw-bold">Attendance</div><div class="card-body">@include('admin.staff.partials.month')</div></div></div>
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm mb-4"><div class="card-header bg-white fw-bold">Details</div><div class="card-body small">
            @foreach([
                'Joined' => $employee->joined_on->format('d M Y'),
                'Shift' => $employee->shift_start ? substr($employee->shift_start, 0, 5).' to '.(substr((string) $employee->shift_end, 0, 5) ?: '?') : null,
                'Hours a day' => $employee->hoursPerDay($settings),
                'Weekly off' => $employee->weekly_off !== null ? \App\Models\Employee::WEEKDAYS[$employee->weekly_off] : 'None',
                'Email' => $employee->email, 'Address' => $employee->address, 'Emergency contact' => $employee->emergency_contact,
                'Login' => $employee->user ? $employee->user->email.' ('.$employee->user->role?->name.')' : 'No login',
            ] as $label => $text)
            <div class="d-flex justify-content-between gap-3 border-bottom py-1"><span class="text-muted">{{ $label }}</span><span class="text-end text-break">{{ $text ?: '-' }}</span></div>
            @endforeach
            @can('payroll.manage')
            <div class="d-flex justify-content-between gap-3 py-1" id="staff-salary"><span class="text-muted">Salary</span><span class="fw-bold">₹{{ number_format($employee->basic_salary, 2) }} per {{ ['Monthly' => 'month', 'Daily' => 'day', 'Hourly' => 'hour'][$employee->salary_type] }}</span></div>
            @endcan
        </div></div>
        <div class="card border-0 shadow-sm mb-4"><div class="card-header bg-white fw-bold">Leave balance {{ substr($month, 0, 4) }}</div><div class="card-body">@include('admin.staff.partials.balances')</div></div>
        @if($requests->isNotEmpty())
        <div class="card border-0 shadow-sm mb-4"><div class="card-header bg-white fw-bold">Latest leaves</div><div class="card-body small">
            @foreach($requests as $r)<div class="d-flex justify-content-between gap-2 py-1"><span>{{ $r->period }}<span class="text-muted d-block">{{ $r->type->name }}</span></span><span class="badge align-self-start {{ \App\Models\LeaveRequest::BADGES[$r->status] }}">{{ $r->status }}</span></div>@endforeach
        </div></div>
        @endif
        @can('payroll.manage')
        <div class="card border-0 shadow-sm"><div class="card-header bg-white fw-bold d-flex justify-content-between">Salary <a class="small fw-normal" href="{{ route('payroll.show', [$employee, $month]) }}">{{ \Carbon\Carbon::createFromFormat('!Y-m', $month)->format('F Y') }}</a></div><div class="card-body small">
            @forelse($slips as $slip)<div class="d-flex justify-content-between gap-2 py-1"><a href="{{ route('payroll.show', [$employee, $slip->month]) }}">{{ $slip->month_label }}</a><span>₹{{ number_format($slip->net, 2) }} <span class="badge {{ \App\Models\SalarySlip::BADGES[$slip->status] }}">{{ $slip->status }}</span></span></div>
            @empty <span class="text-muted">No approved salary yet.</span> @endforelse
        </div></div>
        @endcan
    </div>
</div>
@endsection
