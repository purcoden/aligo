{{--
    Kartu horizontal di section "Paling Laris" DAN "Layanan Digital Terfavorit".
    Struktur <a><div>…</div></a> wajib: aligo-ui.css menata isinya lewat selektor
    anak langsung `.popular-card > div`.

    $label opsional: "Layanan Digital Terfavorit" memakai label dari
    config('storefront.quicklinks') (mis. "Canva PRO"), bukan $category->label.
    Bila tidak dikirim, jatuh ke label kategori seperti pemakaian di "Paling Laris".
--}}
<li class="popular-item">
    <a class="popular-card" href="{{ route('storefront.product', $category->slug) }}">
        <div>
            <img class="popular-image" src="{{ $category->display_image }}" alt=""
                 width="80" height="80" loading="lazy">
            <div class="popular-info">
                <p class="popular-name">{{ $label ?? $category->label }}</p>
                <p class="popular-publisher">{{ $category->subtitle }}</p>
            </div>
        </div>
    </a>
</li>
