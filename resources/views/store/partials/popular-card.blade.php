{{--
    Kartu di section "Paling Laris" DAN "Layanan Digital Terfavorit". Layout
    horizontal — gambar persegi (1/1, aspect-ratio dipasang lewat
    .popular-image) di kiri, panel teks di kanan — beda dari .product-card
    (kartu katalog) yang media-di-atas, dipilih supaya baris nama+publisher
    langsung terbaca sejajar gambar tanpa scroll vertical per kartu.

    $label opsional: "Layanan Digital Terfavorit" memakai label dari
    config('storefront.quicklinks') (mis. "Canva PRO"), bukan $category->label.
    Bila tidak dikirim, jatuh ke label kategori seperti pemakaian di "Paling Laris".
--}}
<li class="popular-item">
    <a class="popular-card" href="{{ route('storefront.product', $category->slug) }}">
        <div class="popular-card__media">
            <img class="popular-image" src="{{ $category->display_image }}" alt=""
                 width="80" height="80" loading="lazy">
        </div>
        <div class="popular-card__body">
            <p class="popular-name">{{ $label ?? $category->label }}</p>
            <p class="popular-publisher">{{ $category->subtitle }}</p>
        </div>
    </a>
</li>
