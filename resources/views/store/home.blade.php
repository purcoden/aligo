@extends('store.layouts.app', ['page' => 'home'])

@section('title', 'ALIGO — Top Up Game & Voucher Otomatis 24 Jam')
@section('description', 'Top up diamond, UC, dan voucher game dengan proses otomatis. Buka 24 jam, harga bersaing, dan metode pembayaran terlengkap di Indonesia.')
@section('canonical', route('storefront.home'))

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/flash-sale.css') }}?v={{ @filemtime(public_path('assets/css/flash-sale.css')) }}">
    {{-- Open Graph & Twitter Card — dipisah dari <title>/<meta description>
         supaya preview link beranda di WhatsApp/Facebook/Twitter terkontrol,
         bukan mengambil <h1>/paragraf pertama secara acak seperti kalau
         tidak diisi sama sekali. --}}
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ config('storefront.brand') }}">
    <meta property="og:title" content="ALIGO — Top Up Game & Voucher Otomatis 24 Jam">
    <meta property="og:description" content="Top up diamond, UC, dan voucher game dengan proses otomatis. Buka 24 jam, harga bersaing, dan metode pembayaran terlengkap di Indonesia.">
    <meta property="og:url" content="{{ route('storefront.home') }}">
    <meta property="og:image" content="{{ asset('assets/images/general/hero-banner.webp') }}">

    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="ALIGO — Top Up Game & Voucher Otomatis 24 Jam">
    <meta name="twitter:description" content="Top up diamond, UC, dan voucher game dengan proses otomatis. Buka 24 jam, harga bersaing.">
    <meta name="twitter:image" content="{{ asset('assets/images/general/hero-banner.webp') }}">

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
            '@context' => 'https://schema.org',
            '@type' => 'Organization',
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
        ]) !!}
    </script>
@endpush

@section('content')
    <main class="ag-main">
        <h1 class="ag-sr">ALIGO — Top Up Game Online Termurah</h1>


        {{-- ======================= BANNER ======================= --}}
        <section class="ag-banner">
            <div class="ag-banner__frame hero-carousel" data-js="hero-carousel" role="region"
                 aria-roledescription="carousel" aria-label="Banner promosi" tabindex="0">

                <div class="ag-banner__track" data-role="carousel-track">
                    {{-- sizes mengikuti .ag-banner__frame: penuh dikurangi padding 16px
                         kiri-kanan di mobile, mentok --ag-shell (1200px) di desktop.
                         Mobile (DPR 2-3) mengambil varian 960w, bukan original 1974w. --}}
                    @php $bannerSizes = '(min-width: 1248px) 1200px, calc(100vw - 32px)'; @endphp

                    @forelse ($banners as $index => $banner)
                        <div class="ag-banner__slide" @if ($index > 0) inert @endif>
                            @if ($banner->link)
                                <a href="{{ $banner->link }}" target="_blank" rel="noopener noreferrer">
                            @endif
                            <img src="{{ $banner->image_url }}"
                                 @if ($banner->srcset) srcset="{{ $banner->srcset }}" sizes="{{ $bannerSizes }}" @endif
                                 alt="{{ $banner->title }}" width="1080" height="424"
                                 @if ($loop->first) fetchpriority="high" @else loading="lazy" decoding="async" @endif>
                            @if ($banner->link)
                                </a>
                            @endif
                        </div>
                    @empty
                        <div class="ag-banner__slide">
                            <img src="{{ asset('assets/images/general/hero-banner.webp') }}"
                                 srcset="{{ asset('assets/images/general/hero-banner-960.webp') }} 960w, {{ asset('assets/images/general/hero-banner.webp') }} 1974w"
                                 sizes="{{ $bannerSizes }}"
                                 alt="ALIGO — Top Up Games" width="1080" height="424" fetchpriority="high">
                        </div>
                    @endforelse
                </div>

                @if ($banners->count() > 1)
                    <button type="button" class="ag-banner__arrow ag-banner__arrow--prev"
                            data-role="carousel-prev" aria-label="Banner sebelumnya">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                             stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="m15 18-6-6 6-6" />
                        </svg>
                    </button>
                    <button type="button" class="ag-banner__arrow ag-banner__arrow--next"
                            data-role="carousel-next" aria-label="Banner selanjutnya">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                             stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="m9 18 6-6-6-6" />
                        </svg>
                    </button>

                    <div class="ag-banner__dots" data-role="carousel-dots">
                        @foreach ($banners as $index => $banner)
                            <button type="button" data-role="carousel-dot"
                                    class="carousel-dot{{ $index === 0 ? ' is-active' : '' }}"
                                    aria-current="{{ $index === 0 ? 'true' : 'false' }}"
                                    aria-label="Ke banner {{ $index + 1 }}"></button>
                        @endforeach
                    </div>
                @endif
            </div>
        </section>

        {{-- ======================= FLASH SALE =======================
             Menggantikan "Layanan Digital Terfavorit" (daftar tetap config/storefront.php
             'quicklinks' tidak dihapus, hanya tidak dirender di sini). Dikelola di
             /admin/flash-sales. Tidak dirender sama sekali bila tidak ada item yang
             valid (nonaktif / belum mulai / berakhir / kuota habis) — lihat
             FlashSalePricing::homepageItems().

             Marquee kanan -> kiri tanpa putus: satu "setengah" berisi daftar kartu
             (diulang bila terlalu sedikit untuk memenuhi layar), lalu ditulis dua
             kali; animasi menggeser track tepat -50%. Salinan di luar daftar asli
             diberi aria-hidden + inert (lihat partial flash-card). Countdown dihitung
             dari epoch server (data-server-now), bukan jam perangkat. --}}
        @if ($flashItems->isNotEmpty())
            @php
                $repeat   = max(1, (int) ceil(8 / $flashMarquee->count()));
                $earliest = $flashItems->min(fn ($i) => $i->flashSale->ends_at->getTimestamp()) * 1000;
                $duration = max(24, $flashMarquee->count() * $repeat * 5);
            @endphp
            <section class="ag-section ag-section--tight" data-role="flash-sale"
                     data-server-now="{{ now()->getTimestamp() * 1000 }}" aria-labelledby="flash-sale-title">
                <div class="ag-shell">
                    <div class="flash-panel">
                        <div class="flash-head">
                            <div class="flash-head__text">
                                <h2 id="flash-sale-title">&#9889; Flash Sale</h2>
                                <p>Harga spesial, kuota terbatas. Buruan sebelum waktunya habis!</p>
                            </div>
                            <div class="flash-countdown" data-role="flash-countdown" data-end="{{ $earliest }}" role="timer"
                                 aria-label="Sisa waktu Flash Sale">
                                <span class="flash-countdown__unit"><b data-unit="d">00</b><small>Hari</small></span>
                                <span class="flash-countdown__unit"><b data-unit="h">00</b><small>Jam</small></span>
                                <span class="flash-countdown__unit"><b data-unit="m">00</b><small>Menit</small></span>
                                <span class="flash-countdown__unit"><b data-unit="s">00</b><small>Detik</small></span>
                            </div>
                        </div>

                        <div class="flash-marquee" data-role="flash-marquee" style="--flash-duration: {{ $duration }}s">
                            <div class="flash-track">
                                @foreach ([false, true] as $isCopy)
                                    <ul class="flash-half" @if ($isCopy) aria-hidden="true" @else aria-label="Daftar produk Flash Sale" @endif>
                                        @for ($r = 0; $r < $repeat; $r++)
                                            @foreach ($flashMarquee as $item)
                                                @include('store.partials.flash-card', [
                                                    'item'      => $item,
                                                    'duplicate' => $isCopy || $r > 0,
                                                ])
                                            @endforeach
                                        @endfor
                                    </ul>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        @endif

        <div class="home-sections">
            {{-- ======================= POPULER ======================= --}}
            @if ($popular->isNotEmpty())
                <section class="ag-section">
                    <div class="ag-shell">
                        <div class="ag-sechead">
                            <div>
                                <h2>&#128293; Paling Laris Bulan Ini</h2>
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
                            <h2>&#128722; Pilih & Transaksi Sekali Klik</h2>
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
                                <h2>&#128226; Informasi &amp; Berita</h2>
                                <p>Pantau update produk, pilihan pembayaran terbaru, dan informasi penting lainnya di sini.</p>
                            </div>
                            <a href="{{ route('storefront.articles.index') }}">Lihat semua</a>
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
                    </div>
                </section>
            @endif

            {{-- ======================= KEUNGGULAN ======================= --}}
            <section class="ag-section" id="keunggulan">
                <div class="ag-shell">
                    <div class="ag-sechead">
                        <div>
                            <h2>&#9889; Alasan Memilih ALIGO</h2>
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

    {{-- Notifikasi "social proof" (dummy). Data produk/item dari katalog nyata;
         nama & waktu dikarang di social-proof.js. Tidak ada data transaksi. --}}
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
        <script src="{{ asset('assets/js/social-proof.js') }}"></script>
    @endif
@endpush