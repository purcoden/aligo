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
                <svg width="20" height="20" viewBox="0 0 25 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                    <path fill-rule="evenodd" clip-rule="evenodd" d="M16.5209 6.87109H8.47891C5.67599 6.87109 3.91895 8.8558 3.91895 11.6636V16.206C3.91895 19.0148 5.66724 20.9985 8.47891 20.9985H16.5199C19.3316 20.9985 21.0818 19.0148 21.0818 16.206V11.6636C21.0818 8.8558 19.3316 6.87109 16.5209 6.87109Z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"></path>
                    <path opacity="0.4" d="M9.38477 11.1445C9.45871 11.8684 9.79338 12.5173 10.275 13.0096C10.8509 13.5748 11.639 13.928 12.5019 13.928C14.116 13.928 15.443 12.7119 15.6191 11.1445" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"></path>
                    <path opacity="0.4" d="M16.3702 6.87115C16.3702 4.7337 14.6375 3 12.4991 3C10.3616 3 8.62891 4.7337 8.62891 6.87115" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"></path>
                </svg>
                <span>Topup</span>
            </a>

            <a href="{{ route('storefront.invoices') }}" class="tgz-sublink{{ request()->routeIs('storefront.invoices*') ? ' is-active' : '' }}" @if (request()->routeIs('storefront.invoices*')) aria-current="page" @endif>
                <svg width="20" height="20" viewBox="0 0 25 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                    <path d="M21.129 10.3728L21.1106 8.05801C21.1038 5.1517 19.2891 3.10258 16.3799 3.10939L8.05695 3.12982C5.15647 3.13664 3.34282 5.19353 3.34963 8.10082L3.36812 15.9421C3.37493 18.8485 5.18955 20.8976 8.09879 20.8908L12.0121 20.8713" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"></path>
                    <path fill-rule="evenodd" clip-rule="evenodd" d="M19.6179 18.5669C18.3705 19.8143 16.3477 19.8143 15.1003 18.5669C13.852 17.3195 13.852 15.2967 15.1003 14.0493C16.3477 12.8019 18.3705 12.8019 19.6179 14.0493C20.8653 15.2967 20.8653 17.3195 19.6179 18.5669Z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"></path>
                    <path d="M19.6172 18.5669L21.3483 20.2978" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"></path>
                    <path opacity="0.4" d="M15.0331 3.11035L15.0497 9.69846L12.2523 8.78677L9.43747 9.715L9.42969 3.13468" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"></path>
                </svg>
                <span>Cek Transaksi</span>
            </a>

            <a href="{{ route('storefront.leaderboard') }}" class="tgz-sublink{{ request()->routeIs('storefront.leaderboard') ? ' is-active' : '' }}" @if (request()->routeIs('storefront.leaderboard')) aria-current="page" @endif>
                <svg width="20" height="20" viewBox="0 0 25 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                    <path d="M9.67637 14.6445H5.44301C4.66172 14.6445 4.02832 15.2779 4.02832 16.0592V19.5852C4.02832 20.3636 4.66464 20.9999 5.44301 20.9999H19.5578C20.3361 20.9999 20.9725 20.3636 20.9725 19.5852V17.9419C20.9725 17.1606 20.3391 16.5272 19.5578 16.5272H15.3244" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"></path>
                    <path opacity="0.4" fill-rule="evenodd" clip-rule="evenodd" d="M12.8887 3.2372L13.5357 4.53124C13.5999 4.6587 13.7225 4.74627 13.8646 4.7667L15.3133 4.97492C15.5478 5.00605 15.7132 5.22108 15.6821 5.45653C15.6694 5.55188 15.6247 5.6414 15.5546 5.70853L14.5067 6.71555C14.4036 6.81284 14.3569 6.95587 14.3812 7.09597L14.6293 8.51747C14.6673 8.75488 14.5057 8.97768 14.2683 9.01563C14.1759 9.0312 14.0796 9.01466 13.9959 8.97087L12.7019 8.3005C12.5744 8.23434 12.4236 8.23434 12.2961 8.3005L11.0011 8.97185C10.789 9.08374 10.5254 9.00298 10.4135 8.79087C10.3687 8.7072 10.3531 8.61088 10.3677 8.51747L10.6158 7.09695C10.6402 6.95684 10.5935 6.81381 10.4903 6.71555L9.44148 5.7095C9.27121 5.54507 9.26635 5.27362 9.43078 5.10237C9.49791 5.03329 9.58742 4.98756 9.68277 4.97492L11.1315 4.7667C11.2736 4.74724 11.3962 4.6587 11.4604 4.53124L12.1093 3.2372C12.2203 3.02218 12.4859 2.93753 12.7009 3.04942C12.7817 3.09126 12.8468 3.15645 12.8887 3.2372Z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"></path>
                    <path d="M15.3238 20.9994V13.0006C15.3238 12.2193 14.6904 11.5859 13.9091 11.5859H11.0905C10.3121 11.5859 9.67578 12.2223 9.67578 13.0006V20.9994" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"></path>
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
