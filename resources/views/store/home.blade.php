@extends('store.layouts.app', ['page' => 'home'])

@section('title', 'ALIGO — Top Up Game & Voucher Otomatis 24 Jam')
@section('description', 'Top up diamond, UC, dan voucher game dengan proses otomatis. Buka 24 jam, harga bersaing, dan metode pembayaran terlengkap di Indonesia.')
@section('canonical', route('storefront.home'))

@section('content')
    <main class="ag-main">
        <h1 class="ag-sr">ALIGO — Top Up Game Online Termurah</h1>

        {{-- ======================= BANNER ======================= --}}
        <section class="ag-banner">
            <div class="ag-banner__frame hero-carousel" data-js="hero-carousel" role="region"
                 aria-roledescription="carousel" aria-label="Banner promosi" tabindex="0">

                <div class="ag-banner__track" data-role="carousel-track">
                    @forelse ($banners as $index => $banner)
                        <div class="ag-banner__slide" aria-hidden="{{ $index === 0 ? 'false' : 'true' }}">
                            @if ($banner->link)
                                <a href="{{ $banner->link }}" target="_blank" rel="noopener noreferrer">
                                    <img src="/storage/{{ $banner->image_path }}" alt="{{ $banner->title }}"
                                         width="1080" height="424"
                                         loading="{{ $loop->first ? 'eager' : 'lazy' }}"
                                         @if ($loop->first) fetchpriority="high" @endif>
                                </a>
                            @else
                                <img src="/storage/{{ $banner->image_path }}" alt="{{ $banner->title }}"
                                     width="1080" height="424"
                                     loading="{{ $loop->first ? 'eager' : 'lazy' }}"
                                     @if ($loop->first) fetchpriority="high" @endif>
                            @endif
                        </div>
                    @empty
                        <div class="ag-banner__slide" aria-hidden="false">
                            <img src="{{ asset('assets/images/general/hero-banner.webp') }}" alt="ALIGO — Top Up Games"
                                 width="1080" height="424" fetchpriority="high">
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

        {{-- ======================= AKSES CEPAT =======================
             Daftar TETAP — sama dengan aligo-statuc-new/index.php
             (assets/data/quicklinks.json), bukan hasil query. Ikonnya aset
             flat di public/assets/images/quicklinks, bukan foto produk. --}}
        @if (filled($quickLinks))
            <section class="ag-section ag-section--tight">
                <div class="ag-shell">
                    <div class="ag-sechead">
                        <div>
                            <h2>&#128293; Layanan Digital Terfavorit</h2>
                            <p>Pulsa, token listrik, e-wallet, sampai voucher premium. Transaksi sukses dalam hitungan detik.</p>
                        </div>
                    </div>
                    <div class="ag-rail">
                        @foreach ($quickLinks as $link)
                            <a class="ag-chip" href="{{ route('storefront.product', $link['category']->slug) }}">
                                <img src="{{ asset('assets/images/quicklinks/' . $link['icon']) }}" alt=""
                                     loading="lazy" width="22" height="22">
                                <span>{{ $link['label'] }}</span>
                            </a>
                        @endforeach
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
                                @include('store.partials.popular-card', ['category' => $category])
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
                        <div class="catalog-tabs" role="tablist" aria-label="Kategori produk">
                            @foreach ($tabs as $kind => $tab)
                                <button type="button" role="tab" id="catalog-tab-{{ $kind }}"
                                        aria-controls="catalog-panel-{{ $kind }}"
                                        aria-selected="{{ $loop->first ? 'true' : 'false' }}"
                                        class="catalog-tab{{ $loop->first ? ' is-active' : '' }}"
                                        data-role="catalog-tab" data-tab="{{ $kind }}">{{ $tab['label'] }}</button>
                            @endforeach
                        </div>
                    @endif

                    @forelse ($tabs as $kind => $tab)
                        <div id="catalog-panel-{{ $kind }}" role="tabpanel"
                             aria-labelledby="catalog-tab-{{ $kind }}" data-role="catalog-panel"
                             data-tab="{{ $kind }}" @unless ($loop->first) hidden @endunless>

                            <div class="product-grid" data-role="product-grid">
                                @foreach ($tab['categories'] as $category)
                                    @include('store.partials.category-card', [
                                        'category'  => $category,
                                        'collapsed' => $loop->index >= $perPage,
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

            {{-- ======================= KABAR =======================
                 Konten TETAP dari config('storefront.news') — lihat catatan
                 di config/storefront.php. Bukan modul berita database. --}}
            @php
                $newsItems = config('storefront.news', []);
                $monthShortId = [
                    '01' => 'Jan', '02' => 'Feb', '03' => 'Mar', '04' => 'Apr',
                    '05' => 'Mei', '06' => 'Jun', '07' => 'Jul', '08' => 'Agu',
                    '09' => 'Sep', '10' => 'Okt', '11' => 'Nov', '12' => 'Des',
                ];
            @endphp
            @if (filled($newsItems))
                <section class="ag-section" id="kabar">
                    <div class="ag-shell">
                        <div class="ag-sechead">
                            <div>
                                <h2>&#128226; Pusat Informasi &amp; Berita</h2>
                                <p>Pantau update produk, pilihan pembayaran terbaru, dan informasi penting lainnya di sini.</p>
                            </div>
                        </div>

                        <div class="ag-news">
                            @foreach ($newsItems as $item)
                                @php
                                    $ts = strtotime($item['date']);
                                    $fit = $item['fit'] ?? 'cover';
                                @endphp
                                <article class="ag-news__card">
                                    @if (!empty($item['image']))
                                        <div class="ag-news__thumb ag-news__thumb--{{ $fit }}">
                                            <img src="{{ asset('assets/images/' . $item['image']) }}" alt="" loading="lazy">
                                            <span class="ag-news__cat">{{ $item['category'] }}</span>
                                        </div>
                                    @endif

                                    <div class="ag-news__body">
                                        <time class="ag-news__date" datetime="{{ $item['date'] }}">
                                            {{ date('d', $ts) }} {{ $monthShortId[date('m', $ts)] ?? '' }} {{ date('Y', $ts) }}
                                        </time>
                                        {{-- Belum ada halaman detail berita, jadi judul tidak ditautkan
                                             ke mana pun — href="#" akan terlihat seperti tombol rusak. --}}
                                        <h3>{{ $item['title'] }}</h3>
                                        <p>{{ $item['excerpt'] }}</p>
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
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/hero-carousel.js') }}"></script>
    <script src="{{ asset('assets/js/storefront-home.js') }}"></script>
@endpush
