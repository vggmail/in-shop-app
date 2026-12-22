/* Menu Master (admin item list): filters, sold-out switch, sorting and the item form.
   Uses menu-form.js.
   Needs window.MenuItems = { url, items } from the page. */
(function () {
    const { url: itemsUrl, items: menuItems } = window.MenuItems;

    /* ---------- View and filters ---------- */
    const nodes = [...document.querySelectorAll('.item-node')].map(el => ({ el, data: JSON.parse(el.dataset.item) }));

    window.setViewMode = function (mode) {
        localStorage.setItem('menu_view_mode', mode);
        const list = mode === 'list';
        $('#listView').toggleClass('d-none', !list || !nodes.length);
        $('#gridView').toggleClass('d-none', list);
        $('#btnList').toggleClass('btn-primary', list).toggleClass('btn-light', !list);
        $('#btnGrid').toggleClass('btn-primary', !list).toggleClass('btn-light', list);
    };

    const filterInputs = ['itemSearch', 'filterCategory', 'filterStatus', 'filterFood'];

    function matchesStatus(data, status) {
        switch (status) {
            case 'available': return data.available && data.stock !== 'out';
            case 'soldout': return !data.available;
            case 'low': return data.stock === 'low';
            case 'out': return data.stock === 'out';
            default: return true;
        }
    }

    function applyFilters() {
        const words = $('#itemSearch').val().toLowerCase().trim().split(/\s+/).filter(Boolean);
        const category = $('#filterCategory').val(), status = $('#filterStatus').val(), food = $('#filterFood').val();
        let shown = 0;

        nodes.forEach(({ el, data }) => {
            const ok = words.every(w => data.search.includes(w))
                && (!category || data.cats.includes(',' + category + ','))
                && (!food || data.food === food)
                && matchesStatus(data, status);
            el.classList.toggle('d-none', !ok);
            if (ok && el.tagName === 'TR') shown++;
            if (!ok) $(el).find('.item-select').prop('checked', false); // never act on rows that are not visible
        });
        $('#filterCount').text(shown + '/' + (nodes.length / 2));
        $('#noMatch').toggleClass('d-none', shown > 0 || !nodes.length);
        sessionStorage.setItem('menu_filters', JSON.stringify(filterInputs.map(id => $('#' + id).val())));
        updateSelection();
    }

    /* ---------- Available / sold out ---------- */
    function showAvailability(id, on) {
        nodes.filter(n => n.data.id === id).forEach(({ el, data }) => {
            data.available = on ? 1 : 0;
            $(el).find('.availability-switch').prop('checked', on);
            $(el).find('.availability-label').text(on ? 'Available' : 'Sold out')
                .toggleClass('text-success', on).toggleClass('text-danger', !on);
        });
        menuItems[id].is_available = on;
    }

    $(document).on('change', '.availability-switch', async function () {
        const id = +this.value, on = this.checked;
        showAvailability(id, on);
        try {
            await postJson(`${itemsUrl}/${id}/availability`, { is_available: on });
        } catch (e) {
            showAvailability(id, !on);
            saveFailed();
        }
    });

    /* ---------- Selection ---------- */
    const selectedIds = () => $('.item-select:checked').map((_, el) => +el.value).get();

    function updateSelection() {
        const count = selectedIds().length, visible = $('#itemRows tr:not(.d-none)').length;
        $('#bulkCount').text(count);
        $('#bulkBar').toggleClass('d-none', !count).toggleClass('d-flex', count > 0);
        $('#selectAll').prop({ checked: count > 0 && count === visible, indeterminate: count > 0 && count < visible });
    }

    window.clearSelection = function () {
        $('.item-select').prop('checked', false);
        updateSelection();
    };

    $(document).on('change', '.item-select', updateSelection);
    $('#selectAll').on('change', function () {
        $('#itemRows tr:not(.d-none) .item-select').prop('checked', this.checked);
        updateSelection();
    });

    window.bulkAvailability = async function (action) {
        const ids = selectedIds();
        try {
            await postJson(`${itemsUrl}/bulk`, { action, ids });
            ids.forEach(id => showAvailability(id, action === 'enable'));
            clearSelection();
            applyFilters();
        } catch (e) {
            saveFailed();
        }
    };

    /* ---------- Sorting ---------- */
    sortableList(document.getElementById('itemRows'), 'tr', async ids => {
        const cards = new Map(nodes.filter(n => n.el.tagName !== 'TR').map(n => [n.data.id, n.el]));
        ids.forEach(id => document.getElementById('gridView').append(cards.get(id)));
        try {
            await postJson(`${itemsUrl}/reorder`, { ids });
        } catch (e) {
            saveFailed();
        }
    });

    /* ---------- Item form ---------- */
    sortableRows('v-container', 'e-container');
    ajaxForm('#itemForm', '#itemErrors', '#btnItemSave');

    function openForm(title, action, method) {
        $('#itemForm')[0].reset();
        $('#itemForm').attr('action', action);
        $('#method_field').html(method ? `<input type="hidden" name="_method" value="${method}">` : '');
        $('#itemModalTitle').text(title);
        $('#v-container, #e-container').empty();
        $('#itemErrors, #image-size-error, #image_preview').addClass('d-none');
        $('#btnItemSave').prop('disabled', false);
        bootstrap.Modal.getOrCreateInstance('#itemModal').show();
    }

    window.openAddItem = function () {
        openForm('Create New Menu Item', itemsUrl);
        if ($('#filterCategory').val()) $('#f_category_id').val($('#filterCategory').val());
    };

    const fields = {
        f_name: 'name', f_description: 'description', f_default_size: 'default_size', f_category_id: 'category_id',
        f_price: 'price', f_mrp: 'mrp', f_stock: 'stock_quantity', f_limit: 'low_stock_limit',
        f_gst: 'gst_rate', f_station: 'station', f_prep: 'prep_minutes', f_from: 'available_from', f_until: 'available_until'
    };

    window.editItem = function (id) {
        const item = menuItems[id];
        openForm('Edit Item Details', `${itemsUrl}/${id}`, 'PUT');
        for (const [input, key] of Object.entries(fields)) $('#' + input).val(item[key] ?? '');
        $('#f_is_available').prop('checked', item.is_available);
        $('#f_happy_hour').prop('checked', item.happy_hour);
        $('#f_food_' + (item.food_type || 'none')).prop('checked', true);
        item.tags.forEach(tag => $('#f_tag_' + tag).prop('checked', true));
        item.modifier_group_ids.forEach(group => $('#f_group_' + group).prop('checked', true));
        if (item.image) {
            $('#img_preview_tag').attr('src', item.image);
            $('#image_preview').removeClass('d-none');
        }
        item.variants.forEach(v => addRow('v-container', 'variants', v));
        item.extras.forEach(e => addRow('e-container', 'extras', e));
    };

    window.checkImageSize = function (input) {
        const file = input.files[0];
        const tooLarge = !!file && file.size > 2 * 1024 * 1024;
        $('#image-size-error').toggleClass('d-none', !tooLarge);
        $('#btnItemSave').prop('disabled', tooLarge);
        if (!file || tooLarge) return;
        const reader = new FileReader();
        reader.onload = e => {
            $('#img_preview_tag').attr('src', e.target.result);
            $('#image_preview').removeClass('d-none');
        };
        reader.readAsDataURL(file);
    };

    /* ---------- Start ---------- */
    setViewMode(localStorage.getItem('menu_view_mode') || 'list');
    try {
        JSON.parse(sessionStorage.getItem('menu_filters') || '[]').forEach((value, i) => $('#' + filterInputs[i]).val(value));
    } catch (e) { /* unreadable value: start without filters */ }
    filterInputs.forEach(id => {
        const input = $('#' + id);
        if (input.val() === null) input.val(''); // e.g. a category that was deleted
        input.on('input change', applyFilters);
    });
    applyFilters();
})();
