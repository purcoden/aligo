/**
 * hscroll-hint.js — penanda "masih bisa digeser" untuk baris yang scroll
 * horizontal (tab katalog beranda).
 *
 * Kenapa perlu: di mobile, .catalog-tabs sudah bisa digeser kiri-kanan, tapi
 * scrollbar-nya disembunyikan sehingga tidak ada satu pun petunjuk visual
 * bahwa masih ada filter di luar layar. Berkas ini HANYA menghitung posisi
 * scroll lalu menulis satu atribut state ke wrapper:
 *
 *   data-hscroll="none"   tidak ada yang bisa digeser (mis. desktop, chip wrap)
 *   data-hscroll="end"    di ujung kiri, masih ada isi di kanan
 *   data-hscroll="both"   di tengah
 *   data-hscroll="start"  sudah mentok kanan, masih ada isi di kiri
 *
 * Seluruh tampilan (fade + chevron) diatur CSS dari atribut itu. Tidak ada
 * logika filter/katalog di sini: skrip ini tidak pernah membaca data-tab,
 * tidak memindah fokus, dan tidak menggeser scroll sendiri.
 *
 * Kontrak DOM:
 *   [data-role="hscroll"]           wrapper (penerima atribut state)
 *   [data-role="hscroll-viewport"]  elemen yang overflow-x-nya scroll
 */
(function () {
  'use strict';

  // Toleransi subpixel: scrollLeft/scrollWidth bisa pecahan setelah zoom.
  var EPSILON = 2;

  function resolveState(viewport) {
    var max = viewport.scrollWidth - viewport.clientWidth;
    if (max <= EPSILON) return 'none';

    var offset = Math.abs(viewport.scrollLeft);
    if (offset <= EPSILON) return 'end';
    if (offset >= max - EPSILON) return 'start';
    return 'both';
  }

  function attach(wrap) {
    var viewport = wrap.querySelector('[data-role="hscroll-viewport"]');
    if (!viewport) return;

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

    update();
  }

  function init() {
    Array.prototype.forEach.call(
      document.querySelectorAll('[data-role="hscroll"]'),
      attach
    );
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
