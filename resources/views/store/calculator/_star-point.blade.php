{{--
    Partikel kalkulator "poin bintang" — dipakai bersama Magic Wheel & Zodiac.
    Logika (rumus diamond) ada di public/assets/js/calculator.js lewat kontrak
    [data-js="star-point-calculator"] + [data-role="poin-slider|poin-value|diamond-value"].

    Variabel wajib:
      $heading       judul halaman
      $lead          deskripsi
      $sliderLabel   teks label di atas slider
      $computeFn     'magicWheelDiamond' | 'zodiacDiamond'
      $maxSlider     199 | 99
      $topupUrl      tautan CTA "Top Up Diamond Sekarang!"
--}}
<main class="ag-page">
    <div class="ag-shell ag-calcpage">
        <div class="ag-calcpage__intro">
            <img class="ag-calcpage__logo" src="{{ asset('assets/images/general/logo.webp') }}"
                 alt="{{ config('storefront.brand') }}" width="180" height="120">
            <h1 class="ag-calcpage__title">{{ $heading }}</h1>
            <p class="ag-calcpage__lead">{{ $lead }}</p>
        </div>

        <div class="ag-calcpage__form" data-js="star-point-calculator"
             data-compute-fn="{{ $computeFn }}" data-max-slider="{{ $maxSlider }}">
            <div class="ag-calcpage__field">
                <label class="ag-calcpage__label" for="spSlider">{{ $sliderLabel }}</label>
                <input class="ag-calcpage__slider" id="spSlider" type="range" min="0" max="{{ $maxSlider }}" value="0" step="1"
                       data-role="poin-slider" aria-label="{{ $sliderLabel }}">

                <div class="ag-calcpage__stats">
                    <span class="ag-calcpage__stat">
                        Poin Bintang Kamu <strong data-role="poin-value">0</strong>
                    </span>
                    <span class="ag-calcpage__stat">
                        Membutuhkan Maksimal <strong data-role="diamond-value">0</strong> Diamond
                    </span>
                </div>
            </div>

            <div class="ag-calcpage__actions">
                <a class="ag-btn ag-btn--primary ag-btn--block" href="{{ $topupUrl }}">Top Up Diamond Sekarang!</a>
            </div>
        </div>
    </div>
</main>
