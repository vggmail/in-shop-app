@extends('layouts.admin')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h2 class="mb-0">Staff Profiles</h2>
        <p class="text-muted small mb-0">Everyone who works here, with or without a login.</p>
    </div>
    <a href="{{ route('staff.create') }}" class="btn btn-primary"><i class="fas fa-plus me-2"></i>Add Staff</a>
</div>

<ul class="nav nav-tabs mb-3">
    @foreach(['Active', 'Inactive'] as $tab)
    <li class="nav-item"><a class="nav-link {{ $status === $tab ? 'active fw-bold' : '' }}" href="{{ route('staff.index', ['status' => $tab]) }}">{{ $tab }} ({{ $counts[$tab] ?? 0 }})</a></li>
    @endforeach
</ul>

<div class="card border-0 shadow-sm mb-4"><div class="card-body">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0" id="staff-list">
            <thead class="bg-light"><tr><th>Name</th><th>Work</th><th>Phone</th><th>Hours</th><th>{{ $status === 'Active' ? 'Today' : 'Last day' }}</th><th>Login</th><th class="text-end">Actions</th></tr></thead>
            <tbody>
            @forelse($employees as $e)
                <tr>
                    <td><a href="{{ route('staff.show', $e) }}" class="fw-bold text-dark text-decoration-none">{{ $e->name }}</a><div class="small text-muted">Since {{ $e->joined_on->format('d M Y') }}</div></td>
                    <td class="small">{{ $e->designation ?: '-' }}@if($e->department)<div class="text-muted">{{ $e->department }}</div>@endif</td>
                    <td class="small">{{ $e->phone ?: '-' }}</td>
                    <td class="small text-nowrap">{{ $e->shift_start ? substr($e->shift_start, 0, 5).($e->shift_end ? ' to '.substr($e->shift_end, 0, 5) : '') : '-' }}<div class="text-muted">{{ $e->weekly_off !== null ? 'Off on '.\App\Models\Employee::WEEKDAYS[$e->weekly_off] : 'No weekly off' }}</div></td>
                    <td class="small">@if($status === 'Active') @include('admin.staff.partials.state', ['state' => $today[$e->id]->status ?? 'Not marked']) @else {{ $e->left_on?->format('d M Y') ?? '-' }} @endif</td>
                    <td class="small">{{ $e->user ? $e->user->role?->name ?? 'Yes' : 'No login' }}</td>
                    <td class="text-end text-nowrap"><a href="{{ route('staff.edit', $e) }}" class="btn btn-sm btn-light border" title="Edit {{ $e->name }}"><i class="fas fa-edit text-primary"></i></a></td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-center text-muted py-4">{{ $status === 'Active' ? 'No staff yet. Add the first person.' : 'Nobody has left.' }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div></div>

@if($status === 'Active' && $unlinked->isNotEmpty())
<div class="card border-0 shadow-sm"><div class="card-body" id="unlinked">
    <div class="fw-bold">Logins without a staff profile</div>
    <p class="small text-muted mb-2">Make a profile for those whose attendance and salary you want to keep.</p>
    <div class="d-flex flex-wrap gap-2">
        @foreach($unlinked as $account)
        <a href="{{ route('staff.create', ['user' => $account->id]) }}" class="btn btn-sm btn-light border"><i class="fas fa-plus me-1 text-primary"></i>{{ $account->name }} <span class="text-muted">({{ $account->role?->name }})</span></a>
        @endforeach
    </div>
</div></div>
@endif
@endsection
