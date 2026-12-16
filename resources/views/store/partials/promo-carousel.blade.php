{{--
    Carousel banner promo ALIGO (5 konsep, config/favor_banners.php).
    Mode tengah: slide aktif di tengah, tetangga mengintip di kiri-kanan (desktop).
    Rasio slide ditetapkan CSS (12:5 desktop, 5:3 mobile) sehingga tidak ada layout shift.
    Perilaku: public/assets/js/promo-carousel.js (panah, titik, swipe, autoplay).
--}}
@php($promoBanners = config('favor_banners', []))
<div class="fpc" data-promo-carousel role="region" aria-roledescription="carousel" aria-label="Banner promosi ALIGO" tabindex="0">
    <div class="fpc__stage" data-role="stage">
        @foreach ($promoBanners as $i => $b)
            <a class="fpc__slide{{ $i === 0 ? ' is-active' : '' }}" href="#katalog" data-goto="{{ $b['goto'] ?? '' }}"
               role="group" aria-roledescription="slide" aria-label="{{ $i + 1 }} dari {{ count($promoBanners) }}: {{ $b['title'] }}"
               draggable="false">
                <picture>
                    <source media="(max-width: 700px)" srcset="{{ \App\Support\Media::publicUrl('assets/favor-topup/banners/banner-' . $b['key'] . '-mobile.webp') }}" width="1000" height="600">
                    <img src="{{ \App\Support\Media::publicUrl('assets/favor-topup/banners/banner-' . $b['key'] . '-desktop.webp') }}" width="1920" height="800"
                         alt="{{ $b['alt'] }}" draggable="false" decoding="async"
                         @if ($i === 0) fetchpriority="high" @else loading="lazy" @endif>
                </picture>
            </a>
        @endforeach
    </div>
    <button type="button" class="fpc__arrow fpc__arrow--prev" data-role="prev" aria-label="Banner sebelumnya">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
    </button>
    <button type="button" class="fpc__arrow fpc__arrow--next" data-role="next" aria-label="Banner berikutnya">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
    </button>
    <div class="fpc__dots" role="tablist" aria-label="Pilih banner">
        @foreach ($promoBanners as $i => $b)
            <button type="button" class="fpc__dot{{ $i === 0 ? ' is-active' : '' }}" data-role="dot" role="tab"
                    aria-selected="{{ $i === 0 ? 'true' : 'false' }}" aria-label="Banner {{ $i + 1 }}: {{ $b['title'] }}"></button>
        @endforeach
    </div>
</div>
