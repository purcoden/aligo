{{--
    Kartu di section "Paling Laris" DAN "Layanan Digital Terfavorit". Layout
    horizontal — gambar persegi (1/1, aspect-ratio dipasang lewat
    .popular-image) di kiri, panel teks di kanan — beda dari .product-card
    (kartu katalog) yang media-di-atas, dipilih supaya baris nama+publisher
    langsung terbaca sejajar gambar tanpa scroll vertical per kartu.

    $label opsional: "Layanan Digital Terfavorit" memakai label dari
    config('storefront.quicklinks') (mis. "Canva PRO"), bukan $category->label.
    Bila tidak dikirim, jatuh ke label kategori seperti pemakaian di "Paling Laris".

    $flash (opsional) = FlashSaleItem terbaik kategori ini (FlashSalePricing::
    bestByCategory()); hanya satu baris kecil harga promo + coret + persen diskon,
    tanpa label "Flash Sale" (lihat catatan di category-card).
--}}
<li class="popular-item">
    <a class="popular-card" href="{{ route('storefront.product', $category->slug) }}">
        <div class="popular-card__media">
            @php($srcset = $category->popular_srcset ?? null)
            <img class="popular-image" src="{{ $category->display_image }}"
                 @if ($srcset) srcset="{{ $srcset }}" sizes="{{ config('media.service_category.popular_sizes') }}" @endif
                 alt="" width="80" height="80" loading="lazy">
        </div>
        <div class="popular-card__body">
            <p class="popular-name">{{ $label ?? $category->label }}</p>
            <p class="popular-publisher">{{ $category->subtitle }}</p>
            @if (!empty($flash))
                <p class="flash-line flash-line--compact">
                    <b>Rp {{ number_format($flash->promo_price, 0, ',', '.') }}</b>
                    <s>Rp {{ number_format($flash->compare_at_price, 0, ',', '.') }}</s>
                    <span class="flash-line__off">-{{ $flash->discount_percent }}%</span>
                </p>
            @endif
        </div>
    </a>
</li>
