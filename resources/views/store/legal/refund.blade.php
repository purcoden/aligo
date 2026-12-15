@extends('store.layouts.app', ['page' => 'legal', 'bodyClass' => 'tgz-page favor-legal-page'])

@section('title', 'Kebijakan Refund — ALIGO')
@section('description', 'Ketentuan pembatalan pesanan, transaksi gagal, dan prosedur pengembalian dana (refund) di ALIGO.')
@section('canonical', route('storefront.refund'))

@php
    $waLink = config('storefront.whatsapp.link');
    $refundWaHref = filled($waLink)
        ? $waLink . '?text=' . rawurlencode('Halo ALIGO, saya ingin mengajukan pengecekan/refund transaksi. Nomor invoice saya: ')
        : null;
    $legalCssVer = is_file(public_path('css/favor-legal.css')) ? '?v=' . filemtime(public_path('css/favor-legal.css')) : '';
@endphp

@push('head')
    <link rel="stylesheet" href="{{ asset('css/favor-legal.css') }}{{ $legalCssVer }}">
@endpush

@section('content')
    <main class="ag-main favor-legal-main">
        <div class="tgz-shell">
            <div class="favor-legal-wrap">
                <section class="favor-legal-hero">
                    <span class="favor-legal-badge">Dokumen Legal ALIGO</span>
                    <h1>Kebijakan Refund</h1>
                    <p class="favor-legal-lead">
                        Kebijakan Refund ini mengatur ketentuan pembatalan pesanan, penanganan transaksi gagal, serta
                        mekanisme pengembalian dana atau pemrosesan ulang pada layanan ALIGO sebagai bagian yang tidak
                        terpisahkan dari <a href="{{ route('storefront.terms') }}" style="color:#f472e8;">Syarat &amp; Ketentuan</a>.
                    </p>
                    <div class="favor-legal-meta">
                        <p class="favor-legal-updated">Terakhir diperbarui: 2 Desember 2026</p>
                        <nav class="favor-legal-tabs" aria-label="Dokumen legal lainnya">
                            <a href="{{ route('storefront.privacy') }}" class="favor-legal-tab">Kebijakan Privasi</a>
                            <a href="{{ route('storefront.terms') }}" class="favor-legal-tab">Syarat &amp; Ketentuan</a>
                            <a href="{{ route('storefront.refund') }}" class="favor-legal-tab is-active" aria-current="page">Kebijakan Refund</a>
                        </nav>
                    </div>
                </section>

                <nav class="favor-legal-toc" aria-label="Daftar isi Kebijakan Refund">
                    <p class="favor-legal-toc__title">Daftar Isi</p>
                    <ol class="favor-legal-toc__list">
                        <li><a href="#pasal-1">Pasal 1 — Prinsip Umum Produk Digital</a></li>
                        <li><a href="#pasal-2">Pasal 2 — Kondisi yang Berhak Mendapat Refund</a></li>
                        <li><a href="#pasal-3">Pasal 3 — Kondisi yang Tidak Dapat Direfund</a></li>
                        <li><a href="#pasal-4">Pasal 4 — Penanganan Transaksi Gagal &amp; Tertunda</a></li>
                        <li><a href="#pasal-5">Pasal 5 — Prosedur Pengajuan &amp; Verifikasi</a></li>
                        <li><a href="#pasal-6">Pasal 6 — Kontak &amp; Bantuan</a></li>
                    </ol>
                </nav>

                <article class="favor-legal-card">
                    <section class="favor-legal-section" id="pasal-1">
                        <h2><span class="favor-legal-pasal">Pasal 1</span> Prinsip Umum Produk Digital</h2>
                        <p>
                            Produk digital yang disediakan ALIGO — seperti diamond, UC, pulsa, paket data, dan voucher —
                            dikirim secara elektronik ke akun atau nomor tujuan setelah pembayaran terkonfirmasi. Karena
                            sifat produk digital yang tidak dapat ditarik kembali setelah berhasil diterima, <strong>pesanan
                            yang datanya benar dan sudah berstatus berhasil tidak dapat dibatalkan maupun dikembalikan
                            dananya</strong>.
                        </p>
                    </section>

                    <section class="favor-legal-section" id="pasal-2">
                        <h2><span class="favor-legal-pasal">Pasal 2</span> Kondisi yang Berhak Mendapat Refund</h2>
                        <p>Pengembalian dana (refund) atau pemrosesan ulang tanpa biaya tambahan dapat diberikan apabila hasil verifikasi menunjukkan salah satu kondisi berikut:</p>
                        <ul>
                            <li><strong>Transaksi Gagal Permanen di Sistem atau Penyedia Layanan:</strong> pembayaran Anda sudah diterima dan terkonfirmasi, namun pesanan gagal diproses atau stok produk tidak tersedia sehingga tidak dapat dikirim ke akun tujuan.</li>
                            <li><strong>Ketidaksesuaian Produk akibat Kesalahan Sistem:</strong> nominal atau layanan yang terkirim berbeda dari pesanan yang tercantum pada invoice akibat kesalahan teknis di sisi sistem ALIGO.</li>
                            <li><strong>Pembayaran Ganda akibat Gangguan Teknis:</strong> dana terdebit lebih dari satu kali untuk satu pesanan yang sama akibat gangguan teknis pada jalur pembayaran, bukan karena pengguna membuat lebih dari satu pesanan secara sengaja.</li>
                            <li><strong>Transfer Manual Tidak Dapat Diproses:</strong> dana transfer manual telah masuk ke rekening tujuan ALIGO namun pesanan tidak dapat dipenuhi atau dibatalkan oleh sistem sebelum diteruskan ke penyedia layanan.</li>
                        </ul>
                    </section>

                    <section class="favor-legal-section" id="pasal-3">
                        <h2><span class="favor-legal-pasal">Pasal 3</span> Kondisi yang Tidak Dapat Direfund</h2>
                        <ul>
                            <li>Pesanan yang telah berhasil diproses dan terkirim ke akun atau nomor tujuan sesuai data pada invoice.</li>
                            <li>Kesalahan pengisian data oleh pengguna saat checkout (ID game salah, Server/Zone salah, atau nomor tujuan salah).</li>
                            <li>Perubahan keputusan pengguna setelah pembayaran terkonfirmasi (misalnya ingin mengganti nominal atau produk lain).</li>
                            <li>Kendala pada akun tujuan di luar kendali ALIGO, seperti akun game dibatasi atau diblokir oleh penerbit setelah pengiriman berhasil.</li>
                            <li>Tagihan yang melewati batas waktu pembayaran (kedaluwarsa) tanpa dana yang berhasil masuk ke sistem ALIGO.</li>
                        </ul>
                    </section>

                    <section class="favor-legal-section" id="pasal-4">
                        <h2><span class="favor-legal-pasal">Pasal 4</span> Penanganan Transaksi Gagal &amp; Tertunda</h2>
                        <ul>
                            <li>Apabila pembayaran Anda sudah lunas tetapi status pesanan masih <strong>Menunggu / Diproses</strong> karena antrean atau gangguan sementara pada penyedia layanan, mohon tidak melakukan pembayaran ulang. Tim ALIGO akan memantau hingga pesanan terselesaikan atau gagal secara final.</li>
                            <li>Untuk transaksi dengan metode transfer manual yang belum terverifikasi, pastikan Anda telah mengunggah bukti transfer melalui halaman pembayaran atau <a href="{{ route('storefront.payment-confirmation') }}">Konfirmasi Pembayaran</a>.</li>
                            <li>Apabila transaksi dinyatakan gagal secara final setelah verifikasi, ALIGO akan menawarkan pemrosesan ulang atau pengembalian dana sesuai kesepakatan dan ketersediaan layanan.</li>
                        </ul>
                    </section>

                    <section class="favor-legal-section" id="pasal-5">
                        <h2><span class="favor-legal-pasal">Pasal 5</span> Prosedur Pengajuan &amp; Verifikasi</h2>
                        <ol>
                            <li>Periksa terlebih dahulu status pesanan Anda di halaman <a href="{{ route('storefront.invoices') }}">Cek Transaksi</a> atau di dashboard akun pelanggan.</li>
                            <li>Hubungi tim dukungan ALIGO melalui saluran resmi dengan menyertakan <strong>nomor referensi/invoice</strong>, <strong>bukti pembayaran</strong>, serta penjelasan singkat mengenai kendala yang dialami.</li>
                            <li>Tim ALIGO akan mencocokkan data pembayaran dan log status pengiriman bersama mitra pembayaran atau penyedia layanan.</li>
                            <li>Setelah pengajuan dinyatakan memenuhi syarat, pengembalian dana akan diproses ke metode pembayaran asal atau rekening pengirim yang terverifikasi, dengan waktu pencairan mengikuti prosedur operasional masing-masing bank atau penyedia kanal pembayaran.</li>
                        </ol>
                        <div class="favor-legal-note">
                            Sebaiknya laporkan kendala transaksi sesegera mungkin setelah transaksi dilakukan agar proses
                            penelusuran bukti pembayaran dan log penyedia layanan dapat berjalan lebih cepat.
                        </div>
                    </section>

                    <section class="favor-legal-section" id="pasal-6">
                        <h2><span class="favor-legal-pasal">Pasal 6</span> Kontak &amp; Bantuan</h2>
                        <p>
                            Untuk pengajuan pengecekan transaksi gagal atau permohonan refund, silakan hubungi tim ALIGO
                            melalui halaman <a href="{{ route('storefront.contact') }}">Hubungi Kami</a>
                            @if (filled($refundWaHref))
                                atau melalui <a href="{{ $refundWaHref }}" target="_blank" rel="noopener noreferrer">WhatsApp resmi ALIGO</a>.
                            @else
                                .
                            @endif
                            Anda juga dapat membaca jawaban atas pertanyaan umum di halaman <a href="{{ route('storefront.faq') }}">FAQ</a>.
                        </p>
                    </section>
                </article>
            </div>
        </div>
    </main>
@endsection
