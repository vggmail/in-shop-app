<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Salary slip {{ $slip->month_label }}, {{ $slip->employee->name }}</title>
    <style>
        body { font-family: Arial, sans-serif; color: #111; background: #fff; max-width: 700px; margin: 24px auto; padding: 0 16px; font-size: 14px; }
        h1 { font-size: 20px; margin: 0; } .small { font-size: 12px; } .text-muted { color: #555; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; } td { padding: 8px 4px; border-bottom: 1px solid #ddd; }
        .text-end { text-align: right; } .text-nowrap { white-space: nowrap; } .fw-bold td { font-weight: bold; border-bottom: 2px solid #111; }
        header, .row { display: flex; justify-content: space-between; gap: 16px; } header { border-bottom: 2px solid #111; padding-bottom: 10px; margin-bottom: 14px; }
        button { padding: 8px 16px; margin-top: 20px; } @media print { button { display: none; } }
    </style>
</head>
<body>
    <header><div><h1>{{ $tenant_info->name ?? config('app.name') }}</h1><div class="small text-muted">{{ $tenant_info->address ?? '' }}</div></div><div class="text-end"><strong>Salary slip</strong><div>{{ $slip->month_label }}</div></div></header>
    <div class="row"><div><strong>{{ $slip->employee->name }}</strong><div class="small text-muted">{{ collect([$slip->employee->designation, $slip->employee->department])->filter()->implode(', ') }}</div></div><div class="text-end small">Joined {{ $slip->employee->joined_on->format('d M Y') }}</div></div>
    <br>
    @include('admin.payroll.partials.breakdown')
    @if($slip->payments->isNotEmpty())
    <p><strong>Paid</strong></p>
    <table><tbody>@foreach($slip->payments as $p)<tr><td>{{ $p->paid_on->format('d M Y') }}, {{ $p->method }}{{ $p->reference ? ' ('.$p->reference.')' : '' }}</td><td class="text-end">₹{{ number_format($p->amount, 2) }}</td></tr>@endforeach</tbody></table>
    @endif
    <p>Still to pay: <strong>₹{{ number_format($slip->due, 2) }}</strong></p>
    <button onclick="window.print()">Print</button>
</body>
</html>
