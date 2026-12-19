{{-- $sheet from Payroll::preview() or a saved slip --}}
@php
    $money = fn ($v) => '₹'.number_format((float) $v, 2);
    $num = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $a = $sheet['attendance'];
    $lines = [[($sheet['salary_type'] === 'Monthly' ? 'Salary: '.$money($sheet['basic_salary']).' ÷ 30 × ' : 'Salary: '.$money($sheet['basic_salary']).' × ').$num($sheet['units']).' '.$sheet['unit'], $sheet['base']]];
    if ($a['overtime_minutes']) { $lines[] = ['Overtime: '.$num($a['overtime_minutes'] / 60).' h × '.$money($sheet['overtime_rate']), $sheet['overtime']]; }
    foreach ($sheet['duties'] as $d) { $lines[] = ['Extra duty '.\Carbon\Carbon::parse($d['date'])->format('d M').', '.$d['reason'].': '.$num($d['hours']).' h × '.$money($d['rate']), $d['amount']]; }
    foreach ($sheet['adjustments'] as $x) { $lines[] = [$x['type'].($x['note'] ? ': '.$x['note'] : ''), $x['type'] === 'Bonus' ? $x['amount'] : -$x['amount']]; }
@endphp
<p class="small text-muted mb-2">Present {{ $a['present'] }} · Half day {{ $a['half'] }} · Absent {{ $a['absent'] }} · Paid leave {{ $a['paid_leave'] }} · Unpaid leave {{ $a['unpaid_leave'] }} · Days off {{ $a['off'] }}{{ $a['off_worked'] ? ' (worked '.$num($a['off_worked']).')' : '' }} · Late {{ $a['late'] }}{{ $a['employed'] < $a['month_days'] ? ' · Employed '.$a['employed'].' of '.$a['month_days'].' days' : '' }}</p>
<table class="table mb-0" id="salary-lines">
    <tbody>
    @foreach($lines as [$label, $amount])<tr><td>{{ $label }}</td><td class="text-end text-nowrap">{{ $amount < 0 ? '- '.$money(-$amount) : $money($amount) }}</td></tr>@endforeach
    </tbody>
    <tfoot><tr class="fw-bold"><td>To pay</td><td class="text-end text-nowrap" id="salary-net">{{ $money($sheet['net']) }}</td></tr></tfoot>
</table>
@if($sheet['carry'] > 0)<p class="small text-muted mb-0 mt-2">{{ $money($sheet['carry']) }} more was deducted than earned. It is taken from next month.</p>@endif
