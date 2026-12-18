/* Add-on groups in the item popup of the storefront and both POS screens.
   Groups: [{ id, name, rule, min, max, options: [{ id, name, price }] }] */
window.AppModifiers = (function () {
    let state = { box: null, groups: [] };

    const el = (tag, className, text) => {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text; // names are text, never HTML
        return node;
    };
    const inputs = group => [...state.box.querySelectorAll(`input[data-group="${group.id}"]`)];
    const picked = group => inputs(group).filter(i => i.checked);

    function changed(group, input, onChange) {
        if (group.max === 1 && input.checked) {
            inputs(group).forEach(i => { if (i !== input) i.checked = false; });
        }
        // At the maximum the others cannot be added (with a maximum of 1 they replace it)
        const full = group.max !== null && group.max > 1 && picked(group).length >= group.max;
        inputs(group).forEach(i => { i.disabled = full && !i.checked; });
        showProblem(group, false);
        if (onChange) onChange();
    }

    function showProblem(group, on) {
        const section = state.box.querySelector(`[data-group-section="${group.id}"]`);
        section.querySelector('.modifier-rule').style.color = on ? '#dc3545' : '';
        section.querySelector('.modifier-rule').style.fontWeight = on ? '700' : '';
        if (on) section.scrollIntoView({ block: 'center', behavior: 'smooth' });
    }

    /** style: { title, list, option, label } class names of the page */
    function render(selector, groups, style, onChange) {
        state = { box: document.querySelector(selector), groups: groups || [] };
        state.box.replaceChildren();

        state.groups.forEach(group => {
            const section = el('div', 'mb-4');
            section.dataset.groupSection = group.id;
            const title = el('div', style.title, group.name + ' ');
            const rule = el('span', 'modifier-rule', '(' + group.rule + ')');
            title.append(rule);
            const list = el('div', style.list);
            list.setAttribute('role', 'group');
            list.setAttribute('aria-label', group.name + ', ' + group.rule);

            group.options.forEach(option => {
                const wrap = el('div', style.option);
                const input = el('input', 'btn-check');
                input.type = 'checkbox';
                input.id = 'mo_' + option.id;
                input.dataset.group = group.id;
                input.dataset.option = option.id;
                input.autocomplete = 'off';
                input.addEventListener('change', () => changed(group, input, onChange));
                const label = el('label', style.label, option.name + (option.price > 0 ? ' +₹' + option.price : ''));
                label.htmlFor = input.id;
                wrap.append(input, label);
                list.append(wrap);
            });

            section.append(title, list);
            state.box.append(section);

            // Nothing to decide: take the only options there are
            if (group.min > 0 && group.min === group.options.length) {
                inputs(group).forEach(i => { i.checked = true; });
            }
        });
    }

    /** Chosen add-ons in the cart's "extras" format. */
    function selected() {
        return state.groups.flatMap(group => picked(group).map(input => {
            const option = group.options.find(o => o.id === +input.dataset.option);
            return { id: null, option_id: option.id, name: option.name, price: option.price };
        }));
    }

    const total = () => selected().reduce((sum, o) => sum + o.price, 0);

    /** True when every group has enough choices; otherwise points to the first that has not. */
    function valid() {
        const missing = state.groups.find(group => picked(group).length < group.min);
        if (missing) showProblem(missing, true);
        return !missing;
    }

    /** What the server needs per add-on. */
    const payload = extras => (extras || []).map(e => ({ id: e.id || null, option_id: e.option_id || null, price: parseFloat(e.price || 0) }));

    return { render, selected, total, valid, payload };
})();
