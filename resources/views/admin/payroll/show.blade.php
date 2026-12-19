@extends('layouts.admin')

@section('content')
@php $label = \Carbon\Carbon::createFromFormat('!Y-m', $month)->format('F Y'); @endphp
<div class="mb-3"><a href="{{ route('payroll.index', ['month' => $month]) }}" class="text-decoration-none small"><i class="fas fa-arrow-left me-1"></i>Salary of {{ $label }}</a></div>
<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-4">
    <div><h2 class="mb-0">{{ $employee->name }}</h2><div class="small text-muted">{{ $label }} @if($slip)<span class="badge {{ \App\Models\SalarySlip::BADGES[$slip->status] }}">{{ $slip->status }}</span>@else · not approved yet @endif</div></div>
    @if($slip)
    <div class="d-flex gap-2">
        <a href="{{ route('payroll.slip', $slip) }}" target="_blank" class="btn btn-outline-dark"><i class="fas fa-print me-1"></i>Salary slip</a>
        @if($slip->payments->isEmpty())<form method="POST" action="{{ route('payroll.reopen', $slip) }}" onsubmit="return confirm('Open this month again? You will have to approve it again.')">@csrf<button class="btn btn-light border">Reopen</button></form>@endif
    </div>
    @endif
</div>

<div class="row g-4">
    <div class="col-lg-7"><div class="card border-0 shadow-sm"><div class="card-body">
        @include('admin.payroll.partials.breakdown')
        @unless($slip)
            @if($sheet['blockers'])
            <div class="alert alert-warning mt-3 mb-0" id="blockers"><strong>Before you can approve:</strong><ul class="mb-0">@foreach($sheet['blockers'] as $b)<li>{{ $b }}</li>@endforeach</ul></div>
            @else
            <form method="POST" action="{{ route('payroll.approve', [$employee, $month]) }}" class="mt-3">@csrf<button class="btn btn-success"><i class="fas fa-check me-1"></i>Approve</button> <span class="small text-muted">This closes the attendance of the month.</span></form>
            @endif
        @endunless
    </div></div></div>

    <div class="col-lg-5">
        @unless($slip)
        <div class="card border-0 shadow-sm"><div class="card-header bg-white fw-bold">Bonus, deduction, advance</div><div class="card-body">
            @foreach($sheet['adjustments'] as $x)
            <form method="POST" action="{{ route('payroll.adjustments.remove', $x['id']) }}" class="d-flex justify-content-between align-items-center border-bottom py-1 small">@csrf @method('DELETE')<span>{{ $x['type'] }} ₹{{ number_format($x['amount'], 2) }} <span class="text-muted">{{ $x['note'] }}</span></span>@unless($x['carried'])<button class="btn btn-sm btn-light border" title="Remove"><i class="fas fa-trash text-danger"></i></button>@endunless</form>
            @endforeach
            <form method="POST" action="{{ route('payroll.adjust', [$employee, $month]) }}" class="row g-2 mt-1">@csrf
                <div class="col-6"><select name="type" class="form-select" aria-label="Type"><option>Bonus</option><option>Deduction</option><option>Advance</option></select></div>
                <div class="col-6"><input type="number" step="0.01" min="0.01" name="amount" class="form-control" placeholder="₹" aria-label="Amount" required></div>
                <div class="col-9"><input name="note" class="form-control" maxlength="255" placeholder="Note" aria-label="Note"></div>
                <div class="col-3"><button class="btn btn-primary w-100">Add</button></div>
            </form>
            <p class="small text-muted mb-0 mt-2">Advance = money already given in this month. It is deducted.</p>
        </div></div>
        @else
        <div class="card border-0 shadow-sm"><div class="card-header bg-white fw-bold">Payments</div><div class="card-body">
            <div class="d-flex justify-content-between mb-2"><span>Paid ₹{{ number_format($slip->paid_amount, 2) }}</span><strong>Due ₹{{ number_format($slip->due, 2) }}</strong></div>
            @foreach($slip->payments as $p)
            <form method="POST" action="{{ route('payroll.payments.remove', $p) }}" onsubmit="return confirm('Remove this payment?')" class="d-flex justify-content-between align-items-center border-top py-2 small">@csrf @method('DELETE')<span>{{ $p->paid_on->format('d M Y') }} · {{ $p->method }} · <strong>₹{{ number_format($p->amount, 2) }}</strong> <span class="text-muted">{{ collect([$p->reference, $p->note])->filter()->implode(', ') }}</span></span><button class="btn btn-sm btn-light border" title="Remove"><i class="fas fa-trash text-danger"></i></button></form>
            @endforeach
            @if($slip->due > 0)
            <form method="POST" action="{{ route('payroll.pay', $slip) }}" class="row g-2 mt-2" id="pay-form">@csrf
                <div class="col-6"><input type="number" step="0.01" min="0.01" max="{{ $slip->due }}" name="amount" class="form-control" value="{{ $slip->due }}" aria-label="Amount" required></div>
                <div class="col-6"><input type="date" name="paid_on" class="form-control" value="{{ now()->toDateString() }}" max="{{ now()->toDateString() }}" aria-label="Paid on" required></div>
                <div class="col-6"><select name="method" class="form-select" aria-label="Method">@foreach(\App\Models\SalaryPayment::METHODS as $m)<option>{{ $m }}</option>@endforeach</select></div>
                <div class="col-6"><input name="reference" class="form-control" maxlength="100" placeholder="Reference" aria-label="Reference"></div>
                <div class="col-12"><button class="btn btn-primary w-100" onclick="var b = this; setTimeout(function () { b.disabled = true; }, 0)">Save payment</button></div>
            </form>
            @endif
        </div></div>
        @endunless
    </div>
</div>
@endsection
