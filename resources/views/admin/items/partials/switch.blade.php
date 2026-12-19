<div class="form-check form-switch mb-0">
    <input class="form-check-input availability-switch" type="checkbox" role="switch" value="{{ $item->id }}"
        aria-label="{{ $item->name }} available" @checked($item->is_available)>
    <span class="small fw-bold availability-label {{ $item->is_available ? 'text-success' : 'text-danger' }}">{{ $item->is_available ? 'Available' : 'Sold out' }}</span>
</div>
