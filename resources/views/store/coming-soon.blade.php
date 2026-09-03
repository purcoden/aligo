@extends('store.layouts.app', ['page' => $page ?? ''])

@section('title', $title . ' — ALIGO')
@section('description', $description)

@push('head')
    <meta name="robots" content="noindex,follow">
@endpush

@section('content')
    <main class="ag-page">
        <div class="ag-shell">
            <div class="ag-page__head">
                <h1>{{ $title }}</h1>
                <p>{{ $description }}</p>
            </div>

            <div class="ag-card ag-coming-soon">
                <span class="ag-coming-soon__icon"><x-ag-icon name="clock" /></span>
                <p class="ag-coming-soon__text">Halaman ini sedang disiapkan dan akan segera hadir.</p>
                <p class="ag-coming-soon__help">
                    Butuh bantuan sekarang?
                    <a href="{{ config('storefront.whatsapp.link') }}" target="_blank" rel="noopener">Hubungi admin lewat WhatsApp</a>.
                </p>
            </div>
        </div>
    </main>
@endsection
