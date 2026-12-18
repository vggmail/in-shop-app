/*
 * Live updates for the admin panel, kitchen and counter screens.
 *
 *   var feed = AppRealtime.subscribe('kds', {
 *       url: '/cp/kds/poll',
 *       onData: function (data) { ... },          // called only when something changed
 *   });
 *   feed.refresh();   // check now (e.g. right after this screen changed an order)
 *   feed.stop();
 *
 * Driver "polling" (shared hosting): asks the server every few seconds. The
 * server answers 304 Not Modified when nothing changed (ETag), so an idle
 * screen costs almost nothing. Polls slow down while the tab is hidden, back
 * off when the server or network fails, and resume at once when the tab comes
 * back or the connection returns. A WebSocket driver can be added later behind
 * the same subscribe() call without touching the screens.
 */
window.AppRealtime = window.AppRealtime || (function () {
    'use strict';
    var config = Object.assign({
        driver: 'polling',
        intervals: {},          // per channel, seconds
        defaultInterval: 5,
        hiddenFactor: 3,        // hidden tab: poll this many times slower
        maxBackoff: 60,         // seconds
        fullRefreshEvery: 60    // seconds: fetch full data even if the ETag matched
    }, window.AppRealtimeConfig || {});

    function subscribe(channel, opts) {
        var interval = (opts.interval || config.intervals[channel] || config.defaultInterval) * 1000;
        var etag = null, timer = null, inflight = false, stopped = false, failures = 0, lastFull = 0;

        function delay() {
            var base = document.hidden ? interval * config.hiddenFactor : interval;
            if (failures > 0) {
                base = Math.min(config.maxBackoff * 1000, interval * Math.pow(2, failures));
            }
            return base * (0.9 + Math.random() * 0.2); // jitter: screens do not all hit the server at once
        }

        function schedule(ms) {
            clearTimeout(timer);
            if (!stopped) { timer = setTimeout(tick, ms === undefined ? delay() : ms); }
        }

        function tick() {
            if (stopped || inflight) { return; }
            if (navigator.onLine === false) { schedule(); return; }
            inflight = true;

            var headers = { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
            var forceFull = Date.now() - lastFull > config.fullRefreshEvery * 1000;
            if (etag && !forceFull) { headers['If-None-Match'] = etag; }

            fetch(opts.url, { headers: headers, cache: 'no-store', credentials: 'same-origin' })
                .then(function (res) {
                    if (res.status === 304) { return null; }
                    if (res.status === 401 || res.status === 419) {
                        stopped = true;
                        if (opts.onAuthError) { opts.onAuthError(res); } else { window.location.reload(); }
                        return null;
                    }
                    if (!res.ok) { throw new Error('HTTP ' + res.status); }
                    etag = res.headers.get('ETag') || null;
                    lastFull = Date.now();
                    return res.json();
                })
                .then(function (data) {
                    failures = 0;
                    if (data !== null && data !== undefined && opts.onData) { opts.onData(data); }
                })
                .catch(function (err) {
                    failures = Math.min(failures + 1, 6);
                    if (opts.onError) { opts.onError(err); }
                })
                .then(function () {
                    inflight = false;
                    schedule();
                });
        }

        document.addEventListener('visibilitychange', function () {
            if (!document.hidden) { schedule(0); } // back on screen: update now
        });
        window.addEventListener('online', function () { failures = 0; schedule(0); });

        schedule(opts.immediate ? 0 : undefined);

        return {
            refresh: function () { etag = null; schedule(0); },
            stop: function () { stopped = true; clearTimeout(timer); }
        };
    }

    return { subscribe: subscribe, config: config };
})();
