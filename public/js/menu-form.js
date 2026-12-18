/* Shared by the menu forms in the admin panel (items, add-on groups). */

/* A row of sizes / extras / options, sent as type[n][...].
   The server keeps the order in which the rows are on screen. */
window.addRow = (function () {
    let rowIndex = 0;

    return function (containerId, type, option = {}) {
        const n = `${type}[${rowIndex++}]`;
        const row = $(`
            <div class="input-group input-group-sm mb-2">
                <span class="input-group-text option-handle" style="cursor: grab;"><i class="fas fa-grip-vertical small text-muted"></i></span>
                <input type="hidden" name="${n}[id]">
                <input type="text" name="${n}[name]" class="form-control" placeholder="Name" maxlength="255" aria-label="Name">
                <input type="number" step="0.01" min="0" name="${n}[price]" class="form-control" placeholder="&#8377; Price" aria-label="Price" style="max-width: 100px;">
                <span class="input-group-text">
                    <input type="hidden" name="${n}[is_available]" value="0">
                    <input type="checkbox" class="form-check-input mt-0" name="${n}[is_available]" value="1" title="Available" aria-label="Available">
                </span>
                <button class="btn btn-outline-danger" type="button" aria-label="Remove"><i class="fas fa-times small"></i></button>
            </div>`).appendTo('#' + containerId);
        // Set as values, so quotes in a name cannot break the form
        row.find('[name$="[id]"]').val(option.id ?? '');
        row.find('[name$="[name]"]').val(option.name ?? '');
        row.find('[name$="[price]"]').val(option.price ?? '');
        row.find(':checkbox').prop('checked', option.is_available ?? true);
        row.find('button').on('click', () => row.remove());
    };
})();

window.sortableRows = function (...containerIds) {
    if (!window.Sortable) return;
    containerIds.forEach(id => Sortable.create(document.getElementById(id), { handle: '.option-handle', animation: 150 }));
};

/* Saves a form in the background: after a mistake it stays open as it was filled in. */
window.ajaxForm = function (form, errorBox, button) {
    $(form).on('submit', async function (e) {
        e.preventDefault();
        $(button).prop('disabled', true);
        const showErrors = messages => {
            $(errorBox).empty().append(messages.map(m => $('<div>').text(m))).removeClass('d-none');
            $(errorBox)[0].scrollIntoView({ block: 'center' });
            $(button).prop('disabled', false);
        };
        try {
            const response = await fetch(this.action, { method: 'POST', body: new FormData(this), headers: { 'Accept': 'application/json' } });
            if (response.ok) return location.reload();
            const body = await response.json().catch(() => ({}));
            showErrors(response.status === 422 && body.errors
                ? [...new Set(Object.values(body.errors).flat())]
                : ['Could not save (error ' + response.status + '). Please reload the page and try again.']);
        } catch (error) {
            showErrors(['No connection to the server. Nothing was saved.']);
        }
    });
};

window.postJson = async function (url, body) {
    const response = await fetch(url, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json', 'Accept': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
        },
        body: JSON.stringify(body)
    });
    if (!response.ok) throw new Error('HTTP ' + response.status);
    return response.json();
};

window.saveFailed = function () {
    showAlert('error', 'Not saved', 'Please check your connection, reload the page and try again.');
};

/* Sort a list by dragging its .drag-handle, or with the arrow keys on it.
   Calls save() with the ids (data-id) in their new order. */
window.sortableList = function (container, itemSelector, save) {
    const saveNow = () => save([...container.querySelectorAll(itemSelector)].map(el => +el.dataset.id));
    if (window.Sortable) {
        Sortable.create(container, { handle: '.drag-handle', draggable: itemSelector, animation: 150, onEnd: e => { if (e.oldIndex !== e.newIndex) saveNow(); } });
    }
    let timer;
    $(container).on('keydown', '.drag-handle', function (e) {
        const back = ['ArrowUp', 'ArrowLeft'].includes(e.key);
        if (!back && !['ArrowDown', 'ArrowRight'].includes(e.key)) return;
        e.preventDefault();
        const item = $(this).closest(itemSelector), shown = itemSelector + ':not(.d-none)';
        const other = (back ? item.prevAll(shown) : item.nextAll(shown)).first();
        if (!other.length) return;
        back ? item.insertBefore(other) : item.insertAfter(other);
        this.focus();
        clearTimeout(timer);
        timer = setTimeout(saveNow, 600);
    });
};
