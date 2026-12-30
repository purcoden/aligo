{{--
    Kartu produk KOMPAK untuk katalog dashboard (jauh lebih kecil dari kartu
    beranda publik): gambar potret kecil, nama maks 2 baris, satu baris harga.
    Tautan menuju form beli di dalam dashboard.

    Variabel: $category (ServiceCategory, dari catalogTabs() sehingga membawa
    `min_price`), $sizes (atribut sizes gambar).
--}}
@php
    $filterKey = request()->route('filterKey');
    $srcset    = $category->display_srcset ?? null;
@endphp
<a class="ag-pcard" href="{{ route('storefront.dashboard.order.product', ['filterKey' => $filterKey, 'category' => $category->slug]) }}">
    <span class="ag-pcard__media">
        @include('store.partials.country-flag-badge', ['category' => $category])
        <img src="{{ $category->display_image }}"
             @if ($srcset) srcset="{{ $srcset }}" sizes="{{ $sizes }}" @endif
             alt="" width="300" height="400" loading="lazy" decoding="async">
    </span>
    <span class="ag-pcard__name">{{ $category->display_label }}</span>
    @if (! empty($category->min_price))
        <span class="ag-pcard__price">Mulai Rp {{ number_format((int) $category->min_price, 0, ',', '.') }}</span>
    @endif
    <img class="ag-pcard__snow" src="{{ \App\Support\Media::publicUrl('assets/images/decor/card-snow.svg') }}" alt="" aria-hidden="true" draggable="false">
</a>
