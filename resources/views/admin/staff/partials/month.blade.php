{{-- $sheet from AttendanceBook::month(), $month --}}
@php
    $t = $sheet['totals'];
    $first = \Carbon\Carbon::createFromFormat('!Y-m', $month);
    $colors = ['Present' => 'success', 'Half day' => 'warning', 'Absent' => 'danger', 'Leave' => 'info', 'Off' => 'light', 'Not marked' => 'secondary'];
    $hours = fn ($minutes) => rtrim(rtrim(number_format($minutes / 60, 2), '0'), '.');
@endphp
<form method="GET" class="d-flex align-items-center gap-2 mb-3">
    <input type="month" name="month" value="{{ $month }}" class="form-control w-auto" aria-label="Month" onchange="this.form.submit()">
</form>
<div class="d-flex flex-wrap gap-2 small mb-3" id="month-totals">
    @foreach(['Present' => $t['present'], 'Half day' => $t['half'], 'Absent' => $t['absent'], 'Paid leave' => $t['paid_leave'], 'Unpaid leave' => $t['unpaid_leave'], 'Days off' => $t['off'], 'Worked on day off' => $t['off_worked'], 'Late' => $t['late'], 'Hours' => $hours($t['worked_minutes']), 'Overtime hours' => $hours($t['overtime_minutes'])] as $label => $value)
    <span class="border rounded-3 px-2 py-1">{{ $label }} <strong>{{ $value }}</strong></span>
    @endforeach
</div>
<div class="d-grid gap-1 small" style="grid-template-columns: repeat(7, minmax(0, 1fr))">
    @foreach(['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $name)<div class="text-center text-muted fw-bold">{{ $name }}</div>@endforeach
    @for($i = 1; $i < $first->dayOfWeekIso; $i++)<div></div>@endfor
    @foreach($sheet['days'] as $date => $day)
        @php $row = $day['row']; $color = $colors[$day['state']] ?? null; @endphp
        <div class="border rounded-3 p-1 text-center {{ $color ? "bg-{$color}-subtle" : 'text-muted' }}" style="min-height: 58px" title="{{ $day['off'] ?? $day['state'] }}{{ $row?->note ? ': '.$row->note : '' }}">
            <div class="fw-bold">{{ (int) substr($date, 8) }}</div>
            @if($day['state'] !== '-' && $day['state'] !== 'Coming')
            <div class="fs-2xs text-truncate">{{ $day['state'] }}</div>
            @if($row?->check_in)<div class="fs-2xs {{ $row->is_late ? 'text-danger fw-bold' : '' }}">{{ substr($row->check_in, 0, 5) }}{{ $row->check_out ? '-'.substr($row->check_out, 0, 5) : '' }}</div>@endif
            @endif
        </div>
    @endforeach
</div>
