/*
 * One key per checkout. Send it with an order submit (Idempotency-Key header
 * or idempotency_key field); the server returns the order it already made if
 * the same key arrives again, so a double tap, a retry after a slow network or
 * a resubmit after a lost response never creates a second order.
 *
 *   AppIdempotency.key('pos')    -> same key until reset
 *   AppIdempotency.reset('pos')  -> after the order succeeded (next order gets a new key)
 */
window.AppIdempotency = window.AppIdempotency || (function () {
    'use strict';
    var PREFIX = 'idem:';
    var memory = {};

    function store() {
        try { sessionStorage.setItem('idem:test', '1'); sessionStorage.removeItem('idem:test'); return sessionStorage; }
        catch (e) { return null; }
    }

    function newKey() {
        if (window.crypto && typeof window.crypto.randomUUID === 'function') {
            return window.crypto.randomUUID();
        }
        var rand = '';
        for (var i = 0; i < 3; i++) { rand += Math.random().toString(36).slice(2, 10); }
        return Date.now().toString(36) + '-' + rand;
    }

    function key(scope) {
        var s = store();
        var k = s ? s.getItem(PREFIX + scope) : memory[scope];
        if (!k) {
            k = newKey();
            if (s) { s.setItem(PREFIX + scope, k); } else { memory[scope] = k; }
        }
        return k;
    }

    function reset(scope) {
        var s = store();
        if (s) { s.removeItem(PREFIX + scope); }
        delete memory[scope];
    }

    return { key: key, reset: reset, header: 'Idempotency-Key' };
})();
