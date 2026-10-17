@extends('store.layouts.app', ['page' => 'home'])

@section('title', 'Top Up Game, Voucher, Pulsa & Token PLN Otomatis — ALIGO')
@section('description', 'Top up diamond, UC, dan voucher game, plus paket data, token PLN, dan saldo e-wallet di ALIGO. Diproses otomatis, buka 24 jam, bayar via QRIS atau e-wallet.')
@section('canonical', route('storefront.home'))

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/flash-sale.css') }}?v={{ @filemtime(public_path('assets/css/flash-sale.css')) }}">
    {{-- Open Graph & Twitter Card dibuat otomatis oleh partials/seo-meta dari
         section title/description di atas. --}}

    {{-- JSON-LD Organization — membantu Google memahami identitas brand.
         Tidak ada input pengguna yang masuk ke sini (semua nilai berasal
         dari config), jadi json_encode polos aman dipakai tanpa perlu
         flag JSON_HEX_* seperti di halaman artikel/produk.

         Skema WebSite + SearchAction ("sitelinks search box") sengaja TIDAK
         disertakan: itu skema yang menjanjikan Google bahwa
         /?q={search_term_string} adalah endpoint pencarian yang bisa
         dipakai langsung dari hasil pencarian. Pencarian di situs ini
         berupa dropdown JavaScript yang memanggil /katalog/cari, bukan
         halaman yang menerima query string — mengklaim skema itu berarti
         menjanjikan sesuatu yang tidak benar-benar berfungsi. --}}
    <script type="application/ld+json">
        {!! json_encode([
            '@@context' => 'https://schema.org',
            '@graph' => [
                [
                    '@type' => 'Organization',
                    '@id' => route('storefront.home') . '#organization',
                    'name' => config('storefront.brand'),
                    'url' => route('storefront.home'),
                    'logo' => asset('assets/images/general/logo.webp'),
                    'sameAs' => array_values(array_filter([
                        config('storefront.instagram'),
                        config('storefront.tiktok'),
                        config('storefront.facebook'),
                    ])),
                    'contactPoint' => [
                        '@type' => 'ContactPoint',
                        'contactType' => 'customer service',
                        'url' => config('storefront.whatsapp.link'),
                        'availableLanguage' => ['Indonesian'],
                    ],
                ],
                [
                    '@type' => 'WebSite',
                    '@id' => route('storefront.home') . '#website',
                    'name' => config('storefront.brand'),
                    'url' => route('storefront.home'),
                    'inLanguage' => 'id-ID',
                    'publisher' => ['@id' => route('storefront.home') . '#organization'],
                ],
                // Cermin section "Paling Laris" yang tampil; memakai $popular yang
                // sudah dimuat controller (tanpa query tambahan).
                ...($popular->isNotEmpty() ? [[
                    '@type' => 'ItemList',
                    'name' => 'Paling Laris Bulan Ini',
                    'itemListElement' => $popular->values()->map(fn ($c, $i) => [
                        '@type' => 'ListItem',
                        'position' => $i + 1,
                        'name' => $c->label,
                        'url' => route('storefront.product', $c->slug),
                    ])->all(),
                ]] : []),
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}
    </script>
@endpush

@section('content')
    <main class="ag-main">
        {{-- ======================= BANNER ======================= --}}
        <section class="ag-banner">
            @include('store.partials.hero-banner', ['banners' => $banners])
        </section>

        {{-- ======================= PENGANTAR SEO =======================
             Tepat di bawah banner utama dan sebelum Flash Sale/katalog. Teks biasa yang terlihat penuh — bukan
             tersembunyi. Satu-satunya <h1> halaman ini. --}}
        <section class="ag-intro" aria-labelledby="home-intro-title">
            <div class="ag-shell">
                {{-- Dua kolom: teks kiri, maskot kanan (menunjuk ke teks). Maskot dekoratif; H1 tetap satu. --}}
                <div class="ag-intro__grid">
                    <h1 id="home-intro-title" class="ag-intro__title">{{ config('storefront.home_intro.h1') }}</h1>
                    <p class="ag-intro__lead">{{ config('storefront.home_intro.lead') }}</p>
                    <p class="ag-intro__detail">{{ config('storefront.home_intro.detail') }}</p>
                    <div class="ag-intro__mascot">
                        <img src="{{ asset('assets/images/logo/logo.webp') }}"
                             srcset="{{ asset('assets/images/logo/logo-420.webp') }} 420w, {{ asset('assets/images/logo/logo.webp') }} 840w"
                             sizes="(min-width: 768px) 380px, 36vw"
                             width="840" height="698" alt="" loading="lazy" decoding="async">
                    </div>
                </div>
            </div>
        </section>

        {{-- ======================= FLASH SALE =======================
             Lihat partial flash-marquee (satu produk = satu kartu). --}}
        @include('store.partials.flash-marquee', ['flashItems' => $flashItems, 'flashMarquee' => $flashMarquee])

        <div class="home-sections">
            {{-- ======================= POPULER ======================= --}}
            @if ($popular->isNotEmpty())
                <section class="ag-section">
                    <div class="ag-shell">
                        <div class="ag-sechead">
                            <div>
                                <h2><span aria-hidden="true">&#128293;</span> Paling Laris Bulan Ini</h2>
                                <p>Produk dengan transaksi tersukses terbanyak. Harga hemat, otomatis masuk dalam hitungan detik.</p>
                            </div>
                        </div>
                        <ul class="popular-grid" data-role="popular-grid">
                            @foreach ($popular as $category)
                                @include('store.partials.popular-card', ['category' => $category, 'flash' => $flashByCategory->get($category->id)])
                            @endforeach
                        </ul>
                    </div>
                </section>
            @endif

            {{-- ======================= KATALOG =======================
                 Kartu dirender server-side, bukan di-fetch dari JSON seperti
                 versi statis: katalognya ratusan kategori, dan HTML-nya jauh
                 lebih murah daripada satu request tambahan per klik tab. --}}
            <section class="ag-section" id="katalog">
                <div class="ag-shell">
                    <div class="ag-sechead">
                        <div>
                            <h2><span aria-hidden="true">&#128722;</span> Pilih Game &amp; Voucher untuk Top Up</h2>
                            <p>Masukkan data tujuan, bayar, dan pesanan langsung diproses otomatis.</p>
                        </div>
                    </div>

                    @if (count($tabs) > 1)
                        {{-- Wrapper pembawa petunjuk geser (fade + tombol chevron klik) untuk
                             baris tab yang di mobile bisa di-swipe; state-nya ditulis
                             hscroll-hint.js ke data-hscroll, dan tombol chevron di-wire klik
                             oleh berkas yang sama (window.AgHscroll.attach). Daftar tab,
                             urutannya, dan logika filternya tidak berubah. --}}
                        <div class="ag-hscroll ag-hscroll--tabs" data-role="hscroll" data-hscroll="none">
                            <div class="catalog-tabs ag-hscroll__viewport" role="tablist"
                                 aria-label="Kategori produk" data-role="hscroll-viewport">
                                @foreach ($tabs as $groupKey => $tab)
                                    <button type="button" role="tab" id="catalog-tab-{{ $groupKey }}"
                                            aria-controls="catalog-panel-{{ $groupKey }}"
                                            aria-selected="{{ $loop->first ? 'true' : 'false' }}"
                                            class="catalog-tab{{ $loop->first ? ' is-active' : '' }}"
                                            data-role="catalog-tab" data-tab="{{ $groupKey }}">{{ $tab['label'] }}</button>
                                @endforeach
                            </div>

                            <button type="button" class="ag-hscroll__cue ag-hscroll__cue--start"
                                    aria-label="Geser kategori ke kiri" tabindex="-1">
                                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor"
                                     stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                    <polyline points="15 18 9 12 15 6"></polyline>
                                </svg>
                            </button>
                            <button type="button" class="ag-hscroll__cue ag-hscroll__cue--end"
                                    aria-label="Geser kategori ke kanan" tabindex="-1">
                                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor"
                                     stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                    <polyline points="9 18 15 12 9 6"></polyline>
                                </svg>
                            </button>
                        </div>
                    @endif

                    @forelse ($tabs as $groupKey => $tab)
                        <div id="catalog-panel-{{ $groupKey }}" role="tabpanel"
                             aria-labelledby="catalog-tab-{{ $groupKey }}" data-role="catalog-panel"
                             data-tab="{{ $groupKey }}" @unless ($loop->first) hidden @endunless>

                            <div class="product-grid" data-role="product-grid">
                                @foreach ($tab['categories'] as $category)
                                    @include('store.partials.category-card', [
                                        'category'  => $category,
                                        'collapsed' => $loop->index >= $perPage,
                                        'flash'     => $flashByCategory->get($category->id),
                                    ])
                                @endforeach
                            </div>

                            <div class="load-more-wrap">
                                <button type="button" class="load-more-btn" data-role="load-more-btn"
                                        @unless ($tab['categories']->count() > $perPage) hidden @endunless>
                                    Tampilkan lainnya
                                </button>
                            </div>
                        </div>
                    @empty
                        <p class="ag-empty-state">Belum ada produk yang tersedia saat ini.</p>
                    @endforelse
                </div>
            </section>

            {{-- ======================= INFORMASI & BERITA =======================
                 Sebelumnya konten tetap dari config('storefront.news'); sekarang
                 dari tabel articles (modul CRUD admin) — lihat
                 StorefrontController::home()/articles()/articleShow(). --}}
            @php
                $monthShortId = [
                    1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun',
                    7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
                ];
            @endphp
            @if ($articles->isNotEmpty())
                <section class="ag-section" id="kabar">
                    <div class="ag-shell">
                        <div class="ag-sechead">
                            <div>
                                <h2><span aria-hidden="true">&#128226;</span> Informasi &amp; Berita</h2>
                                <p>Pantau update produk, pilihan pembayaran terbaru, dan informasi penting lainnya di sini.</p>
                            </div>
                        </div>

                        <div class="ag-news">
                            @foreach ($articles as $item)
                                <article class="ag-news__card">
                                    <a href="{{ route('storefront.articles.show', $item->slug) }}" class="ag-news__thumb ag-news__thumb--cover">
                                        <img src="{{ $item->thumb_url }}" alt="{{ $item->title }}" width="480" height="300" loading="lazy" decoding="async">
                                        <span class="ag-news__cat">{{ $item->category }}</span>
                                    </a>

                                    <div class="ag-news__body">
                                        <time class="ag-news__date" datetime="{{ $item->published_at->toDateString() }}">
                                            {{ $item->published_at->format('d') }} {{ $monthShortId[(int) $item->published_at->format('n')] }} {{ $item->published_at->format('Y') }}
                                        </time>
                                        <h3><a href="{{ route('storefront.articles.show', $item->slug) }}">{{ $item->title }}</a></h3>
                                        <p>{{ $item->excerpt }}</p>
                                    </div>
                                </article>
                            @endforeach
                        </div>

                        <a href="{{ route('storefront.articles.index') }}" class="ag-btn ag-btn--ghost ag-btn--block ag-btn--lg" style="margin-top: 18px">Lihat semua berita</a>
                    </div>
                </section>
            @endif

            {{-- ======================= KEUNGGULAN ======================= --}}
            <section class="ag-section" id="keunggulan">
                <div class="ag-shell">
                    <div class="ag-sechead">
                        <div>
                            <h2><span aria-hidden="true">&#9889;</span> Alasan Memilih ALIGO</h2>
                            <p>Komitmen kami memberikan kenyamanan dan kecepatan di setiap transaksimu.</p>
                        </div>
                    </div>

                    <div class="ag-why">
                        @foreach (config('storefront.advantages') as $adv)
                            <div class="ag-why__card">
                                <span class="ag-why__icon ag-why__icon--{{ $adv['tone'] }}">
                                    <x-ag-icon :name="$adv['icon']" />
                                </span>
                                <h3>{{ $adv['title'] }}</h3>
                                <p>{{ $adv['text'] }}</p>
                            </div>
                        @endforeach
                    </div>
                </div>
            </section>

            {{-- ======================= METODE BAYAR ======================= --}}
            @php $paymentLogos = config('storefront.payment_logos', []); @endphp
            @if (filled($paymentLogos))
                <section class="ag-section" id="metode-bayar">
                    <div class="ag-shell">
                        <div class="ag-sechead">
                            <div>
                                <h2>Metode pembayaran</h2>
                                <p>Bayar lewat QRIS, e-wallet, virtual account, transfer bank, atau gerai retail.</p>
                            </div>
                        </div>

                        <ul class="ag-paygrid">
                            @foreach ($paymentLogos as $logo)
                                <li class="ag-paygrid__item">
                                    <img src="{{ asset('assets/images/payment/' . $logo['file']) }}"
                                         alt="{{ $logo['name'] }}" loading="lazy">
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </section>
            @endif
        </div>
    </main>

    {{-- Notifikasi pembelian: transaksi sukses NYATA (nama depan saja) untuk produk yang masih aktif
         (App\Support\SocialProofFeed). Kosong = tidak dirender. --}}
    @php($proofCfg = config('storefront.social_proof'))
    @if (!empty($proofCfg['enabled']) && filled($socialProof))
        <div class="ag-proof" data-role="social-proof" hidden
             data-first-delay="{{ (int) $proofCfg['first_delay'] }}"
             data-interval-min="{{ (int) $proofCfg['interval_min'] }}"
             data-interval-max="{{ (int) $proofCfg['interval_max'] }}"
             data-visible="{{ (int) $proofCfg['visible'] }}"
             role="status" aria-live="polite">
            <button type="button" class="ag-proof__close" data-role="social-proof-close"
                    aria-label="Tutup notifikasi">&times;</button>
            <div class="ag-proof__body">
                <span class="ag-proof__name" data-role="social-proof-name"></span>
                <span class="ag-proof__text" data-role="social-proof-text"></span>
                <span class="ag-proof__meta" data-role="social-proof-meta"></span>
            </div>
        </div>
        <script type="application/json" data-role="social-proof-data">@json($socialProof, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)</script>
    @endif
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/hero-carousel.js') }}"></script>
    <script src="{{ asset('assets/js/storefront-home.js') }}"></script>
    @if ($flashItems->isNotEmpty())
        <script src="{{ asset('assets/js/flash-sale.js') }}?v={{ @filemtime(public_path('assets/js/flash-sale.js')) }}" defer></script>
    @endif
    {{-- hscroll-hint.js sekarang bagian dari $jsBundle (lihat layouts/app.blade.php)
         supaya window.AgHscroll tersedia di semua halaman storefront, bukan cuma
         beranda — tidak perlu dimuat lagi di sini. --}}
    @if (!empty(config('storefront.social_proof.enabled')) && filled($socialProof))
        <script src="{{ asset('assets/js/social-proof.js') }}?v={{ @filemtime(public_path('assets/js/social-proof.js')) }}"></script>
    @endif
@endpush