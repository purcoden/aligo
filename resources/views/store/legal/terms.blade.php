@extends('store.layouts.app', ['page' => 'legal', 'bodyClass' => 'tgz-page favor-legal-page'])

@section('title', 'Syarat & Ketentuan — ALIGO')
@section('description', 'Syarat dan Ketentuan penggunaan platform top up game dan produk digital ALIGO.')
@section('canonical', route('storefront.terms'))

@php
    $waLink = config('storefront.whatsapp.link');
    $termsWaHref = filled($waLink)
        ? $waLink . '?text=' . rawurlencode('Halo ALIGO, saya ingin menanyakan ketentuan pada halaman Syarat & Ketentuan.')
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
                    <h1>Syarat &amp; Ketentuan</h1>
                    <p class="favor-legal-lead">
                        Dengan mengakses situs dan menggunakan layanan transaksi digital pada platform ALIGO, Anda
                        menyatakan telah membaca, memahami, dan menyetujui seluruh ketentuan yang tercantum di bawah ini.
                    </p>
                    <div class="favor-legal-meta">
                        <p class="favor-legal-updated">Terakhir diperbarui: 2 Desember 2026</p>
                        <nav class="favor-legal-tabs" aria-label="Dokumen legal lainnya">
                            <a href="{{ route('storefront.privacy') }}" class="favor-legal-tab">Kebijakan Privasi</a>
                            <a href="{{ route('storefront.terms') }}" class="favor-legal-tab is-active" aria-current="page">Syarat &amp; Ketentuan</a>
                            <a href="{{ route('storefront.refund') }}" class="favor-legal-tab">Kebijakan Refund</a>
                        </nav>
                    </div>
                </section>

                <nav class="favor-legal-toc" aria-label="Daftar isi Syarat dan Ketentuan">
                    <p class="favor-legal-toc__title">Daftar Isi</p>
                    <ol class="favor-legal-toc__list">
                        <li><a href="#pasal-1">Pasal 1 — Ruang Lingkup Layanan</a></li>
                        <li><a href="#pasal-2">Pasal 2 — Akun &amp; Kewajiban Pengguna</a></li>
                        <li><a href="#pasal-3">Pasal 3 — Data Pemesanan &amp; Verifikasi ID</a></li>
                        <li><a href="#pasal-4">Pasal 4 — Harga, Pembayaran &amp; Konfirmasi</a></li>
                        <li><a href="#pasal-5">Pasal 5 — Pemrosesan &amp; Pengiriman Pesanan</a></li>
                        <li><a href="#pasal-6">Pasal 6 — Pembatalan &amp; Pengembalian Dana</a></li>
                        <li><a href="#pasal-7">Pasal 7 — Batasan Tanggung Jawab</a></li>
                        <li><a href="#pasal-8">Pasal 8 — Perubahan Ketentuan &amp; Kontak</a></li>
                    </ol>
                </nav>

                <article class="favor-legal-card">
                    <section class="favor-legal-section" id="pasal-1">
                        <h2><span class="favor-legal-pasal">Pasal 1</span> Ruang Lingkup Layanan</h2>
                        <p>
                            ALIGO menyediakan layanan pemesanan top up game, pulsa, paket data, voucher digital, dan
                            layanan digital terkait secara daring. Setelah pembayaran Anda terkonfirmasi, pesanan akan
                            diteruskan ke penyedia layanan pihak ketiga yang sesuai untuk dikirimkan ke akun atau nomor
                            tujuan yang Anda daftarkan saat checkout.
                        </p>
                    </section>

                    <section class="favor-legal-section" id="pasal-2">
                        <h2><span class="favor-legal-pasal">Pasal 2</span> Akun &amp; Kewajiban Pengguna</h2>
                        <ul>
                            <li>Anda dapat bertransaksi sebagai tamu tanpa mendaftar akun, atau mendaftar akun pelanggan ALIGO untuk mengakses riwayat transaksi dan dashboard akun.</li>
                            <li>Pendaftaran akun memerlukan data yang akurat (nama, username, email, dan nomor WhatsApp) serta verifikasi email menggunakan kode OTP.</li>
                            <li>Anda bertanggung jawab penuh menjaga kerahasiaan kata sandi dan keamanan perangkat yang digunakan untuk mengakses akun.</li>
                            <li>Pengguna dilarang menggunakan layanan ALIGO untuk aktivitas melanggar hukum, penipuan pembayaran, penyalahgunaan sistem, atau upaya memanipulasi permintaan transaksi.</li>
                            <li>ALIGO berhak membatasi atau menonaktifkan akun yang terindikasi melakukan pelanggaran atau penyalahgunaan layanan.</li>
                        </ul>
                    </section>

                    <section class="favor-legal-section" id="pasal-3">
                        <h2><span class="favor-legal-pasal">Pasal 3</span> Data Pemesanan &amp; Verifikasi ID</h2>
                        <p>
                            Anda bertanggung jawab penuh memastikan kebenaran seluruh data yang dimasukkan sebelum
                            menyelesaikan checkout, termasuk ID akun game, Zone/Server, nomor tujuan, alamat email, dan
                            nomor WhatsApp.
                        </p>
                        <ul>
                            <li>Untuk produk yang mendukung fitur <strong>Cek ID otomatis</strong>, gunakan fitur tersebut untuk memastikan nama akun tujuan sudah sesuai sebelum membayar.</li>
                            <li>Kesalahan pengisian ID, Server, atau nomor tujuan yang mengakibatkan produk terkirim ke akun lain sepenuhnya menjadi tanggung jawab pengguna dan tidak dapat dibatalkan.</li>
                        </ul>
                    </section>

                    <section class="favor-legal-section" id="pasal-4">
                        <h2><span class="favor-legal-pasal">Pasal 4</span> Harga, Pembayaran &amp; Konfirmasi</h2>
                        <ul>
                            <li>Harga produk, promo (bila ada), dan biaya layanan kanal pembayaran ditampilkan secara transparan sebelum Anda mengonfirmasi pesanan.</li>
                            <li>Pembayaran dapat dilakukan melalui kanal pembayaran otomatis yang tersedia saat checkout (QRIS, e-wallet, virtual account bank, atau gerai retail) maupun metode transfer bank manual yang aktif.</li>
                            <li>Setiap tagihan memiliki batas waktu pembayaran. Tagihan yang tidak dibayar hingga melewati batas waktu akan kedaluwarsa dan dibatalkan secara otomatis oleh sistem.</li>
                            <li>Untuk metode <strong>transfer bank manual</strong>, Anda wajib mengunggah bukti transfer sesuai nominal tagihan pada halaman pembayaran atau melalui halaman <a href="{{ route('storefront.payment-confirmation') }}">Konfirmasi Pembayaran</a> agar dapat diverifikasi oleh tim admin.</li>
                            <li>Sistem menerapkan mekanisme pencegahan klik ganda (<em>idempotency</em>) untuk menghindari terbentuknya tagihan duplikat dari permintaan yang sama.</li>
                        </ul>
                    </section>

                    <section class="favor-legal-section" id="pasal-5">
                        <h2><span class="favor-legal-pasal">Pasal 5</span> Pemrosesan &amp; Pengiriman Pesanan</h2>
                        <ul>
                            <li>Pesanan tidak diproses sebelum pembayaran berstatus lunas/terkonfirmasi.</li>
                            <li>Untuk kanal pembayaran otomatis, pemrosesan dimulai segera setelah konfirmasi pembayaran diterima dari mitra gerbang pembayaran. Untuk transfer manual, pemrosesan dimulai setelah bukti transfer disetujui oleh admin.</li>
                            <li>Status transaksi dapat dipantau sewaktu-waktu melalui halaman <a href="{{ route('storefront.invoices') }}">Cek Transaksi</a> menggunakan nomor referensi invoice, atau melalui dashboard pelanggan bila Anda login.</li>
                            <li>Hasil pesanan tertentu (seperti kode voucher atau token) dilindungi verifikasi kepemilikan agar hanya dapat dilihat oleh pemesan yang sah.</li>
                        </ul>
                    </section>

                    <section class="favor-legal-section" id="pasal-6">
                        <h2><span class="favor-legal-pasal">Pasal 6</span> Pembatalan &amp; Pengembalian Dana</h2>
                        <p>
                            Produk digital dikirim langsung ke akun tujuan sehingga pesanan yang datanya benar dan telah
                            diproses ke penyedia layanan tidak dapat dibatalkan secara sepihak. Ketentuan lengkap mengenai
                            kondisi yang memenuhi syarat pengembalian dana, pengecualian, dan tata cara pengajuan diatur
                            secara terpisah pada halaman <a href="{{ route('storefront.refund') }}">Kebijakan Refund</a>.
                        </p>
                    </section>

                    <section class="favor-legal-section" id="pasal-7">
                        <h2><span class="favor-legal-pasal">Pasal 7</span> Batasan Tanggung Jawab</h2>
                        <p>
                            ALIGO berperan sebagai perantara transaksi antara pengguna dengan penyedia layanan produk
                            digital serta mitra pembayaran. ALIGO tidak bertanggung jawab atas gangguan teknis di luar
                            kendali sistem kami, termasuk pemeliharaan server penerbit game, gangguan jaringan perbankan,
                            atau pembatasan akun oleh pihak penerbit layanan tujuan. Meski demikian, tim ALIGO akan
                            membantu memantau dan menindaklanjuti kendala transaksi secara wajar.
                        </p>
                    </section>

                    <section class="favor-legal-section" id="pasal-8">
                        <h2><span class="favor-legal-pasal">Pasal 8</span> Perubahan Ketentuan &amp; Kontak</h2>
                        <p>
                            ALIGO dapat memperbarui Syarat &amp; Ketentuan ini sewaktu-waktu sesuai kebutuhan operasional
                            maupun peraturan yang berlaku. Ketentuan yang diperbarui berlaku sejak tanggal pembaruan yang
                            tercantum pada halaman ini.
                        </p>
                        <p>
                            Apabila Anda membutuhkan klarifikasi terkait ketentuan layanan, silakan hubungi tim kami
                            melalui halaman <a href="{{ route('storefront.contact') }}">Hubungi Kami</a>
                            @if (filled($termsWaHref))
                                atau <a href="{{ $termsWaHref }}" target="_blank" rel="noopener noreferrer">WhatsApp resmi ALIGO</a>.
                            @else
                                .
                            @endif
                        </p>
                    </section>
                </article>
            </div>
        </div>
    </main>
@endsection
