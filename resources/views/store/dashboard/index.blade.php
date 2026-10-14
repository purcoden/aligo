@extends('store.dashboard.layout')

@section('title', 'Dashboard — ALIGO')

@section('dashboard')
    <div class="ag-page__head ag-home-head">
        <div>
            <h1>Halo, {{ $customer->name }}</h1>
            <p>Pantau pesananmu, atau mulai top up baru.</p>
        </div>
        <a href="{{ route('storefront.dashboard.order') }}" class="ag-btn ag-btn--primary">
            <x-ag-icon name="plus" /> Top Up Sekarang
        </a>
    </div>

    {{--
        Urutan (sama di desktop dan mobile): banner, ringkasan pesanan, akses
        cepat, lalu transaksi terbaru dan Informasi. Katalog produk SENGAJA tidak
        ada di sini (halaman Order); riwayat lengkap, laporan, dan profil juga
        punya halaman sendiri — beranda hanya meringkas dan menautkannya.
    --}}
    <div class="ag-home-wrap">
    <div class="ag-home">
        <section class="ag-home__banner" aria-label="Banner">
            @include('store.partials.hero-banner', [
                'banners'     => $banners,
                'bannerSizes' => '(min-width: 1280px) 1000px, (min-width: 768px) 80vw, calc(100vw - 32px)',
            ])
        </section>

        @include('store.dashboard.partials.summary', ['summary' => $summary])

        @include('store.dashboard.partials.quick-actions')

        <section class="ag-home__recent" aria-labelledby="dash-recent">
            <div class="ag-home__recent-head">
                <h2 class="ag-section-title" id="dash-recent">Transaksi terbaru</h2>
                <a href="{{ route('storefront.dashboard.history') }}" class="ag-link-more">Lihat semua</a>
            </div>

            @include('store.dashboard.partials.recent-list', ['transactions' => $transactions])
        </section>

        @include('store.dashboard.partials.info-panel', ['feed' => $feed])
    </div>
    </div>
@endsection
