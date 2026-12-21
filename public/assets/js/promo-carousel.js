/**
 * promo-carousel.js — carousel banner ALIGO (mode tengah, tetangga mengintip).
 * Slide diposisikan absolut berdasarkan jarak melingkar ke slide aktif, sehingga
 * putaran terakhir->pertama tetap mulus tanpa klon DOM. Panah, titik, swipe/drag,
 * keyboard, autoplay (berhenti saat hover/fokus/tab tersembunyi/reduced-motion).
 *
 * Pengukuran lebar & gap di-cache di luar loop layout (via ResizeObserver/rAF)
 * untuk mencegah forced reflow pada saat load maupun pointermove.
 */
(function () {
    'use strict';
    document.querySelectorAll('[data-promo-carousel]').forEach(init);

    function init(root) {
        var stage = root.querySelector('[data-role=stage]');
        var slides = [].slice.call(stage.children);
        var dots = [].slice.call(root.querySelectorAll('[data-role=dot]'));
        var n = slides.length;
        if (n < 2) return;
        var active = 0, timer = null, dragging = false, startX = 0, dx = 0, moved = false, startT = 0;
        var slideWidth = 0, slideGap = 0, resizeRaf = 0;
        var reduce = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;

        function circ(i) {
            var h = Math.floor(n / 2);
            return ((i - active + n + h) % n) - h;
        }

        function measure() {
            slideWidth = slides[0].offsetWidth;
            var parsedGap = parseFloat(getComputedStyle(root).getPropertyValue('--fpc-gap'));
            slideGap = isNaN(parsedGap) ? 0 : parsedGap;
        }

        function layout(extra) {
            var w = slideWidth;
            var gap = slideGap;
            slides.forEach(function (s, i) {
                var d = circ(i);
                var vis = Math.abs(d) <= 1;
                s.style.transform = 'translate3d(' + (d * (w + gap) + (extra || 0)) + 'px,0,0)';
                s.style.opacity = vis ? '1' : '0';
                s.style.zIndex = d === 0 ? '2' : '1';
                s.classList.toggle('is-active', d === 0);
                s.tabIndex = d === 0 ? 0 : -1;
                s.setAttribute('aria-hidden', d === 0 ? 'false' : 'true');
            });
            dots.forEach(function (b, i) {
                b.classList.toggle('is-active', i === active);
                b.setAttribute('aria-selected', i === active ? 'true' : 'false');
            });
        }

        function go(i) { active = (i + n) % n; layout(0); restart(); }
        function next() { go(active + 1); }
        function prev() { go(active - 1); }

        function restart() {
            clearInterval(timer);
            if (reduce) return;
            timer = setInterval(function () { if (!document.hidden) next(); }, 6000);
        }
        function stop() { clearInterval(timer); }

        var nextBtn = root.querySelector('[data-role=next]');
        var prevBtn = root.querySelector('[data-role=prev]');
        if (nextBtn) nextBtn.addEventListener('click', next);
        if (prevBtn) prevBtn.addEventListener('click', prev);
        dots.forEach(function (b, i) { b.addEventListener('click', function () { go(i); }); });
        root.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowRight') { next(); e.preventDefault(); }
            if (e.key === 'ArrowLeft') { prev(); e.preventDefault(); }
        });
        root.addEventListener('mouseenter', stop);
        root.addEventListener('mouseleave', restart);
        root.addEventListener('focusin', stop);
        root.addEventListener('focusout', restart);

        // Swipe / drag (pointer events: sentuh + mouse)
        stage.addEventListener('pointerdown', function (e) {
            if (e.pointerType === 'mouse' && e.button !== 0) return;
            dragging = true; moved = false; startX = e.clientX; dx = 0; startT = Date.now();
            root.classList.add('is-dragging');
        });
        window.addEventListener('pointermove', function (e) {
            if (!dragging) return;
            dx = e.clientX - startX;
            if (Math.abs(dx) > 6) moved = true;
            layout(dx);
        });
        function end() {
            if (!dragging) return;
            dragging = false; root.classList.remove('is-dragging');
            var w = slideWidth || 1, fast = Date.now() - startT < 300 && Math.abs(dx) > 30;
            if (dx < -w * 0.15 || (fast && dx < 0)) next();
            else if (dx > w * 0.15 || (fast && dx > 0)) prev();
            else layout(0);
        }
        window.addEventListener('pointerup', end);
        window.addEventListener('pointercancel', end);
        // Seret tidak boleh dihitung sebagai klik pada tautan banner.
        stage.addEventListener('click', function (e) { if (moved) { e.preventDefault(); e.stopPropagation(); moved = false; } }, true);

        function scheduleMeasureAndLayout() {
            if (resizeRaf) cancelAnimationFrame(resizeRaf);
            resizeRaf = requestAnimationFrame(function () {
                resizeRaf = 0;
                measure();
                layout(0);
            });
        }

        if (typeof ResizeObserver === 'function') {
            var ro = new ResizeObserver(scheduleMeasureAndLayout);
            ro.observe(stage);
        } else {
            window.addEventListener('resize', scheduleMeasureAndLayout);
        }

        // Ukur dan pasang posisi awal pada frame animasi agar tidak memicu forced reflow saat load.
        requestAnimationFrame(function () {
            measure();
            layout(0);
            requestAnimationFrame(function () { root.classList.add('is-ready'); });
        });
        restart();
    }
})();
