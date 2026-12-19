@extends("layouts.admin")
@section("content")
<div class="d-flex flex-column flex-md-row justify-content-between mb-4 mt-2 gap-3 gap-md-0">
    <div>
        <h2 class="mb-0 fw-bold"><i class="fas fa-user-shield text-danger me-2"></i> Roles &amp; Permissions</h2>
        <p class="text-muted small">Decide what each staff role can see and do. The Admin (owner) role always has full access.</p>
    </div>
    <div class="d-flex gap-2 align-items-center">
        <button class="btn btn-primary px-4 rounded-pill shadow-sm" data-bs-toggle="modal" data-bs-target="#addRoleModal"><i class="fas fa-plus small me-2"></i> Add Custom Role</button>
    </div>
</div>

@if($errors->any())
<div class="alert alert-danger rounded-4 border-0 shadow-sm">
    @foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach
</div>
@endif

<div class="card border-0 shadow-sm rounded-4">
    {{-- One tab per role. After saving, the same role stays open. --}}
    @php $openRole = $roles->contains('id', session('open_role')) ? session('open_role') : $roles->first()?->id; @endphp
    <div class="card-header bg-white border-0 pt-3 px-3 pb-0">
        <ul class="nav nav-tabs border-0 flex-nowrap overflow-auto" style="overflow-y: hidden !important" id="roleTabs" role="tablist">
        @foreach($roles as $role)
            @php $isAdminRole = $role->name === \App\Authorization\Permissions::ADMIN; @endphp
            <li class="nav-item" role="presentation">
                <button class="nav-link text-nowrap rounded-top-4 {{ $role->id === $openRole ? 'active' : '' }}" id="role-tab-{{ $role->id }}"
                        data-bs-toggle="tab" data-bs-target="#role-pane-{{ $role->id }}" type="button" role="tab"
                        aria-controls="role-pane-{{ $role->id }}" aria-selected="{{ $role->id === $openRole ? 'true' : 'false' }}">
                    <i class="fas {{ $isAdminRole ? 'fa-crown text-warning' : 'fa-id-badge' }} me-1"></i>
                    {{ $role->name }}
                    <span class="badge bg-light text-dark border ms-1">{{ $userCounts[$role->id] ?? 0 }}</span>
                </button>
            </li>
        @endforeach
        </ul>
    </div>

    <div class="tab-content">
    @foreach($roles as $role)
        @php
            $isAdminRole = $role->name === \App\Authorization\Permissions::ADMIN;
            $isBuiltIn   = in_array($role->name, $builtInRoles, true);
            $granted     = $role->permissions->pluck('name')->all();
            $staffCount  = $userCounts[$role->id] ?? 0;
        @endphp
        <div class="tab-pane fade p-4 {{ $role->id === $openRole ? 'show active' : '' }}" id="role-pane-{{ $role->id }}" role="tabpanel"
             aria-labelledby="role-tab-{{ $role->id }}" tabindex="0">
            <div class="small text-muted mb-3">
                {{ $staffCount }} staff
                &middot;
                @if($isAdminRole) full access @else {{ count($granted) }} permission(s) @endif
                @unless($isBuiltIn) &middot; <span class="badge bg-info-subtle text-info">custom</span> @endunless
            </div>

            @if($isAdminRole)
                <div class="alert alert-light border rounded-4 mb-0">
                    <i class="fas fa-lock me-2 text-muted"></i> The Admin role is the cafe owner and always has every permission. It cannot be edited.
                </div>
            @else
                <form action="{{ route('roles.update', $role->id) }}" method="POST">
                    @csrf @method('PUT')

                    @unless($isBuiltIn)
                        <label class="small fw-bold text-muted text-uppercase mb-1">Role Name</label>
                        <input type="text" name="name" value="{{ $role->name }}" class="form-control mb-3 bg-light border-0" maxlength="50" required>
                    @endunless

                    @include('admin.roles.partials.permission-grid', ['granted' => $granted, 'prefix' => 'r'.$role->id])

                    <div class="d-flex gap-2 mt-3 flex-wrap">
                        <button type="submit" class="btn btn-dark px-4 rounded-pill fw-bold"><i class="fas fa-save me-2"></i> Save Permissions</button>
                    </div>
                </form>

                @unless($isBuiltIn)
                <form action="{{ route('roles.destroy', $role->id) }}" method="POST" class="mt-2">
                    @csrf @method('DELETE')
                    <button type="submit" class="btn btn-sm btn-outline-danger rounded-pill px-3" onclick="return confirm('Delete role {{ addslashes($role->name) }}?')">
                        <i class="fas fa-trash small me-1"></i> Delete Role
                    </button>
                </form>
                @endunless
            @endif
        </div>
    @endforeach
    </div>
</div>

<!-- Add Role Modal -->
<div class="modal fade" id="addRoleModal"><div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content border-0 shadow-lg"><form action="{{ route('roles.store') }}" method="POST">
    @csrf
    <div class="modal-header border-0 pb-0 pt-4 px-4"><h5 class="modal-title fw-bold">Add Custom Role</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body p-4">
        <label class="small fw-bold text-muted text-uppercase mb-1">Role Name</label>
        <input type="text" name="name" value="{{ old('name') }}" class="form-control mb-3 bg-light border-0" maxlength="50" required placeholder="e.g. Shift Supervisor">

        @include('admin.roles.partials.permission-grid', ['granted' => old('permissions', []), 'prefix' => 'new'])
    </div>
    <div class="modal-footer border-0 pb-4 pt-0 px-4"><button type="submit" class="btn btn-primary btn-lg w-100 py-3 rounded-pill fw-bold">CREATE ROLE</button></div>
</form></div></div></div>
@endsection
