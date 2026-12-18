{{-- Theme switching without reload: buttons with data-theme-value="light|dark|system". --}}
<script>
    (function () {
        var KEY = 'app-theme';
        var root = document.documentElement;
        var media = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;

        function pref() { try { return localStorage.getItem(KEY) || 'system'; } catch (e) { return 'system'; } }
        function resolve(p) { return p === 'dark' || (p === 'system' && media && media.matches) ? 'dark' : 'light'; }

        window.appThemeVar = function (name, fallback) {
            var v = getComputedStyle(root).getPropertyValue(name).trim();
            return v || fallback || '';
        };

        function syncCharts() {
            if (!window.Chart || !Chart.instances) return;
            var text = appThemeVar('--app-chart-text', '#64748b');
            var grid = appThemeVar('--app-chart-grid', 'rgba(15,23,42,.05)');
            Chart.defaults.color = text;
            Chart.defaults.borderColor = grid;
            Object.values(Chart.instances).forEach(function (chart) {
                // chart.config.options is the plain object the page passed in. (chart.options
                // is Chart.js's resolved proxy: writing into it recursed forever.)
                var o = (chart.config && chart.config.options) || null;
                if (!o) return;
                Object.keys(o.scales || {}).forEach(function (k) {
                    var s = o.scales[k];
                    if (!s || typeof s !== 'object') return;
                    if (s.ticks && typeof s.ticks === 'object') s.ticks.color = text; else s.ticks = { color: text };
                    if (s.grid && typeof s.grid === 'object') { if (s.grid.display !== false) s.grid.color = grid; }
                    else s.grid = { color: grid };
                });
                if (o.plugins && o.plugins.legend && o.plugins.legend.labels) o.plugins.legend.labels.color = text;
                chart.update('none');
            });
        }

        function apply(p, persist) {
            if (persist) { try { localStorage.setItem(KEY, p); } catch (e) {} }
            root.classList.add('theme-switching');
            root.setAttribute('data-bs-theme', resolve(p));
            root.setAttribute('data-theme-pref', p);
            document.querySelectorAll('[data-theme-value]').forEach(function (b) {
                b.setAttribute('aria-pressed', b.getAttribute('data-theme-value') === p ? 'true' : 'false');
            });
            syncCharts();
            requestAnimationFrame(function () { requestAnimationFrame(function () { root.classList.remove('theme-switching'); }); });
            document.dispatchEvent(new CustomEvent('app:themechange', { detail: { preference: p, theme: resolve(p) } }));
        }

        document.addEventListener('click', function (e) {
            var btn = e.target.closest('[data-theme-value]');
            if (!btn) return;
            e.preventDefault();
            e.stopPropagation(); // keep the dropdown open while choosing
            apply(btn.getAttribute('data-theme-value'), true);
        });
        // "System": follow the OS when it switches
        if (media) {
            var onOsChange = function () { if (pref() === 'system') apply('system', false); };
            media.addEventListener ? media.addEventListener('change', onOsChange) : media.addListener(onOsChange);
        }
        // Same choice in every open tab
        window.addEventListener('storage', function (e) { if (e.key === KEY) apply(pref(), false); });

        apply(pref(), false);
        window.addEventListener('load', syncCharts); // charts are created by page scripts
    })();
</script>
