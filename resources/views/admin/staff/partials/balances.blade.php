<table class="table table-sm mb-0" id="leave-balances">
    <thead><tr class="small text-muted"><th>Leave</th><th class="text-end">Used</th><th class="text-end">Waiting</th><th class="text-end">Left</th></tr></thead>
    <tbody>
    @foreach($balances as $b)
        <tr><td>{{ $b['type']->name }}@unless($b['type']->is_paid) <span class="small text-muted">(no pay)</span>@endunless</td><td class="text-end">{{ $b['used'] }}</td><td class="text-end">{{ $b['pending'] ?: '-' }}</td><td class="text-end fw-bold">{{ $b['left'] ?? 'No limit' }}</td></tr>
    @endforeach
    </tbody>
</table>
