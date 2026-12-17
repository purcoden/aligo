{{-- ALIGO Top Up Header — 2-Tier Desktop Navbar + Desktop Grid Menu Popup (Reverse-Engineered from topupgamez.id/id) --}}
<header class="tgz-navbar">
    {{-- Tier 1: Main Header (Logo kiri; Inline Search tengah; Grid desktop & Masuk kanan) --}}
    <div class="tgz-navbar__top">
        <div class="tgz-shell tgz-navbar__top-inner">
            <a href="{{ route('storefront.home') }}" class="tgz-navbar__brand" aria-label="Beranda Top Up {{ config('storefront.brand', 'ALIGO') }}">
                <img src="{{ \App\Support\Media::publicUrl('assets/images/logo/logo-aligo-480.webp') }}"
             srcset="{{ \App\Support\Media::publicUrl('assets/images/logo/logo-aligo-480.webp') }} 480w, {{ \App\Support\Media::publicUrl('assets/images/logo/logo-aligo.webp') }} 960w"
             sizes="(max-width: 767px) 120px, 150px"
             alt="{{ config('storefront.brand', 'ALIGO') }}" height="36" loading="eager">
            </a>

            {{-- Inline Global Live Search Bar + Dropdown (terhubung langsung ke GET /katalog/cari) --}}
            <div class="tgz-nav-search" id="tgz-nav-search" data-search-url="{{ route('storefront.search') }}">
                <div class="tgz-nav-search__field">
                    <span class="tgz-nav-search__icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="11" cy="11" r="8"></circle>
                            <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                        </svg>
                    </span>
                    <input type="search"
                           id="tgz-global-search-input"
                           class="tgz-nav-search__input"
                           placeholder="Cari Game atau Voucher"
                           autocomplete="off"
                           aria-label="Cari Game atau Voucher"
                           aria-controls="tgz-search-dropdown"
                           aria-expanded="false">
                    <button type="button" class="tgz-nav-search__clear" id="tgz-search-clear" aria-label="Hapus pencarian" hidden>
                        <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <line x1="18" y1="6" x2="6" y2="18"></line>
                            <line x1="6" y1="6" x2="18" y2="18"></line>
                        </svg>
                    </button>
                </div>

                <div class="tgz-nav-search__dropdown" id="tgz-search-dropdown" role="region" aria-label="Hasil pencarian" aria-live="polite" hidden>
                    <div class="tgz-nav-search__body" id="tgz-search-results">
                        <p class="tgz-search-modal__hint">Ketik nama game atau layanan untuk mencari dari katalog aktif.</p>
                    </div>
                </div>
            </div>

            <div class="tgz-navbar__actions">
                {{-- Desktop Grid Menu Button (visible >= 768px) --}}
                <button type="button"
                        class="tgz-nav-iconbtn tgz-nav-gridbtn"
                        id="tgz-desktop-grid-toggle"
                        aria-label="Buka menu navigasi"
                        aria-controls="tgz-dmenu-dialog"
                        aria-expanded="false">
                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="12" cy="5" r="1"></circle>
                        <circle cx="19" cy="5" r="1"></circle>
                        <circle cx="5" cy="5" r="1"></circle>
                        <circle cx="12" cy="12" r="1"></circle>
                        <circle cx="19" cy="12" r="1"></circle>
                        <circle cx="5" cy="12" r="1"></circle>
                        <circle cx="12" cy="19" r="1"></circle>
                        <circle cx="19" cy="19" r="1"></circle>
                        <circle cx="5" cy="19" r="1"></circle>
                    </svg>
                </button>

                @auth('customer')
                    <a href="{{ route('storefront.dashboard.index') }}" class="tgz-btn-login">Akun Saya</a>
                @else
                    <a href="{{ route('storefront.login') }}" class="tgz-btn-login">Masuk</a>
                @endauth
            </div>
        </div>
    </div>

    {{-- Tier 2: Desktop Shortcut Navigation Bar (visible ONLY on >= 768px, hidden on mobile) --}}
    <nav class="tgz-navbar__sub" aria-label="Navigasi utama desktop">
        <div class="tgz-shell tgz-navbar__sub-inner">
            <a href="{{ route('storefront.home') }}" class="tgz-sublink{{ request()->routeIs('storefront.home') ? ' is-active' : '' }}" @if (request()->routeIs('storefront.home')) aria-current="page" @endif>
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path>
                    <polyline points="9 22 9 12 15 12 15 22"></polyline>
                </svg>
                <span>Beranda</span>
            </a>

            <a href="{{ route('storefront.invoices') }}" class="tgz-sublink{{ request()->routeIs('storefront.invoices*') ? ' is-active' : '' }}" @if (request()->routeIs('storefront.invoices*')) aria-current="page" @endif>
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="11" cy="11" r="8"></circle>
                    <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                </svg>
                <span>Cek Transaksi</span>
            </a>

            <a href="{{ route('storefront.leaderboard') }}" class="tgz-sublink{{ request()->routeIs('storefront.leaderboard') ? ' is-active' : '' }}" @if (request()->routeIs('storefront.leaderboard')) aria-current="page" @endif>
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M6 9H4.5a2.5 2.5 0 0 1 0-5H6"></path>
                    <path d="M18 9h1.5a2.5 2.5 0 0 0 0-5H18"></path>
                    <path d="M4 22h16"></path>
                    <path d="M10 14.66V17c0 .55-.47.98-.97 1.21C7.85 18.75 7 20.24 7 22"></path>
                    <path d="M14 14.66V17c0 .55.47.98.97 1.21C16.15 18.75 17 20.24 17 22"></path>
                    <path d="M18 2H6v7a6 6 0 0 0 12 0V2Z"></path>
                </svg>
                <span>Papan Peringkat</span>
            </a>

            <a href="{{ route('storefront.articles.index') }}" class="tgz-sublink{{ request()->routeIs('storefront.articles.*') ? ' is-active' : '' }}" @if (request()->routeIs('storefront.articles.*')) aria-current="page" @endif>
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M4 22h16a2 2 0 0 0 2-2V4a2 2 0 0 0-2-2H8a2 2 0 0 0-2 2v16a2 2 0 0 1-2 2Zm0 0a2 2 0 0 1-2-2v-9c0-1.1.9-2 2-2h2"></path>
                    <path d="M18 14h-8"></path>
                    <path d="M15 18h-5"></path>
                    <path d="M10 6h8v4h-8V6Z"></path>
                </svg>
                <span>Artikel</span>
            </a>

            <div class="tgz-dropdown" id="tgz-calc-dropdown">
                <button type="button"
                        class="tgz-sublink tgz-dropdown__trigger{{ request()->routeIs('storefront.calculator.*') ? ' is-active' : '' }}"
                        id="tgz-calc-trigger"
                        aria-expanded="false"
                        aria-haspopup="true">
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <rect x="4" y="2" width="16" height="20" rx="2"></rect>
                        <line x1="8" y1="6" x2="16" y2="6"></line>
                        <line x1="8" y1="10" x2="8" y2="10.01"></line>
                        <line x1="12" y1="10" x2="12" y2="10.01"></line>
                        <line x1="16" y1="10" x2="16" y2="10.01"></line>
                        <line x1="8" y1="14" x2="8" y2="14.01"></line>
                        <line x1="12" y1="14" x2="12" y2="14.01"></line>
                        <line x1="16" y1="14" x2="16" y2="14.01"></line>
                    </svg>
                    <span>Kalkulator</span>
                    <svg class="tgz-dropdown__caret" viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <polyline points="6 9 12 15 18 9"></polyline>
                    </svg>
                </button>
                <div class="tgz-dropdown__menu" id="tgz-calc-menu" role="menu" hidden>
                    <a href="{{ route('storefront.calculator.winrate') }}" class="tgz-dropdown__item{{ request()->routeIs('storefront.calculator.winrate') ? ' is-active' : '' }}" role="menuitem">
                        <span class="tgz-dropdown__icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <rect width="16" height="20" x="4" y="2" rx="2"/><line x1="8" x2="16" y1="6" y2="6"/><line x1="16" x2="16" y1="14" y2="18"/><path d="M16 10h.01"/><path d="M12 10h.01"/><path d="M8 10h.01"/><path d="M12 14h.01"/><path d="M8 14h.01"/><path d="M12 18h.01"/><path d="M8 18h.01"/>
                            </svg>
                        </span>
                        <span>
                            <strong>Kalkulator Win Rate</strong>
                            <small>Hitung jumlah kemenangan untuk capai target WR</small>
                        </span>
                    </a>
                    <a href="{{ route('storefront.calculator.magic-wheel') }}" class="tgz-dropdown__item{{ request()->routeIs('storefront.calculator.magic-wheel') ? ' is-active' : '' }}" role="menuitem">
                        <span class="tgz-dropdown__icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="3"/><path d="M12 2v7"/><path d="M12 15v7"/><path d="m4.93 4.93 4.95 4.95"/><path d="m14.12 14.12 4.95 4.95"/>
                            </svg>
                        </span>
                        <span>
                            <strong>Kalkulator Magic Wheel</strong>
                            <small>Estimasi diamond untuk skin Legend Magic Wheel</small>
                        </span>
                    </a>
                    <a href="{{ route('storefront.calculator.zodiac') }}" class="tgz-dropdown__item{{ request()->routeIs('storefront.calculator.zodiac') ? ' is-active' : '' }}" role="menuitem">
                        <span class="tgz-dropdown__icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="m12 3-1.912 5.813a2 2 0 0 1-1.275 1.275L3 12l5.813 1.912a2 2 0 0 1 1.275 1.275L12 21l1.912-5.813a2 2 0 0 1 1.275-1.275L21 12l-5.813-1.912a2 2 0 0 1-1.275-1.275L12 3Z"/>
                            </svg>
                        </span>
                        <span>
                            <strong>Kalkulator Zodiac</strong>
                            <small>Estimasi diamond untuk skin event Zodiac</small>
                        </span>
                    </a>
                </div>
            </div>
        </div>
    </nav>
</header>

{{-- Desktop Grid Menu Popup Modal (shared 10-page menu with mobile overlay) --}}
<div class="tgz-dmenu-backdrop" id="tgz-dmenu-backdrop" aria-hidden="true"></div>
<div class="tgz-dmenu-dialog" id="tgz-dmenu-dialog" role="dialog" aria-modal="true" aria-labelledby="tgz-dmenu-title" aria-hidden="true">
    <h2 class="tgz-dmenu-sr-title" id="tgz-dmenu-title">Menu Navigasi {{ config('storefront.brand', 'ALIGO') }}</h2>
    <button type="button" class="tgz-dmenu-close" id="tgz-dmenu-close" aria-label="Tutup menu">
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <line x1="18" y1="6" x2="6" y2="18"></line>
            <line x1="6" y1="6" x2="18" y2="18"></line>
        </svg>
    </button>
    <div class="tgz-dmenu-body">
        @include('store.partials.tgz-menu-items')
    </div>
</div>

<script>
(function () {
    // 1. Desktop Kalkulator Dropdown
    var dd = document.getElementById('tgz-calc-dropdown');
    var calcBtn = document.getElementById('tgz-calc-trigger');
    var calcMenu = document.getElementById('tgz-calc-menu');
    function setCalcOpen(open) {
        if (!dd || !calcBtn || !calcMenu) return;
        dd.classList.toggle('is-open', open);
        calcBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
        calcMenu.hidden = !open;
    }
    if (dd && calcBtn && calcMenu) {
        calcBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            setCalcOpen(calcMenu.hidden);
        });
        document.addEventListener('click', function (e) {
            if (!dd.contains(e.target)) setCalcOpen(false);
        });
    }

    // 2. Desktop Grid Menu Popup
    var toggle = document.getElementById('tgz-desktop-grid-toggle');
    var dialog = document.getElementById('tgz-dmenu-dialog');
    var backdrop = document.getElementById('tgz-dmenu-backdrop');
    var closeBtn = document.getElementById('tgz-dmenu-close');
    function setGridOpen(open) {
        if (!toggle || !dialog || !backdrop) return;
        if (open) {
            setCalcOpen(false);
        } else if (dialog.contains(document.activeElement)) {
            toggle.focus();
        }
        dialog.classList.toggle('is-open', open);
        backdrop.classList.toggle('is-open', open);
        toggle.classList.toggle('is-open', open);
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        dialog.setAttribute('aria-hidden', open ? 'false' : 'true');
        backdrop.setAttribute('aria-hidden', open ? 'false' : 'true');
        document.body.style.overflow = open ? 'hidden' : '';
    }
    if (toggle && dialog && backdrop) {
        toggle.addEventListener('click', function (e) {
            e.stopPropagation();
            setGridOpen(!dialog.classList.contains('is-open'));
        });
        backdrop.addEventListener('click', function () {
            setGridOpen(false);
        });
        if (closeBtn) {
            closeBtn.addEventListener('click', function () {
                setGridOpen(false);
            });
        }
    }

    // 3. Inline Navbar Global Live Search + Dropdown (/katalog/cari)
    var searchWrap = document.getElementById('tgz-nav-search');
    var searchDropdown = document.getElementById('tgz-search-dropdown');
    var searchClearBtn = document.getElementById('tgz-search-clear');
    var searchInput = document.getElementById('tgz-global-search-input');
    var searchResults = document.getElementById('tgz-search-results');
    var searchIndexCache = null;
    var searchLoading = false;
    var searchDebounceTimer = null;

    function escHtml(s) {
        return String(s || '').replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function syncClearBtn() {
        if (!searchClearBtn || !searchInput) return;
        searchClearBtn.hidden = !searchInput.value.trim();
    }

    function renderSearchItems(query) {
        if (!searchResults) return;
        var q = String(query || '').trim().toLowerCase();
        var items = searchIndexCache || [];
        var matched = !q
            ? items.slice(0, 8)
            : items.filter(function (it) {
                if ((it.name || '').toLowerCase().indexOf(q) !== -1) return true;
                if ((it.kind || '').toLowerCase().indexOf(q) !== -1) return true;
                if (Array.isArray(it.keywords)) {
                    for (var i = 0; i < it.keywords.length; i++) {
                        if (String(it.keywords[i]).toLowerCase().indexOf(q) !== -1) return true;
                    }
                }
                return false;
            }).slice(0, 12);

        if (!matched.length) {
            searchResults.innerHTML = '<p class="tgz-search-modal__hint">Produk "' + escHtml(query) + '" tidak ditemukan di katalog aktif.</p>';
            return;
        }

        var html = '<div class="tgz-search-modal__list">';
        matched.forEach(function (it) {
            html += '<a class="tgz-search-modal__item" href="' + escHtml(it.url) + '">'
                + '<img src="' + escHtml(it.image) + '" alt="" width="44" height="44" loading="lazy">'
                + '<span class="tgz-search-modal__meta">'
                + '<strong>' + escHtml(it.name) + '</strong>'
                + '<small>' + escHtml(it.kind || 'Top Up') + '</small>'
                + '</span>'
                + '</a>';
        });
        html += '</div>';
        searchResults.innerHTML = html;
    }

    function loadSearchIndex() {
        if (searchIndexCache || searchLoading || !searchWrap) return;
        var url = searchWrap.getAttribute('data-search-url');
        if (!url) return;
        searchLoading = true;
        if (searchResults) searchResults.innerHTML = '<p class="tgz-search-modal__hint">Memuat katalog...</p>';
        fetch(url, { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.ok ? r.json() : []; })
            .then(function (data) {
                searchIndexCache = Array.isArray(data) ? data : [];
                renderSearchItems(searchInput ? searchInput.value : '');
            })
            .catch(function () {
                if (searchResults) searchResults.innerHTML = '<p class="tgz-search-modal__hint">Gagal memuat katalog. Coba lagi.</p>';
            })
            .finally(function () { searchLoading = false; });
    }

    function setSearchOpen(open) {
        if (!searchDropdown || !searchInput) return;
        if (open) {
            setCalcOpen(false);
            if (dialog && dialog.classList.contains('is-open')) setGridOpen(false);
            searchDropdown.hidden = false;
            searchDropdown.classList.add('is-open');
            searchInput.setAttribute('aria-expanded', 'true');
            loadSearchIndex();
            if (searchIndexCache) renderSearchItems(searchInput.value);
        } else {
            searchDropdown.classList.remove('is-open');
            searchDropdown.hidden = true;
            searchInput.setAttribute('aria-expanded', 'false');
        }
    }

    if (searchWrap && searchDropdown && searchInput) {
        searchInput.addEventListener('focus', function () {
            setSearchOpen(true);
        });
        searchInput.addEventListener('click', function () {
            setSearchOpen(true);
        });
        searchInput.addEventListener('input', function () {
            syncClearBtn();
            setSearchOpen(true);
            clearTimeout(searchDebounceTimer);
            searchDebounceTimer = setTimeout(function () {
                if (searchIndexCache) renderSearchItems(searchInput.value);
                else loadSearchIndex();
            }, 120);
        });
        if (searchClearBtn) {
            searchClearBtn.addEventListener('click', function () {
                searchInput.value = '';
                syncClearBtn();
                if (searchIndexCache) renderSearchItems('');
                searchInput.focus();
            });
        }
        document.addEventListener('click', function (e) {
            if (!searchDropdown.hidden && !searchWrap.contains(e.target)) {
                setSearchOpen(false);
            }
        });
    }

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            setCalcOpen(false);
            if (dialog && dialog.classList.contains('is-open')) setGridOpen(false);
            if (searchDropdown && !searchDropdown.hidden) {
                setSearchOpen(false);
                if (searchInput) searchInput.blur();
            }
        }
    });

    window.addEventListener('resize', function () {
        if (window.innerWidth < 768) {
            setCalcOpen(false);
            if (dialog && dialog.classList.contains('is-open')) setGridOpen(false);
        }
    });
})();
</script>
