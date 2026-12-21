@extends('store.layouts.app', ['page' => 'calculator', 'bodyClass' => 'tgz-page tgz-calculator'])

@section('title', 'Kalkulator Win Rate MLBB — Hitung & Cek WR Mobile Legends | ALIGO')
@section('description', 'Hitung dan cek berapa jumlah kemenangan (win streak) tanpa kalah yang dibutuhkan untuk menaikkan win rate Mobile Legends (MLBB) ke target WR kamu. Gratis dan instan.')
@section('canonical', route('storefront.calculator.winrate'))

@php
    $assetVer = static fn (string $path) => is_file($p = public_path($path)) ? '?v=' . filemtime($p) : '';
    $wrFaqs = [
        [
            'Bagaimana cara menghitung win rate (WR) Mobile Legends?',
            'Masukkan total pertandingan (total match) saat ini, persentase win rate saat ini, dan target win rate yang diinginkan. Kalkulator otomatis menghitung perkiraan jumlah kemenangan beruntun tanpa kalah yang diperlukan.',
        ],
        [
            'Apakah kalkulator winrate MLBB ini menggunakan rumus persentase yang akurat?',
            'Ya. Rumus menghitung total kemenangan saat ini dari persentase WR dan total match, lalu mencari tambahan kemenangan (win) yang diperlukan agar rasio kemenangan terhadap total match baru mencapai target WR.',
        ],
        [
            'Mengapa target win rate tidak bisa diisi 100%?',
            'Jika akun sudah pernah mengalami minimal satu kali kekalahan, secara matematis persentase win rate tidak bisa kembali ke 100%, sehingga batas maksimal target adalah 99,9%.',
        ],
        [
            'Apakah saya perlu login akun Mobile Legends untuk cek WR di kalkulator ini?',
            'Tidak perlu. Kamu cukup melihat angka Total Match dan Win Rate di profil in-game Mobile Legends lalu memasukkannya ke form di atas tanpa membagikan data login akun.',
        ],
    ];
@endphp

@push('head')
    <link rel="stylesheet" href="{{ asset('css/topupgamez-invoices.css') }}{{ $assetVer('css/topupgamez-invoices.css') }}">
    <link rel="stylesheet" href="{{ asset('css/topupgamez-calculator.css') }}{{ $assetVer('css/topupgamez-calculator.css') }}">
    <script type="application/ld+json">
        {!! json_encode([
            '@@context' => 'https://schema.org',
            '@type' => 'WebApplication',
            'name' => 'Kalkulator Win Rate Mobile Legends (MLBB)',
            'url' => route('storefront.calculator.winrate'),
            'applicationCategory' => 'UtilitiesApplication',
            'operatingSystem' => 'All',
            'inLanguage' => 'id-ID',
            'isAccessibleForFree' => true,
            'description' => 'Alat gratis untuk menghitung jumlah kemenangan beruntun tanpa kalah guna mencapai target win rate (WR) Mobile Legends.',
            'publisher' => ['@type' => 'Organization', '@id' => route('storefront.home') . '#organization', 'name' => config('storefront.brand')],
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}
    </script>
    <script type="application/ld+json">
        {!! json_encode([
            '@@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => array_map(fn ($qa) => [
                '@type' => 'Question',
                'name' => $qa[0],
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => $qa[1]],
            ], $wrFaqs),
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}
    </script>
    <script type="application/ld+json">
        {!! json_encode([
            '@@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Beranda', 'item' => route('storefront.home')],
                ['@type' => 'ListItem', 'position' => 2, 'name' => 'Kalkulator Win Rate MLBB', 'item' => route('storefront.calculator.winrate')],
            ],
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}
    </script>
@endpush

@section('content')
    <main class="ag-main tgz-calc-main">
        <div class="tgz-shell">
            <div class="tgz-trx-layout">
                {{-- LEFT COLUMN (70%) --}}
                <div class="tgz-trx-left">
                    <section class="tgz-trx-hero">
                        <h1>Kalkulator Win Rate Mobile Legends (MLBB)</h1>
                        <p>
                            Hitung dan cek berapa total pertandingan yang harus dimenangkan tanpa kalah
                            untuk mencapai target win rate (WR) Mobile Legends yang kamu inginkan.
                        </p>
                    </section>

                    <section class="tgz-calc-card">
                        <div class="tgz-calc-field">
                            <label for="wrTotalMatch">Total Pertandingan Kamu Saat Ini</label>
                            <input id="wrTotalMatch" type="number" inputmode="numeric" min="0" step="1" placeholder="Contoh: 223" autocomplete="off">
                        </div>

                        <div class="tgz-calc-field">
                            <label for="wrRateNow">Total Win Rate Kamu Saat Ini (%)</label>
                            <input id="wrRateNow" type="number" inputmode="decimal" min="0" max="100" step="0.1" placeholder="Contoh: 54" autocomplete="off">
                        </div>

                        <div class="tgz-calc-field">
                            <label for="wrTarget">Win Rate Total yang Kamu Inginkan (%)</label>
                            <input id="wrTarget" type="number" inputmode="decimal" min="0" max="99.9" step="0.1" placeholder="Contoh: 70" autocomplete="off">
                        </div>

                        <div class="tgz-calc-result" id="tgz-wr-result" role="status" aria-live="polite">
                            Masukkan total pertandingan, win rate saat ini, dan target win rate untuk melihat hasil perhitungan.
                        </div>

                        <a href="{{ route('storefront.product', 'mobile-legends') }}" class="tgz-calc-cta">
                            Top Up Mobile Legends
                        </a>
                    </section>

                    <section class="product-about" style="margin-top:24px;">
                        <h2>Cara Menggunakan Penghitung WR Mobile Legends</h2>
                        <p>
                            Alat hitung WR MLBB ini membantu kamu merencanakan target push rank maupun memperbaiki
                            statistik hero favorit. Data Total Pertandingan dan Win Rate saat ini bisa dilihat
                            langsung di menu Profil → Statistik atau daftar Hero di dalam game Mobile Legends.
                        </p>
                        <h3>Langkah cepat cek target win rate</h3>
                        <ul>
                            <li>Isi kolom <strong>Total Pertandingan</strong> sesuai jumlah match yang tercatat di profil MLBB.</li>
                            <li>Masukkan persentase <strong>Win Rate saat ini (%)</strong>, mendukung angka desimal seperti <code>54.5</code>.</li>
                            <li>Tentukan <strong>Target Win Rate (%)</strong> yang ingin dicapai (di bawah 100%).</li>
                            <li>Hasil estimasi jumlah kemenangan beruntun tanpa kalah akan tampil otomatis di kotak hasil.</li>
                        </ul>

                        <h3>Pertanyaan yang sering diajukan</h3>
                        <div class="product-about__faq">
                            @foreach ($wrFaqs as [$question, $answer])
                                <details>
                                    <summary>{{ $question }}</summary>
                                    <p>{{ $answer }}</p>
                                </details>
                            @endforeach
                        </div>

                        <h3>Alat &amp; Layanan Mobile Legends Lainnya</h3>
                        <ul>
                            <li><a href="{{ route('storefront.calculator.magic-wheel') }}">Kalkulator Magic Wheel Mobile Legends</a></li>
                            <li><a href="{{ route('storefront.calculator.zodiac') }}">Kalkulator Skin Zodiac Mobile Legends</a></li>
                            <li><a href="{{ route('storefront.product', 'mobile-legends') }}">Top Up Diamond &amp; Weekly Diamond Pass Mobile Legends</a></li>
                        </ul>
                    </section>
                </div>

                {{-- RIGHT STICKY SIDEBAR (30%) --}}
                <aside class="tgz-trx-right">
                    <div class="tgz-reseller-card">
                        <div class="tgz-reseller-card__content">
                            <h2 class="tgz-reseller-card__title">Top Up Instan 24 Jam, Cepat &amp; Aman!</h2>
                            <p class="tgz-reseller-card__subtitle">Pilih game dan produk digital favoritmu dengan proses otomatis dan pembayaran lengkap.</p>
                            <a href="{{ route('storefront.home') }}#katalog" class="tgz-reseller-card__btn">Top Up Sekarang</a>
                        </div>
                    </div>

                    <div class="tgz-side-card">
                        <div>
                            <h3>Ikuti sosial media kami!</h3>
                            <p>Dapatkan informasi promo dan update game terbaru setiap hari.</p>
                        </div>
                        <img src="{{ \App\Support\Media::publicUrl('assets/aligo/ui/socialmedia.webp') }}" alt="Sosial Media" width="960" height="640" loading="lazy" decoding="async">
                    </div>
                </aside>
            </div>
        </div>
    </main>
@endsection

@push('scripts')
    <script nonce="{{ request()->attributes->get('csp_nonce') }}">
        (function () {
            var elMatch = document.getElementById('wrTotalMatch');
            var elNow = document.getElementById('wrRateNow');
            var elTarget = document.getElementById('wrTarget');
            var elResult = document.getElementById('tgz-wr-result');

            // Exact formula from win-rate-D3AFglZE.js:
            // totalWin = (currentWR / 100) * totalMatch
            // needed = Math.round((totalMatch - totalWin) * (100 / (100 - targetWR)) - totalMatch)
            function compute() {
                var r = parseFloat(elMatch.value || '0');
                var g = parseFloat(elNow.value || '0');
                var v = parseFloat(elTarget.value || '0');

                if (!elMatch.value && !elNow.value && !elTarget.value) {
                    elResult.textContent = 'Masukkan total pertandingan, win rate saat ini, dan target win rate untuk melihat hasil perhitungan.';
                    return;
                }
                if (isNaN(r) || isNaN(g) || isNaN(v) || r < 0 || g < 0 || g > 100 || v <= 0) {
                    elResult.textContent = 'Masukkan angka yang valid untuk menghitung win rate.';
                    return;
                }
                if (v >= 100) {
                    elResult.textContent = 'Target win rate harus kurang dari 100%.';
                    return;
                }
                var totalWin = (g / 100) * r;
                var needed = Math.round((r - totalWin) * (100 / (100 - v)) - r);
                if (needed <= 0) {
                    elResult.innerHTML = 'Win rate kamu saat ini sudah mencapai atau melampaui target <strong>' + v + '%</strong>.';
                    return;
                }
                elResult.innerHTML = 'Kamu memerlukan sekitar <strong>' + needed.toLocaleString('id-ID') + ' win</strong> tanpa lose untuk mendapatkan win rate <strong>' + v + '%</strong>.';
            }

            [elMatch, elNow, elTarget].forEach(function (el) {
                if (el) el.addEventListener('input', compute);
            });
        })();
    </script>
@endpush
