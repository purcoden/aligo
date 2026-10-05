@extends('store.layouts.bare')

@section('title', 'Kontak & Bantuan Pelanggan 24 Jam — ALIGO')
@section('description', 'Hubungi tim ALIGO lewat WhatsApp atau Instagram untuk bantuan pesanan, pembayaran, dan pertanyaan lainnya.')

@php
    $contactWaHref = config('storefront.whatsapp.link') . '?text=' . rawurlencode(
        'Halo Aligo, saya ingin bertanya beberapa hal seputar layanan kalian.'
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

                    @if (config('storefront.address'))
                        <a class="product-help-card" href="{{ config('storefront.maps.link') }}" target="_blank" rel="noopener noreferrer">
                            <x-ag-icon name="location" />
                            <div>
                                <p class="product-help-card__title">Lokasi</p>
                                <p class="product-help-card__body">{{ config('storefront.address') }}</p>
                            </div>
                        </a>
                    @endif
                </div>

                @if (config('storefront.maps.embed'))
                    <div class="ag-map">
                        <iframe src="{{ config('storefront.maps.embed') }}" width="400" height="300"
                            style="border:0;" allowfullscreen loading="lazy"
                            referrerpolicy="strict-origin-when-cross-origin" title="Lokasi ALIGO di Google Maps"></iframe>
                    </div>
                @endif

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
