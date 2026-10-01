{{--
    Kartu Flash Sale di beranda (marquee). Memakai KARTU NOMINAL YANG SAMA dengan
    halaman produk (.pp-nominal-btn: latar 2-tone, border, nama/kode/harga, band
    footer, state hover & habis dari aligo-ui.css) — Flash Sale hanya variasinya:
    harga promo, harga normal dicoret, lencana diskon, dan progres kuota.

    Harga di sini diambil dari item yang SAMA yang dipakai OrderService::draft()
    lewat FlashSalePricing — angka yang tampil = angka yang ditagih (pelanggan
    tetap melewati pagar `expected_price` di checkout bila item berubah di tengah
    jalan).

    $item       FlashSaleItem (service.serviceCategory dimuat, ->sold_count dan
                ->is_flash_sold_out terpasang)
    $duplicate  true untuk salinan marquee: disembunyikan dari pembaca layar dan
                dikeluarkan dari urutan Tab (inert), supaya konten tidak terbaca
                dua kali dan fokus keyboard tidak tersangkut di salinan.

    Kuota habis -> state "Habis" kartu nominal yang sudah ada (redup, tidak bisa
    diklik). Nominalnya sendiri tetap bisa dibeli normal di halaman produk.
--}}
@php
    $service  = $item->service;
    $category = $service->serviceCategory;
    $soldOut  = (bool) $item->is_flash_sold_out;
    $pct      = $item->quota > 0 ? min(100, (int) round($item->sold_count / $item->quota * 100)) : 100;
    $instant  = !$soldOut && \App\Support\ServiceLabel::instantEligible(\App\Support\ServiceLabel::showsInstantLabel($category), $service);
    $copy     = (bool) ($duplicate ?? false);
    $tag      = $soldOut ? 'span' : 'a';
@endphp
<li class="flash-card" data-flash-end="{{ $item->flashSale->ends_at->getTimestamp() * 1000 }}"
    @if ($copy) aria-hidden="true" inert @endif>
    <{{ $tag }} class="pp-nominal-btn flash-card__link{{ $soldOut ? ' is-soldout' : '' }}"
        @if ($soldOut) aria-disabled="true" @else href="{{ route('storefront.product', $category->slug) }}" @endif
        @if ($copy) tabindex="-1" @endif>
        <div class="pp-nominal-btn__body">
            <p class="pp-nominal-btn__name">{{ \App\Support\ServiceLabel::formatNominalName($service->name) }}
                <span class="pp-nominal-btn__variant">{{ $category->label }}</span>
            </p>
            <p class="pp-nominal-btn__price">
                <img src="{{ $category->display_image }}" alt="" class="pp-nominal-btn__icon" width="28" height="28" loading="lazy">
                Rp {{ number_format($item->promo_price, 0, ',', '.') }}
                <span class="pp-nominal-btn__orig">Rp {{ number_format($item->compare_at_price, 0, ',', '.') }}</span>
            </p>
            <div class="pp-flash-progress">
                <div class="pp-flash-progress__bar" role="presentation"><span style="width: {{ $pct }}%"></span></div>
                <div class="pp-flash-progress__meta">
                    <p class="pp-flash-progress__text">{{ number_format($item->sold_count, 0, ',', '.') }} / {{ number_format($item->quota, 0, ',', '.') }} terjual</p>
                    @unless ($soldOut)
                        <span class="pp-nominal-btn__stock pp-nominal-btn__flash">&#9889; -{{ $item->discount_percent }}%</span>
                    @endunless
                </div>
            </div>
        </div>
        <div class="pp-nominal-btn__footer">
            @if ($soldOut)
                <span class="pp-nominal-btn__soldout">Habis</span>
            @elseif ($instant)
                <span class="pp-nominal-btn__instant">{!! \App\Support\ServiceLabel::iconHtml('bolt', 'pp-nominal-btn__instant-icon') !!}Pengiriman Instan</span>
            @endif
        </div>
    </{{ $tag }}>
</li>
