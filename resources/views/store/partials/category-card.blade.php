{{--
    Kartu katalog. Rasio 4/6 dipasang aligo-ui.css lewat aspect-ratio di
    .product-image, sama dengan config('media.service_category'), jadi gambar
    unggahan admin tidak terpotong. Nama & subtitle ada di panel terpisah di
    bawah gambar (bukan overlay di atas gambar) supaya kartu lebih rapi dan
    konsisten dibaca di semua ukuran gambar.

    $collapsed menandai kartu di luar halaman pertama: disembunyikan sampai
    tombol "Tampilkan lainnya" ditekan (lihat storefront-home.js).

    $flash (opsional) = FlashSaleItem terbaik kategori ini dari
    FlashSalePricing::bestByCategory(). Di katalog Flash Sale SENGAJA tidak menonjol:
    tidak ada lencana/label "Flash Sale", hanya satu baris kecil harga promo + harga
    normal dicoret + persen diskon. Detail lengkap (kuota, grup Flash Sale) baru ada
    di halaman produk. Tanpa $flash kartu persis seperti biasa.
--}}
<a class="product-card" href="{{ route('storefront.product', $category->slug) }}"
   @if (!empty($collapsed)) hidden data-role="catalog-overflow" @endif>
    <div class="product-card__inner">
        <div class="product-card__media">
            @php($srcset = $category->display_srcset ?? null)
            <img class="product-image" src="{{ $category->display_image }}"
                 @if ($srcset) srcset="{{ $srcset }}" sizes="{{ config('media.service_category.card_sizes') }}" @endif
                 alt="" width="400" height="600" loading="lazy">
        </div>
        <div class="product-card__body">
            <h3 class="product-name">{{ $category->label }}</h3>
            <p class="product-subtitle">{{ $category->subtitle }}</p>
            @if (!empty($flash))
                <p class="flash-line">
                    <b>Rp {{ number_format($flash->promo_price, 0, ',', '.') }}</b>
                    <s>Rp {{ number_format($flash->compare_at_price, 0, ',', '.') }}</s>
                    <span class="flash-line__off">-{{ $flash->discount_percent }}%</span>
                </p>
            @endif
        </div>
    </div>
</a>
