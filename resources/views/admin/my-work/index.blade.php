@extends('layouts.admin')

@section('content')
<h2 class="mb-0">My Work</h2>
<p class="text-muted small mb-4">{{ $employee->name }}{{ $employee->designation ? ', '.$employee->designation : '' }}</p>
<div class="row g-4">
    <div class="col-lg-8"><div class="card border-0 shadow-sm"><div class="card-header bg-white fw-bold">My attendance</div><div class="card-body">@include('admin.staff.partials.month')</div></div></div>
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm mb-4"><div class="card-header bg-white fw-bold">Ask for leave</div><div class="card-body">
            <form method="POST" action="{{ route('my-work.leaves.store') }}" id="leave-form">@csrf @include('admin.leaves.partials.fields')<button class="btn btn-primary w-100">Send request</button></form>
        </div></div>
        <div class="card border-0 shadow-sm mb-4"><div class="card-header bg-white fw-bold">My leaves {{ now()->year }}</div><div class="card-body">
            @include('admin.staff.partials.balances')
            <div class="small mt-3">
            @foreach($requests as $r)
                <div class="d-flex justify-content-between gap-2 border-top py-2"><span>{{ $r->period }}<span class="text-muted d-block">{{ $r->type->name }}{{ $r->decision_note ? ': '.$r->decision_note : '' }}</span></span>
                <span class="text-end"><span class="badge {{ \App\Models\LeaveRequest::BADGES[$r->status] }}">{{ $r->status }}</span>@if($r->status === 'Pending')<form method="POST" action="{{ route('my-work.leaves.withdraw', $r) }}">@csrf<button class="btn btn-link btn-sm p-0">Take back</button></form>@endif</span></div>
            @endforeach
            </div>
        </div></div>
        <div class="card border-0 shadow-sm"><div class="card-header bg-white fw-bold">My salary slips</div><div class="card-body small">
            @forelse($slips as $slip)<div class="d-flex justify-content-between py-1"><a href="{{ route('my-work.slip', $slip) }}" target="_blank">{{ $slip->month_label }}</a><span>₹{{ number_format($slip->net, 2) }} <span class="badge {{ \App\Models\SalarySlip::BADGES[$slip->status] }}">{{ $slip->status }}</span></span></div>
            @empty <span class="text-muted">No salary slips yet.</span> @endforelse
        </div></div>
    </div>
</div>
@endsection
