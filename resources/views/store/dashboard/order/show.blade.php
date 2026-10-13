@extends('store.dashboard.layout')

{{--
    Detail produk di dashboard = halaman detail produk publik, TANPA salinan:
    isinya (hero + banner, info produk, pilihan nominal, form data akun, metode
    bayar, ringkasan, bantuan, deskripsi) dirender oleh partial yang sama dengan
    /produk/{slug} (store/partials/product-detail) dan dikendalikan skrip yang
    sama (purchase-panel.js -> POST /checkout). Yang khas dashboard hanya
    pembungkus layout dan breadcrumb.
--}}
@section('title', $category->label . ' — Order — ALIGO')

@php
    $assetVer = static fn (string $path) => is_file($p = public_path($path)) ? '?v=' . filemtime($p) : '';
@endphp

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/flash-sale.css') }}?v={{ @filemtime(public_path('assets/css/flash-sale.css')) }}">
    <link rel="stylesheet" href="{{ asset('assets/css/payment.css') }}{{ $assetVer('assets/css/payment.css') }}">
@endpush

@section('dashboard')
    <nav class="ag-crumbs ag-dash-product__crumbs" aria-label="Posisi halaman">
        <a href="{{ route('storefront.dashboard.index') }}">Dashboard</a>
        <span aria-hidden="true">›</span>
        @if ($tabCount > 1)
            <a href="{{ route('storefront.dashboard.order.catalog', $activeKey) }}">{{ $tab['label'] }}</a>
        @else
            <span>{{ $tab['label'] }}</span>
        @endif
        <span aria-hidden="true">›</span>
        <span aria-current="page">{{ $category->label }}</span>
    </nav>

    <div class="ag-dash-product">
        @include('store.partials.product-detail', ['category' => $category, 'detail' => $detail])
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/purchase-panel.js') }}{{ $assetVer('assets/js/purchase-panel.js') }}"></script>
@endpush
