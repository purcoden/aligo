{{-- Kartu produk katalog beranda. Variabel: $category, $hoverLogo. --}}
<a class="tgz-pcard"
   href="{{ route('storefront.product', $category->slug) }}"
   data-tgz-name="{{ strtolower($category->label . ' ' . ($category->subtitle ?? '')) }}"
   draggable="false">
    <div class="tgz-pcard__media">
        <img class="tgz-pcard__poster"
             src="{{ $category->display_image }}" data-fit="{{ $category->image_fit }}"
             alt="{{ $category->label }}"
             draggable="false" loading="lazy" decoding="async">
        <div class="tgz-pcard__hover" aria-hidden="true">
            <img class="tgz-pcard__logo" src="{{ $hoverLogo }}" alt="" loading="lazy" decoding="async" draggable="false">
        </div>
    </div>
    <div class="tgz-pcard__footer">
        <p class="tgz-pcard__title">{{ $category->label }}</p>
    </div>
    <img class="tgz-pcard__snow" src="{{ \App\Support\Media::publicUrl('assets/images/decor/card-snow.svg') }}" alt="" aria-hidden="true" loading="lazy" decoding="async" draggable="false">
</a>
