/**
 * hscroll-hint.js — penanda "masih bisa digeser" untuk baris yang scroll
 * horizontal (tab katalog beranda, filter harga di panel pembelian).
 *
 * Kenapa perlu: di mobile, baris ini sudah bisa digeser kiri-kanan, tapi
 * scrollbar-nya disembunyikan sehingga tidak ada satu pun petunjuk visual
 * bahwa masih ada isi di luar layar. Berkas ini:
 *
 *   1. menghitung posisi scroll lalu menulis satu atribut state ke wrapper:
 *        data-hscroll="none"   tidak ada yang bisa digeser (mis. desktop)
 *        data-hscroll="end"    di ujung kiri, masih ada isi di kanan
 *        data-hscroll="both"   di tengah
 *        data-hscroll="start"  sudah mentok kanan, masih ada isi di kiri
 *      Seluruh tampilan (fade + tombol chevron) diatur CSS dari atribut itu.
 *   2. memasang klik pada tombol chevron (.ag-hscroll__cue) yang menggeser
 *      viewport ~80% lebarnya — audit ourastore.com/id-id (2026-09-28)
 *      menunjukkan chevron mereka benar-benar tombol klik, bukan dekorasi.
 *
 * Tidak ada logika filter/katalog di sini: skrip ini tidak pernah membaca
 * data-tab/data-price-filter, tidak memindah fokus ke chip manapun.
 *
 * Kontrak DOM:
 *   [data-role="hscroll"]           wrapper (penerima atribut state)
 *   [data-role="hscroll-viewport"]  elemen yang overflow-x-nya scroll
 *   .ag-hscroll__cue--start/--end   tombol chevron (opsional; boleh tidak ada)
 *
 * Auto-init sekali saat DOMContentLoaded untuk markup yang sudah ada di HTML
 * awal (tab katalog). Untuk markup yang di-render belakangan lewat innerJS
 * (mis. filter harga di purchase-panel.js), panggil ulang secara manual:
 *   window.AgHscroll.attach(wrapperElement)
 * attach() aman dipanggil lebih dari sekali pada elemen yang SAMA (di-guard
 * WeakSet) — tapi tiap render ulang lewat innerHTML pada praktiknya selalu
 * membuat elemen baru, jadi guard ini murni jaring pengaman.
 */
(function () {
  'use strict';

  // Toleransi subpixel: scrollLeft/scrollWidth bisa pecahan setelah zoom.
  var EPSILON = 2;
  var SCROLL_STEP_RATIO = 0.8;

  var attachedViewports = typeof WeakSet === 'function' ? new WeakSet() : null;

  function resolveState(viewport) {
    var max = viewport.scrollWidth - viewport.clientWidth;
    if (max <= EPSILON) return 'none';

    var offset = Math.abs(viewport.scrollLeft);
    if (offset <= EPSILON) return 'end';
    if (offset >= max - EPSILON) return 'start';
    return 'both';
  }

  function prefersReducedMotion() {
    return !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
  }

  function scrollByStep(viewport, direction) {
    var amount = viewport.clientWidth * SCROLL_STEP_RATIO * direction;
    viewport.scrollBy({
      left: amount,
      behavior: prefersReducedMotion() ? 'auto' : 'smooth'
    });
  }

  function attach(wrap) {
    if (!wrap) return;
    var viewport = wrap.querySelector('[data-role="hscroll-viewport"]');
    if (!viewport) return;
    if (attachedViewports) {
      if (attachedViewports.has(viewport)) return;
      attachedViewports.add(viewport);
    }

    var queued = false;
    function update() {
      queued = false;
      var state = resolveState(viewport);
      if (wrap.getAttribute('data-hscroll') !== state) {
        wrap.setAttribute('data-hscroll', state);
      }
    }

    function schedule() {
      if (queued) return;
      queued = true;
      window.requestAnimationFrame(update);
    }

    viewport.addEventListener('scroll', schedule, { passive: true });
    window.addEventListener('resize', schedule);
    window.addEventListener('orientationchange', schedule);
    // Lebar chip berubah begitu font display selesai dimuat.
    window.addEventListener('load', schedule);

    if (typeof ResizeObserver === 'function') {
      new ResizeObserver(schedule).observe(viewport);
    }

    var startCue = wrap.querySelector('.ag-hscroll__cue--start');
    var endCue = wrap.querySelector('.ag-hscroll__cue--end');
    if (startCue) startCue.addEventListener('click', function () { scrollByStep(viewport, -1); });
    if (endCue) endCue.addEventListener('click', function () { scrollByStep(viewport, 1); });

    update();
  }

  function init() {
    Array.prototype.forEach.call(
      document.querySelectorAll('[data-role="hscroll"]'),
      attach
    );
  }

  window.AgHscroll = window.AgHscroll || {};
  window.AgHscroll.attach = attach;

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
