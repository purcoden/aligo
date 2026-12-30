@php
    $brand = config('storefront.brand', 'ALIGO');
    $igLink = config('storefront.instagram', 'https://www.instagram.com/aligo.topup');
    $h2hCssVer = is_file(public_path('css/aligo-h2h.css')) ? '?v=' . filemtime(public_path('css/aligo-h2h.css')) : '';
@endphp
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#090C11">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @php
        $h2hTitle = "Mitra H2H {$brand} — Integrasi API Top Up & Produk Digital";
        $h2hDescription = "Jadi bagian dari Mitra H2H {$brand}. Integrasikan katalog top-up game, pulsa, data, e-wallet, dan PLN langsung ke website atau aplikasi Anda melalui API {$brand}.";
        $h2hCanonical = route('storefront.h2h');
        $h2hOgImage = \App\Support\Media::publicUrl('assets/aligo/banners/banner-topup-game-desktop.webp');
    @endphp
    <title>{{ $h2hTitle }}</title>
    <meta name="description" content="{{ $h2hDescription }}">
    <link rel="canonical" href="{{ $h2hCanonical }}">
    <meta property="og:site_name" content="{{ $brand }}">
    <meta property="og:locale" content="id_ID">
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ $h2hTitle }}">
    <meta property="og:description" content="{{ $h2hDescription }}">
    <meta property="og:url" content="{{ $h2hCanonical }}">
    <meta property="og:image" content="{{ $h2hOgImage }}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $h2hTitle }}">
    <meta name="twitter:description" content="{{ $h2hDescription }}">
    <meta name="twitter:image" content="{{ $h2hOgImage }}">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" href="{{ \App\Support\Media::publicUrl('assets/seo/favicon-48x48.png') }}" type="image/png" sizes="48x48">
    <link rel="icon" href="{{ \App\Support\Media::publicUrl('assets/seo/favicon-32x32.png') }}" type="image/png" sizes="32x32">
    <link rel="icon" href="{{ \App\Support\Media::publicUrl('assets/seo/favicon-16x16.png') }}" type="image/png" sizes="16x16">
    <link rel="apple-touch-icon" href="{{ \App\Support\Media::publicUrl('assets/seo/apple-touch-icon.png') }}">
    <script type="application/ld+json">
        {!! json_encode([
            '@@context' => 'https://schema.org',
            '@graph' => [
                [
                    '@type' => 'WebPage',
                    '@id' => $h2hCanonical . '#webpage',
                    'name' => $h2hTitle,
                    'description' => $h2hDescription,
                    'url' => $h2hCanonical,
                    'isPartOf' => ['@id' => route('storefront.home') . '#website'],
                    'inLanguage' => 'id-ID',
                ],
                [
                    '@type' => 'BreadcrumbList',
                    'itemListElement' => [
                        ['@type' => 'ListItem', 'position' => 1, 'name' => 'Beranda', 'item' => route('storefront.home')],
                        ['@type' => 'ListItem', 'position' => 2, 'name' => 'Mitra H2H & API', 'item' => $h2hCanonical],
                    ],
                ],
            ],
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}
    </script>
    <link rel="stylesheet" href="{{ asset('css/aligo-h2h.css') }}{{ $h2hCssVer }}">
</head>
<body class="aligo-h2h-standalone">

    {{-- 1. HEADER & NAVIGASI --}}
    <header class="h2h-header">
        <div class="h2h-container h2h-header__inner">
            <a href="{{ route('storefront.home') }}" class="h2h-header__logo" aria-label="{{ $brand }} Home">
                <img src="{{ \App\Support\Media::publicUrl('assets/images/logo/logo-aligo-240.webp') }}"
                     srcset="{{ \App\Support\Media::publicUrl('assets/images/logo/logo-aligo-240.webp') }} 240w, {{ \App\Support\Media::publicUrl('assets/images/logo/logo-aligo-480.webp') }} 480w"
                     sizes="126px"
                     alt="{{ $brand }}"
                     width="126"
                     height="36"
                     loading="eager">
            </a>

            <div class="h2h-header__actions">
                <button type="button" class="h2h-btn h2h-btn--primary h2h-btn--icon" data-h2h-reg-modal-open aria-haspopup="dialog" aria-controls="h2h-reg-modal">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="19" y1="8" x2="19" y2="14"/><line x1="22" y1="11" x2="16" y2="11"/></svg>
                    <span class="h2h-label-desktop">Daftar H2H</span>
                    <span class="h2h-label-mobile">Daftar</span>
                </button>
                <span class="h2h-region-pill" aria-label="Region Indonesia IDR">
                    <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><clipPath id="idFlag"><circle cx="12" cy="12" r="10"/></clipPath><g clip-path="url(#idFlag)"><rect width="24" height="12" fill="#DC2626"/><rect y="12" width="24" height="12" fill="#FFFFFF"/></g></svg>
                    <span>IDR</span>
                </span>
            </div>
        </div>
    </header>

    <main>
        {{-- 2. HERO SECTION --}}
        <section class="h2h-hero" aria-labelledby="h2h-hero-title">
            <div class="h2h-container">
                <div class="h2h-hero__inner">
                    <h1 id="h2h-hero-title" class="h2h-hero__title">
                        Jadi Bagian dari <span class="h2h-hero__highlight">Mitra H2H {{ $brand }}</span>, Nikmati Harga Terbaik, dan Raih Keberhasilan Bersama!
                    </h1>
                    <p class="h2h-hero__desc">
                        Hubungkan website, aplikasi, atau server top-up Anda langsung ke katalog produk digital {{ $brand }} melalui integrasi API Host to Host (H2H). Dapatkan harga kompetitif dan proses otomatis untuk pengalaman berbisnis yang menguntungkan!
                    </p>
                    <div class="h2h-hero__ctas">
                        <button type="button" class="h2h-btn h2h-btn--primary h2h-btn--icon" data-h2h-reg-modal-open aria-haspopup="dialog" aria-controls="h2h-reg-modal">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="19" y1="8" x2="19" y2="14"/><line x1="22" y1="11" x2="16" y2="11"/></svg>
                            Bergabung Sekarang!
                        </button>
                        <a href="{{ route('storefront.contact') }}" class="h2h-btn h2h-btn--secondary h2h-btn--icon">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                            Hubungi Kami
                        </a>
                        <a href="#price-list" class="h2h-btn h2h-btn--secondary h2h-btn--icon">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M16 8h-6a2 2 0 1 0 0 4h4a2 2 0 1 1 0 4H8"/><path d="M12 18V6"/></svg>
                            Daftar Harga
                        </a>
                    </div>
                </div>
            </div>
        </section>

        {{-- 3. PROSES PENDAFTARAN (3 LANGKAH) --}}
        <section class="h2h-steps" aria-labelledby="h2h-steps-title">
            <div class="h2h-container">
                <div class="h2h-section-head">
                    <h2 class="h2h-eyebrow">Proses Pendaftaran</h2>
                    <p id="h2h-steps-title" class="h2h-section-title">Cukup Mendaftar dan Deposit Saldo Mitra!</p>
                    <p class="h2h-section-desc">
                        Proses pendaftaran dan onboarding menjadi mitra H2H {{ $brand }} sangat mudah. Cukup ajukan kemitraan dan siapkan Deposit Saldo Mitra untuk integrasi API.
                    </p>
                </div>

                <div class="h2h-steps__grid">
                    <div>
                        <div class="h2h-step__top">
                            <span class="h2h-step__dot" aria-hidden="true"></span>
                            <span class="h2h-step__tag">Daftar</span>
                            <span class="h2h-step__line" aria-hidden="true"></span>
                        </div>
                        <h3 class="h2h-step__title">Pendaftaran &amp; Onboarding Mitra H2H</h3>
                        <p class="h2h-step__desc">Ajukan kemitraan H2H bersama tim {{ $brand }} dengan profil website atau aplikasi yang valid untuk proses verifikasi akun mitra.</p>
                    </div>

                    <div>
                        <div class="h2h-step__top">
                            <span class="h2h-step__dot" aria-hidden="true"></span>
                            <span class="h2h-step__tag">Deposit</span>
                            <span class="h2h-step__line" aria-hidden="true"></span>
                        </div>
                        <h3 class="h2h-step__title">Deposit Saldo Mitra</h3>
                        <p class="h2h-step__desc">Siapkan Deposit Saldo Mitra sesuai kesepakatan onboarding untuk mendukung transaksi otomatis melalui jalur H2H {{ $brand }}.</p>
                    </div>

                    <div>
                        <div class="h2h-step__top">
                            <span class="h2h-step__dot" aria-hidden="true"></span>
                            <span class="h2h-step__tag">Selesai</span>
                            <span class="h2h-step__line" aria-hidden="true"></span>
                        </div>
                        <h3 class="h2h-step__title">Integrasi &amp; Transaksi API {{ $brand }}</h3>
                        <p class="h2h-step__desc">Hubungkan sistem Anda ke API {{ $brand }} saat akses dibuka dan mulai layani transaksi produk digital secara otomatis.</p>
                    </div>
                </div>
            </div>
        </section>

        {{-- 4. DAFTAR PRODUK & HARGA (#price-list) --}}
        <section id="price-list" class="h2h-pricelist" aria-labelledby="h2h-pricelist-title">
            <div class="h2h-container">
                <div class="h2h-section-head">
                    <h2 class="h2h-eyebrow">Daftar Produk {{ $brand }}</h2>
                    <p id="h2h-pricelist-title" class="h2h-section-title">Daftar Produk dan Harga Setiap Item</p>
                    <p class="h2h-section-desc">
                        Lihat daftar produk aktif {{ $brand }} di bawah ini. Seluruh produk menggunakan satu harga jual yang sama untuk website publik maupun transaksi API H2H.
                    </p>
                </div>

                <div class="h2h-pricelist__sub">
                    <h3 id="h2h-selected-brand" class="h2h-pricelist__sub-title">Produk</h3>
                    <p id="h2h-selected-desc" class="h2h-pricelist__sub-desc">Silakan pilih produk untuk melihat daftar kode SKU, harga acuan ProgressivePricing ALIGO, dan status ketersediaan.</p>
                    <p id="h2h-sync-meta" class="h2h-sync-meta" aria-live="polite">
                        @if ($syncSource === 'live')
                            Terakhir diperbarui: <strong>{{ $fetchedAt }}</strong> &middot; Pembaruan otomatis setiap 10 menit
                        @elseif ($syncSource === 'cache')
                            Terakhir diperbarui: <strong>{{ $fetchedAt }}</strong> &middot; Pembaruan otomatis setiap 10 menit
                        @else
                            Data sinkronisasi terakhir: <strong>{{ $fetchedAt ?? 'Belum tersedia' }}</strong> &middot; Pembaruan otomatis setiap 10 menit
                        @endif
                    </p>
                    <div id="h2h-api-alert" class="h2h-api-alert" @if (empty($apiError)) hidden @endif>{{ $apiError }}</div>
                </div>

                <div class="h2h-controls">
                    <div class="h2h-controls__filters">
                        <select id="h2h-region-filter" class="h2h-select h2h-select--region" aria-label="Filter wilayah">
                            <option value="">Semua Wilayah</option>
                            @foreach (($regionOptions ?? []) as $reg)
                                <option value="{{ $reg['code'] }}">{{ $reg['label'] }}</option>
                            @endforeach
                        </select>
                        <select id="h2h-group-filter" class="h2h-select h2h-select--group" aria-label="Filter kategori">
                            <option value="">Semua Kategori</option>
                            @foreach (($groupOptions ?? []) as $grp)
                                <option value="{{ $grp }}">{{ $grp }}</option>
                            @endforeach
                        </select>
                        <select id="h2h-brand-select" class="h2h-select h2h-select--brand" aria-label="Pilih produk">
                            <option value="">Pilih Produk ({{ count($catalogBrands) }} brand)</option>
                            @foreach ($catalogBrands as $cb)
                                <option value="{{ $cb['slug'] }}">{{ $cb['name'] }}</option>
                            @endforeach
                        </select>
                        <input type="search" id="h2h-search-input" class="h2h-search" placeholder="Cari SKU atau item..." aria-label="Cari kode SKU atau nama item">
                    </div>

                    <div class="h2h-controls__right">
                        <button type="button" id="h2h-refresh-btn" class="h2h-btn h2h-btn--secondary h2h-btn--icon" data-url="{{ route('storefront.h2h.pricelist') }}" data-refresh-interval="600">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99"/></svg>
                            <span>Refresh</span>
                        </button>
                    </div>
                </div>

                <div class="h2h-table-wrap">
                    <table class="h2h-table" aria-label="Daftar produk dan harga {{ $brand }}">
                        <thead>
                            <tr>
                                <th scope="col" class="h2h-col-code">Kode</th>
                                <th scope="col">Item Produk</th>
                                <th scope="col" class="h2h-col-region">Wilayah</th>
                                <th scope="col" class="h2h-th-right">Harga Reguler</th>
                                <th scope="col" class="h2h-th-right">Status</th>
                            </tr>
                        </thead>
                        <tbody id="h2h-tbody">
                            <tr>
                                <td colspan="5" style="text-align:center; padding:28px 16px; color:#9DA5AB;">
                                    Tidak ada data, silahkan pilih produk terlebih dahulu.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div id="h2h-pagination" class="h2h-pagination" hidden>
                    <span id="h2h-page-info"></span>
                    <div class="h2h-pagination__btns">
                        <button type="button" id="h2h-prev-btn" class="h2h-page-btn">Sebelumnya</button>
                        <button type="button" id="h2h-next-btn" class="h2h-page-btn">Berikutnya</button>
                    </div>
                </div>
            </div>
        </section>

        {{-- 4b. DEMO CEK USERNAME OTOMATIS --}}
        @if (!empty($checkServices))
        <section id="cek-username" class="h2h-checker" aria-labelledby="h2h-checker-title">
            <div class="h2h-container">
                <div class="h2h-section-head">
                    <h2 class="h2h-eyebrow">Validasi Akun</h2>
                    <p id="h2h-checker-title" class="h2h-section-title">Cek Username Otomatis</p>
                    <p class="h2h-section-desc">Pastikan ID pelanggan sudah benar sebelum memproses transaksi.</p>
                </div>

                <div class="h2h-checker__card">
                    <div class="h2h-checker__head">
                        <strong style="font-size:15px;color:#FFFFFF;">Uji Validasi ID Pelanggan</strong>
                        <span id="h2h-chk-mode" class="h2h-checker__mode">Mode Demo</span>
                    </div>

                    <form id="h2h-checker-form" novalidate>
                        <div class="h2h-checker__grid">
                            <div class="h2h-checker__field h2h-checker__field--full">
                                <label for="h2h-chk-service">Layanan</label>
                                <select id="h2h-chk-service" name="service">
                                    @foreach ($checkServices as $cs)
                                        <option value="{{ $cs['slug'] }}">{{ $cs['name'] }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="h2h-checker__field" id="h2h-chk-target-wrap">
                                <label for="h2h-chk-target" id="h2h-chk-target-label">User ID</label>
                                <input type="text" id="h2h-chk-target" name="target" placeholder="Masukkan User ID" maxlength="64" autocomplete="off">
                            </div>

                            <div class="h2h-checker__field" id="h2h-chk-zone-wrap" hidden>
                                <label for="h2h-chk-zone" id="h2h-chk-zone-label">Zone / Server ID</label>
                                <input type="text" id="h2h-chk-zone" name="zone" placeholder="Masukkan Zone / Server" maxlength="64" autocomplete="off">
                                <select id="h2h-chk-zone-select" name="zone_select" aria-labelledby="h2h-chk-zone-label" hidden></select>
                            </div>
                        </div>

                        <div class="h2h-checker__actions">
                            <button type="submit" id="h2h-chk-btn" class="h2h-btn h2h-btn--primary">Cek Username</button>
                            <span style="font-size:12.5px;color:#9DA5AB;">Tanpa login &middot; Tidak membuat transaksi</span>
                        </div>
                    </form>

                    <div id="h2h-chk-result" class="h2h-checker__result" role="status" aria-live="polite" hidden></div>
                </div>
            </div>
        </section>
        @endif

        {{-- 5 & 6. CTA PENUTUP + 2 HIGHLIGHT BENEFIT --}}
        <section class="h2h-closing" aria-labelledby="h2h-closing-title">
            <div class="h2h-container">
                <div class="h2h-closing__grid">
                    <div>
                        <h2 id="h2h-closing-title" class="h2h-closing__title">Daftar Sekarang dan Nikmati Harga Terbaik!</h2>
                        <p class="h2h-closing__desc">
                            Supplier top-up game, pulsa, paket data, e-wallet, PLN &amp; hiburan terpercaya di Indonesia dengan sistem otomatis 24 jam dan integrasi H2H bersama tim {{ $brand }}.
                        </p>
                        <button type="button" class="h2h-btn h2h-btn--primary h2h-btn--icon" data-h2h-reg-modal-open aria-haspopup="dialog" aria-controls="h2h-reg-modal">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="19" y1="8" x2="19" y2="14"/><line x1="22" y1="11" x2="16" y2="11"/></svg>
                            Daftar Sekarang
                        </button>
                    </div>

                    <div class="h2h-benefits">
                        <div>
                            <span class="h2h-benefit__icon" aria-hidden="true">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
                            </span>
                            <h3 class="h2h-benefit__title">Harga Kompetitif</h3>
                            <p class="h2h-benefit__desc">Satu harga jual transparan dan kompetitif untuk seluruh produk; Anda bebas menentukan markup dan harga jual sendiri di website Anda.</p>
                        </div>

                        <div>
                            <span class="h2h-benefit__icon" aria-hidden="true">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                            </span>
                            <h3 class="h2h-benefit__title">Legal &amp; Terpercaya</h3>
                            <p class="h2h-benefit__desc">100% legal dan terpercaya dengan katalog produk digital terverifikasi khusus pengguna Indonesia serta pemantauan stok berkala.</p>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </main>

    {{-- 7. FOOTER MINIMALIS 1 BARIS --}}
    <footer class="h2h-footer">
        <div class="h2h-container h2h-footer__inner">
            <p class="h2h-footer__copy">&copy; {{ date('Y') }} {{ $brand }} H2H. All rights reserved.</p>
            <div class="h2h-footer__socials">
                @if (filled($igLink))
                    <a href="{{ $igLink }}" target="_blank" rel="noopener noreferrer" class="h2h-footer__social" aria-label="Instagram {{ $brand }}">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect width="20" height="20" x="2" y="2" rx="5" ry="5"/><path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z"/><line x1="17.5" x2="17.51" y1="6.5" y2="6.5"/></svg>
                    </a>
                @endif
                <a href="https://www.tiktok.com/@alieee27_" target="_blank" rel="noopener noreferrer" class="h2h-footer__social" aria-label="TikTok {{ $brand }}">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M19.59 6.69a4.83 4.83 0 0 1-3.77-4.25V2h-3.45v13.67a2.89 2.89 0 0 1-2.88 2.5 2.89 2.89 0 0 1-2.89-2.89 2.89 2.89 0 0 1 2.89-2.89c.28 0 .54.04.79.1V9.01a6.33 6.33 0 0 0-.79-.05 6.34 6.34 0 0 0-6.34 6.34 6.34 6.34 0 0 0 6.34 6.34 6.34 6.34 0 0 0 6.33-6.34V8.69a8.18 8.18 0 0 0 4.78 1.52V6.76a4.85 4.85 0 0 1-1.01-.07z"/></svg>
                </a>
            </div>
        </div>
    </footer>

    {{-- MODAL INFORMASI PENDAFTARAN H2H --}}
    <div id="h2h-reg-modal" class="h2h-modal" role="dialog" aria-modal="true" aria-labelledby="h2h-reg-modal-title" aria-describedby="h2h-reg-modal-desc" hidden>
        <div class="h2h-modal__backdrop" data-h2h-reg-modal-close></div>
        <div class="h2h-modal__dialog" role="document">
            <button type="button" class="h2h-modal__close" data-h2h-reg-modal-close aria-label="Tutup jendela">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
            <div class="h2h-modal__badge">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
            </div>
            <h2 id="h2h-reg-modal-title" class="h2h-modal__title">Pendaftaran H2H Belum Dibuka</h2>
            <p id="h2h-reg-modal-desc" class="h2h-modal__desc">
                Pendaftaran Mitra H2H {{ $brand }} saat ini belum dibuka karena layanan H2H masih dalam tahap pengembangan. Terima kasih atas ketertarikan Anda.
            </p>
            <div class="h2h-modal__actions">
                <button type="button" class="h2h-btn h2h-btn--primary h2h-modal__btn" data-h2h-reg-modal-close>Tutup</button>
            </div>
        </div>
    </div>

<script nonce="{{ request()->attributes->get('csp_nonce') }}">
(function () {
    var modal = document.getElementById('h2h-reg-modal');
    if (!modal) return;
    var openBtns = document.querySelectorAll('[data-h2h-reg-modal-open]');
    var closeBtns = modal.querySelectorAll('[data-h2h-reg-modal-close]');
    var lastTrigger = null;

    function openModal(trigger) {
        lastTrigger = trigger || null;
        modal.hidden = false;
        document.body.classList.add('h2h-modal-open');
        var closeBtn = modal.querySelector('.h2h-modal__close');
        if (closeBtn) closeBtn.focus();
    }

    function closeModal() {
        if (modal.hidden) return;
        modal.hidden = true;
        document.body.classList.remove('h2h-modal-open');
        if (lastTrigger && typeof lastTrigger.focus === 'function') {
            lastTrigger.focus();
        }
    }

    openBtns.forEach(function (btn) {
        btn.addEventListener('click', function () { openModal(btn); });
    });

    closeBtns.forEach(function (btn) {
        btn.addEventListener('click', closeModal);
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !modal.hidden) {
            closeModal();
        }
    });
})();

(function () {
    var brands = @json($catalogBrands);
    var regionSelect = document.getElementById('h2h-region-filter');
    var groupSelect = document.getElementById('h2h-group-filter');
    var select = document.getElementById('h2h-brand-select');
    var searchInput = document.getElementById('h2h-search-input');
    var tbody = document.getElementById('h2h-tbody');
    var titleEl = document.getElementById('h2h-selected-brand');
    var descEl = document.getElementById('h2h-selected-desc');
    var pagEl = document.getElementById('h2h-pagination');
    var pageInfo = document.getElementById('h2h-page-info');
    var prevBtn = document.getElementById('h2h-prev-btn');
    var nextBtn = document.getElementById('h2h-next-btn');
    var refreshBtn = document.getElementById('h2h-refresh-btn');
    var syncMetaEl = document.getElementById('h2h-sync-meta');
    var apiAlertEl = document.getElementById('h2h-api-alert');
    if (!select || !tbody) return;

    function compareAlpha(a, b) {
        return String(a || '').trim().localeCompare(String(b || '').trim(), 'id', { sensitivity: 'base' });
    }

    function sortBrandsAlpha(list) {
        return list.slice().sort(function (a, b) {
            var cmp = compareAlpha(a && a.name, b && b.name);
            return cmp !== 0 ? cmp : compareAlpha(a && a.slug, b && b.slug);
        });
    }

    brands = sortBrandsAlpha(brands);

    function statusBadge(it) {
        if (it.status_code === 'available') {
            return '<span class="h2h-status-ok">Tersedia</span>';
        }
        return '<span class="h2h-status-empty">Habis</span>';
    }

    var bySlug = {};
    brands.forEach(function (b) { bySlug[b.slug] = b; });

    var selectedRegion = regionSelect ? regionSelect.value : '';
    var selectedGroup = groupSelect ? groupSelect.value : '';
    var current = null;
    var query = '';
    var page = 1;
    var perPage = 10;

    function visibleBrands() {
        return brands.filter(function (b) {
            if (selectedRegion) {
                var code = (b.region_valid === true && b.country_code) ? String(b.country_code).toUpperCase() : '';
                if (code !== selectedRegion) return false;
            }
            if (selectedGroup && String(b.group || '') !== selectedGroup) {
                return false;
            }
            return true;
        });
    }

    function filteredItems() {
        if (!current) return [];
        var items = current.items || [];
        if (!query) return items;
        var q = query.toLowerCase();
        return items.filter(function (it) {
            var region = resolveItemRegion(it, current);
            return String(it.name || '').toLowerCase().indexOf(q) !== -1 ||
                   String(it.code || '').toLowerCase().indexOf(q) !== -1 ||
                   String(region.label || '').toLowerCase().indexOf(q) !== -1;
        });
    }

    var INVALID_REGION_LABEL = @json(\App\Support\H2hPricelistResolver::INVALID_REGION_LABEL);

    var flagSvgs = {
        ID: '<svg class="h2h-table__region-flag" viewBox="0 0 24 16" width="18" height="12" aria-hidden="true"><rect width="24" height="8" fill="#CE1126"/><rect y="8" width="24" height="8" fill="#FFFFFF"/></svg>',
        MY: '<svg class="h2h-table__region-flag" viewBox="0 0 24 16" width="18" height="12" aria-hidden="true"><rect width="24" height="16" fill="#FFFFFF"/><rect y="0" width="24" height="1.14" fill="#CC0001"/><rect y="2.28" width="24" height="1.14" fill="#CC0001"/><rect y="4.57" width="24" height="1.14" fill="#CC0001"/><rect y="6.85" width="24" height="1.14" fill="#CC0001"/><rect y="9.14" width="24" height="1.14" fill="#CC0001"/><rect y="11.42" width="24" height="1.14" fill="#CC0001"/><rect y="13.71" width="24" height="2.29" fill="#CC0001"/><rect width="12" height="9.14" fill="#010066"/><circle cx="5.2" cy="4.57" r="2.7" fill="#FFCC00"/><circle cx="6.0" cy="4.57" r="2.2" fill="#010066"/><circle cx="8.3" cy="4.57" r="1.3" fill="#FFCC00"/></svg>',
        TH: '<svg class="h2h-table__region-flag" viewBox="0 0 24 16" width="18" height="12" aria-hidden="true"><rect width="24" height="16" fill="#A51931"/><rect y="2.67" width="24" height="10.66" fill="#F4F5F8"/><rect y="5.33" width="24" height="5.34" fill="#2D2A4A"/></svg>',
        SG: '<svg class="h2h-table__region-flag" viewBox="0 0 24 16" width="18" height="12" aria-hidden="true"><rect width="24" height="8" fill="#EF3340"/><rect y="8" width="24" height="8" fill="#FFFFFF"/><circle cx="5.8" cy="4" r="2.4" fill="#FFFFFF"/><circle cx="6.6" cy="4" r="2.0" fill="#EF3340"/><circle cx="8.7" cy="2.6" r="0.5" fill="#FFFFFF"/><circle cx="7.6" cy="3.5" r="0.5" fill="#FFFFFF"/><circle cx="9.8" cy="3.5" r="0.5" fill="#FFFFFF"/><circle cx="8.0" cy="4.9" r="0.5" fill="#FFFFFF"/><circle cx="9.4" cy="4.9" r="0.5" fill="#FFFFFF"/></svg>',
        JP: '<svg class="h2h-table__region-flag" viewBox="0 0 24 16" width="18" height="12" aria-hidden="true"><rect width="24" height="16" fill="#FFFFFF"/><circle cx="12" cy="8" r="4.6" fill="#BC002D"/></svg>',
        KR: '<svg class="h2h-table__region-flag" viewBox="0 0 24 16" width="18" height="12" aria-hidden="true"><rect width="24" height="16" fill="#FFFFFF"/><circle cx="12" cy="8" r="3.8" fill="#CD2E3A"/><path d="M8.2 8 A3.8 3.8 0 0 0 15.8 8 A1.9 1.9 0 0 1 12 8 A1.9 1.9 0 0 0 8.2 8 Z" fill="#0047A0"/><g stroke="#111111" stroke-width="0.9" stroke-linecap="square"><line x1="4.2" y1="3.4" x2="6.8" y2="1.8"/><line x1="4.8" y1="4.5" x2="7.4" y2="2.9"/><line x1="17.2" y1="1.8" x2="19.8" y2="3.4"/><line x1="16.6" y1="2.9" x2="19.2" y2="4.5"/><line x1="4.2" y1="12.6" x2="6.8" y2="14.2"/><line x1="4.8" y1="11.5" x2="7.4" y2="13.1"/><line x1="17.2" y1="14.2" x2="19.8" y2="12.6"/><line x1="16.6" y1="13.1" x2="19.2" y2="11.5"/></g></svg>'
    };

    var neutralRegionSvg = '<svg class="h2h-table__region-flag h2h-table__region-flag--neutral" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3.6 9h16.8"/><path d="M3.6 15h16.8"/><path d="M12 3a13.5 13.5 0 0 1 0 18"/><path d="M12 3a13.5 13.5 0 0 0 0 18"/></svg>';

    function resolveItemRegion(it, brand) {
        var hasItemValidFlag = it && typeof it.region_valid === 'boolean';
        var valid = hasItemValidFlag
            ? it.region_valid
            : Boolean(brand && brand.region_valid === true);
        var rawCode = (it && typeof it.country_code === 'string' && it.country_code.trim() !== '')
            ? it.country_code.trim().toUpperCase()
            : ((brand && typeof brand.country_code === 'string' && brand.country_code.trim() !== '') ? brand.country_code.trim().toUpperCase() : '');
        var rawLabel = (it && typeof it.country_label === 'string' && it.country_label.trim() !== '')
            ? it.country_label.trim()
            : ((brand && typeof brand.country_label === 'string' && brand.country_label.trim() !== '') ? brand.country_label.trim() : '');

        if (!valid || !rawCode || !rawLabel) {
            return {
                code: '',
                label: rawLabel || INVALID_REGION_LABEL,
                valid: false
            };
        }

        return {
            code: rawCode,
            label: rawLabel,
            valid: true
        };
    }

    function regionCellHtml(region) {
        var icon = (region.valid && flagSvgs[region.code]) ? flagSvgs[region.code] : neutralRegionSvg;
        var cls = region.valid ? 'h2h-table__region' : 'h2h-table__region h2h-table__region--unknown';
        var dataAttr = region.valid ? (' data-country-code="' + esc(region.code) + '"') : ' data-country-code="INVALID"';
        return '<span class="' + cls + '"' + dataAttr + '>' + icon + '<span>' + esc(region.label) + '</span></span>';
    }

    function fmtRp(n) {
        return 'Rp ' + Number(n || 0).toLocaleString('id-ID');
    }

    function esc(s) {
        return String(s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function render() {
        if (!current) {
            var hasActiveFilter = Boolean(selectedRegion || selectedGroup);
            titleEl.textContent = 'Produk';
            descEl.textContent = hasActiveFilter
                ? 'Tidak ada produk yang cocok dengan kombinasi filter wilayah dan kategori yang dipilih.'
                : 'Silakan pilih produk untuk melihat daftar kode SKU, harga reguler, dan status ketersediaan.';
            tbody.innerHTML = '<tr><td colspan="5" style="text-align:center;padding:28px 16px;color:#9DA5AB;">' +
                (hasActiveFilter
                    ? 'Tidak ada produk yang cocok dengan filter yang dipilih.'
                    : 'Tidak ada data, silahkan pilih produk terlebih dahulu.') +
                '</td></tr>';
            pagEl.hidden = true;
            return;
        }

        var items = filteredItems();
        var total = items.length;
        var totalPages = Math.max(1, Math.ceil(total / perPage));
        if (page > totalPages) page = totalPages;

        var start = (page - 1) * perPage;
        var slice = items.slice(start, start + perPage);

        titleEl.textContent = current.name;
        descEl.textContent = 'Berikut adalah daftar harga produk ' + current.name + ' yang tersedia. Terdapat beberapa pilihan item yang dapat Anda pilih sesuai kebutuhan.';

        if (!slice.length) {
            tbody.innerHTML = '<tr><td colspan="5" style="text-align:center;padding:24px 16px;color:#9DA5AB;">Tidak ada item yang cocok dengan pencarian Anda.</td></tr>';
            pagEl.hidden = true;
            return;
        }

        tbody.innerHTML = slice.map(function (it) {
            var region = resolveItemRegion(it, current);
            return '<tr>' +
                '<td class="h2h-col-code h2h-table__code">' + esc(it.code) + '</td>' +
                '<td><strong>' + esc(it.name) + '</strong><div class="h2h-mobile-meta">' + esc(it.code) + ' · ' + esc(region.label) + '</div></td>' +
                '<td class="h2h-col-region">' + regionCellHtml(region) + '</td>' +
                '<td class="h2h-table__price">' + fmtRp(it.price) + '</td>' +
                '<td style="text-align:right;">' + statusBadge(it) + '</td>' +
            '</tr>';
        }).join('');

        pagEl.hidden = total === 0;
        pageInfo.textContent = 'Menampilkan ' + (start + 1) + ' sampai ' + Math.min(start + perPage, total) + ' dari ' + total + ' hasil';
        prevBtn.disabled = page <= 1;
        nextBtn.disabled = page >= totalPages;
    }

    function syncRegionOptions(preferredCode, serverRegions) {
        if (!regionSelect) return;
        var list = [];
        if (Array.isArray(serverRegions) && serverRegions.length) {
            list = serverRegions.slice();
        } else {
            var seen = {};
            brands.forEach(function (b) {
                if (b.region_valid === true && b.country_code && b.country_label && !seen[b.country_code]) {
                    seen[b.country_code] = true;
                    list.push({ code: b.country_code, label: b.country_label });
                }
            });
        }
        list.sort(function (a, b) { return compareAlpha(a.label, b.label); });

        var html = '<option value="">Semua Wilayah</option>';
        list.forEach(function (r) {
            html += '<option value="' + esc(r.code) + '">' + esc(r.label) + '</option>';
        });
        regionSelect.innerHTML = html;

        var validCodes = list.map(function (r) { return r.code; });
        selectedRegion = (preferredCode && validCodes.indexOf(preferredCode) !== -1) ? preferredCode : '';
        regionSelect.value = selectedRegion;
    }

    function syncGroupOptions(preferredGroup, serverGroups) {
        if (!groupSelect) return;
        var list = [];
        if (Array.isArray(serverGroups) && serverGroups.length) {
            list = serverGroups.slice();
        } else {
            var seen = {};
            brands.forEach(function (b) {
                var g = String(b.group || '').trim();
                if (g && !seen[g.toLowerCase()]) {
                    seen[g.toLowerCase()] = true;
                    list.push(g);
                }
            });
        }
        list.sort(compareAlpha);

        var html = '<option value="">Semua Kategori</option>';
        list.forEach(function (g) {
            html += '<option value="' + esc(g) + '">' + esc(g) + '</option>';
        });
        groupSelect.innerHTML = html;

        selectedGroup = (preferredGroup && list.indexOf(preferredGroup) !== -1) ? preferredGroup : '';
        groupSelect.value = selectedGroup;
    }

    function syncBrandSelectOptions(selectedSlug) {
        var list = visibleBrands();
        var html = '<option value="">Pilih Produk (' + list.length + ' brand)</option>';
        list.forEach(function (b) {
            html += '<option value="' + esc(b.slug) + '">' + esc(b.name) + '</option>';
        });
        select.innerHTML = html;

        var match = null;
        if (selectedSlug) {
            for (var i = 0; i < list.length; i++) {
                if (list[i].slug === selectedSlug) {
                    match = list[i];
                    break;
                }
            }
        }
        if (match) {
            select.value = match.slug;
            return match;
        }
        select.value = '';
        return null;
    }

    function applyFilterChange() {
        var prevSlug = current ? current.slug : select.value;
        var list = visibleBrands();
        var kept = syncBrandSelectOptions(prevSlug);
        if (kept) {
            current = kept;
        } else if (list.length) {
            current = list[0];
            select.value = current.slug;
        } else {
            current = null;
        }
        page = 1;
        render();
    }

    if (regionSelect) {
        regionSelect.addEventListener('change', function () {
            selectedRegion = regionSelect.value;
            applyFilterChange();
        });
    }

    if (groupSelect) {
        groupSelect.addEventListener('change', function () {
            selectedGroup = groupSelect.value;
            applyFilterChange();
        });
    }

    select.addEventListener('change', function () {
        current = bySlug[select.value] || null;
        page = 1;
        render();
    });

    if (searchInput) {
        searchInput.addEventListener('input', function () {
            query = searchInput.value.trim();
            page = 1;
            render();
        });
    }

    prevBtn.addEventListener('click', function () {
        if (page > 1) { page--; render(); }
    });
    nextBtn.addEventListener('click', function () {
        page++; render();
    });

    var AUTO_REFRESH_INTERVAL_MS = 600000; // 10 menit (600 detik)
    var isRefreshing = false;
    var autoTimer = null;
    var lastSyncAt = Date.now();

    function stopAutoRefresh() {
        if (autoTimer !== null) {
            clearTimeout(autoTimer);
            autoTimer = null;
        }
    }

    function scheduleAutoRefresh(delayMs) {
        stopAutoRefresh();
        if (document.hidden) return;
        var wait = typeof delayMs === 'number' ? Math.max(1000, delayMs) : AUTO_REFRESH_INTERVAL_MS;
        autoTimer = setTimeout(function () {
            autoTimer = null;
            if (!document.hidden) {
                fetchPricelist(false);
            }
        }, wait);
    }

    function fetchPricelist(isManual) {
        if (!refreshBtn || isRefreshing) return;
        var url = refreshBtn.getAttribute('data-url');
        if (!url) return;

        isRefreshing = true;
        stopAutoRefresh();
        var labelSpan = refreshBtn.querySelector('span');
        refreshBtn.disabled = true;
        refreshBtn.setAttribute('aria-busy', 'true');
        refreshBtn.classList.add('is-loading');
        if (labelSpan) labelSpan.textContent = 'Memuat...';

        var requestUrl = isManual ? (url + '?refresh=1') : url;

        fetch(requestUrl, { headers: { 'Accept': 'application/json' }, cache: 'no-store' })
            .then(function (r) {
                if (!r.ok) throw new Error('HTTP ' + r.status);
                return r.json();
            })
            .then(function (data) {
                if (!data || !Array.isArray(data.brands)) {
                    throw new Error('Invalid pricelist payload');
                }
                var prevSlug = current ? current.slug : select.value;
                brands = sortBrandsAlpha(data.brands);
                bySlug = {};
                brands.forEach(function (b) { bySlug[b.slug] = b; });
                syncRegionOptions(selectedRegion, data.regions);
                syncGroupOptions(selectedGroup, data.groups);
                var list = visibleBrands();
                var kept = syncBrandSelectOptions(prevSlug);
                if (kept) {
                    current = kept;
                } else if (list.length) {
                    current = (!selectedRegion && !selectedGroup && bySlug['mobile-legends']) ? bySlug['mobile-legends'] : list[0];
                    select.value = current.slug;
                } else {
                    current = null;
                }
                render();
                lastSyncAt = Date.now();

                if (syncMetaEl) {
                    var ts = data.fetched_at || 'Belum tersedia';
                    if (data.source === 'live' || data.source === 'cache') {
                        syncMetaEl.innerHTML = 'Terakhir diperbarui: <strong>' + esc(ts) + '</strong> &middot; Pembaruan otomatis setiap 10 menit';
                    } else {
                        syncMetaEl.innerHTML = 'Data sinkronisasi terakhir: <strong>' + esc(ts) + '</strong> &middot; Pembaruan otomatis setiap 10 menit';
                    }
                }
                if (apiAlertEl) {
                    if (data.api_error) {
                        apiAlertEl.textContent = data.api_error;
                        apiAlertEl.hidden = false;
                    } else {
                        apiAlertEl.textContent = '';
                        apiAlertEl.hidden = true;
                    }
                }
            })
            .catch(function () {
                // Pertahankan data terakhir pada tabel bila request gagal
                if (apiAlertEl) {
                    apiAlertEl.textContent = 'Gagal memperbarui daftar produk saat ini. Data terakhir tetap ditampilkan.';
                    apiAlertEl.hidden = false;
                }
            })
            .finally(function () {
                isRefreshing = false;
                refreshBtn.disabled = false;
                refreshBtn.removeAttribute('aria-busy');
                refreshBtn.classList.remove('is-loading');
                if (labelSpan) labelSpan.textContent = 'Refresh';
                scheduleAutoRefresh(AUTO_REFRESH_INTERVAL_MS);
            });
    }

    if (refreshBtn) {
        refreshBtn.addEventListener('click', function () {
            fetchPricelist(true);
        });

        document.addEventListener('visibilitychange', function () {
            if (document.hidden) {
                stopAutoRefresh();
            } else if (!isRefreshing) {
                var elapsed = Date.now() - lastSyncAt;
                if (elapsed >= AUTO_REFRESH_INTERVAL_MS) {
                    fetchPricelist(false);
                } else {
                    scheduleAutoRefresh(AUTO_REFRESH_INTERVAL_MS - elapsed);
                }
            }
        });

        window.addEventListener('pagehide', stopAutoRefresh);
        scheduleAutoRefresh(AUTO_REFRESH_INTERVAL_MS);
    }

    // Default tampilkan Mobile Legends bila tersedia, atau brand pertama
    var defaultBrand = bySlug['mobile-legends'] || brands[0] || null;
    if (defaultBrand) {
        select.value = defaultBrand.slug;
        current = defaultBrand;
        render();
    }
})();

// Demo Cek Username Otomatis (menggunakan endpoint existing atau Mode Demo jujur bila nonaktif)
(function () {
    var services = @json($checkServices ?? []);
    var form = document.getElementById('h2h-checker-form');
    if (!form || !services.length) return;

    var bySlug = {};
    services.forEach(function (s) { bySlug[s.slug] = s; });

    var svcEl = document.getElementById('h2h-chk-service');
    var modeEl = document.getElementById('h2h-chk-mode');
    var targetWrap = document.getElementById('h2h-chk-target-wrap');
    var targetLabel = document.getElementById('h2h-chk-target-label');
    var targetEl = document.getElementById('h2h-chk-target');
    var zoneWrap = document.getElementById('h2h-chk-zone-wrap');
    var zoneLabel = document.getElementById('h2h-chk-zone-label');
    var zoneEl = document.getElementById('h2h-chk-zone');
    var zoneSel = document.getElementById('h2h-chk-zone-select');
    var btn = document.getElementById('h2h-chk-btn');
    var resEl = document.getElementById('h2h-chk-result');
    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

    function showResult(type, html) {
        resEl.hidden = false;
        resEl.className = 'h2h-checker__result ' + (type === 'ok' ? 'h2h-checker__result--ok' : (type === 'err' ? 'h2h-checker__result--err' : ''));
        resEl.innerHTML = html;
    }

    function esc(s) {
        return String(s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    var CHK_FLAG_SVGS = {
        ID: '<rect width="36" height="18" fill="#CE1126"/><rect y="18" width="36" height="18" fill="#FFFFFF"/>',
        MY: '<rect width="36" height="36" fill="#FFFFFF"/><rect y="0" width="36" height="2.6" fill="#CC0001"/><rect y="5.14" width="36" height="2.6" fill="#CC0001"/><rect y="10.28" width="36" height="2.6" fill="#CC0001"/><rect y="15.42" width="36" height="2.6" fill="#CC0001"/><rect y="20.56" width="36" height="2.6" fill="#CC0001"/><rect y="25.70" width="36" height="2.6" fill="#CC0001"/><rect y="30.84" width="36" height="5.16" fill="#CC0001"/><rect x="0" y="0" width="19" height="19" fill="#010066"/><circle cx="9.2" cy="10.2" r="5.0" fill="#FFCC00"/><circle cx="10.8" cy="10.2" r="4.1" fill="#010066"/><circle cx="14.6" cy="10.2" r="2.2" fill="#FFCC00"/>',
        SG: '<rect width="36" height="18" fill="#EF3340"/><rect y="18" width="36" height="18" fill="#FFFFFF"/><circle cx="12.2" cy="11.2" r="5.0" fill="#FFFFFF"/><circle cx="14.0" cy="11.2" r="4.2" fill="#EF3340"/><circle cx="18.6" cy="8.2" r="1.05" fill="#FFFFFF"/><circle cx="16.2" cy="10.1" r="1.05" fill="#FFFFFF"/><circle cx="21.0" cy="10.1" r="1.05" fill="#FFFFFF"/><circle cx="17.1" cy="13.0" r="1.05" fill="#FFFFFF"/><circle cx="20.1" cy="13.0" r="1.05" fill="#FFFFFF"/>',
        TH: '<rect width="36" height="36" fill="#A51931"/><rect y="6" width="36" height="24" fill="#F4F5F8"/><rect y="12" width="36" height="12" fill="#2D2A4A"/>',
        JP: '<rect width="36" height="36" fill="#FFFFFF"/><circle cx="18" cy="18" r="8.2" fill="#BC002D"/>',
        KR: '<rect width="36" height="36" fill="#FFFFFF"/><path d="M18 10 A8 8 0 0 1 18 26 A4 4 0 0 1 18 18 A4 4 0 0 0 18 10 Z" fill="#CD2E3A"/><path d="M18 26 A8 8 0 0 1 18 10 A4 4 0 0 1 18 18 A4 4 0 0 0 18 26 Z" fill="#0047A0"/><g stroke="#111827" stroke-width="1.4" stroke-linecap="butt"><line x1="6.5" y1="10.5" x2="11.0" y2="6.0"/><line x1="8.3" y1="12.3" x2="12.8" y2="7.8"/><line x1="25.0" y1="6.0" x2="29.5" y2="10.5"/><line x1="23.2" y1="7.8" x2="27.7" y2="12.3"/><line x1="6.5" y1="25.5" x2="11.0" y2="30.0"/><line x1="8.3" y1="23.7" x2="12.8" y2="28.2"/><line x1="25.0" y1="30.0" x2="29.5" y2="25.5"/><line x1="23.2" y1="28.2" x2="27.7" y2="23.7"/></g>',
        PH: '<rect width="36" height="18" fill="#0038A8"/><rect y="18" width="36" height="18" fill="#CE1126"/><polygon points="0,0 18,18 0,36" fill="#FFFFFF"/><circle cx="7" cy="18" r="3.4" fill="#FCD116"/>',
        VN: '<rect width="36" height="36" fill="#DA251D"/><polygon points="18,9 20.5,16.5 28.5,16.5 22,21 24.5,28.5 18,24 11.5,28.5 14,21 7.5,16.5 15.5,16.5" fill="#FFFF00"/>',
        CN: '<rect width="36" height="36" fill="#DE2910"/><polygon points="11,7 12.6,12 17.8,12 13.6,15 15.2,20 11,17 6.8,20 8.4,15 4.2,12 9.4,12" fill="#FFDE00"/>',
        TW: '<rect width="36" height="36" fill="#FE0000"/><rect width="18" height="18" fill="#000095"/><circle cx="9" cy="9" r="4.5" fill="#FFFFFF"/>',
        HK: '<rect width="36" height="36" fill="#DE2910"/><circle cx="18" cy="18" r="6" fill="#FFFFFF"/>',
        BR: '<rect width="36" height="36" fill="#009C3B"/><polygon points="18,5 32,18 18,31 4,18" fill="#FFDF00"/><circle cx="18" cy="18" r="6.2" fill="#002776"/>',
        RU: '<rect width="36" height="12" fill="#FFFFFF"/><rect y="12" width="36" height="12" fill="#0039A6"/><rect y="24" width="36" height="12" fill="#D52B1E"/>',
        TR: '<rect width="36" height="36" fill="#E30A17"/><circle cx="15.5" cy="18" r="7" fill="#FFFFFF"/><circle cx="17.5" cy="18" r="5.5" fill="#E30A17"/><polygon points="22.5,14.5 23.8,17.2 26.8,17.5 24.5,19.4 25.2,22.3 22.5,20.8 19.8,22.3 20.5,19.4 18.2,17.5 21.2,17.2" fill="#FFFFFF"/>',
        US: '<rect width="36" height="36" fill="#FFFFFF"/><rect y="0" width="36" height="2.8" fill="#B22234"/><rect y="5.5" width="36" height="2.8" fill="#B22234"/><rect y="11" width="36" height="2.8" fill="#B22234"/><rect y="16.6" width="36" height="2.8" fill="#B22234"/><rect y="22.1" width="36" height="2.8" fill="#B22234"/><rect y="27.7" width="36" height="2.8" fill="#B22234"/><rect y="33.2" width="36" height="2.8" fill="#B22234"/><rect width="18" height="19.4" fill="#3C3B6E"/>',
        GB: '<rect width="36" height="36" fill="#012169"/><path d="M0,0 L36,36 M36,0 L0,36" stroke="#FFFFFF" stroke-width="6"/><path d="M0,0 L36,36 M36,0 L0,36" stroke="#C8102E" stroke-width="3"/><path d="M18,0 V36 M0,18 H36" stroke="#FFFFFF" stroke-width="9"/><path d="M18,0 V36 M0,18 H36" stroke="#C8102E" stroke-width="5"/>',
        AU: '<rect width="36" height="36" fill="#00008B"/><rect width="18" height="18" fill="#012169"/><path d="M9,0 V18 M0,9 H18" stroke="#FFFFFF" stroke-width="4"/><path d="M9,0 V18 M0,9 H18" stroke="#C8102E" stroke-width="2.2"/><circle cx="26" cy="14" r="2.1" fill="#FFFFFF"/><circle cx="26" cy="25" r="2.6" fill="#FFFFFF"/>',
        IN: '<rect width="36" height="12" fill="#FF9933"/><rect y="12" width="36" height="12" fill="#FFFFFF"/><rect y="24" width="36" height="12" fill="#138808"/><circle cx="18" cy="18" r="4" fill="none" stroke="#000080" stroke-width="1.4"/>',
        DE: '<rect width="36" height="12" fill="#000000"/><rect y="12" width="36" height="12" fill="#DD0000"/><rect y="24" width="36" height="12" fill="#FFCE00"/>',
        FR: '<rect width="12" height="36" fill="#002395"/><rect x="12" width="12" height="36" fill="#FFFFFF"/><rect x="24" width="12" height="36" fill="#ED2939"/>',
        CA: '<rect width="9" height="36" fill="#FF0000"/><rect x="9" width="18" height="36" fill="#FFFFFF"/><rect x="27" width="9" height="36" fill="#FF0000"/><polygon points="18,10 20,16 25,16 21,19.5 22.5,25 18,22 13.5,25 15,19.5 11,16 16,16" fill="#FF0000"/>',
        MX: '<rect width="12" height="36" fill="#006847"/><rect x="12" width="12" height="36" fill="#FFFFFF"/><rect x="24" width="12" height="36" fill="#CE1126"/><circle cx="18" cy="18" r="3.2" fill="#8B5A2B"/>',
        SA: '<rect width="36" height="36" fill="#006C35"/><rect x="8" y="15" width="20" height="3" rx="1.5" fill="#FFFFFF"/><rect x="11" y="21" width="14" height="2" rx="1" fill="#FFFFFF"/>',
        AE: '<rect width="36" height="12" fill="#00732F"/><rect y="12" width="36" height="12" fill="#FFFFFF"/><rect y="24" width="36" height="12" fill="#000000"/><rect width="10" height="36" fill="#FF0000"/>',
        MM: '<rect width="36" height="12" fill="#FECB00"/><rect y="12" width="36" height="12" fill="#34B233"/><rect y="24" width="36" height="12" fill="#EA2839"/><polygon points="18,10 20.2,16.5 27,16.5 21.5,20.5 23.6,27 18,23 12.4,27 14.5,20.5 9,16.5 15.8,16.5" fill="#FFFFFF"/>',
        KH: '<rect width="36" height="36" fill="#032EA1"/><rect y="9" width="36" height="18" fill="#E00025"/><rect x="12" y="15" width="12" height="7" fill="#FFFFFF"/>',
        LA: '<rect width="36" height="36" fill="#CE1126"/><rect y="9" width="36" height="18" fill="#002868"/><circle cx="18" cy="18" r="5.5" fill="#FFFFFF"/>',
        BN: '<rect width="36" height="36" fill="#F7E017"/><polygon points="0,7 36,22 36,29 0,14" fill="#FFFFFF"/><polygon points="0,14 36,29 36,36 0,21" fill="#000000"/>'
    };

    function renderCheckerOkHtml(nickname, region) {
        var flagHtml = '';
        if (region && typeof region === 'object') {
            var code = typeof region.code === 'string' ? region.code.trim().toUpperCase() : '';
            var name = typeof region.name === 'string' ? region.name.trim() : '';
            if (code && name && CHK_FLAG_SVGS[code]) {
                var aria = 'Region: ' + name;
                flagHtml = '<span class="h2h-checker__flag" role="img" tabindex="0" data-country-code="' + esc(code) + '" data-region-name="' + esc(name) + '" title="' + esc(aria) + '" aria-label="' + esc(aria) + '"><svg viewBox="0 0 36 36" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">' + CHK_FLAG_SVGS[code] + '</svg></span>';
            }
        }
        return '<div class="h2h-checker__rows">' +
            '<div class="h2h-checker__row"><span class="h2h-checker__row-label">Nama Player</span><strong class="h2h-checker__row-value">' + esc(nickname) + '</strong></div>' +
            (flagHtml ? '<div class="h2h-checker__row"><span class="h2h-checker__row-label">Region</span>' + flagHtml + '</div>' : '') +
        '</div>';
    }

    function applyService() {
        var s = bySlug[svcEl.value];
        if (!s) return;
        modeEl.textContent = s.live ? 'Validasi Langsung' : 'Mode Demo';
        targetLabel.textContent = s.target_label || 'User ID';
        targetEl.placeholder = s.target_placeholder || 'Masukkan ID';
        targetEl.value = '';
        zoneEl.value = '';
        resEl.hidden = true;

        if (s.has_zone) {
            zoneWrap.hidden = false;
            targetWrap.classList.remove('h2h-checker__field--full');
            zoneLabel.textContent = s.zone_label || 'Zone / Server ID';
            var opts = Array.isArray(s.zone_options) ? s.zone_options : [];
            if (opts.length > 0) {
                zoneEl.hidden = true;
                zoneSel.hidden = false;
                zoneSel.innerHTML = '<option value="">Pilih Server</option>' + opts.map(function (o) {
                    var val = typeof o === 'object' ? (o.value || o.label) : o;
                    var lbl = typeof o === 'object' ? (o.label || o.value) : o;
                    return '<option value="' + esc(val) + '">' + esc(lbl) + '</option>';
                }).join('');
            } else {
                zoneSel.hidden = true;
                zoneEl.hidden = false;
                zoneEl.placeholder = s.zone_placeholder || 'Masukkan Zone / Server';
            }
        } else {
            zoneWrap.hidden = true;
            targetWrap.classList.add('h2h-checker__field--full');
        }
    }

    svcEl.addEventListener('change', applyService);
    applyService();

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        var s = bySlug[svcEl.value];
        if (!s) return;

        var target = targetEl.value.trim();
        var zone = s.has_zone ? (zoneSel.hidden ? zoneEl.value.trim() : zoneSel.value.trim()) : '';

        if (target.length < 4) {
            showResult('err', 'Masukkan ' + esc(s.target_label || 'User ID') + ' yang valid (minimal 4 karakter).');
            targetEl.focus();
            return;
        }
        if (s.has_zone && !zone) {
            showResult('err', esc(s.zone_label || 'Zone / Server') + ' wajib diisi untuk ' + esc(s.name) + '.');
            (zoneSel.hidden ? zoneEl : zoneSel).focus();
            return;
        }

        btn.disabled = true;
        btn.textContent = 'Memeriksa...';
        showResult('info', 'Sedang memeriksa ID pelanggan...');

        if (!s.live) {
            setTimeout(function () {
                btn.disabled = false;
                btn.textContent = 'Cek Username';
                if (/^0+$/.test(target)) {
                    showResult('err', '<strong>Mode Demo:</strong> ID tidak ditemukan. Periksa kembali ID tujuan Anda.');
                    return;
                }
                var demoNick = s.slug === 'pln' ? 'BUDI SANTOSO (DEMO)' : 'ALIGO_Player_' + target.slice(-4);
                showResult('ok', '<strong>Mode Demo (Simulasi):</strong> Username ditemukan: <strong>' + esc(demoNick) + '</strong><br><small>Catatan: Ini adalah simulasi tampilan, bukan hasil validasi akun sungguhan.</small>');
            }, 450);
            return;
        }

        fetch(s.endpoint, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrf
            },
            body: JSON.stringify({ target: target, zone: zone || null })
        })
            .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, status: r.status, data: d }; }); })
            .then(function (res) {
                if (res.status === 429) {
                    showResult('err', 'Terlalu banyak permintaan. Silakan tunggu 1 menit sebelum mencoba lagi.');
                    return;
                }
                if (res.ok && res.data && res.data.found && res.data.nickname) {
                    showResult('ok', renderCheckerOkHtml(res.data.nickname, res.data.region));
                } else {
                    showResult('err', esc((res.data && res.data.message) || 'ID tujuan tidak ditemukan. Periksa kembali data Anda.'));
                }
            })
            .catch(function () {
                showResult('err', 'Layanan pengecekan sedang tidak dapat dihubungi. Silakan coba beberapa saat lagi.');
            })
            .finally(function () {
                btn.disabled = false;
                btn.textContent = 'Cek Username';
            });
    });
})();
</script>
</body>
</html>
