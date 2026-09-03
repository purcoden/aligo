{{--
    Kartu katalog. Rasio 4/6 dipasang aligo-ui.css lewat aspect-ratio di
    .product-image, sama dengan config('media.service_category'), jadi gambar
    unggahan admin tidak terpotong.

    $collapsed menandai kartu di luar halaman pertama: disembunyikan sampai
    tombol "Tampilkan lainnya" ditekan (lihat storefront-home.js).
--}}
<a class="product-card" href="{{ route('storefront.product', $category->slug) }}"
   @if (!empty($collapsed)) hidden data-role="catalog-overflow" @endif>
    <div class="product-card__inner">
        <img class="product-image" src="{{ $category->display_image }}" alt=""
             width="400" height="600" loading="lazy">
        <span class="product-card__shade"></span>
        <h3 class="product-name">{{ $category->label }}</h3>
    </div>
</a>
