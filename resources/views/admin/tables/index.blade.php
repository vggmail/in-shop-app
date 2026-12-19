@extends("layouts.admin")
@section('page_title', 'Tables & QR Codes')
@php
    $tenant = app('tenant');
    // What the edit form needs, by table id
    $forms = $tables->mapWithKeys(fn ($t) => [$t->id => $t->only('name', 'section', 'seats', 'is_active') + ['label' => $t->label, 'url' => $t->qr_url]]);
@endphp
@section("content")
    <div class="d-flex flex-wrap align-items-center justify-content-between mb-3 mt-2 gap-3">
        <div>
            <h2 class="mb-0 fw-bold fs-4"><i class="fas fa-qrcode text-danger me-2"></i> Tables &amp; QR Codes</h2>
            <p class="text-muted small mb-0">Guests scan the code on their table and order from their phone. Drag to sort the Table View.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @if($tables->where('is_active', true)->isNotEmpty())
                <a href="{{ route('tables.print') }}" target="_blank" class="btn btn-light border px-3 rounded-pill"><i class="fas fa-print small me-2"></i> Print All QR Codes</a>
            @endif
            <button type="button" class="btn btn-light border px-3 rounded-pill" data-bs-toggle="modal" data-bs-target="#bulkModal"><i class="fas fa-layer-group small me-2"></i> Add Several</button>
            <button type="button" class="btn btn-primary px-3 rounded-pill" onclick="openTable()"><i class="fas fa-plus small me-2"></i> New Table</button>
        </div>
    </div>

    @if($tenant->disable_home_page || ! $tenant->dine_in_enabled)
        <div class="alert alert-warning border-0 rounded-3 small">
            <i class="fas fa-triangle-exclamation me-1"></i>
            @if($tenant->disable_home_page)
                The online menu of this cafe is switched off, so the QR codes cannot take orders yet. The Super Admin can switch it on.
            @else
                Dine-in is switched off in @menu('settings')<a href="{{ route('settings.index') }}">Store Settings</a>@else Store Settings @endmenu, so the QR codes open the menu without a table.
            @endif
        </div>
    @endif

    @if($tables->isEmpty())
        <div class="text-center text-muted py-5">
            <i class="fas fa-chair fa-3x opacity-25 mb-3 d-block"></i>
            No tables yet. Use "Add Several" to create them in one go.
        </div>
    @endif

    <div id="tableList">
        @foreach($sections as $section => $rows)
            <div class="card border-0 shadow-sm rounded-4 mb-4">
                <div class="card-header bg-transparent border-0 d-flex justify-content-between align-items-center pt-3 px-4">
                    <h3 class="fs-6 fw-bold mb-0">{{ $section }} <span class="text-muted fw-normal small">· {{ $rows->count() }} {{ Str::plural('table', $rows->count()) }}, {{ $rows->sum('seats') }} seats</span></h3>
                    <a href="{{ route('tables.print', ['ids' => $rows->where('is_active', true)->pluck('id')->implode(',') ?: '0']) }}" target="_blank" class="btn btn-sm btn-light border rounded-pill px-3 text-nowrap"><i class="fas fa-print small me-1"></i> Print</a>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" style="min-width: 640px;">
                        <thead class="bg-light text-muted small text-uppercase fs-xs">
                            <tr>
                                <th class="ps-3 py-2" style="width: 44px;"></th>
                                <th class="py-2">Table</th>
                                <th class="py-2">Seats</th>
                                <th class="py-2">Status</th>
                                <th class="py-2">Orders</th>
                                <th class="text-end pe-4 py-2">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="table-rows">
                            @foreach($rows as $t)
                                <tr data-id="{{ $t->id }}" class="{{ $t->is_active ? '' : 'opacity-50' }}">
                                    <td class="ps-3"><button type="button" class="btn btn-sm btn-link text-muted p-1 drag-handle" style="cursor: grab;" title="Drag to sort (or use the arrow keys)" aria-label="Move {{ $t->label }}"><i class="fas fa-grip-vertical"></i></button></td>
                                    <td class="fw-bold">{{ $t->label }}</td>
                                    <td>{{ $t->seats }}</td>
                                    <td>
                                        @if(! $t->is_active)
                                            <span class="badge bg-secondary">Switched off</span>
                                        @elseif($occupied->contains($t->id))
                                            <span class="badge bg-danger">Occupied</span>
                                        @elseif($t->is_reserved)
                                            <span class="badge bg-warning text-dark" title="{{ $t->reserved_for }}">Reserved</span>
                                        @else
                                            <span class="badge bg-success">Available</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if(auth()->user()->can('orders.view') && \App\Models\Tenant::menuOpen('orders'))
                                            <a href="{{ route('orders.index', ['table_id' => $t->id]) }}">{{ $t->orders_count }}</a>
                                        @else
                                            {{ $t->orders_count }}
                                        @endif
                                    </td>
                                    <td class="text-end pe-4 text-nowrap">
                                        <button type="button" class="btn btn-sm btn-light border rounded-pill px-3" onclick="openQr({{ $t->id }})" @disabled(! $t->is_active)><i class="fas fa-qrcode small me-1"></i> <small class="fw-bold">QR</small></button>
                                        <button type="button" class="btn btn-sm btn-light border rounded-pill px-3" onclick="openTable({{ $t->id }})"><i class="fas fa-edit text-primary small me-1"></i> <small class="fw-bold">Edit</small></button>
                                        <form action="{{ route('tables.destroy', $t->id) }}" method="POST" class="d-inline">
                                            @csrf @method('DELETE')
                                            <button type="button" class="btn btn-sm btn-light border rounded-pill px-3" onclick="confirmAction('Delete this table?', 'Its QR code stops working. Old orders are kept.', () => this.closest('form').submit())"><i class="fas fa-trash text-danger small me-1"></i> <small class="fw-bold">Del</small></button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endforeach
    </div>

    <datalist id="sectionNames">@foreach($sections->keys() as $s)<option value="{{ $s }}"></option>@endforeach</datalist>

    {{-- One table --}}
    <div class="modal fade" id="tableModal" tabindex="-1" aria-labelledby="tableModalTitle">
        <div class="modal-dialog modal-dialog-centered">
            <form id="tableForm" class="modal-content border-0 shadow-lg" method="POST">
                @csrf <span id="method_field"></span>
                <div class="modal-header border-0 pb-0 pt-4 px-4">
                    <h5 class="modal-title fw-bold" id="tableModalTitle">Table</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="alert alert-danger py-2 small border-0 rounded-3 d-none" id="tableErrors" role="alert"></div>
                    <div class="row g-3">
                        <div class="col-8">
                            <label class="small fw-bold text-muted text-uppercase mb-1" for="t_name">Number or Name</label>
                            <input type="text" name="name" id="t_name" class="form-control bg-light border-0" maxlength="30" placeholder="e.g. 12 or Window 2" required>
                        </div>
                        <div class="col-4">
                            <label class="small fw-bold text-muted text-uppercase mb-1" for="t_seats">Seats</label>
                            <input type="number" min="1" max="100" name="seats" id="t_seats" class="form-control bg-light border-0" required>
                        </div>
                        <div class="col-12">
                            <label class="small fw-bold text-muted text-uppercase mb-1" for="t_section">Section</label>
                            <input type="text" name="section" id="t_section" list="sectionNames" class="form-control bg-light border-0" maxlength="60" placeholder="e.g. Main Hall" autocomplete="off" required>
                        </div>
                        <div class="col-12">
                            <div class="form-check form-switch">
                                <input type="hidden" name="is_active" value="0">
                                <input class="form-check-input" type="checkbox" name="is_active" value="1" id="t_active">
                                <label class="form-check-label" for="t_active">In use <span class="text-muted small">(switched off: hidden from the Table View, QR code does not work)</span></label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0 px-4 pb-4 pt-0">
                    <button type="submit" id="btnTableSave" class="btn btn-primary w-100"><i class="fas fa-save me-2"></i> Save Table</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Several tables --}}
    <div class="modal fade" id="bulkModal" tabindex="-1" aria-labelledby="bulkModalTitle">
        <div class="modal-dialog modal-dialog-centered">
            <form id="bulkForm" class="modal-content border-0 shadow-lg" method="POST" action="{{ route('tables.bulk', [], false) }}">
                @csrf
                <div class="modal-header border-0 pb-0 pt-4 px-4">
                    <h5 class="modal-title fw-bold" id="bulkModalTitle">Add Several Tables</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="alert alert-danger py-2 small border-0 rounded-3 d-none" id="bulkErrors" role="alert"></div>
                    <div class="row g-3">
                        <div class="col-4">
                            <label class="small fw-bold text-muted text-uppercase mb-1" for="b_prefix">Prefix</label>
                            <input type="text" name="prefix" id="b_prefix" class="form-control bg-light border-0" maxlength="20" placeholder="e.g. T-">
                        </div>
                        <div class="col-4">
                            <label class="small fw-bold text-muted text-uppercase mb-1" for="b_from">From No.</label>
                            <input type="number" min="1" max="9999" name="from" id="b_from" class="form-control bg-light border-0" required>
                        </div>
                        <div class="col-4">
                            <label class="small fw-bold text-muted text-uppercase mb-1" for="b_to">To No.</label>
                            <input type="number" min="1" max="9999" name="to" id="b_to" class="form-control bg-light border-0" required>
                        </div>
                        <div class="col-8">
                            <label class="small fw-bold text-muted text-uppercase mb-1" for="b_section">Section</label>
                            <input type="text" name="section" id="b_section" list="sectionNames" class="form-control bg-light border-0" maxlength="60" autocomplete="off" required>
                        </div>
                        <div class="col-4">
                            <label class="small fw-bold text-muted text-uppercase mb-1" for="b_seats">Seats Each</label>
                            <input type="number" min="1" max="100" name="seats" id="b_seats" value="4" class="form-control bg-light border-0" required>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0 px-4 pb-4 pt-0">
                    <button type="submit" id="btnBulkSave" class="btn btn-primary w-100"><i class="fas fa-plus me-2"></i> Add Tables</button>
                </div>
            </form>
        </div>
    </div>

    {{-- QR code of one table --}}
    <div class="modal fade" id="qrModal" tabindex="-1" aria-labelledby="qrModalTitle">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content border-0 shadow-lg text-center">
                <div class="modal-header border-0 pb-0 pt-4 px-4">
                    <h5 class="modal-title fw-bold" id="qrModalTitle">QR Code</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body px-4">
                    <img id="qrImage" alt="" width="240" height="240" class="rounded-3 bg-white">
                    <a id="qrLink" target="_blank" class="d-block small mt-2 text-break"></a>
                    <div class="d-flex gap-2 mt-3">
                        <a id="qrDownload" class="btn btn-primary flex-fill"><i class="fas fa-download me-1"></i> Download</a>
                        <a id="qrPrint" target="_blank" class="btn btn-light border flex-fill"><i class="fas fa-print me-1"></i> Print</a>
                    </div>
                    <form id="qrRenew" method="POST" class="mt-3 mb-2">
                        @csrf
                        <button type="button" class="btn btn-link btn-sm text-muted" onclick="confirmAction('Make a new QR code?', 'The printed code on this table stops working at once. You have to print the new one.', () => this.closest('form').submit())">Replace with a new code</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection

@section("scripts")
    <script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"></script>
    <script src="{{ asset('js/menu-form.js') }}?v={{ filemtime(public_path('js/menu-form.js')) }}"></script>
    <script>
        const tables = {{ Js::from($forms) }};
        const tablesUrl = @json(route('tables.index', [], false));

        function openTable(id = null) {
            const table = id ? tables[id] : { name: '', section: '', seats: 4, is_active: true };
            $('#tableForm').attr('action', id ? `${tablesUrl}/${id}` : tablesUrl);
            $('#method_field').html(id ? '<input type="hidden" name="_method" value="PUT">' : '');
            $('#tableModalTitle').text(id ? 'Edit ' + table.label : 'New Table');
            $('#tableErrors').addClass('d-none');
            $('#btnTableSave').prop('disabled', false);
            $('#t_name').val(table.name);
            $('#t_section').val(table.section);
            $('#t_seats').val(table.seats);
            $('#t_active').prop('checked', table.is_active);
            bootstrap.Modal.getOrCreateInstance('#tableModal').show();
        }

        function openQr(id) {
            const table = tables[id], image = `${tablesUrl}/${id}/qr`;
            $('#qrModalTitle').text(table.label);
            $('#qrImage').attr({ src: image + '.svg', alt: 'QR code of ' + table.label });
            $('#qrLink').attr('href', table.url).text(table.url);
            $('#qrDownload').attr('href', image + '.png?download=1');
            $('#qrPrint').attr('href', `${tablesUrl}/print?ids=${id}`);
            $('#qrRenew').attr('action', `${tablesUrl}/${id}/new-qr`);
            bootstrap.Modal.getOrCreateInstance('#qrModal').show();
        }

        ajaxForm('#tableForm', '#tableErrors', '#btnTableSave');
        ajaxForm('#bulkForm', '#bulkErrors', '#btnBulkSave');
        // Always the order of the whole page: otherwise the sorted section would move to the front
        const pageOrder = () => [...document.querySelectorAll('#tableList tr[data-id]')].map(row => +row.dataset.id);
        document.querySelectorAll('.table-rows').forEach(rows => sortableList(rows, 'tr', () => postJson(`${tablesUrl}/reorder`, { ids: pageOrder() }).catch(saveFailed)));
    </script>
@endsection
