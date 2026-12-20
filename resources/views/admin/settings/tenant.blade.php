@extends("layouts.admin")

@section("styles")
    <style>
        @include('partials.item-art-css')

        .look-card { --brand: #D4145A; --brand-600: #B30F4B; --brand-50: #FDEEF3; --brand-rgb: 212, 20, 90; display: block; cursor: pointer; border: 2px solid var(--bs-border-color); border-radius: 16px; padding: 8px; height: 100%; transition: border-color .15s; }
        .look-card:hover { border-color: rgba(var(--brand-rgb), .4); }
        .btn-check:checked + .look-card { border-color: var(--brand); }
        .btn-check:focus-visible + .look-card { outline: 3px solid rgba(var(--brand-rgb), .4); outline-offset: 2px; }
        .look-art { display: flex; align-items: center; justify-content: center; position: relative; aspect-ratio: 4 / 3; border-radius: 10px; overflow: hidden; background: var(--brand-50); }
        .look-art .item-loader { opacity: 1; }
        .look-art[data-art="random"] svg { position: static; width: 33.33%; height: auto; padding: 2px; }
        .look-name { display: block; text-align: center; font-weight: 600; font-size: var(--fs-sm); padding: 8px 4px 2px; }
        .look-name i { display: none; color: var(--brand); }
        .btn-check:checked + .look-card .look-name i { display: inline; }
    </style>
@endsection

@section("content")
    <div class="container-fluid py-4">
        <div class="row align-items-center mb-4">
            <div class="col">
                <h2 class="fw-800 text-dark mb-1">Store / Tenant Settings</h2>
                <p class="text-muted mb-0">Configure your brand identity and branch information</p>
            </div>
        </div>

        <div class="card shadow-sm border-0 rounded-4">
            <div class="card-body p-4 p-md-5">
                <form action="{{ route('settings.update') }}" method="POST" enctype="multipart/form-data">
                    @csrf

                    <h5 class="fw-bold mb-4 text-primary border-bottom pb-2"><i class="fas fa-image me-2"></i> Brand
                        Identity</h5>

                    <div class="row mb-5">
                        <div class="col-md-3 text-center mb-3 mb-md-0">
                            <div class="mb-2">
                                @if($tenant->logo)
                                    <img src="{{ asset($tenant->logo) }}" id="logo-preview" alt="Current Logo"
                                        class="img-thumbnail rounded-3 shadow-sm bg-white"
                                        style="width: 120px; height: 120px; object-fit: contain;">
                                @else
                                    <img src="" id="logo-preview" alt="Logo Preview"
                                        class="img-thumbnail rounded-3 shadow-sm bg-white d-none"
                                        style="width: 120px; height: 120px; object-fit: contain;">
                                    <div id="logo-placeholder"
                                        class="bg-light rounded-3 d-flex align-items-center justify-content-center text-muted mx-auto shadow-sm border"
                                        style="width: 120px; height: 120px;">
                                        <i class="fas fa-store fa-3x"></i>
                                    </div>
                                @endif
                            </div>
                            <label for="logo" class="btn btn-outline-primary btn-sm rounded-pill mt-2 w-100">
                                <i class="fas fa-upload me-1"></i> Upload New Logo
                            </label>
                            <input type="file" id="logo" name="logo" class="d-none" accept="image/*">
                            <small class="text-muted d-block mt-2 fs-xs">Recommended: 512x512px Square.
                                Max: 2MB (PNG/JPG)</small>
                        </div>
                        <div class="col-md-9">
                            <div class="mb-3">
                                <label class="form-label small fw-bold text-muted">BRANCH / STORE NAME</label>
                                <input type="text" name="name"
                                    class="form-control form-control-lg bg-light border-0 rounded-3"
                                    value="{{ old('name', $tenant->name) }}" placeholder="e.g. Fast Food Hub - Downtown">
                            </div>
                            <div class="mb-3">
                                <label class="form-label small fw-bold text-muted">TAGLINE / SLOGAN</label>
                                <input type="text" name="tagline" class="form-control bg-light border-0 rounded-3"
                                    value="{{ old('tagline', $tenant->tagline) }}"
                                    placeholder="e.g. Fresh • Fast • Delicious">
                            </div>
                            <div class="mb-3">
                                <label class="form-label small fw-bold text-muted">GST NUMBER</label>
                                <input type="text" name="gst_number" class="form-control bg-light border-0 rounded-3"
                                    value="{{ old('gst_number', $tenant->gst_number) }}" placeholder="Optional GSTIN">
                            </div>
                        </div>
                    </div>

                    <h5 class="fw-bold mb-4 text-primary border-bottom pb-2"><i class="fas fa-map-marker-alt me-2"></i>
                        Contact & Location</h5>

                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label small fw-bold text-muted">STREET ADDRESS</label>
                            <textarea name="address" rows="2" class="form-control bg-light border-0 rounded-3"
                                placeholder="Full address of the branch">{{ old('address', $tenant->address) }}</textarea>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-muted">CITY</label>
                            <input type="text" name="city" class="form-control bg-light border-0 rounded-3"
                                value="{{ old('city', $tenant->city) }}">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-muted">STATE</label>
                            <select name="state" class="form-select bg-light border-0 rounded-3">
                                <option value="">Select State</option>
                                @php $states = ["Andhra Pradesh","Arunachal Pradesh","Assam","Bihar","Chhattisgarh","Goa","Gujarat","Haryana","Himachal Pradesh","Jharkhand","Karnataka","Kerala","Madhya Pradesh","Maharashtra","Manipur","Meghalaya","Mizoram","Nagaland","Odisha","Punjab","Rajasthan","Sikkim","Tamil Nadu","Telangana","Tripura","Uttar Pradesh","Uttarakhand","West Bengal","Delhi"]; @endphp
                                @foreach($states as $s)
                                    <option value="{{ $s }}" {{ old('state', $tenant->state) == $s ? 'selected' : '' }}>{{ $s }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-muted">PINCODE / ZIP</label>
                            <input type="text" name="pincode" class="form-control bg-light border-0 rounded-3"
                                value="{{ old('pincode', $tenant->pincode) }}">
                        </div>
                        <div class="col-md-6 mt-4">
                            <label class="form-label small fw-bold text-muted">TELEPHONE NUMBER</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light border-0"><i
                                        class="fas fa-phone-alt text-muted"></i></span>
                                <input type="text" name="phone" class="form-control bg-light border-0 rounded-end-3"
                                    value="{{ old('phone', $tenant->phone) }}" placeholder="Store contact number">
                            </div>
                        </div>
                        <div class="col-md-6 mt-4">
                            <label class="form-label small fw-bold text-muted">WHATSAPP NUMBER (For Customer Support)</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light border-0 text-success"><i
                                        class="fab fa-whatsapp"></i></span>
                                <input type="text" name="whatsapp_number" class="form-control bg-light border-0 rounded-end-3"
                                    value="{{ old('whatsapp_number', $tenant->whatsapp_number) }}" placeholder="e.g. 919876543210">
                            </div>
                            <small class="text-muted d-block mt-1 fs-xs">Include country code WITHOUT + (e.g., 91 for India).</small>
                        </div>
                        <div class="col-md-6 mt-4">
                            <label class="form-label small fw-bold text-muted">UPI ID / VPA (For Payments)</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light border-0"><i
                                        class="fas fa-qrcode text-muted"></i></span>
                                <input type="text" name="upi_id" class="form-control bg-light border-0 rounded-end-3"
                                    value="{{ old('upi_id', $tenant->upi_id) }}" placeholder="e.g. yourname@ybl" readonly
                                    disabled>
                            </div>
                            <small class="text-danger d-block mt-1 fs-xs">UPI ID must be requested from
                                super-admin.</small>
                        </div>
                    </div>

                    <h5 class="fw-bold mb-4 text-primary border-bottom pb-2 mt-5"><i class="fas fa-toggle-on me-2"></i>
                        Ordering & Delivery Options</h5>
                    <p class="text-muted small mb-4">Enable or disable ordering options for your customers. These settings
                        will reflect on the home page.</p>

                    <div class="row g-4">
                        <div class="col-md-4">
                            <div class="p-3 border rounded-3 bg-light shadow-sm">
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input" type="checkbox" role="switch" id="dine_in_enabled"
                                        name="dine_in_enabled" value="1" {{ $tenant->dine_in_enabled ? 'checked' : '' }}>
                                    <label class="form-check-label fw-bold" for="dine_in_enabled">
                                        <i class="fas fa-chair text-primary me-2"></i> Dine-In
                                    </label>
                                </div>
                                <small class="text-muted d-block mt-2">Allow customers to place orders for in-store
                                    dining.</small>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="p-3 border rounded-3 bg-light shadow-sm">
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input" type="checkbox" role="switch" id="takeaway_enabled"
                                        name="takeaway_enabled" value="1" {{ $tenant->takeaway_enabled ? 'checked' : '' }}>
                                    <label class="form-check-label fw-bold" for="takeaway_enabled">
                                        <i class="fas fa-shopping-bag text-warning me-2"></i> Takeaway
                                    </label>
                                </div>
                                <small class="text-muted d-block mt-2">Allow customers to pick up their orders from the
                                    store.</small>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="p-3 border rounded-3 bg-light shadow-sm">
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input" type="checkbox" role="switch" id="home_delivery_enabled"
                                        name="home_delivery_enabled" value="1" {{ $tenant->home_delivery_enabled ? 'checked' : '' }}>
                                    <label class="form-check-label fw-bold" for="home_delivery_enabled">
                                        <i class="fas fa-motorcycle text-danger me-2"></i> Home Delivery
                                    </label>
                                </div>
                                <small class="text-muted d-block mt-2">Allow customers to request delivery to their
                                    address.</small>
                            </div>
                        </div>
                    </div>

                    <h5 class="fw-bold mb-4 text-primary border-bottom pb-2 mt-5"><i class="fas fa-credit-card me-2"></i>
                        Payment Methods</h5>
                    <p class="text-muted small mb-4">Select which payment methods you want to accept from your customers.
                    </p>

                    <div class="row g-4">
                        <div class="col-md-6">
                            <div class="p-3 border rounded-3 bg-light shadow-sm">
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input" type="checkbox" role="switch" id="cash_enabled"
                                        name="cash_enabled" value="1" {{ $tenant->cash_enabled ? 'checked' : '' }}>
                                    <label class="form-check-label fw-bold" for="cash_enabled">
                                        <i class="fas fa-money-bill-wave text-success me-2"></i> Cash on Delivery / Counter
                                    </label>
                                </div>
                                <small class="text-muted d-block mt-2">Allow customers to pay with cash at the time of
                                    delivery or pickup.</small>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="p-3 border rounded-3 bg-light shadow-sm">
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input" type="checkbox" role="switch" id="online_enabled"
                                        name="online_enabled" value="1" {{ $tenant->online_enabled ? 'checked' : '' }}>
                                    <label class="form-check-label fw-bold" for="online_enabled">
                                        <i class="fas fa-mobile-alt text-primary me-2"></i> Online Payment (UPI/Gateway)
                                    </label>
                                </div>
                                <small class="text-muted d-block mt-2">Allow customers to pay online via UPI or integrated
                                    gateways.</small>
                            </div>
                        </div>
                    </div>

                    <h5 class="fw-bold mb-4 text-primary border-bottom pb-2 mt-5" id="gst"><i class="fas fa-percent me-2"></i>
                        GST on Bills</h5>
                    @php $gstMode = old('gst_mode', $tenant->gst_mode ?: 'none'); @endphp
                    <div class="row g-4">
                        <fieldset class="col-md-7">
                            <legend class="form-label small fw-bold text-muted">HOW GST IS CHARGED</legend>
                            @foreach([
                                'none' => 'The bill shows no GST.',
                                'added' => 'Menu price ₹100, customer pays ₹105 (with 5%).',
                                'included' => 'Menu price ₹100, customer pays ₹100. The bill shows the GST inside it (₹4.76 with 5%).',
                            ] as $mode => $example)
                                <div class="form-check mb-2">
                                    <input class="form-check-input" type="radio" name="gst_mode" id="gst_{{ $mode }}" value="{{ $mode }}" @checked($gstMode === $mode)>
                                    <label class="form-check-label" for="gst_{{ $mode }}"><span class="fw-bold">{{ \App\Services\Orders\Gst::MODES[$mode] }}</span><br><span class="small text-muted">{{ $example }}</span></label>
                                </div>
                            @endforeach
                            @error('gst_mode')<small class="text-danger">{{ $message }}</small>@enderror
                        </fieldset>
                        <div class="col-md-5">
                            <label class="form-label small fw-bold text-muted" for="gst_rate">GST RATE (%)</label>
                            <input type="number" step="0.01" min="0" max="40" name="gst_rate" id="gst_rate" class="form-control bg-light border-0 rounded-3" value="{{ old('gst_rate', (float) ($tenant->gst_rate ?? 5)) }}">
                            <small class="text-muted d-block mt-1">For all items. An item with another rate, or without GST such as alcohol, gets its own under Catalog → Items.</small>
                            <small class="text-muted d-block mt-1">Needs your GST number (at the top of this page). Orders already placed do not change.</small>
                            @error('gst_rate')<small class="text-danger">{{ $message }}</small>@enderror
                            @error('gst_number')<small class="text-danger d-block fw-bold mt-1">{{ $message }}</small>@enderror
                        </div>
                    </div>

                    <h5 class="fw-bold mb-4 text-primary border-bottom pb-2 mt-5"><i class="fas fa-palette me-2"></i>
                        Home Page Look</h5>
                    <p class="text-muted small mb-4">Choose what customers see on your menu items. With Random, items get a mix of all three.</p>

                    @foreach([
                        ['item_loader', 'WHILE A PHOTO IS LOADING', \App\Models\Tenant::ITEM_LOADERS, 'item-loaders'],
                        ['item_placeholder', 'WHEN AN ITEM HAS NO PHOTO', \App\Models\Tenant::ITEM_PLACEHOLDERS, 'item-placeholders'],
                    ] as [$field, $title, $choices, $template])
                        @php $chosen = old($field, $tenant->$field ?: 'random'); @endphp
                        <fieldset class="mb-4">
                            <legend class="form-label small fw-bold text-muted">{{ $title }}</legend>
                            <div class="row g-3">
                                @foreach(['random' => 'Random'] + $choices as $key => $label)
                                    <div class="col-6 col-lg-3">
                                        <input type="radio" class="btn-check" name="{{ $field }}" id="{{ $field }}_{{ $key }}" value="{{ $key }}" {{ $chosen === $key ? 'checked' : '' }}>
                                        <label class="look-card" for="{{ $field }}_{{ $key }}">
                                            <span class="look-art" data-template="{{ $template }}" data-art="{{ $key }}"></span>
                                            <span class="look-name"><i class="fas fa-check-circle me-1"></i>{{ $label }}</span>
                                        </label>
                                    </div>
                                @endforeach
                            </div>
                            @error($field)<small class="text-danger">{{ $message }}</small>@enderror
                        </fieldset>
                    @endforeach

                    <h5 class="fw-bold mb-4 text-primary border-bottom pb-2 mt-5"><i class="fas fa-ticket-alt me-2"></i>
                        Token Management</h5>
                    <p class="text-muted small mb-4">Configure how token numbers are assigned to new orders.</p>

                    <div class="row g-4">
                        <div class="col-md-6">
                            <div class="p-3 border rounded-3 bg-light shadow-sm">
                                <label class="form-label small fw-bold text-muted">STARTING TOKEN NUMBER</label>
                                <input type="number" name="starting_token" class="form-control bg-white border rounded-3"
                                    value="{{ old('starting_token', $tenant->starting_token) }}" min="1" placeholder="e.g. 100">
                                <small class="text-muted d-block mt-2">New tokens will start from this number. Completed/Cancelled tokens are reused automatically.</small>
                            </div>
                        </div>
                    </div>

                    <h5 class="fw-bold mb-4 text-primary border-bottom pb-2 mt-5"><i class="fas fa-th-large me-2"></i>
                        Floor Plans Configuration</h5>
                    <p class="text-muted small mb-4">Define physical table sections and the range of table numbers for each layout.</p>

                    <div class="row g-4">
                        <div class="col-md-12">
                            <div class="p-4 border rounded-3 bg-light shadow-sm">
                                <div id="floorPlansContainer">
                                    @php
                                        $defaultPlans = [
                                            ['name' => 'Main Hall (A/C)', 'start' => 1, 'end' => 15],
                                            ['name' => 'Outdoor (Non A/C)', 'start' => 16, 'end' => 25],
                                            ['name' => 'Bar', 'start' => 26, 'end' => 30]
                                        ];
                                        $plans = is_array($tenant->floor_plans) ? $tenant->floor_plans : (json_decode($tenant->floor_plans, true) ?: $defaultPlans);
                                    @endphp
                                    @foreach($plans as $i => $plan)
                                        @if(isset($plan['is_deleted']) && $plan['is_deleted'])
                                            @continue
                                        @endif
                                        <div class="row g-2 mb-3 floor-plan-row align-items-center">
                                            <div class="col-md-6">
                                                <label class="small text-muted fw-bold mb-1">Section Name</label>
                                                <input type="text" name="floor_plans[{{$i}}][name]" class="form-control bg-light fw-bold text-muted" placeholder="e.g. Main Hall" value="{{ $plan['name'] ?? '' }}" readonly required>
                                            </div>
                                            <div class="col-md-3">
                                                <label class="small text-muted fw-bold mb-1">Start Table No.</label>
                                                <input type="number" name="floor_plans[{{$i}}][start]" class="form-control bg-white" placeholder="Start" value="{{ $plan['start'] ?? '' }}" required>
                                            </div>
                                            <div class="col-md-3">
                                                <label class="small text-muted fw-bold mb-1">End Table No.</label>
                                                <input type="number" name="floor_plans[{{$i}}][end]" class="form-control bg-white" placeholder="End" value="{{ $plan['end'] ?? '' }}" required>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                                <div class="small text-danger mt-2"><i class="fas fa-info-circle me-1"></i> Note: Section names are configured by the Super Admin. You can only adjust the table ranges.</div>
                                @can('tables.manage')
                                    @menu('tables')<div class="small text-muted mt-2">Table names, seats, single tables and QR codes: <a href="{{ route('tables.manage') }}">Tables &amp; QR Codes</a>.</div>@endmenu
                                @endcan
                            </div>
                        </div>
                    </div>

                    <div class="mt-5 text-end border-top pt-4">
                        <button type="submit" class="btn btn-primary btn-lg rounded-pill shadow-sm px-5 fw-bold">
                            <i class="fas fa-save me-2"></i> Save Settings
                        </button>
                    </div>
            </div>
        </div>
        </form>
    </div>
    </div>
    </div>
@endsection

@section("scripts")
    @include('partials.item-art')
    <script>
        // Draw the home page pictures in their choice cards; Random shows all of them
        document.querySelectorAll('.look-art').forEach(box => {
            for (const art of document.getElementById(box.dataset.template).content.children) {
                if (box.dataset.art !== 'random' && box.dataset.art !== art.dataset.art) continue;
                const copy = art.cloneNode(true);
                copy.classList.add('run');
                box.append(copy);
            }
        });

        document.getElementById('logo').addEventListener('change', function (e) {
            if (e.target.files && e.target.files[0]) {
                let reader = new FileReader();
                reader.onload = function (e) {
                    let preview = document.getElementById('logo-preview');
                    preview.src = e.target.result;
                    preview.classList.remove('d-none');

                    let placeholder = document.getElementById('logo-placeholder');
                    if (placeholder) placeholder.style.display = 'none';
                }
                reader.readAsDataURL(e.target.files[0]);
            }
        });

    </script>
@endsection