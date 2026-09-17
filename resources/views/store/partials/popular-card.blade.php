{{--
    Kartu di section "Paling Laris" DAN "Layanan Digital Terfavorit". Gambar
    landscape (16/9, aspect-ratio dipasang lewat .popular-image) mengisi penuh
    area media di atas — sama pola "media di atas, panel teks terpisah di
    bawah" dengan .product-card (kartu katalog), supaya rasio dan tinggi kartu
    konsisten antar item walau panjang nama berbeda.

    $label opsional: "Layanan Digital Terfavorit" memakai label dari
    config('storefront.quicklinks') (mis. "Canva PRO"), bukan $category->label.
    Bila tidak dikirim, jatuh ke label kategori seperti pemakaian di "Paling Laris".
--}}
<li class="popular-item">
    <a class="popular-card" href="{{ route('storefront.product', $category->slug) }}">
        <div class="popular-card__media">
            <img class="popular-image" src="{{ $category->display_image }}" alt=""
                 width="320" height="180" loading="lazy">
        </div>
        <div class="popular-card__body">
            <p class="popular-name">{{ $label ?? $category->label }}</p>
            <p class="popular-publisher">{{ $category->subtitle }}</p>
        </div>
    </a>
</li>
