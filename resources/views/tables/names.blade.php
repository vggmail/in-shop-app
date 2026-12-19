{{-- Suggestions for a table number field: <input list="tableNames"> --}}
<datalist id="tableNames">
    @foreach($tables as $t)
        <option value="{{ $t->name }}">{{ $t->section }}</option>
    @endforeach
</datalist>
