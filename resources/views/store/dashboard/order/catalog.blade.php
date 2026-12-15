@extends('store.dashboard.layout')

@section('title', $tab['label'] . ' — Order — ALIGO')

@section('dashboard')
    @php
        $sizes = '(min-width: 1280px) 140px, (min-width: 768px) 15vw, 30vw';
        $card  = fn (\App\Models\ServiceCategory $c) => ['category' => $c, 'sizes' => $sizes];
    @endphp

    <nav class="ag-crumbs" aria-label="Posisi halaman">
        <a href="{{ route('storefront.dashboard.index') }}">Dashboard</a>
        <span aria-hidden="true">›</span>
        <span>Order</span>
        <span aria-hidden="true">›</span>
        <span aria-current="page">{{ $tab['label'] }}</span>
    </nav>

    <div class="ag-page__head">
        <h1>{{ $tab['label'] }}</h1>
        <p>{{ number_format($categories->count(), 0, ',', '.') }} produk tersedia. Pilih produk untuk mulai memesan.</p>
    </div>

    {{-- Pindah kategori tanpa kembali ke dashboard. Hanya filter katalog aktif. --}}
    <nav class="ag-order-tabs" aria-label="Kategori produk">
        @foreach ($tiles as $t)
            <a href="{{ $t['href'] }}" class="ag-order-tab{{ $t['key'] === $activeKey ? ' is-active' : '' }}"
               @if ($t['key'] === $activeKey) aria-current="page" @endif>
                <x-ag-icon :name="$t['icon']" /><span>{{ $t['label'] }}</span>
            </a>
        @endforeach
    </nav>

    <div class="ag-order-search">
        <label for="catalogSearch" class="ag-sr">Cari produk di {{ $tab['label'] }}</label>
        <x-ag-icon name="search" />
        <input id="catalogSearch" type="search" class="ag-input" autocomplete="off"
               placeholder="Cari produk di {{ $tab['label'] }}" data-role="catalog-search"
               aria-controls="catalogGrid">
    </div>

    @if ($popular->isNotEmpty())
        <section class="ag-order-section" data-role="catalog-popular" aria-labelledby="catalogPopular">
            <h2 class="ag-section-title" id="catalogPopular">{{ ($popularIsReal ?? false) ? 'Populer' : 'Produk Pilihan' }}</h2>
            <ul class="ag-pgrid">
                @foreach ($popular as $c)
                    <li>@include('store.dashboard.partials.catalog-card', $card($c))</li>
                @endforeach
            </ul>
        </section>
    @endif

    <section class="ag-order-section" aria-labelledby="catalogAll">
        <h2 class="ag-section-title" id="catalogAll">{{ $popular->isNotEmpty() ? 'Semua produk' : 'Pilih produk' }}</h2>

        <ul class="ag-pgrid" id="catalogGrid">
            @foreach ($categories as $c)
                <li data-role="catalog-item" data-name="{{ \Illuminate\Support\Str::lower($c->label) }}"
                    data-keywords="{{ implode(' | ', \App\Support\SearchKeywords::for([$c->name, $c->label])) }}">
                    @include('store.dashboard.partials.catalog-card', $card($c))
                </li>
            @endforeach
        </ul>

        <p class="ag-order-empty" data-role="catalog-empty" hidden role="status">
            Tidak ada produk yang cocok dengan pencarianmu.
        </p>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/dashboard-catalog.js') }}?v={{ @filemtime(public_path('assets/js/dashboard-catalog.js')) ?: 1 }}" defer></script>
@endpush
