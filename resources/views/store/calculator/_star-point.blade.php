@php
    $assetVer = static fn (string $path) => is_file($p = public_path($path)) ? '?v=' . filemtime($p) : '';
    $isMagic = ($computeFn ?? 'magicWheelDiamond') === 'magicWheelDiamond';
@endphp

@push('head')
    <link rel="stylesheet" href="{{ asset('css/topupgamez-home.css') }}{{ $assetVer('css/topupgamez-home.css') }}">
    <link rel="stylesheet" href="{{ asset('css/topupgamez-invoices.css') }}{{ $assetVer('css/topupgamez-invoices.css') }}">
    <link rel="stylesheet" href="{{ asset('css/topupgamez-calculator.css') }}{{ $assetVer('css/topupgamez-calculator.css') }}">
@endpush

<main class="ag-main tgz-calc-main">
    <div class="tgz-shell">
        <div class="tgz-trx-layout">
            {{-- LEFT COLUMN (70%) --}}
            <div class="tgz-trx-left">
                <section class="tgz-trx-hero">
                    <h1>{{ $heading }}</h1>
                    <p>{{ $lead }}</p>
                </section>

                <section class="tgz-calc-card">
                    <h2 class="tgz-calc-card__title">{{ $sliderLabel }}</h2>

                    <div class="tgz-slider-wrap">
                        <input id="tgz-star-slider"
                               class="tgz-slider"
                               type="range"
                               min="0"
                               max="{{ $maxSlider }}"
                               value="0"
                               aria-label="{{ $sliderLabel }}">
                    </div>

                    <div class="tgz-calc-stats">
                        <div class="tgz-calc-stat">
                            <p class="tgz-calc-stat__label">Poin Bintang Kamu</p>
                            <p class="tgz-calc-stat__val" id="tgz-star-val">0</p>
                        </div>
                        <div class="tgz-calc-stat">
                            <p class="tgz-calc-stat__label">Membutuhkan Maksimal</p>
                            <p class="tgz-calc-stat__val tgz-calc-stat__val--accent">
                                <span id="tgz-diamond-val">0</span> Diamonds
                            </p>
                        </div>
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

@push('scripts')
    <script>
        (function () {
            var slider = document.getElementById('tgz-star-slider');
            var valEl = document.getElementById('tgz-star-val');
            var dmEl = document.getElementById('tgz-diamond-val');
            var isMagic = @json($isMagic);

            // Exact formulas from magic-wheel-D0y6VqBy.js & zodiac-DmFEPn9r.js
            function calc(t) {
                if (isMagic) {
                    var diff = 200 - t;
                    return t < 196 ? Math.ceil(diff / 5) * 270 : diff * 60;
                }
                return t < 90
                    ? Math.ceil(((2000 - t * 20) * 850) / 1000)
                    : Math.ceil(2000 - t * 20);
            }

            function update() {
                var t = parseInt(slider.value || '0', 10);
                var max = parseInt(slider.max || '100', 10);
                var pct = max > 0 ? (t / max) * 100 : 0;
                slider.style.background = 'linear-gradient(90deg, #e017d0 ' + pct + '%, #313C4C ' + pct + '%)';
                valEl.textContent = t;
                dmEl.textContent = calc(t).toLocaleString('id-ID');
            }

            if (slider) {
                slider.addEventListener('input', update);
                update();
            }
        })();
    </script>
@endpush
