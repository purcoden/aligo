/**
 * leaderboard.js — pengalih periode (Hari Ini / Minggu Ini / Bulan Ini) pada
 * halaman /leaderboard.
 *
 * Data papan peringkat dirender server (lihat App\Support\LeaderboardBoard);
 * berkas ini hanya menyembunyikan panel yang tidak aktif. Tanpa JS, ketiga
 * panel tetap tampil bertumpuk — halaman tetap terbaca.
 *
 * Plain global script, tanpa import/bundler (CSP script-src 'self').
 */
(function () {
  'use strict';

  function initLeaderboard(root) {
    var tabs = Array.prototype.slice.call(root.querySelectorAll('[data-period-tab]'));
    var panels = Array.prototype.slice.call(root.querySelectorAll('[data-period-panel]'));
    if (!tabs.length || !panels.length) return;

    function activate(key, focusTab) {
      tabs.forEach(function (tab) {
        var on = tab.getAttribute('data-period-tab') === key;
        tab.classList.toggle('is-active', on);
        tab.setAttribute('aria-selected', on ? 'true' : 'false');
        tab.tabIndex = on ? 0 : -1;
        if (on && focusTab) tab.focus();
      });
      panels.forEach(function (panel) {
        panel.hidden = panel.getAttribute('data-period-panel') !== key;
      });
    }

    tabs.forEach(function (tab, index) {
      tab.addEventListener('click', function () {
        activate(tab.getAttribute('data-period-tab'), false);
      });
      tab.addEventListener('keydown', function (e) {
        var dir = e.key === 'ArrowRight' ? 1 : (e.key === 'ArrowLeft' ? -1 : 0);
        if (!dir) return;
        e.preventDefault();
        var next = (index + dir + tabs.length) % tabs.length;
        activate(tabs[next].getAttribute('data-period-tab'), true);
      });
    });

    // Panel pertama aktif; sisanya disembunyikan sekarang (bukan lewat markup)
    // supaya no-JS tetap menampilkan semuanya.
    var first = tabs[0].getAttribute('data-period-tab');
    activate(first, false);
  }

  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-js="leaderboard"]').forEach(initLeaderboard);
  });
})();
