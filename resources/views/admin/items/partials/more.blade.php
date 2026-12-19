<div class="dropdown">
    <button type="button" class="btn btn-sm btn-light border rounded-pill px-2" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false" aria-label="More actions for {{ $item->name }}"><i class="fas fa-ellipsis-v small px-1"></i></button>
    <ul class="dropdown-menu dropdown-menu-end">
        <li>
            <form action="{{ route('items.duplicate', $item->id) }}" method="POST">
                @csrf
                <button type="submit" class="dropdown-item"><i class="far fa-copy fa-fw me-2"></i>Duplicate</button>
            </form>
        </li>
        <li>
            <form action="{{ route('items.destroy', $item->id) }}" method="POST">
                @csrf @method("DELETE")
                <button type="button" class="dropdown-item text-danger" onclick="confirmAction('Delete Item?', 'Are you sure you want to remove this item?', () => this.closest('form').submit())"><i class="fas fa-trash fa-fw me-2"></i>Delete</button>
            </form>
        </li>
    </ul>
</div>
