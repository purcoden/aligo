{{--
    Frame carousel banner (data Banner aktif; tanpa banner -> banner bawaan ALIGO).
    Dipakai beranda publik (store/home) DAN beranda dashboard — satu markup, satu
    perilaku (hero-carousel.js). Panah & indikator hanya muncul bila slide > 1.

    Variabel: $banners (Collection<Banner>), $bannerSizes (opsional, atribut sizes).
--}}
<div class="ag-banner__frame hero-carousel" data-js="hero-carousel" role="region"
     aria-roledescription="carousel" aria-label="Banner promosi" tabindex="0">

    <div class="ag-banner__track" data-role="carousel-track">
        {{-- sizes mengikuti .ag-banner__frame: penuh dikurangi padding 16px
             kiri-kanan di mobile, mentok --ag-shell (1200px) di desktop.
             Mobile (DPR 2-3) mengambil varian 960w, bukan original 1974w. --}}
        @php
            $bannerSizes = $bannerSizes ?? '(min-width: 1248px) 1200px, calc(100vw - 32px)';
            // Banner lama (DB + banner-favor-topup) tidak dipakai lagi: lima banner promo
            // baru (config/favor_banners.php) menjadi isi slider di semua beranda.
            $dashBanners = collect(config('favor_banners', []))->map(fn ($b) => (object) [
                'image_url' => \App\Support\Media::publicUrl('assets/favor-topup/banners/banner-'.$b['key'].'-desktop.webp'),
                'srcset'    => null,
                'title'     => $b['alt'],
                'link'      => null,
            ])->values();
        @endphp

        @foreach ($dashBanners as $index => $banner)
            <div class="ag-banner__slide" @if ($index > 0) inert @endif>
                @if ($banner->link)
                    <a href="{{ $banner->link }}" target="_blank" rel="noopener noreferrer">
                @endif
                <img src="{{ $banner->image_url }}"
                     @if ($banner->srcset) srcset="{{ $banner->srcset }}" sizes="{{ $bannerSizes }}" @endif
                     alt="{{ $banner->title }}" width="1920" height="800"
                     @if ($loop->first) fetchpriority="high" @else loading="lazy" decoding="async" @endif>
                @if ($banner->link)
                    </a>
                @endif
            </div>
        @endforeach
    </div>

    @if ($dashBanners->count() > 1)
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
            @foreach ($dashBanners as $index => $banner)
                <button type="button" data-role="carousel-dot"
                        class="carousel-dot{{ $index === 0 ? ' is-active' : '' }}"
                        aria-current="{{ $index === 0 ? 'true' : 'false' }}"
                        aria-label="Ke banner {{ $index + 1 }}"></button>
            @endforeach
        </div>
    @endif
</div>
