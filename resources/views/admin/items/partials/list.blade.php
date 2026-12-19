@php
    use App\Models\Item;

    $hours = fn ($m) => $m->available_from || $m->available_until
        ? (substr((string) $m->available_from, 0, 5) ?: 'opening').' – '.(substr((string) $m->available_until, 0, 5) ?: 'closing') : null;
    $filterData = fn ($i) => [
        'id' => $i->id,
        'cats' => ','.$i->category_id.','.$i->category?->parent_id.',',
        'food' => $i->food_type ?? 'none',
        'stock' => $i->stock_quantity <= 0 ? 'out' : ($i->stock_quantity <= $i->low_stock_limit ? 'low' : 'ok'),
        'available' => $i->is_available ? 1 : 0,
        'search' => mb_strtolower($i->name.' '.$i->category?->full_name.' '.collect($i->tags)->map(fn ($t) => Item::TAGS[$t] ?? $t)->join(' ')),
    ];
@endphp

<div class="row d-none" id="gridView">
    @foreach($items as $i)
        <div class="col-sm-6 col-md-4 col-xl-3 mb-4 item-node" data-item="{{ json_encode($filterData($i)) }}">
            <div class="card border-0 shadow-sm rounded-4 overflow-hidden h-100 item-hover">
                <div class="position-relative bg-light text-center rounded-top-4 overflow-hidden" style="height: 160px;">
                    @if($i->feature_thumb)
                        <img src="{{ asset('storage/' . $i->feature_thumb) }}" class="w-100 h-100 object-fit-cover" alt="" loading="lazy">
                    @else
                        <div class="d-flex align-items-center justify-content-center h-100 text-muted"><i class="fas fa-utensils fa-3x"></i></div>
                    @endif
                    <span class="badge {{ $i->stock_quantity > 0 ? 'bg-success' : 'bg-danger' }} position-absolute shadow-sm" style="top:10px; right:10px;">{{ $i->stock_quantity }} in stock</span>
                </div>
                <div class="card-body d-flex flex-column">
                    <div class="d-flex justify-content-between gap-2 mb-1">
                        <h5 class="fw-bold mb-0 fs-lg"><x-food-mark :type="$i->food_type" class="me-1" />{{ $i->name }}</h5>
                        <div class="text-end">
                            <span class="text-primary fw-bold">&#8377;{{ number_format($i->price, 2) }}</span>
                            @if($i->mrp && $i->mrp > $i->price)
                                <div class="text-muted text-decoration-line-through fs-2xs">&#8377;{{ number_format($i->mrp, 2) }}</div>
                            @endif
                        </div>
                    </div>
                    <p class="text-muted small mb-2">{{ $i->category?->full_name }}@if($hours($i)) · <i class="far fa-clock"></i> {{ $hours($i) }}@endif</p>
                    <div class="mb-2">
                        @foreach($i->tags ?? [] as $tag)<span class="badge bg-warning text-dark me-1">{{ Item::TAGS[$tag] ?? $tag }}</span>@endforeach
                        @foreach($i->variants as $v)<span class="badge bg-primary me-1 {{ $v->is_available ? '' : 'text-decoration-line-through' }}">{{ $v->name }} &#8377;{{ $v->price }}</span>@endforeach
                        @foreach($i->extras as $e)<span class="badge bg-success me-1 {{ $e->is_available ? '' : 'text-decoration-line-through' }}">+ {{ $e->name }} &#8377;{{ $e->price }}</span>@endforeach
                    </div>
                    <div class="mt-auto">
                        @include('admin.items.partials.switch', ['item' => $i])
                        <div class="d-flex gap-2 mt-3">
                            <button type="button" class="btn btn-sm btn-outline-secondary w-100 rounded-pill" onclick="editItem({{ $i->id }})"><i class="fas fa-edit small me-1"></i> Edit</button>
                            @include('admin.items.partials.more', ['item' => $i])
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endforeach
</div>

<div class="card border-0 shadow-sm rounded-4 mb-4 {{ $items->isEmpty() ? 'd-none' : '' }}" id="listView">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="bg-light text-muted small text-uppercase fs-xs">
                    <tr>
                        <th class="ps-3 py-3" style="width: 76px;">
                            <input type="checkbox" class="form-check-input ms-4" id="selectAll" aria-label="Select all shown items">
                        </th>
                        <th class="py-3">Item Name</th>
                        <th class="py-3">Category</th>
                        <th class="py-3">Price</th>
                        <th class="py-3">Stock</th>
                        <th class="py-3">Status</th>
                        <th class="text-end pe-4 py-3">Actions</th>
                    </tr>
                </thead>
                <tbody id="itemRows">
                    @foreach($items as $i)
                        <tr class="item-node" data-id="{{ $i->id }}" data-item="{{ json_encode($filterData($i)) }}">
                            <td class="ps-3 text-nowrap">
                                <button type="button" class="btn btn-sm border-0 p-1 text-muted drag-handle" title="Drag to sort (or use the arrow keys)" aria-label="Move {{ $i->name }}"><i class="fas fa-grip-vertical"></i></button>
                                <input type="checkbox" class="form-check-input item-select" value="{{ $i->id }}" aria-label="Select {{ $i->name }}">
                            </td>
                            <td>
                                <div class="d-flex align-items-center">
                                    <div class="bg-light rounded-3 me-3 d-flex align-items-center justify-content-center" style="width: 44px; height: 44px; min-width: 44px; overflow: hidden;">
                                        @if($i->feature_thumb)
                                            <img src="{{ asset('storage/' . $i->feature_thumb) }}" class="w-100 h-100 object-fit-cover" alt="" loading="lazy">
                                        @else
                                            <i class="fas fa-utensils text-muted small"></i>
                                        @endif
                                    </div>
                                    <div>
                                        <div class="fw-bold text-dark"><x-food-mark :type="$i->food_type" class="me-1" />{{ $i->name }}
                                            @foreach($i->tags ?? [] as $tag)<span class="badge bg-warning text-dark ms-1">{{ Item::TAGS[$tag] ?? $tag }}</span>@endforeach
                                        </div>
                                        <div class="small text-muted">{{ $i->variants->count() }} Variants · {{ $i->extras->count() }} Extras
                                            @if($i->modifierGroups->isNotEmpty()) · <i class="fas fa-layer-group"></i> {{ $i->modifierGroups->pluck('name')->join(', ') }}@endif
                                            @if($hours($i)) · <i class="far fa-clock"></i> {{ $hours($i) }}@endif
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="badge bg-light text-dark fw-normal border">{{ $i->category?->name ?? 'No category' }}</span>
                                @if($i->category && ! $i->category->is_active)<div class="small text-danger">Category is hidden</div>@endif
                            </td>
                            <td>
                                <div class="fw-bold">&#8377;{{ number_format($i->price, 2) }}</div>
                                @if($i->mrp && $i->mrp > $i->price)
                                    <div class="text-muted small text-decoration-line-through">&#8377;{{ number_format($i->mrp, 2) }}</div>
                                @endif
                            </td>
                            <td><span class="fw-bold {{ $i->stock_quantity <= $i->low_stock_limit ? 'text-danger' : 'text-dark' }}">{{ $i->stock_quantity }}</span></td>
                            <td>@include('admin.items.partials.switch', ['item' => $i])</td>
                            <td class="text-end pe-4">
                                <div class="d-flex justify-content-end gap-2">
                                    <button type="button" class="btn btn-sm btn-light border rounded-pill px-3" onclick="editItem({{ $i->id }})"><i class="fas fa-edit text-primary small me-1"></i> <small class="fw-bold">Edit</small></button>
                                    @include('admin.items.partials.more', ['item' => $i])
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="text-center text-muted py-4 d-none" id="noMatch">No item matches these filters.</div>
    </div>
</div>
