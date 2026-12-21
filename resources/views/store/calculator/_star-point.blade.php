@php
    $assetVer = static fn (string $path) => is_file($p = public_path($path)) ? '?v=' . filemtime($p) : '';
    $isMagic = ($computeFn ?? 'magicWheelDiamond') === 'magicWheelDiamond';
    $calcUrl = $isMagic ? route('storefront.calculator.magic-wheel') : route('storefront.calculator.zodiac');
@endphp

@push('head')
    <link rel="stylesheet" href="{{ asset('css/topupgamez-invoices.css') }}{{ $assetVer('css/topupgamez-invoices.css') }}">
    <link rel="stylesheet" href="{{ asset('css/topupgamez-calculator.css') }}{{ $assetVer('css/topupgamez-calculator.css') }}">
    <script type="application/ld+json">
        {!! json_encode([
            '@@context' => 'https://schema.org',
            '@type' => 'WebApplication',
            'name' => $heading,
            'url' => $calcUrl,
            'applicationCategory' => 'UtilitiesApplication',
            'operatingSystem' => 'All',
            'inLanguage' => 'id-ID',
            'isAccessibleForFree' => true,
            'description' => $lead,
            'publisher' => ['@type' => 'Organization', '@id' => route('storefront.home') . '#organization', 'name' => config('storefront.brand')],
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}
    </script>
    @if (! empty($faqs))
        <script type="application/ld+json">
            {!! json_encode([
                '@@context' => 'https://schema.org',
                '@type' => 'FAQPage',
                'mainEntity' => array_map(fn ($qa) => [
                    '@type' => 'Question',
                    'name' => $qa[0],
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => $qa[1]],
                ], $faqs),
            ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}
        </script>
    @endif
    <script type="application/ld+json">
        {!! json_encode([
            '@@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Beranda', 'item' => route('storefront.home')],
                ['@type' => 'ListItem', 'position' => 2, 'name' => $heading, 'item' => $calcUrl],
            ],
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}
    </script>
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

                    <a href="{{ route('storefront.product', 'mobile-legends') }}" class="tgz-calc-cta">
                        Top Up Mobile Legends
                    </a>
                </section>

                @if (! empty($guideTitle))
                    <section class="product-about" style="margin-top:24px;">
                        <h2>{{ $guideTitle }}</h2>
                        <p>{{ $guideIntro ?? '' }}</p>

                        @if (! empty($faqs))
                            <h3>Pertanyaan yang sering diajukan</h3>
                            <div class="product-about__faq">
                                @foreach ($faqs as [$question, $answer])
                                    <details>
                                        <summary>{{ $question }}</summary>
                                        <p>{{ $answer }}</p>
                                    </details>
                                @endforeach
                            </div>
                        @endif

                        @if (! empty($relatedLinks))
                            <h3>Alat &amp; Layanan Mobile Legends Lainnya</h3>
                            <ul>
                                @foreach ($relatedLinks as [$label, $href])
                                    <li><a href="{{ $href }}">{{ $label }}</a></li>
                                @endforeach
                            </ul>
                        @endif
                    </section>
                @endif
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

@push('scripts')
    <script nonce="{{ request()->attributes->get('csp_nonce') }}">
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
