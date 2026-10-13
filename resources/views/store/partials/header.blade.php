@inject('ticker', 'App\Support\StorefrontTicker')

@php
    $page = $page ?? '';

    $navItems  = collect(config('storefront.nav'))->where('enabled', true);
    $calcItems = collect(config('storefront.calculators'))->where('enabled', true);
    $accItems  = collect(\App\Support\DashboardNav::accountMenu());
    $legalItems = collect(config('storefront.legal'))->where('enabled', true);

    $wa = config('storefront.whatsapp.link');
    $customer = auth('customer')->user();
    $tickerItems = $ticker->items();
@endphp

<header data-js="site-header" class="ag-header">

    <div data-role="header-toast" hidden class="ag-toast">
        <x-ag-icon name="info" />
        <span data-role="header-toast-text"></span>
    </div>

    {{-- Ticker hanya muncul bila ada transaksi sukses. Baris kosong dengan
         label "Order berjalan" justru memberi kesan toko sepi. --}}
    @if (filled($tickerItems))
        <div class="ag-ticker">
            <div class="ag-shell ag-ticker__row">
                <span class="ag-ticker__tag"><span class="ag-ticker__dot"></span>Order berjalan</span>
                <div class="ag-ticker__viewport">
                    {{-- Daftarnya digandakan supaya animasi marquee menyambung tanpa jeda. --}}
                    <div class="ag-ticker__track">
                        @for ($i = 0; $i < 2; $i++)
                            @foreach ($tickerItems as $item)
                                <span class="ag-ticker__item"><b>{{ $item['user'] }}</b> {{ $item['text'] }}</span>
                            @endforeach
                        @endfor
                    </div>
                </div>
                <div class="ag-ticker__meta">
                    <a href="{{ $wa }}" target="_blank" rel="noopener">Bantuan 24 jam</a>
                </div>
            </div>
        </div>
    @endif

    <div class="ag-shell ag-bar">
        <a href="{{ route('storefront.home') }}" class="ag-brand">
            <span class="ag-sr">{{ config('storefront.brand') }}</span>
            <img src="{{ asset('assets/images/general/logo.webp') }}" alt="{{ config('storefront.brand') }}" width="360" height="324">
        </a>

        <nav class="ag-nav" aria-label="Navigasi utama">
            @foreach ($navItems as $item)
                <a href="{{ $item['href'] }}"
                   class="ag-nav__link{{ $page === $item['key'] ? ' is-active' : '' }}"
                   @if ($page === $item['key']) aria-current="page" @endif>
                    <x-ag-icon :name="$item['icon']" /><span>{{ $item['label'] }}</span>
                </a>

                {{-- Dropdown "Lainnya" disisipkan tepat setelah "Informasi &
                     Berita" -> Top Up | Informasi & Berita | Lainnya ▾ | Cek
                     Transaksi. Isinya: grup Kalkulator (config storefront.calculators)
                     + tautan Leaderboard. data-role tetap "calc-dropdown*"
                     (hook JS di main.js) — hanya labelnya yang berubah. --}}
                @if ($item['key'] === 'articles')
                    <div class="ag-nav__group" data-role="calc-dropdown">
                        <button type="button" class="ag-nav__link{{ in_array($page, ['calculator', 'leaderboard'], true) ? ' is-active' : '' }}"
                                data-role="calc-dropdown-trigger" aria-expanded="false">
                            <x-ag-icon name="grid" /><span>Lainnya</span>
                            <x-ag-icon name="caret" class="ag-nav__caret" />
                        </button>
                        <div class="ag-menu" data-role="calc-dropdown-panel" hidden>
                            @if ($calcItems->isNotEmpty())
                                <p class="ag-menu__label"><x-ag-icon name="calculator" />Kalkulator</p>
                                @foreach ($calcItems as $calc)
                                    <a href="{{ $calc['href'] }}" class="ag-menu__item ag-menu__item--sub">
                                        <span><strong>{{ $calc['label'] }}</strong><span>{{ $calc['desc'] }}</span></span>
                                    </a>
                                @endforeach
                                <div class="ag-menu__sep"></div>
                            @endif
                            <a href="{{ route('storefront.leaderboard') }}" class="ag-menu__item">
                                <x-ag-icon name="trophy" />
                                <span><strong>Leaderboard</strong><span>Top 10 pembelian terbanyak</span></span>
                            </a>
                        </div>
                    </div>
                @endif
            @endforeach
        </nav>

        <div class="ag-search" data-js="search-box">
            <div class="ag-search__field">
                <x-ag-icon name="search" />
                <input type="text" placeholder="Cari game atau voucher" aria-label="Cari game atau voucher"
                       data-role="search-input" autocomplete="off">
                <span class="ag-search__hint">/</span>
            </div>
            <div class="ag-search__panel" data-role="search-results-panel" hidden>
                <ul data-role="search-results-list"></ul>
                <p class="ag-search__empty" data-role="search-empty-state" hidden>
                    Tidak ada hasil untuk &ldquo;<span data-role="search-empty-query"></span>&rdquo;. Coba kata kunci lain.
                </p>
            </div>
        </div>

        <div class="ag-actions">
            <button type="button" class="ag-iconbtn ag-iconbtn--mobile" aria-label="Cari game" data-role="mobile-search-trigger">
                <x-ag-icon name="search" />
            </button>

            @guest('customer')
                <div class="ag-auth-desktop">
                    <a href="{{ route('storefront.login') }}" class="ag-btn ag-btn--ghost">Masuk</a>
                    <a href="{{ route('storefront.register') }}" class="ag-btn ag-btn--primary">Daftar</a>
                </div>
            @endguest

            @auth('customer')
                <div class="ag-auth-desktop">
                    <a href="{{ route('storefront.dashboard.index') }}" class="ag-btn ag-btn--ghost">Dashboard</a>
                    <div class="ag-nav__group" data-role="account-dropdown">
                        <button type="button" class="ag-account" data-role="account-dropdown-trigger" aria-expanded="false">
                            <x-ag-avatar :customer="$customer" size="sm" />
                            <span>{{ Str::limit(Str::before($customer->name, ' '), 12) }}</span>
                            <x-ag-icon name="caret" class="ag-nav__caret" />
                        </button>
                        <div class="ag-menu ag-menu--right" data-role="account-dropdown-panel" hidden>
                            @foreach ($accItems as $acc)
                                <a href="{{ $acc['href'] }}" class="ag-menu__item">
                                    <x-ag-icon :name="$acc['icon']" /><span><strong>{{ $acc['label'] }}</strong></span>
                                </a>
                            @endforeach
                            @if ($accItems->isNotEmpty())
                                <div class="ag-menu__sep"></div>
                            @endif
                            {{-- Logout wajib POST + CSRF. Situs statis memakai
                                 window.Auth (cookie palsu) yang bisa dipalsukan
                                 dari DevTools; di sini sesinya sungguhan. --}}
                            <form method="POST" action="{{ route('storefront.logout') }}" data-loading-title="Sedang keluar...">
                                @csrf
                                <button type="submit" class="ag-menu__item ag-menu__item--danger">
                                    <x-ag-icon name="logout" /><span><strong>Keluar</strong></span>
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            @endauth

            <button type="button" class="ag-iconbtn ag-iconbtn--mobile" aria-label="Buka menu"
                    aria-expanded="false" data-role="mobile-menu-toggle">
                <x-ag-icon name="menu" />
            </button>
        </div>
    </div>
</header>

<div class="ag-drawer" data-role="mobile-drawer" inert>
    <div class="ag-drawer__backdrop" data-role="mobile-drawer-backdrop"></div>

    <div class="drawer-panel" role="dialog" aria-label="Menu">
        <div class="ag-drawer__head">
            <img src="{{ asset('assets/images/general/logo.webp') }}" alt="{{ config('storefront.brand') }}" width="360" height="324">
            <div class="ag-drawer__search">
                <div class="ag-search" data-js="search-box" data-close-parent="true">
                    <div class="ag-search__field">
                        <x-ag-icon name="search" />
                        <input type="text" id="mobile-search-input" placeholder="Cari game atau voucher"
                               aria-label="Cari game atau voucher" data-role="search-input" autocomplete="off">
                    </div>
                    <div class="ag-search__panel" data-role="search-results-panel" hidden>
                        <ul data-role="search-results-list"></ul>
                        <p class="ag-search__empty" data-role="search-empty-state" hidden>
                            Tidak ada hasil untuk &ldquo;<span data-role="search-empty-query"></span>&rdquo;.
                        </p>
                    </div>
                </div>
            </div>
        </div>

        <div class="ag-drawer__body">
            @foreach ($navItems as $item)
                <a href="{{ $item['href'] }}" data-role="mobile-drawer-link"
                   class="ag-drawer__link{{ $page === $item['key'] ? ' is-active' : '' }}">
                    <x-ag-icon :name="$item['icon']" /><span>{{ $item['label'] }}</span>
                </a>

                {{-- Mobile BERBEDA dari desktop: di drawer, Kalkulator jadi
                     submenu sendiri dan Leaderboard jadi menu utama sendiri —
                     keduanya TIDAK dibungkus "Lainnya". Disisipkan setelah
                     "Informasi & Berita". Hook data-role tetap sama (dipakai
                     main.js + aligo-ui.js) — tidak ada handler baru. --}}
                @if ($item['key'] === 'articles' && $calcItems->isNotEmpty())
                    <button type="button" class="ag-drawer__link{{ $page === 'calculator' ? ' is-active' : '' }}"
                            data-role="mobile-calc-toggle" aria-expanded="false">
                        <x-ag-icon name="calculator" /><span>Kalkulator</span><x-ag-icon name="caret" class="ag-chevron" />
                    </button>
                    <div class="ag-drawer__sub" data-role="mobile-calc-panel">
                        <div>
                            @foreach ($calcItems as $calc)
                                <a href="{{ $calc['href'] }}" data-role="mobile-drawer-link">{{ $calc['label'] }}</a>
                            @endforeach
                        </div>
                    </div>
                @endif

                @if ($item['key'] === 'articles')
                    <a href="{{ route('storefront.leaderboard') }}" data-role="mobile-drawer-link"
                       class="ag-drawer__link{{ $page === 'leaderboard' ? ' is-active' : '' }}">
                        <x-ag-icon name="trophy" /><span>Leaderboard</span>
                    </a>
                @endif
            @endforeach

            @auth('customer')
                @if ($accItems->isNotEmpty())
                    <p class="ag-drawer__label">AKUN SAYA</p>
                    @foreach ($accItems as $acc)
                        <a href="{{ $acc['href'] }}" data-role="mobile-drawer-link" class="ag-drawer__link">
                            <x-ag-icon :name="$acc['icon']" /><span>{{ $acc['label'] }}</span>
                        </a>
                    @endforeach
                @endif
                <form method="POST" action="{{ route('storefront.logout') }}" data-loading-title="Sedang keluar...">
                    @csrf
                    <button type="submit" class="ag-drawer__link ag-drawer__link--danger">
                        <x-ag-icon name="logout" /><span>Keluar</span>
                    </button>
                </form>
            @endauth

            <p class="ag-drawer__label">BANTUAN</p>
            <a href="{{ $wa }}" target="_blank" rel="noopener" class="ag-drawer__link" data-role="mobile-drawer-link">
                <x-ag-icon name="whatsapp" /><span>Chat admin</span>
            </a>
            @foreach ($legalItems as $legal)
                <a href="{{ $legal['href'] }}" class="ag-drawer__link" data-role="mobile-drawer-link">
                    <x-ag-icon :name="$legal['icon']" /><span>{{ $legal['label'] }}</span>
                </a>
            @endforeach
        </div>

        @guest('customer')
            <div class="ag-drawer__foot">
                <a href="{{ route('storefront.login') }}" class="ag-btn ag-btn--ghost ag-btn--block" data-role="mobile-drawer-link">Masuk</a>
                <a href="{{ route('storefront.register') }}" class="ag-btn ag-btn--primary ag-btn--block" data-role="mobile-drawer-link">Buat akun gratis</a>
            </div>
        @endguest
    </div>
</div>
