{{-- Permission checkboxes grouped by module. Expects $groups, $granted (array of names), $prefix (unique id prefix). --}}
<div class="row g-3">
@foreach($groups as $group => $permissions)
    <div class="col-md-6 col-xl-4">
        <div class="border rounded-4 p-3 h-100 bg-light-subtle">
            <div class="small fw-bold text-uppercase text-muted mb-2">{{ $group }}</div>
            @foreach($permissions as $name => $label)
                <div class="form-check mb-1">
                    <input class="form-check-input" type="checkbox" name="permissions[]" value="{{ $name }}"
                           id="{{ $prefix }}-{{ $name }}" @checked(in_array($name, $granted, true))>
                    <label class="form-check-label small" for="{{ $prefix }}-{{ $name }}">{{ $label }}</label>
                </div>
            @endforeach
        </div>
    </div>
@endforeach
</div>
