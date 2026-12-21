@extends('store.layouts.bare')

@section('title', 'Kontak & Bantuan Pelanggan 24 Jam — ALIGO')
@section('description', 'Hubungi tim ALIGO lewat WhatsApp, Instagram, atau email untuk bantuan pesanan top up, konfirmasi pembayaran, dan layanan pelanggan 24 jam.')
@section('canonical', route('storefront.contact'))

@push('head')
    <script type="application/ld+json">
        {!! json_encode([
            '@@context' => 'https://schema.org',
            '@type' => 'ContactPage',
            'name' => 'Kontak & Bantuan Pelanggan ALIGO',
            'url' => route('storefront.contact'),
            'inLanguage' => 'id-ID',
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}
    </script>
    <script type="application/ld+json">
        {!! json_encode([
            '@@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Beranda', 'item' => route('storefront.home')],
                ['@type' => 'ListItem', 'position' => 2, 'name' => 'Kontak', 'item' => route('storefront.contact')],
            ],
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}
    </script>
@endpush

@php
    $contactWaHref = config('storefront.whatsapp.link') . '?text=' . rawurlencode(
        'Halo ALIGO, saya ingin bertanya beberapa hal seputar layanan kalian.'
    );
@endphp

@section('content')
    <main class="ag-page">
        <div class="ag-shell">
            <div class="ag-legal">
                <h1>Kontak</h1>
                <p class="ag-legal__updated">Aktif 24 jam, setiap hari</p>

                <p>
                    Punya pertanyaan seputar pesanan, pembayaran, atau layanan ALIGO? Tim kami siap membantu
                    lewat kanal berikut.
                </p>

                <div class="ag-contact-grid">
                    <a class="product-help-card" href="{{ $contactWaHref }}" target="_blank" rel="noopener noreferrer">
                        <x-ag-icon name="whatsapp" />
                        <div>
                            <p class="product-help-card__title">WhatsApp Admin</p>
                            <p class="product-help-card__body">Respons tercepat untuk bantuan pesanan &amp; pembayaran, aktif 24 jam.</p>
                            <p class="product-help-card__body"><strong>{{ config('storefront.whatsapp.display') }}</strong></p>
                        </div>
                    </a>

                    @if (config('storefront.instagram'))
                        <a class="product-help-card" href="{{ config('storefront.instagram') }}" target="_blank" rel="noopener noreferrer">
                            <x-ag-icon name="instagram" />
                            <div>
                                <p class="product-help-card__title">Instagram</p>
                                <p class="product-help-card__body">Info promo, update layanan, dan kabar terbaru dari ALIGO.</p>
                            </div>
                        </a>
                    @endif

                    @if (config('storefront.email'))
                        <a class="product-help-card" href="mailto:{{ config('storefront.email') }}">
                            <x-ag-icon name="mail" />
                            <div>
                                <p class="product-help-card__title">Email</p>
                                <p class="product-help-card__body">{{ config('storefront.email') }}</p>
                            </div>
                        </a>
                    @endif
                </div>

                <h2>Sebelum menghubungi kami</h2>
                <p>
                    Supaya bantuan lebih cepat diproses, siapkan nomor referensi/invoice pesananmu (bisa dicek
                    lewat halaman <a href="{{ route('storefront.invoices') }}">Cek Transaksi</a>) dan jelaskan
                    kendala yang kamu alami secara singkat.
                </p>

                <h2>Pertanyaan Umum</h2>
                <p>
                    Sebagian besar pertanyaan seputar akun, pemesanan, dan pembayaran sudah terjawab di halaman
                    <a href="{{ route('storefront.faq') }}">FAQ</a>. Untuk kendala terkait pengembalian dana,
                    lihat juga <a href="{{ route('storefront.refund') }}">Refund Policy</a>.
                </p>
            </div>
        </div>
    </main>
@endsection
