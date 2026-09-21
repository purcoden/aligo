@extends('store.layouts.app', ['page' => 'legal'])

@section('title', 'Kontak — ALIGO')
@section('description', 'Hubungi tim ALIGO lewat WhatsApp atau Instagram untuk bantuan pesanan, pembayaran, dan pertanyaan lainnya.')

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
                    <a class="product-help-card" href="{{ config('storefront.whatsapp.link') }}" target="_blank" rel="noopener noreferrer">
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
