@extends('layouts.admin')

@section('content')
@php
    $marks = ['Present' => ['P', 'success'], 'Half day' => ['H', 'warning'], 'Absent' => ['A', 'danger'], 'Leave' => ['L', 'info'], 'Off' => ['O', 'light'], 'Not marked' => ['?', 'secondary']];
    $h = fn ($minutes) => round($minutes / 60, 2);
@endphp
<div class="mb-3"><a href="{{ route('attendance.index') }}" class="text-decoration-none small"><i class="fas fa-arrow-left me-1"></i>Attendance</a></div>
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <h2 class="mb-0">Attendance of {{ $from->format('F Y') }}</h2>
    <form method="GET" class="d-flex gap-2">
        <input type="month" name="month" value="{{ $month }}" class="form-control w-auto" aria-label="Month" onchange="this.form.submit()">
        <button class="btn btn-outline-dark text-nowrap" name="export" value="csv"><i class="fas fa-download me-1"></i>Excel (CSV)</button>
    </form>
</div>
<div class="card border-0 shadow-sm"><div class="card-body">
    <div class="table-responsive">
        <table class="table table-sm table-bordered align-middle text-center mb-0 small" id="month-grid">
            <thead class="bg-light"><tr><th class="text-start">Name</th>
                @for($d = 1; $d <= $from->daysInMonth; $d++)<th title="{{ $holidays[$from->copy()->day($d)->toDateString()] ?? $from->copy()->day($d)->format('l') }}" class="{{ isset($holidays[$from->copy()->day($d)->toDateString()]) ? 'text-info' : '' }}">{{ $d }}</th>@endfor
                <th title="Present">P</th><th title="Half day">H</th><th title="Absent">A</th><th title="Leave">L</th><th title="Late">Late</th><th title="Hours worked">Hours</th><th title="Overtime hours">OT</th></tr></thead>
            <tbody>
            @forelse($employees as $e)
                @php $sheet = $sheets[$e->id]; $t = $sheet['totals']; @endphp
                <tr><td class="text-start text-nowrap fw-bold">{{ $e->name }}</td>
                    @foreach($sheet['days'] as $day)
                        @php [$letter, $color] = $marks[$day['state']] ?? ['', null]; @endphp
                        <td class="{{ $color ? "bg-{$color}-subtle" : '' }}" title="{{ $day['off'] ?? $day['state'] }}">{{ $letter }}</td>
                    @endforeach
                    <td>{{ $t['present'] + $t['off_worked'] }}</td><td>{{ $t['half'] }}</td><td>{{ $t['absent'] }}</td><td>{{ $t['paid_leave'] + $t['unpaid_leave'] }}</td><td>{{ $t['late'] }}</td><td>{{ $h($t['worked_minutes']) }}</td><td>{{ $h($t['overtime_minutes']) }}</td></tr>
            @empty
                <tr><td colspan="{{ $from->daysInMonth + 8 }}" class="text-muted py-4">Nobody was working here in this month.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <p class="small text-muted mt-2 mb-0">P present · H half day · A absent · L leave · O day off · ? not marked yet</p>
</div></div>
@endsection
