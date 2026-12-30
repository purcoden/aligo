{{-- Kartu produk katalog beranda. Variabel: $category, $hoverLogo. --}}
<a class="tgz-pcard"
   href="{{ route('storefront.product', $category->slug) }}"
   data-tgz-name="{{ strtolower($category->label . ' ' . $category->display_label . ' ' . ($category->subtitle ?? '')) }}"
   draggable="false">
    <div class="tgz-pcard__media">
        @include('store.partials.country-flag-badge', ['category' => $category])
        <img class="tgz-pcard__poster"
             src="{{ $category->display_image }}" data-fit="{{ $category->image_fit }}"
             alt="" width="480" height="600"
             draggable="false" loading="{{ !empty($eager) ? 'eager' : 'lazy' }}" decoding="async">
        <div class="tgz-pcard__hover" aria-hidden="true">
            <img class="tgz-pcard__logo" src="{{ $hoverLogo }}" alt="" width="72" height="21" loading="lazy" decoding="async" draggable="false">
        </div>
    </div>
    <div class="tgz-pcard__footer">
        <p class="tgz-pcard__title">{{ $category->display_label }}</p>
    </div>
    @php
        $seasonalThemeKey = \App\Models\SiteSeasonalTheme::resolvedThemeKey();
        $seasonalDecorAsset = \App\Models\SiteSeasonalTheme::resolvedAssetPath();
    @endphp
    @if ($seasonalDecorAsset)
        <img class="tgz-pcard__snow {{ $seasonalThemeKey && $seasonalThemeKey !== 'christmas' ? 'tgz-pcard__snow--festive' : '' }}" src="{{ (\App\Support\Media::publicUrl($seasonalDecorAsset) ?? asset($seasonalDecorAsset)) . '?v=' . @filemtime(public_path($seasonalDecorAsset)) }}" alt="" width="200" height="90" aria-hidden="true" loading="lazy" decoding="async" draggable="false">
    @endif
</a>
