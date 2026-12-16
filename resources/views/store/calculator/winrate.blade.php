@extends('store.layouts.app', ['page' => 'calculator', 'bodyClass' => 'tgz-page tgz-calculator'])

@section('title', 'Kalkulator Win Rate Mobile Legends — ALIGO')
@section('description', 'Hitung berapa pertandingan yang harus dimenangkan untuk mencapai target win rate Mobile Legends.')
@section('canonical', route('storefront.calculator.winrate'))

@php
    $assetVer = static fn (string $path) => is_file($p = public_path($path)) ? '?v=' . filemtime($p) : '';
@endphp

@push('head')
    <link rel="stylesheet" href="{{ asset('css/topupgamez-home.css') }}{{ $assetVer('css/topupgamez-home.css') }}">
    <link rel="stylesheet" href="{{ asset('css/topupgamez-invoices.css') }}{{ $assetVer('css/topupgamez-invoices.css') }}">
    <link rel="stylesheet" href="{{ asset('css/topupgamez-calculator.css') }}{{ $assetVer('css/topupgamez-calculator.css') }}">
@endpush

@section('content')
    <main class="ag-main tgz-calc-main">
        <div class="tgz-shell">
            <div class="tgz-trx-layout">
                {{-- LEFT COLUMN (70%) --}}
                <div class="tgz-trx-left">
                    <section class="tgz-trx-hero">
                        <h1>Kalkulator Win Rate</h1>
                        <p>
                            Digunakan untuk menghitung total jumlah pertandingan yang harus dimenangkan tanpa kalah
                            untuk mencapai target win rate yang diinginkan.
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

                        <a href="{{ route('storefront.product', 'mobile-legends-indonesia') }}" class="tgz-calc-cta">
                            Top Up Mobile Legends
                        </a>
                    </section>
                </div>

                {{-- RIGHT STICKY SIDEBAR (30%) --}}
                <aside class="tgz-trx-right">
                    <div class="tgz-reseller-card">
                        <div class="tgz-reseller-card__content">
                            <h1>Top Up Instan 24 Jam, Cepat &amp; Aman!</h1>
                            <h2>Pilih game dan produk digital favoritmu dengan proses otomatis dan pembayaran lengkap.</h2>
                            <a href="{{ route('storefront.home') }}#katalog" class="tgz-reseller-card__btn">Top Up Sekarang</a>
                        </div>
                    </div>

                    <div class="tgz-side-card">
                        <div>
                            <h3>Ikuti sosial media kami!</h3>
                            <p>Dapatkan informasi promo dan update game terbaru setiap hari.</p>
                        </div>
                        <img src="{{ \App\Support\Media::publicUrl('assets/topupgamez/ui/socialmedia.png') }}" alt="Sosial Media" loading="lazy">
                    </div>
                </aside>
            </div>
        </div>
    </main>
@endsection

@push('scripts')
    <script>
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
