{{--
    Landing page behaviour, inline for the same reason as the styles. Everything is progressive:
    without JavaScript, or with reduced motion, the page shows its final state and nothing moves.
--}}
<script>
(function () {
    var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    /* ── Theme toggle (same storage key and rules as the app, see resources/js/app.js) ── */
    var KEY = 'felt-theme';
    var media = window.matchMedia('(prefers-color-scheme: dark)');
    function stored() { try { return localStorage.getItem(KEY); } catch (e) { return null; } }
    function label() {
        var dark = document.documentElement.classList.contains('dark');
        document.querySelectorAll('[data-theme-toggle]').forEach(function (b) {
            var text = dark ? 'Switch to light mode' : 'Switch to dark mode';
            b.setAttribute('aria-label', text);
            b.setAttribute('title', text);
        });
    }
    document.addEventListener('click', function (e) {
        if (!e.target.closest('[data-theme-toggle]')) return;
        var dark = !document.documentElement.classList.contains('dark');
        try {
            if (dark === media.matches) localStorage.removeItem(KEY);
            else localStorage.setItem(KEY, dark ? 'dark' : 'light');
        } catch (err) {}
        document.documentElement.classList.toggle('dark', dark);
        label();
    });
    media.addEventListener('change', function () {
        if (!stored()) { document.documentElement.classList.toggle('dark', media.matches); label(); }
    });
    label();

    /* ── Copy button ── */
    document.querySelectorAll('[data-copy]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var done = function () { btn.textContent = 'Copied'; setTimeout(function () { btn.textContent = 'Copy'; }, 1600); };
            if (navigator.clipboard) navigator.clipboard.writeText(btn.getAttribute('data-copy')).then(done, function () {});
        });
    });

    /* ── Reveal on scroll ── */
    var reveals = document.querySelectorAll('.reveal');
    if (reduce || !('IntersectionObserver' in window)) {
        reveals.forEach(function (el) { el.classList.add('in'); });
    } else {
        var ro = new IntersectionObserver(function (entries) {
            entries.forEach(function (en) { if (en.isIntersecting) { en.target.classList.add('in'); ro.unobserve(en.target); } });
        }, { rootMargin: '0px 0px -10% 0px' });
        reveals.forEach(function (el) { ro.observe(el); });
    }

    /* ── Statement: words light up as it scrolls through the viewport ── */
    var statement = document.getElementById('statement');
    if (statement) {
        var words = statement.querySelectorAll('.w');
        var lightAll = function () { words.forEach(function (w) { w.classList.add('lit'); }); };
        if (reduce) {
            lightAll();
        } else {
            var ticking = false;
            var update = function () {
                ticking = false;
                var r = statement.getBoundingClientRect();
                var vh = window.innerHeight;
                // 0 when the block enters at 85% of the viewport, 1 when its end reaches 45%.
                var p = (vh * 0.85 - r.top) / (r.height + vh * 0.4);
                var n = Math.round(Math.max(0, Math.min(1, p)) * words.length);
                words.forEach(function (w, i) { w.classList.toggle('lit', i < n); });
            };
            window.addEventListener('scroll', function () { if (!ticking) { ticking = true; requestAnimationFrame(update); } }, { passive: true });
            update();
        }
    }

    /* ── The modelling run: replay signals → personas → spec in a loop while visible ── */
    var run = document.getElementById('run');
    if (!run || reduce) return;

    var items = Array.prototype.slice.call(run.querySelectorAll('[data-at]'));
    var steps = run.querySelectorAll('.step');
    var counter = run.querySelector('[data-count]');
    var total = counter ? parseInt(counter.getAttribute('data-count'), 10) : 0;
    // [step index, live from, done at] in ms; plan is done from the start.
    var phases = [[0, 0, 0], [1, 100, 3700], [2, 3900, 6800], [3, 6900, 11200]];
    var LOOP = 15500, FADE = 14300;
    var timers = [], visible = false, playing = false, started = 0;

    function later(fn, ms) { timers.push(setTimeout(fn, ms)); }
    function clear() { timers.forEach(clearTimeout); timers = []; }

    function countUp(from, to, ms) {
        if (!counter) return;
        var t0 = performance.now();
        (function frame(now) {
            var k = Math.min(1, (now - t0) / ms);
            counter.textContent = Math.round(from + (to - from) * (1 - Math.pow(1 - k, 3)));
            if (k < 1 && playing) requestAnimationFrame(frame);
        })(t0);
    }

    function cycle() {
        clear();
        run.classList.remove('fading');
        items.forEach(function (el) { el.classList.remove('on'); });
        steps.forEach(function (s) { s.classList.remove('on', 'live'); });
        if (counter) counter.textContent = '0';
        started = performance.now();

        phases.forEach(function (ph) {
            var step = steps[ph[0]];
            later(function () { step.classList.add('on', 'live'); }, ph[1]);
            later(function () { step.classList.remove('live'); }, ph[2]);
        });
        later(function () { countUp(0, total, 3400); }, 200);
        items.forEach(function (el) {
            later(function () { el.classList.add('on'); }, parseInt(el.getAttribute('data-at'), 10));
        });
        later(function () { run.classList.add('fading'); }, FADE);
        later(cycle, LOOP);
    }

    function start() {
        if (playing) return;
        playing = true;
        run.classList.add('playing');
        cycle();
    }
    function stop() {
        // Pausing restores the final state, so a hidden tab or a scrolled-away run never sits half drawn.
        playing = false;
        clear();
        run.classList.remove('playing', 'fading');
        items.forEach(function (el) { el.classList.add('on'); });
        steps.forEach(function (s) { s.classList.add('on'); s.classList.remove('live'); });
        if (counter) counter.textContent = String(total);
    }

    if ('IntersectionObserver' in window) {
        new IntersectionObserver(function (entries) {
            visible = entries[0].isIntersecting;
            if (visible && !document.hidden) start(); else stop();
        }, { threshold: 0.25 }).observe(run);
    } else {
        start();
    }
    document.addEventListener('visibilitychange', function () {
        if (document.hidden) stop(); else if (visible) start();
    });
})();
</script>
