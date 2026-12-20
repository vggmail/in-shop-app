/* GST of the cart on the screen, worked out like app/Services/Orders/Gst.php.
   The server decides; this only shows the same total before ordering. */
window.AppGst = {
    rules: { mode: 'none', rate: 0, items: {} },

    added() { return this.rules.mode === 'added'; },

    /* lines: [{ id, total }] */
    tax(lines, discount) {
        if (this.rules.mode === 'none') return 0;
        const subtotal = lines.reduce((sum, l) => sum + Number(l.total), 0);
        if (subtotal <= 0) return 0;
        const share = Math.max(0, 1 - (discount || 0) / subtotal);
        const byRate = {};
        lines.forEach(l => {
            const rate = Number(this.rules.items[l.id] ?? this.rules.rate);
            byRate[rate] = (byRate[rate] || 0) + l.total * share * rate / (this.added() ? 100 : 100 + rate);
        });
        // CGST and SGST must be the same amount, so the half is what gets rounded
        return Object.values(byRate).reduce((sum, tax) => sum + 2 * Math.floor(tax * 50 + 0.5 + 1e-6), 0) / 100;
    },

    /* What the customer pays for these lines */
    total(lines, discount) {
        const subtotal = lines.reduce((sum, l) => sum + Number(l.total), 0);
        return Math.round((subtotal - (discount || 0) + (this.added() ? this.tax(lines, discount) : 0)) * 100 + 1e-6) / 100;
    },

    /* Shows the GST of the cart in a row of the bill; hides the row without GST */
    show(row, lines, discount) {
        const tax = this.tax(lines, discount);
        row.classList.toggle('d-none', this.rules.mode === 'none');
        row.querySelector('[data-gst-label]').textContent = this.added() ? 'GST' : 'Includes GST';
        row.querySelector('[data-gst-amount]').textContent = '₹' + tax.toFixed(2);
    },

    /* The server answered with other prices: take over its GST rates too */
    learn(ids, data) {
        this.rules.mode = data.gst_mode;
        data.lines.forEach((line, i) => { if (ids[i]) this.rules.items[ids[i]] = line.gst_rate; });
    }
};
