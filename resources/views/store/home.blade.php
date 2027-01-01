@extends('store.layouts.app', ['page' => 'home', 'bodyClass' => 'tgz-page'])

@section('title', 'Top Up Game Murah QRIS Otomatis 24 Jam — ALIGO')
@section('description', 'Top up game murah via QRIS tanpa login di ALIGO. Proses instan 24 jam untuk MLBB, Free Fire, PUBG, Magic Chess: Go Go, pulsa, e-wallet & token PLN.')
@section('canonical', route('storefront.home'))

@push('head')
    @php
        $lcpBanner = \Illuminate\Support\Facades\Schema::hasTable('banners')
            ? \App\Models\Banner::active()->ordered()->first()
            : null;
        $lcpDesktop = $lcpBanner?->image_url ?: \App\Support\Media::publicUrl('assets/aligo/banners/banner-topup-game-desktop.webp');
        $lcpMobile = $lcpBanner?->thumb_url ?: \App\Support\Media::publicUrl('assets/aligo/banners/banner-topup-game-mobile.webp');
    @endphp
    <link rel="preload" as="image" href="{{ $lcpDesktop }}" media="(min-width: 701px)" fetchpriority="high">
    <link rel="preload" as="image" href="{{ $lcpMobile }}" media="(max-width: 700px)" fetchpriority="high">
    <script type="application/ld+json">
        @php
            $seoBrand = config('storefront.brand', 'ALIGO');
            $seoHomeUrl = route('storefront.home');
            $seoLogoUrl = \App\Support\Media::publicUrl('assets/images/logo/logo-aligo-480.webp');
            $seoSameAs = array_values(array_filter([
                config('storefront.instagram'),
                config('storefront.tiktok'),
                config('storefront.facebook'),
            ]));
            $seoEmail = config('storefront.email');
            $seoContactPoint = array_filter([
                '@type' => 'ContactPoint',
                'contactType' => 'customer service',
                'email' => $seoEmail,
                'url' => route('storefront.contact'),
                'areaServed' => 'ID',
                'availableLanguage' => ['Indonesian'],
            ]);
            $seoOrganization = array_filter([
                '@type' => 'Organization',
                '@id' => $seoHomeUrl . '#organization',
                'name' => $seoBrand,
                'url' => $seoHomeUrl,
                'description' => 'Platform top up game, voucher digital, pulsa, paket data, saldo e-wallet, token listrik PLN, dan layanan API H2H otomatis 24 jam di Indonesia.',
                'areaServed' => ['@type' => 'Country', 'name' => 'Indonesia'],
                'knowsAbout' => [
                    'Top Up Game',
                    'Voucher Digital',
                    'Pulsa dan Paket Data',
                    'Saldo E-Wallet',
                    'Token Listrik PLN',
                    'API Top Up H2H',
                ],
                'logo' => [
                    '@type' => 'ImageObject',
                    'url' => $seoLogoUrl,
                    'width' => 480,
                    'height' => 137,
                ],
                'sameAs' => $seoSameAs !== [] ? $seoSameAs : null,
                'contactPoint' => [$seoContactPoint],
            ], static fn ($v) => $v !== null);
        @endphp
        {!! json_encode([
            '@@context' => 'https://schema.org',
            '@graph' => [
                $seoOrganization,
                [
                    '@type' => 'WebSite',
                    '@id' => $seoHomeUrl . '#website',
                    'name' => $seoBrand,
                    'url' => $seoHomeUrl,
                    'description' => 'Platform top up game, pulsa, paket data, e-wallet, token PLN, dan integrasi API H2H otomatis 24 jam di Indonesia.',
                    'publisher' => ['@id' => $seoHomeUrl . '#organization'],
                    'inLanguage' => 'id-ID',
                ],
            ],
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}
    </script>
@endpush


@php
    $popular = $popular ?? collect();
    $newest = $newest ?? collect();
    $catalogFilters = $catalogFilters ?? [];
    $firstFilter = $catalogFilters[0]['key'] ?? null;
    $hoverLogo = \App\Support\Media::publicUrl('assets/images/logo/logo-aligo-240.webp');
@endphp

@section('content')
    <main class="ag-main tgz-home">
        {{-- ======================= BANNER CAROUSEL ======================= --}}
        <section class="tgz-shell">
            <h1 class="tgz-sr">Top Up Game Murah &amp; Otomatis 24 Jam via QRIS</h1>
            @include('store.partials.promo-carousel')
        </section>

        {{-- ======================= TERLARIS ======================= --}}
        @if ($popular->isNotEmpty())
            <section class="tgz-section tgz-feature" id="terlaris" aria-labelledby="terlaris-title">
                <div class="tgz-shell">
                    <div class="tgz-sechead">
                        <div>
                            <h2 id="terlaris-title">Terlaris</h2>
                            @if ($popularIsReal ?? false)
                                <p>Produk dengan transaksi terbanyak dalam 30 hari terakhir.</p>
                            @else
                                <p>Pilihan produk ALIGO untuk top up cepat, diproses otomatis 24 jam.</p>
                            @endif
                        </div>
                    </div>
                    <div class="tgz-prow">
                        @foreach ($popular as $category)
                            @include('store.partials.catalog-card', ['category' => $category, 'hoverLogo' => $hoverLogo, 'eager' => $loop->index < 2])
                        @endforeach
                    </div>
                </div>
            </section>
        @endif

        {{-- ======================= BARU DIRILIS ======================= --}}
        @if ($newest->isNotEmpty())
            <section class="tgz-section tgz-feature" id="baru-dirilis" aria-labelledby="baru-title">
                <div class="tgz-shell">
                    <div class="tgz-sechead">
                        <div>
                            <h2 id="baru-title">Baru Dirilis</h2>
                            <p>Game dan layanan terbaru yang kini tersedia untuk top up instan.</p>
                        </div>
                    </div>
                    <div class="tgz-prow">
                        @foreach ($newest as $category)
                            @include('store.partials.catalog-card', ['category' => $category, 'hoverLogo' => $hoverLogo])
                        @endforeach
                    </div>
                </div>
            </section>
        @endif

        {{-- ======================= TOP UP LANGSUNG ======================= --}}
        <section class="tgz-section tgz-main-catalog" id="katalog">
            <div class="tgz-shell">
                <div class="tgz-sechead">
                    <div>
                        <h2>Top Up Langsung</h2>
                        <p>Seluruh katalog game, pulsa, dan paket data siap diproses otomatis 24 jam.</p>
                    </div>
                </div>

                <div class="tgz-toolbar">
                    <div class="tgz-tabs" role="tablist" aria-label="Kategori produk">
                        @foreach ($catalogFilters as $tab)
                            <button type="button" role="tab"
                                    class="tgz-tab{{ $tab['key'] === $firstFilter ? ' is-active' : '' }}"
                                    aria-selected="{{ $tab['key'] === $firstFilter ? 'true' : 'false' }}"
                                    data-tgz-tab="{{ $tab['key'] }}">{{ $tab['label'] }}</button>
                        @endforeach
                    </div>

                    <div class="tgz-search-inline tgz-search-pill">
                        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="11" cy="11" r="8"></circle>
                            <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                        </svg>
                        <input type="search" id="tgz-catalog-search" placeholder="Cari produk, voucher, atau layanan..." aria-label="Cari produk, voucher, atau layanan" autocomplete="off">
                    </div>
                </div>

                @foreach ($catalogFilters as $tab)
                    <div class="tgz-pgrid" data-tgz-panel="{{ $tab['key'] }}" @if ($tab['key'] !== $firstFilter) hidden @endif>
                        @foreach ($tab['categories'] as $category)
                            @include('store.partials.catalog-card', ['category' => $category, 'hoverLogo' => $hoverLogo])
                        @endforeach
                    </div>
                @endforeach

                <div class="tgz-showmore-wrap" id="tgz-showmore-wrap">
                    <button type="button" class="tgz-showmore-btn" id="tgz-showmore-btn">Selengkapnya</button>
                </div>

                <p id="tgz-empty-search" class="tgz-empty" hidden>Produk tidak ditemukan. Coba kata kunci lain.</p>
            </div>
        </section>
    </main>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/promo-carousel.js') }}?v={{ @filemtime(public_path('assets/js/promo-carousel.js')) }}" defer></script>
    <script nonce="{{ request()->attributes->get('csp_nonce') }}">
        (function () {
            var tabs = [].slice.call(document.querySelectorAll('[data-tgz-tab]'));
            var panels = [].slice.call(document.querySelectorAll('[data-tgz-panel]'));
            var searchInput = document.getElementById('tgz-catalog-search');
            var emptyNotice = document.getElementById('tgz-empty-search');
            var showMoreWrap = document.getElementById('tgz-showmore-wrap');
            var showMoreBtn = document.getElementById('tgz-showmore-btn');
            var activeKey = tabs.length ? tabs[0].getAttribute('data-tgz-tab') : 'semua';
            var limits = {};

            function getLimit(key) { return limits[key] || 12; }

            // Tanpa kata kunci: tampilkan panel tab aktif. Dengan kata kunci: cari di
            // SEMUA kategori lewat panel "semua" supaya tidak terbatas pada tab aktif.
            function applyFilter() {
                var query = searchInput ? searchInput.value.trim().toLowerCase() : '';
                var shownKey = query ? 'semua' : activeKey;
                var lim = getLimit(shownKey);
                var visibleCount = 0, totalMatches = 0;

                panels.forEach(function (panel) {
                    var isCurrent = panel.getAttribute('data-tgz-panel') === shownKey;
                    panel.hidden = !isCurrent;
                    if (!isCurrent) return;
                    [].forEach.call(panel.querySelectorAll('.tgz-pcard'), function (card) {
                        var hay = card.getAttribute('data-tgz-name') || '';
                        var match = !query || hay.indexOf(query) !== -1;
                        if (match) {
                            totalMatches++;
                            var ok = query ? true : totalMatches <= lim;
                            card.hidden = !ok;
                            if (ok) visibleCount++;
                        } else {
                            card.hidden = true;
                        }
                    });
                });

                if (showMoreWrap) showMoreWrap.hidden = !!query || totalMatches <= lim;
                if (emptyNotice) emptyNotice.hidden = visibleCount > 0 || !panels.length;
            }

            function selectTab(key) {
                var btn = tabs.filter(function (t) { return t.getAttribute('data-tgz-tab') === key; })[0];
                if (!btn) return false;
                activeKey = key;
                tabs.forEach(function (t) {
                    var on = t === btn;
                    t.classList.toggle('is-active', on);
                    t.setAttribute('aria-selected', on ? 'true' : 'false');
                });
                if (searchInput) searchInput.value = '';
                applyFilter();
                return true;
            }

            if (showMoreBtn) {
                showMoreBtn.addEventListener('click', function () {
                    limits[activeKey] = getLimit(activeKey) + 12;
                    applyFilter();
                });
            }
            tabs.forEach(function (btn) {
                btn.addEventListener('click', function () { selectTab(btn.getAttribute('data-tgz-tab')); });
            });
            if (searchInput) searchInput.addEventListener('input', applyFilter);

            // Klik banner: gulir ke katalog dan buka tab yang relevan (bila ada).
            document.addEventListener('click', function (e) {
                var a = e.target.closest ? e.target.closest('[data-promo-carousel] a[data-goto]') : null;
                if (!a) return;
                e.preventDefault();
                var goto = a.getAttribute('data-goto');
                var target = document.getElementById(goto) || document.getElementById('katalog');
                if (target.id === 'katalog') selectTab(goto);
                if (target) target.scrollIntoView({ behavior: 'smooth', block: 'start' });
            });

            applyFilter();
        })();
    </script>
@endpush
