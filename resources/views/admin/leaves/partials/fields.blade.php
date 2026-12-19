<div class="mb-3"><label class="form-label" for="l-type">Leave</label><select id="l-type" name="leave_type_id" class="form-select" required>@foreach($types as $t)<option value="{{ $t->id }}" @selected(old('leave_type_id') == $t->id)>{{ $t->name }}{{ $t->is_paid ? '' : ' (no pay)' }}</option>@endforeach</select></div>
<div class="row">
    <div class="col-6 mb-3"><label class="form-label" for="l-from">From</label><input type="date" id="l-from" name="from_date" class="form-control" required value="{{ old('from_date') }}"></div>
    <div class="col-6 mb-3"><label class="form-label" for="l-to">To</label><input type="date" id="l-to" name="to_date" class="form-control" required value="{{ old('to_date') }}"></div>
</div>
<div class="mb-3"><label class="form-label" for="l-reason">Reason</label><input id="l-reason" name="reason" class="form-control" maxlength="500" value="{{ old('reason') }}"></div>
