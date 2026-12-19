@extends('layouts.admin')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4 mt-2 no-print">
    <h2 class="mb-0"><i class="fas fa-calendar-day text-primary me-2"></i>Day-wise report</h2>
    @include('admin.reports.partials.tabs')
</div>

<form method="GET" class="row g-2 align-items-end mb-3 no-print">
    <div class="col-6 col-md-auto"><label class="form-label small mb-1" for="from">From</label><input type="date" id="from" name="from" class="form-control" value="{{ $from->toDateString() }}" max="{{ now()->toDateString() }}"></div>
    <div class="col-6 col-md-auto"><label class="form-label small mb-1" for="to">To</label><input type="date" id="to" name="to" class="form-control" value="{{ $to->toDateString() }}" max="{{ now()->toDateString() }}"></div>
    <div class="col-auto"><button class="btn btn-primary">Show</button></div>
    <div class="col-auto"><button class="btn btn-outline-dark" name="export" value="csv"><i class="fas fa-download me-1"></i>Excel (CSV)</button></div>
    <div class="col-auto"><button type="button" class="btn btn-light border" onclick="window.print()"><i class="fas fa-print me-1"></i>Print</button></div>
</form>

<div class="card border-0 shadow-sm"><div class="card-body">
    @include('admin.reports.partials.table')
</div></div>
@endsection
