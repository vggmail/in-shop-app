@extends("layouts.admin")
@section("content")
@php
    $verbs = [
        'created' => ['Added', 'success'], 'updated' => ['Changed', 'primary'], 'deleted' => ['Deleted', 'danger'], 'restored' => ['Restored', 'success'],
        'login' => ['Logged in', 'secondary'], 'wastage' => ['Wastage', 'warning'], 'stock corrected' => ['Stock corrected', 'warning'],
        'stock added' => ['Stock added', 'success'], 'PIN Reset' => ['PIN reset', 'warning'],
    ];
    $keep = request()->only('staff', 'from', 'to', 'q');
    $filtered = array_filter($keep) !== [];
@endphp
<div class="mb-3 mt-2">
    <h2 class="mb-0 fw-bold"><i class="fas fa-history text-primary me-2"></i> Activity Log</h2>
    <p class="text-muted small mb-0">Who changed what, when, and what it was before.</p>
</div>

<ul class="nav nav-tabs flex-nowrap overflow-auto mb-3" style="overflow-y: hidden !important" id="log-tabs">
    @foreach(['' => 'All', 'important' => 'Important'] + \App\Models\ActivityLog::AREAS as $key => $label)
    <li class="nav-item">
        <a class="nav-link text-nowrap {{ (string) $tab === (string) $key ? 'active fw-bold' : '' }}" @if((string) $tab === (string) $key) aria-current="page" @endif
           href="{{ route('logs.index', array_filter($keep + ['tab' => $key])) }}">{{ $label }}</a>
    </li>
    @endforeach
</ul>
@if($tab === 'important')
<p class="text-muted small">Deletions, cancelled orders, price changes, wastage and stock corrections, staff access and settings.</p>
@endif

<form method="GET" action="{{ route('logs.index') }}" class="row g-2 align-items-end mb-3" id="log-filters">
    @if($tab)<input type="hidden" name="tab" value="{{ $tab }}">@endif
    <div class="col-12 col-md-4">
        <label class="form-label small mb-1" for="log-q">Search</label>
        <input type="search" name="q" id="log-q" value="{{ request('q') }}" maxlength="100" class="form-control" placeholder="Item, order number, staff, value">
    </div>
    <div class="col-12 col-md-3">
        <label class="form-label small mb-1" for="log-staff">Done by</label>
        <select name="staff" id="log-staff" class="form-select">
            <option value="">Everyone</option>
            <option value="system" @selected(request('staff') === 'system')>Customers / system</option>
            @foreach($staff as $person)
            <option value="{{ $person->id }}" @selected(request('staff') === (string) $person->id)>{{ $person->name }}{{ $person->deleted_at ? ' (deleted)' : '' }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-6 col-md-2">
        <label class="form-label small mb-1" for="log-from">From</label>
        <input type="date" name="from" id="log-from" value="{{ request('from') }}" class="form-control">
    </div>
    <div class="col-6 col-md-2">
        <label class="form-label small mb-1" for="log-to">To</label>
        <input type="date" name="to" id="log-to" value="{{ request('to') }}" class="form-control">
    </div>
    <div class="col-12 col-md-1 d-flex gap-2">
        <button class="btn btn-primary flex-fill">Show</button>
        @if($filtered)<a href="{{ route('logs.index', array_filter(['tab' => $tab])) }}" class="btn btn-light border" title="Clear filters"><i class="fas fa-times"></i></a>@endif
    </div>
</form>

<div class="card border-0 shadow-sm rounded-4 overflow-hidden">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0" id="log-list">
            <thead class="bg-light">
                <tr>
                    <th class="px-4">Time</th>
                    <th>Done by</th>
                    <th>What</th>
                    <th>Details</th>
                </tr>
            </thead>
            <tbody>
                @php $day = null; @endphp
                @forelse($logs as $log)
                @php
                    [$verb, $color] = $verbs[$log->action] ?? [ucfirst($log->action), 'primary'];
                    $name = $log->subject ?? $names[$log->model_type.'-'.$log->model_id] ?? '#'.$log->model_id;
                    $page = $pages[$log->model_type] ?? null;
                    $logDay = $log->created_at->isToday() ? 'Today' : ($log->created_at->isYesterday() ? 'Yesterday' : $log->created_at->format('D, d M Y'));
                @endphp
                @if($logDay !== $day)
                @php $day = $logDay; @endphp
                <tr class="table-light"><td colspan="4" class="px-4 py-2 small fw-bold text-muted">{{ $day }}</td></tr>
                @endif
                <tr>
                    <td class="px-4 small text-nowrap" title="{{ $log->created_at->format('d M Y, h:i:s A') }}">{{ $log->created_at->format('h:i A') }}</td>
                    <td class="small" title="IP {{ $log->ip_address ?? 'unknown' }}">{{ $log->user->name ?? 'Customer / system' }}</td>
                    <td>
                        <span class="badge bg-{{ $color }}-subtle text-{{ $color }}-emphasis me-1">{{ $verb }}</span>
                        @if($log->action !== 'login')
                        <span class="small text-muted">{{ $log->type_label }}</span>
                        @if($page && $log->action !== 'deleted')
                            <a href="{{ route($page[0], $log->model_id) }}" class="fw-bold text-decoration-none">{{ $name }}</a>
                        @else
                            <span class="fw-bold">{{ $name }}</span>
                        @endif
                        @endif
                    </td>
                    <td class="small">
                        @forelse($log->change_list as $change)
                        <div>
                            <span class="text-muted">{{ $change['field'] }}:</span>
                            @if($change['old'] !== null)<span class="text-decoration-line-through text-muted">{{ $change['old'] }}</span> <i class="fas fa-arrow-right text-muted mx-1" aria-label="to"></i>@endif
                            <span class="fw-semibold">{{ $change['new'] ?? '(empty)' }}</span>
                        </div>
                        @empty
                        <span class="text-muted">-</span>
                        @endforelse
                    </td>
                </tr>
                @empty
                <tr><td colspan="4" class="text-center text-muted py-5">{{ $filtered || $tab ? 'Nothing matches these filters.' : 'No activity yet.' }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="mt-4">{{ $logs->links("pagination::bootstrap-5") }}</div>
@endsection
