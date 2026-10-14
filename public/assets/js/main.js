/**
 * main.js — header storefront (nav, drawer, dropdown, toast) + kotak pencarian.
 *
 * Diadaptasi dari versi statis (aligo-static). Empat hal diubah supaya cocok
 * dengan backend Laravel; jangan timpa lagi dengan berkas statis:
 *
 *   1. Indeks pencarian diambil dari GET /katalog/cari (StorefrontController::
 *      search), bukan assets/data/games.json + vouchers.json. Slug di berkas
 *      contoh itu ("free-fire") tidak sama dengan slug katalog di database
 *      ("game-free-fire"), sehingga tiap hasil pencarian mengarah ke 404.
 *      Endpoint-nya juga sudah memberi 'url' final, jadi URL tidak lagi
 *      dirangkai di klien.
 *   2. Visibilitas menu akun/tamu tidak lagi ditentukan window.Auth (cookie
 *      demo yang bisa dipalsukan dari DevTools). Header dirender server-side
 *      dengan @auth('customer'); assets/js/auth.js TIDAK dimuat di storefront.
 *   3. Logout memakai form POST ber-CSRF di markup, bukan handler JS.
 *   4. Form login/daftar/invoice dummy dari versi statis dibuang: ketiganya
 *      hanya memasang preventDefault + toast "akan segera hadir", dan kalau
 *      ikut termuat justru memblokir submit form Laravel yang sungguhan.
 *      Toggle kata sandi ditangani assets/js/auth-form.js.
 *
 * Script global biasa — tanpa import/export dan tanpa bundler.
 */
(function () {
  'use strict';

  /* =========================================================================
   * SEARCH HELPER (mirrors searchGames()/initials() in laravel-app app.js)
   * ========================================================================= */

  /** First letter of each word, e.g. "Mobile Legends" -> "ml". */
  function initials(name) {
    return name
      .split(/[^a-zA-Z0-9]+/)
      .filter(Boolean)
      .map(function (word) {
        return word[0];
      })
      .join('')
      .toLowerCase();
  }

  /** Huruf kecil, tanda baca -> spasi ("By.U" -> "by u", "Free-Fire" -> "free fire"). */
  function normalize(text) {
    return String(text || '')
      .toLowerCase()
      .replace(/[^a-z0-9À-ɏ]+/g, ' ')
      .replace(/\s+/g, ' ')
      .trim();
  }

  /**
   * Skor kecocokan satu token kueri terhadap satu item (0 = tidak cocok).
   * name   = nama tampil (dinormalkan); words = kata-kata nama;
   * keys   = alias dari server (config/search_keywords.php), dinormalkan.
   * Token <=2 huruf ("ml", "ff", "vp") hanya cocok sebagai KATA UTUH atau awal
   * kata nama, supaya tidak menyeret ratusan hasil lewat substring.
   */
  function scoreToken(token, name, words, keys) {
    var short = token.length <= 2;
    var i;
    if (name === token) return 100;
    for (i = 0; i < keys.length; i++) {
      if (keys[i] === token) return 90;
    }
    if (name.indexOf(token) === 0) return 80;
    for (i = 0; i < words.length; i++) {
      if (words[i].indexOf(token) === 0) return 70;
    }
    for (i = 0; i < keys.length; i++) {
      if (keys[i].split(' ').indexOf(token) !== -1) return 60;
    }
    if (short) return 0;
    for (i = 0; i < keys.length; i++) {
      if (keys[i].indexOf(token) === 0) return 55;
    }
    if (name.indexOf(token) !== -1) return 50;
    // "freefire" -> "free fire": cocokkan tanpa spasi.
    if (token.length >= 4 && name.replace(/ /g, '').indexOf(token) !== -1) return 45;
    for (i = 0; i < keys.length; i++) {
      if (keys[i].indexOf(token) !== -1) return 40;
    }
    return 0;
  }

  /**
   * items: [{name, slug, image, keywords?}] -> hasil terurut skor, maks `limit`.
   * Semua token kueri harus cocok (AND) sehingga "top up ml" tidak menyeret game lain.
   * Kueri yang sama sekali tidak cocok dicoba lagi tanpa spasi ("mobile legends" ->
   * "mobilelegends") dan lewat singkatan nama ("ml").
   */
  function searchGames(query, items, limit) {
    limit = limit || 8;
    var q = normalize(query);
    if (!q) return [];
    var tokens = q.split(' ');
    var compact = q.replace(/ /g, '');

    var scored = [];
    items.forEach(function (item, index) {
      var name = normalize(item.name);
      var words = name.split(' ');
      var keys = (item.keywords || []).map(normalize);
      var total = 0;
      var ok = true;
      for (var t = 0; t < tokens.length; t++) {
        var s = scoreToken(tokens[t], name, words, keys);
        if (!s) { ok = false; break; }
        total += s;
      }
      if (ok) {
        total = total / tokens.length;
      } else {
        // Variasi tulis tanpa spasi/ejaan gabung, dan inisial nama ("ml").
        total = 0;
        if (compact.length >= 3 && name.replace(/ /g, '').indexOf(compact) !== -1) total = 45;
        else if (initials(item.name).indexOf(compact) === 0 && compact.length >= 2) total = 35;
      }
      if (total > 0) scored.push({ item: item, score: total, index: index });
    });

    scored.sort(function (a, b) {
      return b.score - a.score || a.index - b.index;
    });
    return scored.slice(0, limit).map(function (entry) { return entry.item; });
  }

  // Exposed for reuse/testing by other scripts if needed.
  window.searchGames = searchGames;

  /* =========================================================================
   * SHARED SEARCH ITEMS CACHE — hasil GET /katalog/cari, di-cache sekali dan
   * dipakai bersama oleh setiap [data-js="search-box"] di halaman (desktop
   * inline + drawer mobile sama-sama pakai fetch/cache yang sama).
   * ========================================================================= */
  var searchItemsPromise = null;
  function loadSearchItems() {
    if (!searchItemsPromise) {
      searchItemsPromise = fetch('/katalog/cari', {
        credentials: 'same-origin',
        headers: { 'Accept': 'application/json' },
      })
        .then(function (r) { return r.json(); })
        .catch(function (err) {
          console.error('Gagal memuat indeks pencarian', err);
          return [];
        });
    }
    return searchItemsPromise;
  }

  /* =========================================================================
   * GENERIC CLICK-OUTSIDE HELPER
   * ========================================================================= */
  function closeOnClickOutside(rootEl, closeFn) {
    document.addEventListener('click', function (e) {
      if (!rootEl.contains(e.target)) closeFn();
    });
  }

  /* =========================================================================
   * TOAST HELPER (3s auto-dismiss, shared shape used by header/dashboard)
   * ========================================================================= */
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
   * SITE HEADER
   * ========================================================================= */
  function initSiteHeader(root) {
    var mobileOpen = false;
    var mobileCalcOpen = false;

    var mobileMenuToggle = root.querySelector('[data-role="mobile-menu-toggle"]');
    var mobileSearchTrigger = root.querySelector('[data-role="mobile-search-trigger"]');
    var mobileDrawer = document.querySelector('[data-role="mobile-drawer"]');
    var mobileDrawerBackdrop = document.querySelector('[data-role="mobile-drawer-backdrop"]');
    var mobileCalcToggle = document.querySelector('[data-role="mobile-calc-toggle"]');
    var mobileCalcPanel = document.querySelector('[data-role="mobile-calc-panel"]');

    var toastEl = root.querySelector('[data-role="header-toast"]');
    var toastTextEl = toastEl ? toastEl.querySelector('[data-role="header-toast-text"]') : null;
    var showToast = createToast(toastEl, toastTextEl);

    function setBodyScrollLocked(locked) {
      document.body.style.overflow = locked ? 'hidden' : '';
    }

    function renderMobileState() {
      if (mobileDrawer) {
        mobileDrawer.classList.toggle('is-open', mobileOpen);
        mobileDrawer.inert = !mobileOpen;
      }
      if (mobileMenuToggle) {
        mobileMenuToggle.setAttribute('aria-expanded', String(mobileOpen));
        mobileMenuToggle.setAttribute('aria-label', mobileOpen ? 'Tutup menu' : 'Buka menu');
      }
      if (mobileCalcToggle) {
        mobileCalcToggle.setAttribute('aria-expanded', String(mobileCalcOpen));
      }
      if (mobileCalcPanel) {
        mobileCalcPanel.classList.toggle('is-open', mobileCalcOpen);
      }
    }

    function toggleMobile() {
      mobileOpen = !mobileOpen;
      if (mobileOpen) mobileCalcOpen = false;
      setBodyScrollLocked(mobileOpen);
      renderMobileState();
    }

    function closeMobile() {
      mobileOpen = false;
      setBodyScrollLocked(false);
      renderMobileState();
    }

    function openMobileSearch() {
      mobileOpen = true;
      mobileCalcOpen = false;
      setBodyScrollLocked(true);
      renderMobileState();
      // Matches Alpine's $nextTick(() => #mobile-search-input.focus()).
      setTimeout(function () {
        var input = document.getElementById('mobile-search-input');
        if (input) input.focus();
      }, 0);
    }

    if (mobileMenuToggle) mobileMenuToggle.addEventListener('click', toggleMobile);
    if (mobileSearchTrigger) mobileSearchTrigger.addEventListener('click', openMobileSearch);
    if (mobileDrawerBackdrop) mobileDrawerBackdrop.addEventListener('click', closeMobile);
    if (mobileCalcToggle) {
      mobileCalcToggle.addEventListener('click', function () {
        mobileCalcOpen = !mobileCalcOpen;
        renderMobileState();
      });
    }
    // Any link inside the drawer closes it on click (mirrors @click="closeMobile()" on each link).
    document.querySelectorAll('[data-role="mobile-drawer-link"]').forEach(function (link) {
      link.addEventListener('click', closeMobile);
    });

    /* ---- Desktop "Kalkulator" dropdown (own click-outside scope) ---- */
    var calcDropdown = root.querySelector('[data-role="calc-dropdown"]');
    if (calcDropdown) {
      var calcTrigger = calcDropdown.querySelector('[data-role="calc-dropdown-trigger"]');
      var calcPanel = calcDropdown.querySelector('[data-role="calc-dropdown-panel"]');
      var calcOpen = false;
      function setCalcOpen(next) {
        calcOpen = next;
        calcDropdown.classList.toggle('is-open', calcOpen);
        if (calcPanel) {
          calcPanel.classList.toggle('is-open', calcOpen);
          calcPanel.hidden = !calcOpen;
        }
        if (calcTrigger) calcTrigger.setAttribute('aria-expanded', String(calcOpen));
      }
      if (calcTrigger) {
        calcTrigger.addEventListener('click', function () {
          setCalcOpen(!calcOpen);
        });
      }
      calcDropdown.querySelectorAll('a').forEach(function (link) {
        link.addEventListener('click', function () {
          setCalcOpen(false);
        });
      });
      closeOnClickOutside(calcDropdown, function () {
        setCalcOpen(false);
      });
    }

    /* ---- Desktop account dropdown (own click-outside scope) ---- */
    var accountDropdown = root.querySelector('[data-role="account-dropdown"]');
    if (accountDropdown) {
      var accountTrigger = accountDropdown.querySelector('[data-role="account-dropdown-trigger"]');
      var accountPanel = accountDropdown.querySelector('[data-role="account-dropdown-panel"]');
      var accountOpen = false;
      function setAccountOpen(next) {
        accountOpen = next;
        accountDropdown.classList.toggle('is-open', accountOpen);
        if (accountPanel) {
          accountPanel.classList.toggle('is-open', accountOpen);
          accountPanel.hidden = !accountOpen;
        }
        if (accountTrigger) accountTrigger.setAttribute('aria-expanded', String(accountOpen));
      }
      if (accountTrigger) {
        accountTrigger.addEventListener('click', function () {
          setAccountOpen(!accountOpen);
        });
      }
      var dashboardLink = accountDropdown.querySelector('a[href="/dashboard"], a[href="/dashboard/"]');
      if (dashboardLink) dashboardLink.addEventListener('click', function () { setAccountOpen(false); });
      closeOnClickOutside(accountDropdown, function () {
        setAccountOpen(false);
      });
    }

    renderMobileState();

    // Exposed so search-box instances with data-close-parent="true" can
    // close the drawer after navigating (mirrors the shared x-data scope
    // the mobile search box shared with siteHeader in the Alpine version).
    root.__closeMobile = closeMobile;
  }

  /* =========================================================================
   * SEARCH BOX (one instance per [data-js="search-box"] element)
   * ========================================================================= */
  function initSearchBox(root) {
    var input = root.querySelector('[data-role="search-input"]');
    var panel = root.querySelector('[data-role="search-results-panel"]');
    var list = root.querySelector('[data-role="search-results-list"]');
    var emptyState = root.querySelector('[data-role="search-empty-state"]');
    var emptyQueryEl = emptyState ? emptyState.querySelector('[data-role="search-empty-query"]') : null;
    var closeParent = root.getAttribute('data-close-parent') === 'true';

    var query = '';
    var open = false;
    var results = [];
    var items = [];

    loadSearchItems().then(function (loaded) {
      items = loaded;
    });

    function render() {
      var showPanel = open && query.trim().length > 0;
      if (panel) panel.hidden = !showPanel;
      if (!showPanel) return;

      if (list) {
        list.innerHTML = '';
        list.hidden = results.length === 0;
        results.forEach(function (item) {
          var li = document.createElement('li');
          var a = document.createElement('a');
          // URL dari server: kategori dan slug-nya milik database, bukan
          // dirangkai ulang di klien.
          a.href = item.url;
          a.className = 'search-result-item';
          a.setAttribute('data-role', 'search-result-link');

          var img = document.createElement('img');
          img.src = item.image;
          img.alt = '';
          img.width = 36;
          img.height = 36;
          img.className = 'search-result-image';
          img.loading = 'lazy';

          var name = document.createElement('span');
          name.className = 'search-result-name';
          // textContent, bukan innerHTML: nama layanan berasal dari API
          // provider dan tidak pernah dianggap HTML tepercaya.
          name.textContent = item.name;

          a.appendChild(img);
          a.appendChild(name);

          // Lencana Flash Sale dari server (StorefrontController::search(), tidak
          // di-cache). Semua nilai angka dari server dan dipasang lewat textContent.
          if (item.flash) {
            var flash = document.createElement('span');
            flash.className = 'search-result-flash';
            flash.textContent = '-' + item.flash.percent + '%';
            a.appendChild(flash);
            a.classList.add('search-result-item--flash');
          }

          a.addEventListener('click', function (e) {
            e.preventDefault();
            select(item.url);
          });
          li.appendChild(a);
          list.appendChild(li);
        });
      }

      if (emptyState) {
        emptyState.hidden = results.length !== 0;
        if (emptyQueryEl) emptyQueryEl.textContent = query;
      }
    }

    function onInput() {
      query = input.value;
      results = searchGames(query, items);
      open = true;
      render();
    }

    function onFocus() {
      if (query.trim()) {
        open = true;
        render();
      }
    }

    function onKeydown(e) {
      if (e.key === 'Escape') {
        open = false;
        render();
        return;
      }
      if (e.key === 'Enter' && results.length > 0) {
        e.preventDefault();
        select(results[0].url);
      }
    }

    function select(url) {
      query = '';
      open = false;
      results = [];
      if (input) input.value = '';
      render();
      if (closeParent) {
        var headerRoot = document.querySelector('[data-js="site-header"]');
        if (headerRoot && typeof headerRoot.__closeMobile === 'function') {
          headerRoot.__closeMobile();
        }
      }
      window.location.href = url;
    }

    function close() {
      open = false;
      render();
    }

    if (input) {
      input.addEventListener('input', onInput);
      input.addEventListener('focus', onFocus);
      input.addEventListener('keydown', onKeydown);
    }

    closeOnClickOutside(root, close);

    render();
  }

  /* =========================================================================
   * GENERIC PAGE TOAST (same rationale as login/register forms above —
   * bundled here, flagged in templates/CONTRACT.md). Covers the inline
   * x-data toast blocks in dashboard/index.blade.php ("Fitur ini akan
   * segera hadir." / "Fitur pengaturan profil akan segera hadir.") and any
   * other page that just needs a one-off "coming soon" toast triggered by a
   * button click — no page-specific state beyond the toast message.
   *
   * root: [data-js="page-toast"] containing a toast element
   * (data-role="header-toast" / "header-toast-text") and one or more
   * trigger buttons (data-role="toast-trigger" data-toast-message="...").
   * ========================================================================= */
  function initPageToast(root) {
    var toastEl = root.querySelector('[data-role="header-toast"]');
    var toastTextEl = toastEl ? toastEl.querySelector('[data-role="header-toast-text"]') : null;
    var showToast = createToast(toastEl, toastTextEl);

    root.querySelectorAll('[data-role="toast-trigger"]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        showToast(btn.getAttribute('data-toast-message') || '');
      });
    });
  }

  /* =========================================================================
   * BOOTSTRAP
   * ========================================================================= */
  document.addEventListener('DOMContentLoaded', function () {
    var headerRoot = document.querySelector('[data-js="site-header"]');
    if (headerRoot) initSiteHeader(headerRoot);

    document.querySelectorAll('[data-js="search-box"]').forEach(function (el) {
      initSearchBox(el);
    });

    document.querySelectorAll('[data-js="page-toast"]').forEach(function (el) {
      initPageToast(el);
    });
  });
})();
