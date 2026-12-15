@extends('store.layouts.app', ['page' => 'legal', 'bodyClass' => 'tgz-page favor-legal-page'])

@section('title', 'Kebijakan Privasi — ALIGO')
@section('description', 'Kebijakan Privasi ALIGO mengenai pengumpulan, penggunaan, penyimpanan, keamanan, dan hak pengguna atas data pribadi.')
@section('canonical', route('storefront.privacy'))

@php
    $waLink = config('storefront.whatsapp.link');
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
                    <h1>Kebijakan Privasi</h1>
                    <p class="favor-legal-lead">
                        Kebijakan Privasi ini menjelaskan bagaimana ALIGO mengumpulkan, menggunakan, menyimpan, dan
                        melindungi data pribadi Anda saat mengakses situs, mendaftar akun pelanggan, maupun melakukan
                        transaksi top up game dan produk digital di platform ALIGO.
                    </p>
                    <div class="favor-legal-meta">
                        <p class="favor-legal-updated">Terakhir diperbarui: 2 Desember 2026</p>
                        <nav class="favor-legal-tabs" aria-label="Dokumen legal lainnya">
                            <a href="{{ route('storefront.privacy') }}" class="favor-legal-tab is-active" aria-current="page">Kebijakan Privasi</a>
                            <a href="{{ route('storefront.terms') }}" class="favor-legal-tab">Syarat &amp; Ketentuan</a>
                            <a href="{{ route('storefront.refund') }}" class="favor-legal-tab">Kebijakan Refund</a>
                        </nav>
                    </div>
                </section>

                <nav class="favor-legal-toc" aria-label="Daftar isi Kebijakan Privasi">
                    <p class="favor-legal-toc__title">Daftar Isi</p>
                    <ol class="favor-legal-toc__list">
                        <li><a href="#pasal-1">Pasal 1 — Data yang Kami Kumpulkan</a></li>
                        <li><a href="#pasal-2">Pasal 2 — Tujuan Penggunaan Data</a></li>
                        <li><a href="#pasal-3">Pasal 3 — Penyimpanan &amp; Keamanan Data</a></li>
                        <li><a href="#pasal-4">Pasal 4 — Pembagian Data dengan Pihak Ketiga</a></li>
                        <li><a href="#pasal-5">Pasal 5 — Hak Pengguna atas Data</a></li>
                        <li><a href="#pasal-6">Pasal 6 — Perubahan Kebijakan &amp; Kontak</a></li>
                    </ol>
                </nav>

                <article class="favor-legal-card">
                    <section class="favor-legal-section" id="pasal-1">
                        <h2><span class="favor-legal-pasal">Pasal 1</span> Data yang Kami Kumpulkan</h2>
                        <p>ALIGO hanya mengumpulkan data yang diperlukan secara langsung untuk mengoperasikan layanan dan memproses pesanan Anda:</p>
                        <ul>
                            <li><strong>Data Akun Pelanggan:</strong> nama, username, alamat email, nomor WhatsApp, serta kata sandi terenkripsi apabila Anda memilih mendaftar akun di ALIGO.</li>
                            <li><strong>Data Pemesanan &amp; Transaksi:</strong> layanan/produk yang dipilih, ID akun game, Zone/Server atau nomor tujuan, data tambahan layanan (jika diperlukan), nomor referensi transaksi, nominal harga, dan status pemrosesan pesanan.</li>
                            <li><strong>Data Pembayaran:</strong> metode pembayaran yang Anda pilih, status tagihan, serta nama pengirim dan unggahan bukti transfer apabila Anda memilih metode transfer bank manual. ALIGO <strong>tidak menyimpan</strong> informasi kartu kredit/debit, PIN, atau kredensial perbankan/e-wallet Anda.</li>
                            <li><strong>Data Teknis &amp; Keamanan:</strong> alamat IP, waktu akses, cookie sesi autentikasi, serta catatan pembatasan akses (<em>rate limiting</em>) untuk melindungi sistem dari penyalahgunaan.</li>
                        </ul>
                    </section>

                    <section class="favor-legal-section" id="pasal-2">
                        <h2><span class="favor-legal-pasal">Pasal 2</span> Tujuan Penggunaan Data</h2>
                        <p>Data yang dikumpulkan digunakan secara terbatas untuk keperluan operasional berikut:</p>
                        <ul>
                            <li>Memverifikasi ID tujuan (untuk layanan yang mendukung cek ID), membuat tagihan, dan meneruskan pesanan yang sudah lunas ke penyedia layanan digital.</li>
                            <li>Melakukan verifikasi kepemilikan email melalui kode OTP saat pendaftaran akun maupun perubahan alamat email.</li>
                            <li>Mengirimkan informasi tagihan, tautan akses hasil pesanan, dan pembaruan status transaksi melalui email atau kontak yang Anda berikan.</li>
                            <li>Menampilkan riwayat pesanan dan laporan transaksi pada dashboard pelanggan yang masuk ke akunnya.</li>
                            <li>Mencegah transaksi ganda, akses tidak sah, percobaan login/OTP berulang, serta aktivitas yang berpotensi merugikan pengguna maupun sistem.</li>
                            <li>Menangani konfirmasi pembayaran manual serta pertanyaan atau kendala transaksi yang Anda ajukan kepada tim dukungan ALIGO.</li>
                        </ul>
                        <div class="favor-legal-note">
                            ALIGO tidak memperjualbelikan data pribadi pengguna dan tidak membagikan data pelanggan untuk kepentingan pemasaran pihak ketiga di luar operasional layanan.
                        </div>
                    </section>

                    <section class="favor-legal-section" id="pasal-3">
                        <h2><span class="favor-legal-pasal">Pasal 3</span> Penyimpanan &amp; Keamanan Data</h2>
                        <ul>
                            <li><strong>Enkripsi Kata Sandi:</strong> kata sandi akun pelanggan disimpan dalam bentuk <em>hash</em> satu arah sehingga tidak dapat dibaca kembali dalam bentuk teks biasa oleh siapa pun, termasuk pengelola sistem.</li>
                            <li><strong>Pemisahan Sesi &amp; Pembatasan Akses:</strong> sesi pelanggan dikelola secara terpisah dari akses internal, dan akses operasional hanya diberikan kepada pihak berwenang untuk keperluan verifikasi pembayaran serta penanganan transaksi.</li>
                            <li><strong>Perlindungan Hasil Pesanan:</strong> hasil pesanan yang bersifat sensitif (seperti kode voucher, token, atau detail akun) hanya dapat diakses oleh pemilik transaksi melalui sesi pemesan, tautan bertanda tangan yang dikirim ke email tagihan, atau verifikasi kecocokan email/nomor WhatsApp pemesan, serta tidak disimpan pada cache publik.</li>
                            <li><strong>Retensi Data:</strong> data akun dan riwayat transaksi disimpan selama akun aktif atau selama diperlukan untuk operasional layanan, rekonsiliasi transaksi, penyelesaian sengketa, dan pemenuhan kewajiban hukum yang berlaku.</li>
                        </ul>
                    </section>

                    <section class="favor-legal-section" id="pasal-4">
                        <h2><span class="favor-legal-pasal">Pasal 4</span> Pembagian Data dengan Pihak Ketiga</h2>
                        <p>Data Anda hanya diteruskan secara minimal dan relevan kepada pihak berikut agar transaksi dapat diselesaikan:</p>
                        <ul>
                            <li><strong>Penyedia Layanan Digital / Penerbit Produk:</strong> menerima data tujuan yang Anda masukkan (seperti ID game, Server, atau nomor tujuan) serta kode produk untuk pengiriman pesanan.</li>
                            <li><strong>Mitra Gerbang Pembayaran:</strong> memproses instruksi dan verifikasi pembayaran pada kanal otomatis (QRIS, e-wallet, virtual account, atau gerai retail) sesuai kebijakan privasi dan standar keamanan mitra pembayaran tersebut.</li>
                            <li><strong>Pihak Berwenang:</strong> apabila pengungkapan data diwajibkan berdasarkan ketentuan peraturan perundang-undangan atau perintah resmi yang sah.</li>
                        </ul>
                    </section>

                    <section class="favor-legal-section" id="pasal-5">
                        <h2><span class="favor-legal-pasal">Pasal 5</span> Hak Pengguna atas Data</h2>
                        <ul>
                            <li><strong>Akses &amp; Pembaruan Data:</strong> pengguna terdaftar dapat melihat serta memperbarui data profil (nama, username, nomor WhatsApp, kata sandi, dan alamat email dengan verifikasi OTP) kapan saja melalui halaman Profil di dashboard akun.</li>
                            <li><strong>Transaksi Tanpa Akun:</strong> Anda tetap dapat bertransaksi sebagai tamu tanpa mendaftar akun dan memantau status pesanan melalui halaman <a href="{{ route('storefront.invoices') }}">Cek Transaksi</a>.</li>
                            <li><strong>Permintaan Informasi atau Penghapusan Akun:</strong> Anda dapat mengajukan permintaan informasi mengenai data yang tersimpan atau penghapusan akun melalui saluran kontak resmi ALIGO, dengan tetap memperhatikan data transaksi yang wajib dipertahankan untuk keperluan pencatatan dan kepatuhan hukum.</li>
                        </ul>
                    </section>

                    <section class="favor-legal-section" id="pasal-6">
                        <h2><span class="favor-legal-pasal">Pasal 6</span> Perubahan Kebijakan &amp; Kontak</h2>
                        <p>
                            ALIGO dapat memperbarui Kebijakan Privasi ini sewaktu-waktu menyesuaikan perkembangan fitur,
                            prosedur keamanan, atau ketentuan hukum yang berlaku. Setiap perubahan mulai berlaku sejak
                            tanggal pembaruan yang tercantum di bagian atas halaman ini.
                        </p>
                        <p>
                            Jika Anda memiliki pertanyaan atau permintaan terkait privasi dan pengelolaan data, silakan
                            hubungi tim {{ config('storefront.brand', 'ALIGO') }} melalui halaman <a href="{{ route('storefront.contact') }}">Hubungi Kami</a>
                            @if (filled($waLink))
                                atau melalui <a href="{{ $waLink }}" target="_blank" rel="noopener noreferrer">WhatsApp resmi ALIGO</a>.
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
