@extends('layouts.admin')

@section('content')
@php
    $new = ! $employee->exists;
    $value = fn ($field) => old($field, $employee->$field);
    $time = fn ($field) => substr((string) old($field, $employee->$field), 0, 5);
@endphp
<div class="mb-3"><a href="{{ $new ? route('staff.index') : route('staff.show', $employee) }}" class="text-decoration-none small"><i class="fas fa-arrow-left me-1"></i>{{ $new ? 'Staff Profiles' : $employee->name }}</a></div>
<h2 class="mb-4">{{ $new ? 'Add Staff' : 'Edit '.$employee->name }}</h2>

<form method="POST" action="{{ $new ? route('staff.store') : route('staff.update', $employee) }}" id="staff-form">
    @csrf
    @unless($new) @method('PUT') @endunless
    <div class="row g-4">
        <div class="col-lg-6"><div class="card border-0 shadow-sm h-100"><div class="card-header bg-white fw-bold">Person</div><div class="card-body row g-3">
            <div class="col-12"><label class="form-label" for="name">Name</label><input id="name" name="name" class="form-control" maxlength="255" required value="{{ $value('name') }}"></div>
            <div class="col-md-6"><label class="form-label" for="phone">Phone</label><input id="phone" name="phone" class="form-control" maxlength="30" value="{{ $value('phone') }}"></div>
            <div class="col-md-6"><label class="form-label" for="email">Email</label><input type="email" id="email" name="email" class="form-control" maxlength="255" value="{{ $value('email') }}"></div>
            <div class="col-12"><label class="form-label" for="address">Address</label><textarea id="address" name="address" rows="2" class="form-control" maxlength="1000">{{ $value('address') }}</textarea></div>
            <div class="col-12"><label class="form-label" for="emergency_contact">Emergency contact</label><input id="emergency_contact" name="emergency_contact" class="form-control" maxlength="100" placeholder="Name and phone" value="{{ $value('emergency_contact') }}"></div>
            <div class="col-12"><label class="form-label" for="user_id">Login account</label>
                <select id="user_id" name="user_id" class="form-select">
                    <option value="">No login</option>
                    @foreach($accounts as $account)<option value="{{ $account->id }}" @selected((string) $value('user_id') === (string) $account->id)>{{ $account->name }} ({{ $account->role?->name }}, {{ $account->email }})</option>@endforeach
                </select>
                <div class="form-text">With a login, the person sees their own attendance, leaves and salary slips under "My Work".</div>
            </div>
        </div></div></div>

        <div class="col-lg-6"><div class="card border-0 shadow-sm h-100"><div class="card-header bg-white fw-bold">Work</div><div class="card-body row g-3">
            <div class="col-md-6"><label class="form-label" for="designation">Designation</label><input id="designation" name="designation" class="form-control" maxlength="100" placeholder="Chef, Waiter..." value="{{ $value('designation') }}"></div>
            <div class="col-md-6"><label class="form-label" for="department">Department</label><input id="department" name="department" class="form-control" maxlength="100" placeholder="Kitchen, Counter..." value="{{ $value('department') }}"></div>
            <div class="col-md-6"><label class="form-label" for="joined_on">Joining date</label><input type="date" id="joined_on" name="joined_on" class="form-control" required value="{{ old('joined_on', $employee->joined_on?->toDateString()) }}"></div>
            <div class="col-md-6"><label class="form-label" for="weekly_off">Weekly off</label>
                <select id="weekly_off" name="weekly_off" class="form-select"><option value="">None</option>
                    @foreach(\App\Models\Employee::WEEKDAYS as $i => $day)<option value="{{ $i }}" @selected((string) $value('weekly_off') === (string) $i)>{{ $day }}</option>@endforeach
                </select></div>
            <div class="col-4"><label class="form-label" for="shift_start">Shift from</label><input type="time" id="shift_start" name="shift_start" class="form-control" value="{{ $time('shift_start') }}"></div>
            <div class="col-4"><label class="form-label" for="shift_end">Shift to</label><input type="time" id="shift_end" name="shift_end" class="form-control" value="{{ $time('shift_end') }}"></div>
            <div class="col-4"><label class="form-label" for="daily_hours">Hours a day</label><input type="number" step="0.25" min="1" max="24" id="daily_hours" name="daily_hours" class="form-control" placeholder="{{ $settings->standard_hours }}" value="{{ $value('daily_hours') }}"></div>
            <div class="col-md-6"><label class="form-label" for="status">Status</label><select id="status" name="status" class="form-select" onchange="document.getElementById('left-box').hidden = this.value !== 'Inactive'"><option @selected($value('status') === 'Active')>Active</option><option @selected($value('status') === 'Inactive')>Inactive</option></select></div>
            <div class="col-md-6" id="left-box" @if($value('status') !== 'Inactive') hidden @endif><label class="form-label" for="left_on">Last working day</label><input type="date" id="left_on" name="left_on" class="form-control" value="{{ old('left_on', $employee->left_on?->toDateString()) }}"></div>
        </div></div></div>

        @can('payroll.manage')
        <div class="col-12"><div class="card border-0 shadow-sm"><div class="card-header bg-white fw-bold">Salary</div><div class="card-body row g-3">
            <div class="col-md-4"><label class="form-label" for="salary_type">Paid per</label><select id="salary_type" name="salary_type" class="form-select">@foreach(['Monthly' => 'Month', 'Daily' => 'Day', 'Hourly' => 'Hour'] as $type => $label)<option value="{{ $type }}" @selected($value('salary_type') === $type)>{{ $label }}</option>@endforeach</select></div>
            <div class="col-md-4"><label class="form-label" for="basic_salary">Amount (₹)</label><input type="number" step="0.01" min="0" id="basic_salary" name="basic_salary" class="form-control" required value="{{ $value('basic_salary') }}"><div class="form-text">For a month: one day is this amount ÷ 30.</div></div>
            <div class="col-md-4"><label class="form-label" for="overtime_rate">Overtime per hour (₹)</label><input type="number" step="0.01" min="0" id="overtime_rate" name="overtime_rate" class="form-control" placeholder="Worked out from the salary" value="{{ $value('overtime_rate') }}"></div>
            @unless($new)<div class="col-12 small text-muted">A new amount counts for every month that is not approved yet. Approve older months first.</div>@endunless
        </div></div></div>
        @elseif($new)
        <div class="col-12 small text-muted">The salary is entered by someone with the salary permission.</div>
        @endcan
    </div>
    <div class="mt-4"><button class="btn btn-primary px-4">Save</button></div>
</form>
@endsection
