@extends("layouts.admin")
@php
    use App\Models\Item;

    // What the edit form needs, by item id
    $forms = $items->mapWithKeys(fn ($i) => [$i->id => [
        'name' => $i->name, 'description' => $i->description, 'default_size' => $i->default_size,
        'category_id' => $i->category_id, 'price' => $i->price, 'mrp' => $i->mrp,
        'stock_quantity' => $i->stock_quantity, 'low_stock_limit' => $i->low_stock_limit,
        'is_available' => (bool) $i->is_available, 'food_type' => $i->food_type, 'tags' => $i->tags ?? [],
        'prep_minutes' => $i->prep_minutes, 'station' => $i->station,
        'available_from' => substr((string) $i->available_from, 0, 5), 'available_until' => substr((string) $i->available_until, 0, 5),
        'happy_hour' => (bool) $i->happy_hour, 'gst_rate' => $i->gst_rate === null ? null : (float) $i->gst_rate,
        'image' => $i->image ? asset('storage/'.$i->image) : null,
        'variants' => $i->variants->map->only('id', 'name', 'price', 'is_available')->values(),
        'modifier_group_ids' => $i->modifierGroups->pluck('id'),
        'extras' => $i->extras->map->only('id', 'name', 'price', 'is_available')->values(),
    ]]);
@endphp
@section("styles")
    <style>
        /* On = can be sold: green, like its label (the brand red reads as "off") */
        .availability-switch:checked, #f_is_available:checked { background-color: #16a34a; border-color: #16a34a; }
    </style>
@endsection
@section("content")
    <div class="d-flex flex-wrap align-items-center justify-content-between mb-3 mt-2 gap-3">
        <h2 class="mb-0 fw-bold fs-4"><i class="fas fa-hamburger text-danger me-2"></i> Menu Master</h2>
        <div class="d-flex flex-wrap gap-2">
            <div class="btn-group border rounded-pill overflow-hidden p-1" style="background: var(--app-bg);" role="group" aria-label="View">
                <button type="button" class="btn btn-sm btn-light border-0 px-3" id="btnList" onclick="setViewMode('list')" aria-label="List view"><i class="fas fa-list"></i></button>
                <button type="button" class="btn btn-sm btn-light border-0 px-3" id="btnGrid" onclick="setViewMode('grid')" aria-label="Grid view"><i class="fas fa-th-large"></i></button>
            </div>
            <a class="btn btn-outline-secondary px-3 rounded-pill d-flex align-items-center" href="{{ route('items.export') }}"><i class="fas fa-download small me-2"></i> Export</a>
            <button type="button" class="btn btn-outline-success px-3 rounded-pill" data-bs-toggle="modal" data-bs-target="#bulkUploadModal"><i class="fas fa-file-excel small me-2"></i> Bulk</button>
            <button type="button" class="btn btn-primary px-3 rounded-pill" onclick="openAddItem()"><i class="fas fa-plus small me-2"></i> New Item</button>
        </div>
    </div>

    @if($csvErrors = session('csv_errors'))
        <div class="alert alert-warning border-0 rounded-3">
            <b>{{ count($csvErrors) }} {{ Str::plural('line', count($csvErrors)) }} of the file could not be imported:</b>
            <ul class="mb-0 mt-1 small">
                @foreach(array_slice($csvErrors, 0, 20) as $error)<li>{{ $error }}</li>@endforeach
                @if(count($csvErrors) > 20)<li>… and {{ count($csvErrors) - 20 }} more</li>@endif
            </ul>
        </div>
    @endif

    <!-- Filters -->
    <div class="card border-0 shadow-sm rounded-4 mb-3">
        <div class="card-body py-3">
            <div class="row g-2 align-items-center">
                <div class="col-12 col-lg-4">
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-search text-muted"></i></span>
                        <input type="search" id="itemSearch" class="form-control" placeholder="Search name, category or tag" aria-label="Search the menu">
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <select class="form-select" id="filterCategory" aria-label="Category">
                        <option value="">All categories</option>
                        @foreach($categories as $c)<option value="{{ $c->id }}">{{ $c->full_name }}</option>@endforeach
                    </select>
                </div>
                <div class="col-6 col-lg-2">
                    <select class="form-select" id="filterStatus" aria-label="Status">
                        <option value="">Any status</option>
                        <option value="available">Available</option>
                        <option value="soldout">Sold out</option>
                        <option value="low">Low stock</option>
                        <option value="out">No stock</option>
                    </select>
                </div>
                <div class="col-6 col-lg-2">
                    <select class="form-select" id="filterFood" aria-label="Food type">
                        <option value="">Veg &amp; Non-Veg</option>
                        @foreach(Item::FOOD_TYPES as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                        <option value="none">Not marked</option>
                    </select>
                </div>
                <div class="col-6 col-lg-1 text-end small text-muted" id="filterCount" aria-live="polite"></div>
            </div>
            <div class="d-none align-items-center flex-wrap gap-2 mt-3 pt-3 border-top" id="bulkBar">
                <span class="fw-bold small me-2"><span id="bulkCount">0</span> selected</span>
                <button type="button" class="btn btn-sm btn-success rounded-pill px-3" onclick="bulkAvailability('enable')">Make available</button>
                <button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-3" onclick="bulkAvailability('disable')">Mark sold out</button>
                <button type="button" class="btn btn-sm btn-link text-muted" onclick="clearSelection()">Clear</button>
            </div>
        </div>
    </div>

    @if($items->isEmpty())
        <div class="text-center text-muted py-5"><i class="fas fa-utensils fa-3x opacity-25 mb-3 d-block"></i>No items yet. Add the first one, or upload a CSV file.</div>
    @endif

    @include('admin.items.partials.list')

    <!-- BULK UPLOAD MODAL -->
    <div class="modal fade" id="bulkUploadModal" tabindex="-1">
        <div class="modal-dialog">
            <form action="{{ route('items.bulkUpload') }}" method="POST" enctype="multipart/form-data" class="modal-content border-0 shadow-lg">
                @csrf
                <div class="modal-header border-0 pb-0 pt-4 px-4">
                    <h5 class="modal-title fw-bold">Bulk Upload Items</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="small fw-bold text-muted text-uppercase mb-1" for="csvFile">Select CSV File</label>
                        <input type="file" name="file" id="csvFile" class="form-control bg-light border-0" accept=".csv" required>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <a href="{{ route('items.export') }}" class="small text-primary fw-bold text-decoration-none"><i class="fas fa-download me-1"></i> Export current menu</a>
                        <a href="{{ route('items.sampleCsv') }}" class="small text-primary fw-bold text-decoration-none"><i class="fas fa-download me-1"></i> Download Sample CSV</a>
                    </div>
                    <div class="alert alert-info py-2 small mb-0 border-0 rounded-3">
                        <b>To change existing items</b>, export the menu, edit the file and upload it again. Rows with an <code>id</code> update that item; rows without one add a new item.
                        <hr class="my-2">
                        <b>variants</b>: <code>Medium:130|Large:150</code> (full price of each size)<br>
                        <b>extras</b>: <code>Cheese:20|Olives:30</code> (added to the price)<br>
                        <b>happy_hour</b>: <code>1</code> gets the discount, <code>0</code> does not · <b>gst_rate</b>: empty for the store's rate<br>
                        <b>food_type</b>: <code>{{ implode(', ', array_keys(Item::FOOD_TYPES)) }}</code><br>
                        <b>tags</b>: <code>{{ implode('|', array_keys(Item::TAGS)) }}</code><br>
                        <b>station</b>: <code>{{ implode(', ', array_keys(Item::STATIONS)) }}</code> · <b>available_from/until</b>: <code>08:00</code>
                    </div>
                </div>
                <div class="modal-footer border-0 pb-4 pt-0 px-4">
                    <button type="submit" class="btn btn-success w-100 py-3 rounded-pill fw-bold"><i class="fas fa-upload me-2"></i> Upload Items</button>
                </div>
            </form>
        </div>
    </div>

    @include('admin.items.partials.form')
@endsection

@section("scripts")
    <script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"></script>
    <script>window.MenuItems = { url: @json(route('items.index', [], false)), items: {{ Js::from($forms) }} };</script>
    <script src="{{ asset('js/menu-form.js') }}?v={{ filemtime(public_path('js/menu-form.js')) }}"></script>
    <script src="{{ asset('js/menu-items.js') }}?v={{ filemtime(public_path('js/menu-items.js')) }}"></script>
@endsection
