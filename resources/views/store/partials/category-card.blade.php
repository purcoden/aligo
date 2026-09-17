{{--
    Kartu katalog. Rasio 4/6 dipasang aligo-ui.css lewat aspect-ratio di
    .product-image, sama dengan config('media.service_category'), jadi gambar
    unggahan admin tidak terpotong. Nama & subtitle ada di panel terpisah di
    bawah gambar (bukan overlay di atas gambar) supaya kartu lebih rapi dan
    konsisten dibaca di semua ukuran gambar.

    $collapsed menandai kartu di luar halaman pertama: disembunyikan sampai
    tombol "Tampilkan lainnya" ditekan (lihat storefront-home.js).
--}}
<a class="product-card" href="{{ route('storefront.product', $category->slug) }}"
   @if (!empty($collapsed)) hidden data-role="catalog-overflow" @endif>
    <div class="product-card__inner">
        <div class="product-card__media">
            <img class="product-image" src="{{ $category->display_image }}" alt=""
                 width="400" height="600" loading="lazy">
        </div>
        <div class="product-card__body">
            <h3 class="product-name">{{ $category->label }}</h3>
            <p class="product-subtitle">{{ $category->subtitle }}</p>
        </div>
    </div>
</a>
