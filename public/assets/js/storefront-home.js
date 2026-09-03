/**
 * storefront-home.js — tab katalog + tombol "Tampilkan lainnya" di beranda.
 *
 * Seluruh kartu sudah dirender server-side; berkas ini hanya mengatur panel
 * mana yang terlihat dan membuka kartu tersembunyi secara bertahap. Tidak ada
 * fetch: katalognya ratusan kategori, bukan puluhan ribu, dan HTML-nya jauh
 * lebih murah daripada satu request tambahan per klik tab.
 *
 * Berbeda dengan versi statis (skrip inline di index.php) yang menarik
 * games.json / social-media.json / pulsa-lainnya.json dari klien.
 *
 * Kontrak DOM:
 *   [data-role="catalog-tab"]       tombol tab,    data-tab="{kind}"
 *   [data-role="catalog-panel"]     panel katalog, data-tab="{kind}"
 *   [data-role="catalog-overflow"]  kartu yang awalnya hidden (di dalam panel)
 *   [data-role="load-more-btn"]     tombol per panel
 */
(function () {
  'use strict';

  var REVEAL_STEP = 18;

  function setActiveTab(tabs, panels, kind) {
    tabs.forEach(function (tab) {
      var active = tab.getAttribute('data-tab') === kind;
      tab.setAttribute('aria-selected', String(active));
      // aligo-ui.css menata tab lewat .catalog-tab.is-active saja — tidak ada
      // lagi utility Tailwind yang perlu ditukar-tukar dari JS.
      tab.classList.toggle('is-active', active);
    });

    panels.forEach(function (panel) {
      panel.hidden = panel.getAttribute('data-tab') !== kind;
    });
  }

  function initLoadMore(panel) {
    var button = panel.querySelector('[data-role="load-more-btn"]');
    if (!button) return;

    button.addEventListener('click', function () {
      var hidden = panel.querySelectorAll('[data-role="catalog-overflow"][hidden]');

      Array.prototype.slice.call(hidden, 0, REVEAL_STEP).forEach(function (card) {
        card.hidden = false;
      });

      if (hidden.length <= REVEAL_STEP) button.hidden = true;
    });
  }

  document.addEventListener('DOMContentLoaded', function () {
    var tabs = Array.prototype.slice.call(document.querySelectorAll('[data-role="catalog-tab"]'));
    var panels = Array.prototype.slice.call(document.querySelectorAll('[data-role="catalog-panel"]'));

    panels.forEach(initLoadMore);

    if (!tabs.length) return;

    tabs.forEach(function (tab) {
      tab.addEventListener('click', function () {
        setActiveTab(tabs, panels, tab.getAttribute('data-tab'));
      });
    });
  });
})();
