@php use App\Models\Item; @endphp
<div class="modal fade" id="itemModal" tabindex="-1" aria-labelledby="itemModalTitle">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <form id="itemForm" class="modal-content border-0 shadow-lg" method="POST" enctype="multipart/form-data" action="{{ route('items.store') }}">
            @csrf <span id="method_field"></span>
            <input type="hidden" name="options_submitted" value="1">
            <div class="modal-header border-0 pb-0 pt-4 px-4">
                <h5 class="modal-title fw-bold" id="itemModalTitle">Manage Menu Item</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="alert alert-danger py-2 small border-0 rounded-3 d-none" id="itemErrors" role="alert"></div>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="small fw-bold text-muted text-uppercase mb-1" for="f_name">Item Name</label>
                        <input type="text" name="name" id="f_name" class="form-control bg-light border-0" maxlength="255" required>
                    </div>
                    <div class="col-md-6">
                        <label class="small fw-bold text-muted text-uppercase mb-1" for="f_category_id">Category</label>
                        <select name="category_id" id="f_category_id" class="form-select bg-light border-0" required>
                            @foreach($categories as $c)<option value="{{ $c->id }}">{{ $c->full_name }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-md-12">
                        <label class="small fw-bold text-muted text-uppercase mb-1" for="f_description">Item Description</label>
                        <textarea name="description" id="f_description" class="form-control bg-light border-0" rows="2" placeholder="Brief description of the item..."></textarea>
                    </div>
                    <div class="col-6 col-md-4">
                        <label class="small fw-bold text-muted text-uppercase mb-1" for="f_price">Base Price (&#8377;)</label>
                        <input type="number" step="0.01" min="0" name="price" id="f_price" class="form-control bg-light border-0" required>
                    </div>
                    <div class="col-6 col-md-4">
                        <label class="small fw-bold text-muted text-uppercase mb-1" for="f_mrp">MRP/Full Price (&#8377;)</label>
                        <input type="number" step="0.01" min="0" name="mrp" id="f_mrp" class="form-control bg-light border-0">
                    </div>
                    <div class="col-md-4">
                        <label class="small fw-bold text-muted text-uppercase mb-1" for="f_default_size">Default Size/Variant</label>
                        <input type="text" name="default_size" id="f_default_size" class="form-control bg-light border-0" placeholder="e.g. Regular, 500ml">
                    </div>
                    <div class="col-6 col-md-4">
                        <label class="small fw-bold text-muted text-uppercase mb-1" for="f_stock">Stock Qty</label>
                        <input type="number" name="stock_quantity" id="f_stock" class="form-control bg-light border-0" value="100" required>
                    </div>
                    <div class="col-6 col-md-4">
                        <label class="small fw-bold text-muted text-uppercase mb-1" for="f_limit">Low Alert Limit</label>
                        <input type="number" name="low_stock_limit" id="f_limit" class="form-control bg-light border-0" value="10" required>
                    </div>
                    <div class="col-md-4">
                        <span class="small fw-bold text-muted text-uppercase mb-1 d-block">Status</span>
                        <div class="form-check form-switch pt-1">
                            <input type="hidden" name="is_available" value="0">
                            <input class="form-check-input" type="checkbox" role="switch" name="is_available" id="f_is_available" value="1" checked>
                            <label class="form-check-label" for="f_is_available">Available for sale</label>
                        </div>
                    </div>

                    <div class="col-12">
                        <span class="small fw-bold text-muted text-uppercase mb-1 d-block">Food Type</span>
                        <div class="d-flex flex-wrap gap-2">
                            @foreach(Item::FOOD_TYPES as $key => $label)
                                <input type="radio" class="btn-check" name="food_type" id="f_food_{{ $key }}" value="{{ $key }}" @checked($key === 'veg')>
                                <label class="btn btn-sm btn-outline-secondary rounded-pill px-3" for="f_food_{{ $key }}"><x-food-mark :type="$key" class="me-1" />{{ $label }}</label>
                            @endforeach
                            <input type="radio" class="btn-check" name="food_type" id="f_food_none" value="">
                            <label class="btn btn-sm btn-outline-secondary rounded-pill px-3" for="f_food_none">No mark</label>
                        </div>
                    </div>
                    <div class="col-12">
                        <span class="small fw-bold text-muted text-uppercase mb-1 d-block">Tags</span>
                        <div class="d-flex flex-wrap gap-2">
                            @foreach(Item::TAGS as $key => $label)
                                <input type="checkbox" class="btn-check" name="tags[]" id="f_tag_{{ $key }}" value="{{ $key }}">
                                <label class="btn btn-sm btn-outline-secondary rounded-pill px-3" for="f_tag_{{ $key }}">{{ $label }}</label>
                            @endforeach
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="small fw-bold text-muted text-uppercase mb-1" for="f_station">Prepared At</label>
                        <select name="station" id="f_station" class="form-select bg-light border-0">
                            @foreach(Item::STATIONS as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="small fw-bold text-muted text-uppercase mb-1" for="f_prep">Prep Time (min)</label>
                        <input type="number" min="0" max="600" name="prep_minutes" id="f_prep" class="form-control bg-light border-0" placeholder="e.g. 15">
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="small fw-bold text-muted text-uppercase mb-1" for="f_from">Served From</label>
                        <input type="time" name="available_from" id="f_from" class="form-control bg-light border-0">
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="small fw-bold text-muted text-uppercase mb-1" for="f_until">Served Until</label>
                        <input type="time" name="available_until" id="f_until" class="form-control bg-light border-0">
                    </div>
                    <div class="col-12 mt-1"><small class="text-muted fs-2xs">Leave the times empty to serve all day. Outside these hours the item is hidden online; the POS can still sell it.</small></div>

                    <div class="col-md-8">
                        <span class="small fw-bold text-muted text-uppercase mb-1 d-block">Happy Hour</span>
                        <div class="form-check form-switch pt-1">
                            <input type="hidden" name="happy_hour" value="0">
                            <input class="form-check-input" type="checkbox" role="switch" name="happy_hour" id="f_happy_hour" value="1">
                            <label class="form-check-label" for="f_happy_hour">Give the happy hour discount on this item</label>
                        </div>
                        <small class="text-muted fs-2xs">Lowers the price of the item and its sizes while a happy hour runs. Add-ons keep their price. Set the times under Bar Console → Happy Hours.</small>
                    </div>
                    <div class="col-md-4">
                        <label class="small fw-bold text-muted text-uppercase mb-1" for="f_gst">GST % of this item</label>
                        <input type="number" step="0.01" min="0" max="40" name="gst_rate" id="f_gst" class="form-control bg-light border-0" placeholder="Store rate">
                        <small class="text-muted fs-2xs">Empty: the rate from Store Settings. 0: no GST.</small>
                    </div>

                    <div class="col-md-12">
                        <label class="small fw-bold text-muted text-uppercase mb-1" for="f_image">Item Image</label>
                        <div class="d-flex align-items-center bg-light p-2 rounded-3">
                            <div id="image_preview" class="me-3 rounded overflow-hidden d-none" style="width: 60px; height: 60px; min-width: 60px;">
                                <img src="" id="img_preview_tag" class="w-100 h-100 object-fit-cover" alt="">
                            </div>
                            <input type="file" name="image" id="f_image" class="form-control bg-transparent border-0" accept="image/*" onchange="checkImageSize(this)">
                        </div>
                        <div id="image-size-error" class="text-danger fw-bold mt-1 d-none fs-xs"><i class="fas fa-exclamation-circle me-1"></i> File is too large! Maximum allowed is 2MB.</div>
                        <small class="text-muted fs-2xs">Best size: 500x500px square (1:1 ratio). Max 2MB. PNG/JPG/WebP. Leave empty to keep existing.</small>
                    </div>

                    @foreach(['variants' => ['Sizes / Variants', 'v-container', 'btn-primary'], 'extras' => ['Extra Toppings', 'e-container', 'btn-success']] as $type => [$title, $container, $button])
                        <div class="col-md-6">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="small fw-bold text-muted text-uppercase">{{ $title }}</span>
                                <button type="button" class="btn btn-sm {{ $button }} py-0 px-2" onclick="addRow('{{ $container }}', '{{ $type }}')" aria-label="Add a row to {{ $title }}">+</button>
                            </div>
                            <div id="{{ $container }}"></div>
                        </div>
                    @endforeach
                    <div class="col-12 mt-1"><small class="text-muted fs-2xs"><b>Size price:</b> write the full price of the size, not the extra amount (Regular ₹100, Large <b>₹150</b>). Extra toppings are added on top. Drag rows to sort them. Untick a row when it is sold out.</small></div>

                    <div class="col-12">
                        <span class="small fw-bold text-muted text-uppercase mb-1 d-block">Add-on Groups</span>
                        <div class="d-flex flex-wrap gap-2">
                            @forelse($modifierGroups as $group)
                                <input type="checkbox" class="btn-check" name="modifier_group_ids[]" id="f_group_{{ $group->id }}" value="{{ $group->id }}">
                                <label class="btn btn-sm btn-outline-secondary rounded-pill px-3" for="f_group_{{ $group->id }}">{{ $group->name }} <span class="fw-normal">({{ $group->rule_text }})</span></label>
                            @empty
                                <small class="text-muted">None yet. <a href="{{ route('modifier-groups.index') }}">Create add-on groups</a> such as "Milk: choose 1" and use them on many items.</small>
                            @endforelse
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0 px-4">
                <button type="submit" id="btnItemSave" class="btn btn-primary w-100 py-3 rounded-pill fw-bold"><i class="fas fa-save me-2"></i> Save Product Settings</button>
            </div>
        </form>
    </div>
</div>
