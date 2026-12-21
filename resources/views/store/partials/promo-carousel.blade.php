{{--
    Carousel banner promo ALIGO (tersinkron dengan Admin Banner Management / tabel `banners`).
    Jika terdapat banner aktif di database, tampilkan sesuai urutan `priority` admin (desktop + mobile thumb).
    Jika belum ada banner aktif di database, gunakan fallback 4 banner resmi ALIGO dari config/aligo_banners.php.
    Perilaku: public/assets/js/promo-carousel.js (panah, titik, swipe, autoplay).
--}}
@php
    $dbActiveBanners = \Illuminate\Support\Facades\Schema::hasTable('banners')
        ? \App\Models\Banner::active()->ordered()->get()
        : collect();

    if ($dbActiveBanners->isNotEmpty()) {
        $promoBanners = $dbActiveBanners->map(static function (\App\Models\Banner $banner) {
            return [
                'title'   => $banner->title,
                'alt'     => $banner->title,
                'desktop' => $banner->image_url,
                'mobile'  => $banner->thumb_url ?: $banner->image_url,
                'href'    => $banner->link ?: '#katalog',
                'goto'    => $banner->link ? '' : 'terlaris',
                'ext'     => (bool) $banner->link,
            ];
        })->values()->all();
    } else {
        $promoBanners = collect(config('aligo_banners', []))->map(static function (array $b) {
            return [
                'title'   => $b['title'],
                'alt'     => $b['alt'],
                'desktop' => \App\Support\Media::publicUrl('assets/aligo/banners/banner-' . $b['key'] . '-desktop.webp'),
                'mobile'  => \App\Support\Media::publicUrl('assets/aligo/banners/banner-' . $b['key'] . '-mobile.webp'),
                'href'    => '#katalog',
                'goto'    => $b['goto'] ?? '',
                'ext'     => false,
            ];
        })->values()->all();
    }
@endphp
<div class="fpc" data-promo-carousel role="region" aria-roledescription="carousel" aria-label="Banner promosi ALIGO" tabindex="0">
    <div class="fpc__stage" data-role="stage">
        @foreach ($promoBanners as $i => $b)
            <a class="fpc__slide{{ $i === 0 ? ' is-active' : '' }}" href="{{ $b['href'] }}"
               @if ($b['goto']) data-goto="{{ $b['goto'] }}" @endif
               @if ($b['ext']) target="_blank" rel="noopener noreferrer" @endif
               role="group" aria-roledescription="slide" aria-label="{{ $i + 1 }} dari {{ count($promoBanners) }}: {{ $b['title'] }}"
               draggable="false">
                <picture>
                    <source media="(max-width: 700px)" srcset="{{ $b['mobile'] }}" width="958" height="355">
                    <img src="{{ $b['desktop'] }}" width="1916" height="709"
                         alt="{{ $b['alt'] }}" draggable="false" decoding="async"
                         @if ($i === 0) fetchpriority="high" @else loading="lazy" fetchpriority="low" @endif>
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
