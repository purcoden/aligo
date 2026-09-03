/**
 * dashboard.js — dashboard sidebar (toast, logout, active-link highlighting)
 * + dashboard table scroll-shadow indicator + shared dashboard helpers.
 *
 * Ported 1:1 from:
 *  - Alpine.data('dashboardSidebar', ...) and Alpine.data('dashboardTable', ...)
 *    in laravel-app/resources/js/app.js
 *  - laravel-app/resources/views/components/dashboard/sidebar.blade.php
 *  - laravel-app/resources/views/components/dashboard/table.blade.php
 *  - App\Data\DashboardData::isNavActive() / ::todayDate()
 *
 * IMPORTANT: every dashboard page's HTML must run the auth guard below
 * (dashboardAuthGuard()) BEFORE page content is meaningfully shown — see
 * templates/CONTRACT.md for the exact requirement. This file does NOT run
 * the guard automatically on load, since some pages may need to run it
 * synchronously in <head> to avoid a flash of protected content; call it
 * explicitly from an inline <script> near the top of <body> on every
 * dashboard page.
 *
 * Depends on window.Auth being loaded first (assets/js/auth.js).
 * Plain global script — no import/export, no bundler.
 */
(function () {
  'use strict';

  /** Call at the very top of every /dashboard/* page. Redirects guests to /masuk/. */
  function dashboardAuthGuard() {
    if (!window.Auth.isLoggedIn()) {
      window.location.href = '/masuk/';
    }
  }
  window.dashboardAuthGuard = dashboardAuthGuard;

  /** Ported 1:1 from App\Data\DashboardData::todayDate() / dashboard-data.ts TODAY_DATE. */
  function getTodayDate() {
    return new Date().toISOString().slice(0, 10);
  }
  window.getTodayDate = getTodayDate;

  /**
   * Exact port of isDashboardNavActive() in dashboard-nav.ts /
   * App\Data\DashboardData::isNavActive():
   *   href === "/dashboard" ? pathname === href : pathname.startsWith(href)
   */
  function isNavActive(pathname, href) {
    return href === '/dashboard' ? pathname === href : pathname.indexOf(href) === 0;
  }
  window.isNavActive = isNavActive;

  function createToast(toastEl, textEl) {
    var timer = null;
    return function showToast(message) {
      if (textEl) textEl.textContent = message;
      if (toastEl) toastEl.hidden = false;
      if (timer) clearTimeout(timer);
      timer = setTimeout(function () {
        if (toastEl) toastEl.hidden = true;
      }, 3000);
    };
  }

  /* =========================================================================
   * DASHBOARD SIDEBAR
   * ========================================================================= */
  function initDashboardSidebar(root) {
    var toastEl = root.querySelector('[data-role="sidebar-toast"]');
    var toastTextEl = toastEl ? toastEl.querySelector('[data-role="sidebar-toast-text"]') : null;
    var showToast = createToast(toastEl, toastTextEl);

    function logout() {
      window.Auth.logout();
      showToast('Kamu berhasil keluar. Mengarahkan ke beranda...');
      setTimeout(function () {
        window.location.href = '/';
      }, 800);
    }

    var logoutBtn = root.querySelector('[data-role="logout-btn"]');
    if (logoutBtn) logoutBtn.addEventListener('click', logout);

    // Active-link highlighting.
    var pathname = location.pathname === '/' ? '/' : location.pathname.replace(/\/$/, '') || '/';
    root.querySelectorAll('[data-role="sidebar-nav-link"]').forEach(function (link) {
      var href = link.getAttribute('href');
      if (!href) return;
      var normalizedHref = href.replace(/\/$/, '') || '/';
      if (isNavActive(pathname, normalizedHref)) {
        link.classList.add('is-active');
      }
    });
  }

  /* =========================================================================
   * DASHBOARD TABLE — mobile scroll-shadow indicator
   * ========================================================================= */
  function initDashboardTable(root) {
    var scrollEl = root.querySelector('[data-role="scroll-el"]');
    var shadowLeft = root.querySelector('[data-role="scroll-shadow-left"]');
    var shadowRight = root.querySelector('[data-role="scroll-shadow-right"]');
    if (!scrollEl) return;

    function updateScrollState() {
      var canScrollLeft = scrollEl.scrollLeft > 4;
      var canScrollRight = scrollEl.scrollLeft + scrollEl.clientWidth < scrollEl.scrollWidth - 4;
      if (shadowLeft) shadowLeft.hidden = !canScrollLeft;
      if (shadowRight) shadowRight.hidden = !canScrollRight;
    }

    scrollEl.addEventListener('scroll', updateScrollState);
    window.addEventListener('resize', updateScrollState);
    updateScrollState();
  }

  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-js="dashboard-sidebar"]').forEach(function (el) {
      initDashboardSidebar(el);
    });
    document.querySelectorAll('[data-js="dashboard-table"]').forEach(function (el) {
      initDashboardTable(el);
    });
  });

  // Note: actions-row's "entries per page" <select> (data-role="entries-per-page")
  // needs NO JavaScript at all — in the Alpine version it was x-model-only local
  // state with no server round-trip (disabled Download CSV/XLSX buttons too).
  // See templates/CONTRACT.md.
})();
