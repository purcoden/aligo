/* ALIGO — shell dashboard pelanggan.
   Melengkapi aligo-ui.js (yang sudah membuka/menutup drawer lewat
   data-role="mobile-drawer", Escape, backdrop, dan atribut inert) dengan
   manajemen fokus: fokus pindah ke menu saat drawer dibuka dan kembali ke
   tombol hamburger saat ditutup, plus drawer ditutup bila layar membesar
   sampai sidebar tampil. Tanpa inline script (CSP script-src 'self'). */
(function () {
  'use strict';

  var drawer = document.querySelector('[data-role="mobile-drawer"]');
  var toggle = document.querySelector('[data-role="mobile-menu-toggle"]');
  if (!drawer || !toggle) return;

  var wasOpen = false;

  function firstFocusable() {
    return drawer.querySelector('a[href], button:not([disabled])');
  }

  new MutationObserver(function () {
    var isOpen = drawer.classList.contains('is-open');
    if (isOpen === wasOpen) return;
    wasOpen = isOpen;

    if (isOpen) {
      var first = firstFocusable();
      if (first) first.focus();
    } else {
      toggle.focus();
    }
  }).observe(drawer, { attributes: true, attributeFilter: ['class'] });

  /* Fokus tidak boleh keluar dari drawer saat terbuka (dialog modal). */
  drawer.addEventListener('keydown', function (e) {
    if (e.key !== 'Tab' || !drawer.classList.contains('is-open')) return;

    var items = drawer.querySelectorAll('a[href], button:not([disabled])');
    if (!items.length) return;

    var first = items[0];
    var last = items[items.length - 1];

    if (e.shiftKey && document.activeElement === first) {
      e.preventDefault();
      last.focus();
    } else if (!e.shiftKey && document.activeElement === last) {
      e.preventDefault();
      first.focus();
    }
  });

  var closeBtn = drawer.querySelector('[data-role="mobile-drawer-close"]');
  if (closeBtn) {
    closeBtn.addEventListener('click', function () {
      var backdrop = drawer.querySelector('[data-role="mobile-drawer-backdrop"]');
      if (backdrop) {
        backdrop.click();
      } else {
        drawer.classList.remove('is-open');
        drawer.inert = true;
        toggle.setAttribute('aria-expanded', 'false');
        document.body.style.overflow = '';
      }
    });
  }

  var desktop = window.matchMedia('(min-width: 768px)');
  var onChange = function (e) {
    if (e.matches && drawer.classList.contains('is-open')) {
      drawer.classList.remove('is-open');
      drawer.inert = true;
      toggle.setAttribute('aria-expanded', 'false');
      document.body.style.overflow = '';
    }
  };
  if (desktop.addEventListener) desktop.addEventListener('change', onChange);
})();
