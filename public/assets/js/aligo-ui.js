/* ALIGO UI — interaksi kecil yang tidak ditangani main.js */
(function () {
  'use strict';

  /* ---- Mobile drawer (hamburger) ---- */
  var drawer = document.querySelector('[data-role="mobile-drawer"]');
  var toggle = document.querySelector('[data-role="mobile-menu-toggle"]');
  var backdrop = document.querySelector('[data-role="mobile-drawer-backdrop"]');

  function openDrawer() {
    if (!drawer) return;
    drawer.classList.add('is-open');
    drawer.setAttribute('aria-hidden', 'false');
    if (toggle) toggle.setAttribute('aria-expanded', 'true');
    document.body.style.overflow = 'hidden';
  }

  function closeDrawer() {
    if (!drawer) return;
    drawer.classList.remove('is-open');
    drawer.setAttribute('aria-hidden', 'true');
    if (toggle) toggle.setAttribute('aria-expanded', 'false');
    document.body.style.overflow = '';
  }

  if (toggle && drawer) {
    toggle.addEventListener('click', function () {
      var isOpen = drawer.classList.contains('is-open');
      isOpen ? closeDrawer() : openDrawer();
    });
  }

  if (backdrop) backdrop.addEventListener('click', closeDrawer);

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') closeDrawer();
  });

  document.querySelectorAll('[data-role="mobile-drawer-link"]').forEach(function (link) {
    link.addEventListener('click', closeDrawer);
  });

  /* ---- Submenu kalkulator di drawer ---- */
  var calcToggle = document.querySelector('[data-role="mobile-calc-toggle"]');
  var calcPanel = document.querySelector('[data-role="mobile-calc-panel"]');
  if (calcToggle && calcPanel) {
    calcToggle.addEventListener('click', function () {
      var isOpen = calcPanel.classList.toggle('is-open');
      calcToggle.setAttribute('aria-expanded', String(isOpen));
    });
  }

  /* ---- Quick link carousel (mobile: 2x3 per slide) ---- */
  var qlWrap = document.querySelector('[data-role="quicklink-carousel"]');
  if (qlWrap) {
    var qlTrack = qlWrap.querySelector('.ag-rail');
    var qlDots = qlWrap.querySelectorAll('[data-role="quicklink-dots"] .ag-rail__dot');

    if (qlTrack && qlDots.length) {
      qlTrack.addEventListener('scroll', function () {
        var index = Math.round(qlTrack.scrollLeft / qlTrack.clientWidth);
        qlDots.forEach(function (dot, i) {
          dot.classList.toggle('is-active', i === index);
        });
      }, { passive: true });

      qlDots.forEach(function (dot) {
        dot.addEventListener('click', function () {
          var i = parseInt(dot.getAttribute('data-index'), 10) || 0;
          qlTrack.scrollTo({ left: i * qlTrack.clientWidth, behavior: 'smooth' });
        });
      });
    }
  }

  /* ---- Shortcut "/" untuk fokus ke pencarian desktop ---- */
  document.addEventListener('keydown', function (e) {
    if (e.key !== '/' || e.metaKey || e.ctrlKey || e.altKey) return;
    var tag = (document.activeElement && document.activeElement.tagName) || '';
    if (tag === 'INPUT' || tag === 'TEXTAREA' || document.activeElement.isContentEditable) return;

    var input = document.querySelector('.ag-header [data-role="search-input"]');
    if (!input || !input.offsetParent) return;
    e.preventDefault();
    input.focus();
  });
})();