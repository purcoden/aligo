{{--
    Partikel kalkulator "poin bintang" — dipakai bersama oleh Magic Wheel &
    Zodiac. Logika (rumus diamond) ada di public/assets/js/calculator.js
    lewat kontrak [data-js="star-point-calculator"].

    Variabel wajib:
      $heading      judul halaman
      $lead         deskripsi singkat
      $computeFn    'magicWheelDiamond' | 'zodiacDiamond'
      $maxSlider    199 | 99
      $topupUrl     tautan CTA "Top Up Diamond"
--}}
<main class="ag-page">
    <div class="ag-shell">
        <div class="ag-page__head">
            <h1>{{ $heading }}</h1>
            <p>{{ $lead }}</p>
        </div>

        <div class="ag-calc-page">
            <div class="ag-card"
                 data-js="star-point-calculator"
                 data-compute-fn="{{ $computeFn }}"
                 data-max-slider="{{ $maxSlider }}">

                <div class="ag-slider-block">
                    <p class="ag-slider-value">
                        Poin bintang kamu: <strong data-role="poin-value">0</strong>
                    </p>
                    <input class="ag-slider" type="range" min="0" max="{{ $maxSlider }}" value="0" step="1"
                           data-role="poin-slider"
                           aria-label="Geser sesuai poin bintang kamu saat ini">
                    <p class="ag-slider-scale"><span>0</span><span>{{ $maxSlider }}</span></p>
                </div>

                <div class="ag-diamond-result" role="status" aria-live="polite">
                    <p class="ag-diamond-result__value">
                        <span data-role="diamond-value">0</span> Diamond
                    </p>
                    <p class="ag-diamond-result__label">Estimasi kebutuhan diamond maksimal untuk menuntaskannya</p>
                </div>

                <a class="ag-btn ag-btn--primary ag-btn--block" href="{{ $topupUrl }}">
                    <x-ag-icon name="coins" /> Top Up Diamond
                </a>
            </div>

            <p class="ag-calc-note">
                Angka ini estimasi tertinggi bila kamu belum mendapatkan hadiah utama. Harga & rate event provider dapat berubah sewaktu-waktu.
            </p>
        </div>
    </div>
</main>
