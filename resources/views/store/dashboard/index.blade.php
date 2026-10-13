@extends('store.dashboard.layout')

@section('title', 'Dashboard — ALIGO')

@section('dashboard')
    <div class="ag-page__head">
        <h1>Halo, {{ $customer->name }}</h1>
        <p>Pilih kategori untuk mulai top up, atau pantau pesananmu.</p>
    </div>

    {{--
        Urutan (sama di desktop dan mobile): banner + ringkasan akun, kategori
        produk, Informasi Terbaru, lalu transaksi terbaru. Di desktop banner dan
        ringkasan sebaris, informasi dan transaksi terbaru sebaris (grid-template-areas).
    --}}
    <div class="ag-home-wrap">
    <div class="ag-home">
        <section class="ag-home__banner" aria-label="Banner">
            @include('store.partials.hero-banner', [
                'banners'     => $banners,
                'bannerSizes' => '(min-width: 1280px) 560px, (min-width: 768px) 45vw, calc(100vw - 32px)',
            ])
        </section>

        @include('store.dashboard.partials.summary', ['summary' => $summary])

        @include('store.dashboard.partials.category-tiles', ['tiles' => $categoryTiles])

        @include('store.dashboard.partials.info-panel', ['feed' => $feed])

        <section class="ag-home__recent" aria-labelledby="dash-recent">
            <div class="ag-home__recent-head">
                <h2 class="ag-section-title" id="dash-recent">Transaksi terbaru</h2>
                <a href="{{ route('storefront.dashboard.history') }}" class="ag-link-more">Lihat semua</a>
            </div>

            @include('store.dashboard.partials.recent-list', ['transactions' => $transactions])
        </section>
    </div>
    </div>
@endsection
