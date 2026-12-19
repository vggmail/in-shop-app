@extends("layouts.admin")
@php
    // What the edit form needs, by group id
    $forms = $groups->mapWithKeys(fn ($g) => [$g->id => [
        'name' => $g->name, 'min_select' => $g->min_select, 'max_select' => $g->max_select,
        'options' => $g->options->map->only('id', 'name', 'price', 'is_available')->values(),
        'item_ids' => $g->items->modelKeys(),
    ]]);
@endphp
@section("content")
    <div class="d-flex flex-wrap align-items-center justify-content-between mb-3 mt-2 gap-3">
        <div>
            <h2 class="mb-0 fw-bold fs-4"><i class="fas fa-layer-group text-danger me-2"></i> Add-on Groups</h2>
            <p class="text-muted small mb-0">Choices shared by several items, such as "Milk: choose 1" or "Toppings: up to 3".</p>
        </div>
        <button type="button" class="btn btn-primary px-3 rounded-pill" onclick="openGroup()"><i class="fas fa-plus small me-2"></i> New Group</button>
    </div>

    @if($groups->isEmpty())
        <div class="text-center text-muted py-5">
            <i class="fas fa-layer-group fa-3x opacity-25 mb-3 d-block"></i>
            No add-on groups yet. Create one and choose the items it belongs to.
        </div>
    @else
        <div class="card border-0 shadow-sm rounded-4 mb-4">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="bg-light text-muted small text-uppercase fs-xs">
                        <tr>
                            <th class="ps-3 py-3" style="width: 44px;"></th>
                            <th class="py-3">Group</th>
                            <th class="py-3">Rule</th>
                            <th class="py-3">Options</th>
                            <th class="py-3">Used In</th>
                            <th class="text-end pe-4 py-3">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="groupRows">
                        @foreach($groups as $g)
                            <tr data-id="{{ $g->id }}">
                                <td class="ps-3"><button type="button" class="btn btn-sm border-0 p-1 text-muted drag-handle" title="Drag to sort (or use the arrow keys)" aria-label="Move {{ $g->name }}"><i class="fas fa-grip-vertical"></i></button></td>
                                <td class="fw-bold text-dark">{{ $g->name }}</td>
                                <td><span class="badge {{ $g->min_select ? 'bg-primary' : 'bg-secondary' }}">{{ $g->rule_text }}</span></td>
                                <td>
                                    @foreach($g->options as $o)
                                        <span class="badge bg-light text-dark fw-normal border {{ $o->is_available ? '' : 'text-decoration-line-through opacity-75' }}">{{ $o->name }}@if($o->price > 0) +&#8377;{{ $o->price }}@endif</span>
                                    @endforeach
                                </td>
                                <td class="small" title="{{ $g->items->pluck('name')->join(', ') }}">{{ $g->items->count() }} {{ Str::plural('item', $g->items->count()) }}</td>
                                <td class="text-end pe-4">
                                    <div class="d-flex justify-content-end gap-2">
                                        <button type="button" class="btn btn-sm btn-light border rounded-pill px-3" onclick="openGroup({{ $g->id }})"><i class="fas fa-edit text-primary small me-1"></i> <small class="fw-bold">Edit</small></button>
                                        <form action="{{ route('modifier-groups.destroy', $g->id) }}" method="POST">
                                            @csrf @method("DELETE")
                                            <button type="button" class="btn btn-sm btn-light border rounded-pill px-3" onclick="confirmAction('Delete this group?', 'It will be removed from {{ $g->items->count() }} item(s). Old orders keep their add-ons.', () => this.closest('form').submit())"><i class="fas fa-trash text-danger small me-1"></i> <small class="fw-bold">Del</small></button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <div class="modal fade" id="groupModal" tabindex="-1" aria-labelledby="groupModalTitle">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <form id="groupForm" class="modal-content border-0 shadow-lg" method="POST">
                @csrf <span id="method_field"></span>
                <div class="modal-header border-0 pb-0 pt-4 px-4">
                    <h5 class="modal-title fw-bold" id="groupModalTitle">Add-on Group</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="alert alert-danger py-2 small border-0 rounded-3 d-none" id="groupErrors" role="alert"></div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="small fw-bold text-muted text-uppercase mb-1" for="g_name">Group Name</label>
                            <input type="text" name="name" id="g_name" class="form-control bg-light border-0" maxlength="255" placeholder="e.g. Milk, Toppings" required>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="small fw-bold text-muted text-uppercase mb-1" for="g_min">Must Choose</label>
                            <input type="number" min="0" max="50" name="min_select" id="g_min" class="form-control bg-light border-0" required>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="small fw-bold text-muted text-uppercase mb-1" for="g_max">At Most</label>
                            <input type="number" min="1" max="50" name="max_select" id="g_max" class="form-control bg-light border-0" placeholder="No limit">
                        </div>
                        <div class="col-12 mt-1"><small class="text-muted fs-2xs">"Must choose 1, at most 1" makes the customer pick exactly one. "Must choose 0" makes the group optional.</small></div>
                        <div class="col-md-6">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="small fw-bold text-muted text-uppercase">Options</span>
                                <button type="button" class="btn btn-sm btn-primary py-0 px-2" onclick="addRow('o-container', 'options')" aria-label="Add an option">+</button>
                            </div>
                            <div id="o-container"></div>
                            <small class="text-muted fs-2xs">The price is added to the item. Untick an option when it is sold out.</small>
                        </div>
                        <div class="col-md-6">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="small fw-bold text-muted text-uppercase">Items with this group</span>
                                <span class="small text-muted"><span id="itemCount">0</span> selected</span>
                            </div>
                            <input type="search" class="form-control form-control-sm mb-2" id="itemFilter" placeholder="Find an item or category" aria-label="Find an item">
                            <div class="border rounded-3 p-2 overflow-auto" style="max-height: 260px;" id="itemList">
                                @foreach($items as $i)
                                    <div class="form-check" data-search="{{ mb_strtolower($i->name.' '.$i->category?->name) }}">
                                        <input class="form-check-input" type="checkbox" name="item_ids[]" value="{{ $i->id }}" id="g_item_{{ $i->id }}">
                                        <label class="form-check-label small" for="g_item_{{ $i->id }}">{{ $i->name }} <span class="text-muted">· {{ $i->category?->name }}</span></label>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0 px-4">
                    <button type="submit" id="btnGroupSave" class="btn btn-primary w-100 py-3 rounded-pill fw-bold"><i class="fas fa-save me-2"></i> Save Group</button>
                </div>
            </form>
        </div>
    </div>
@endsection

@section("scripts")
    <script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"></script>
    <script src="{{ asset('js/menu-form.js') }}?v={{ filemtime(public_path('js/menu-form.js')) }}"></script>
    <script>
        const groups = {{ Js::from($forms) }};
        const groupsUrl = @json(route('modifier-groups.index', [], false));
        const countItems = () => $('#itemCount').text($('#itemList :checked').length);

        function openGroup(id = null) {
            const group = id ? groups[id] : { name: '', min_select: 0, max_select: '', options: [{}, {}], item_ids: [] };
            $('#groupForm')[0].reset();
            $('#groupForm').attr('action', id ? `${groupsUrl}/${id}` : groupsUrl);
            $('#method_field').html(id ? '<input type="hidden" name="_method" value="PUT">' : '');
            $('#groupModalTitle').text(id ? 'Edit Add-on Group' : 'New Add-on Group');
            $('#groupErrors').addClass('d-none');
            $('#btnGroupSave').prop('disabled', false);
            $('#g_name').val(group.name);
            $('#g_min').val(group.min_select);
            $('#g_max').val(group.max_select ?? '');
            $('#o-container').empty();
            group.options.forEach(o => addRow('o-container', 'options', o));
            group.item_ids.forEach(item => $('#g_item_' + item).prop('checked', true));
            $('#itemFilter').val('').trigger('input');
            countItems();
            bootstrap.Modal.getOrCreateInstance('#groupModal').show();
        }

        $('#itemList').on('change', countItems);
        $('#itemFilter').on('input', function () {
            const text = this.value.toLowerCase().trim();
            $('#itemList .form-check').each((_, el) => el.classList.toggle('d-none', !el.dataset.search.includes(text)));
        }).on('keydown', e => { if (e.key === 'Enter') e.preventDefault(); }); // Enter searches, it does not save

        ajaxForm('#groupForm', '#groupErrors', '#btnGroupSave');
        sortableRows('o-container');
        const rows = document.getElementById('groupRows');
        if (rows) sortableList(rows, 'tr', ids => postJson(`${groupsUrl}/reorder`, { ids }).catch(saveFailed));
    </script>
@endsection
