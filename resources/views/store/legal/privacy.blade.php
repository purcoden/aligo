@extends('store.layouts.app', ['page' => 'legal', 'bodyClass' => 'tgz-page favor-legal-page'])

@section('title', 'Kebijakan Privasi — ALIGO')
@section('description', 'Kebijakan Privasi ALIGO mengenai pengumpulan, penggunaan, penyimpanan, cookie referral, perlindungan data pribadi, dan hak pengguna.')
@section('canonical', route('storefront.privacy'))

@php
    $waLink = config('storefront.whatsapp.link');
    $waDisplay = config('storefront.whatsapp.display');
    $email = config('storefront.email');
    $address = config('storefront.address');
    $attributionDays = (int) \App\Models\AffiliateSetting::current()->attribution_days;
    $legalCssVer = is_file(public_path('css/favor-legal.css')) ? '?v=' . filemtime(public_path('css/favor-legal.css')) : '';
@endphp

@push('head')
    <link rel="stylesheet" href="{{ asset('css/favor-legal.css') }}{{ $legalCssVer }}">
    <script type="application/ld+json">
        {!! json_encode([
            '@@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Beranda', 'item' => route('storefront.home')],
                ['@type' => 'ListItem', 'position' => 2, 'name' => 'Kebijakan Privasi', 'item' => route('storefront.privacy')],
            ],
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}
    </script>
@endpush

@section('content')
    <main class="ag-main favor-legal-main">
        <div class="tgz-shell">
            <div class="favor-legal-wrap">
                <section class="favor-legal-hero">
                    <span class="favor-legal-badge">Dokumen Legal ALIGO</span>
                    <h1>Kebijakan Privasi</h1>
                    <p class="favor-legal-lead">
                        Kebijakan Privasi ini menjelaskan bagaimana ALIGO mengumpulkan, memproses, menyimpan, dan
                        melindungi data pribadi Anda saat mengakses situs, mendaftar akun pelanggan, bertransaksi
                        produk digital, maupun mengikuti Program Referral/Affiliate ALIGO.
                    </p>
                    <div class="favor-legal-meta">
                        <p class="favor-legal-updated">Terakhir diperbarui: 22 Desember 2026</p>
                        <nav class="favor-legal-tabs" aria-label="Dokumen legal lainnya">
                            <a href="{{ route('storefront.privacy') }}" class="favor-legal-tab is-active" aria-current="page">Kebijakan Privasi</a>
                            <a href="{{ route('storefront.terms') }}" class="favor-legal-tab">Syarat &amp; Ketentuan</a>
                            <a href="{{ route('storefront.refund') }}" class="favor-legal-tab">Kebijakan Refund</a>
                            <a href="{{ route('storefront.referral') }}" class="favor-legal-tab">Program Referral</a>
                        </nav>
                    </div>
                </section>

                <article class="favor-legal-card">
                    <section class="favor-legal-section" id="pasal-1">
                        <h2><span class="favor-legal-pasal">1</span> Informasi Umum ALIGO</h2>
                        <p>
                            ALIGO (Sistem Elektronik: <strong>ALIGO DIGITAL</strong>) adalah platform layanan pemesanan
                            top up game, pulsa, paket data, voucher digital, dan layanan digital terkait yang diakses
                            melalui domain <strong>aligo.id</strong>. Kami berkomitmen mengelola data pribadi pengguna
                            secara bertanggung jawab dan selaras dengan prinsip perlindungan data pribadi yang berlaku
                            di Indonesia.
                        </p>
                    </section>

                    <section class="favor-legal-section" id="pasal-2">
                        <h2><span class="favor-legal-pasal">2</span> Data yang Dikumpulkan</h2>
                        <p>ALIGO hanya mengumpulkan data yang relevan dan dibutuhkan secara langsung untuk menjalankan layanan, memproses pesanan, mengamankan sistem, serta mengoperasikan Program Referral/Affiliate.</p>
                    </section>

                    <section class="favor-legal-section" id="pasal-3">
                        <h2><span class="favor-legal-pasal">3</span> Data Akun dan Identitas Pengguna</h2>
                        <ul>
                            <li>Nama lengkap, username, alamat email, dan nomor WhatsApp apabila Anda mendaftar akun pelanggan ALIGO.</li>
                            <li>Kata sandi akun yang disimpan secara terenkripsi satu arah (<em>password hashing</em>).</li>
                            <li>Status verifikasi email (kode OTP dikirim untuk memvalidasi kepemilikan alamat email saat pendaftaran maupun perubahan email).</li>
                            <li>Catatan waktu login terakhir dan alamat IP login untuk keamanan akun.</li>
                        </ul>
                    </section>

                    <section class="favor-legal-section" id="pasal-4">
                        <h2><span class="favor-legal-pasal">4</span> Data Transaksi dan Pembayaran</h2>
                        <ul>
                            <li>Produk/nominal yang dipesan, ID akun game, Zone/Server, nomor HP atau nomor tujuan pengiriman produk digital, serta catatan tambahan layanan.</li>
                            <li>Nomor referensi invoice, rincian harga produk, biaya layanan pembayaran, kode unik (jika ada), serta status pembayaran dan status pemrosesan pesanan.</li>
                            <li>Untuk metode <strong>Transfer Bank Manual</strong> atau <strong>QRIS Manual</strong>: nama pengirim dan berkas bukti pembayaran yang Anda unggah untuk keperluan verifikasi admin.</li>
                            <li>ALIGO <strong>tidak menyimpan</strong> nomor kartu kredit/debit, PIN, OTP perbankan, maupun kredensial aplikasi perbankan/e-wallet Anda.</li>
                        </ul>
                    </section>

                    <section class="favor-legal-section" id="pasal-5">
                        <h2><span class="favor-legal-pasal">5</span> Data Referral dan Affiliate</h2>
                        <ul>
                            <li>Kode referral unik, status keanggotaan affiliate (<code>ACTIVE</code>, <code>SUSPENDED</code>, atau <code>DISABLED</code>), waktu persetujuan syarat program, serta jumlah klik link referral.</li>
                            <li>Relasi atribusi referral yang terkunci pada akun pelanggan baru saat registrasi melalui link referral.</li>
                            <li>Data rekening bank atau akun e-wallet tujuan pencairan komisi (nama bank/e-wallet, nomor rekening/HP, dan nama pemilik rekening) yang Anda daftarkan secara sukarela di Dashboard Affiliate.</li>
                            <li>Riwayat ledger komisi, pengajuan penarikan, referensi transfer pencairan, dan catatan audit trail perubahan status atau tindakan finansial.</li>
                        </ul>
                    </section>

                    <section class="favor-legal-section" id="pasal-6">
                        <h2><span class="favor-legal-pasal">6</span> Cookie dan Teknologi Pelacakan</h2>
                        <p>Situs ALIGO menggunakan cookie fungsional terbatas yang diperlukan agar sistem bekerja dengan aman:</p>
                        <ul>
                            <li><strong>Cookie Sesi &amp; Keamanan CSRF:</strong> menjaga sesi login pelanggan serta melindungi formulir transaksi dari permintaan tidak sah.</li>
                            <li><strong>Cookie Atribusi Referral (<code>aligo_ref</code>):</strong> menyimpan kode referral terakhir yang dikunjungi (<em>last-click attribution</em>) dengan atribut <code>HttpOnly</code> dan <code>SameSite=Lax</code> selama maksimal <strong>{{ $attributionDays }} hari</strong> sebelum registrasi akun.</li>
                            <li><strong>Preferensi Antarmuka Lokal:</strong> penyimpanan lokal browser (<em>localStorage</em>) untuk preferensi tampilan antarmuka yang tidak memuat data pembayaran sensitif.</li>
                        </ul>
                    </section>

                    <section class="favor-legal-section" id="pasal-7">
                        <h2><span class="favor-legal-pasal">7</span> Tujuan Pemrosesan Data</h2>
                        <ul>
                            <li>Memproses pemesanan produk digital, melakukan cek ID/nickname bila tersedia, membuat tagihan pembayaran, dan mengirimkan produk ke tujuan yang Anda masukkan.</li>
                            <li>Memverifikasi pembayaran otomatis maupun bukti pembayaran manual/QRIS manual.</li>
                            <li>Mengirimkan email OTP verifikasi akun, reset kata sandi, invoice, dan notifikasi status transaksi.</li>
                            <li>Mengelola atribusi referral, perhitungan komisi, verifikasi anti <em>self-referral</em>, serta proses pencairan komisi affiliate.</li>
                            <li>Melindungi platform dari spam, transaksi ganda, penyalahgunaan <em>rate limit</em>, dan indikasi fraud.</li>
                        </ul>
                    </section>

                    <section class="favor-legal-section" id="pasal-8">
                        <h2><span class="favor-legal-pasal">8</span> Penggunaan Layanan Pihak Ketiga</h2>
                        <p>Untuk menyelesaikan transaksi dan menjaga keandalan sistem, data yang relevan secara terbatas diteruskan ke mitra infrastruktur berikut:</p>
                        <ul>
                            <li><strong>Payment Gateway (Duitku):</strong> menerima informasi tagihan (referensi pesanan, nominal, metode pembayaran, serta nama/email/kontak dasar) untuk menerbitkan Virtual Account, QRIS otomatis, e-wallet, atau kode gerai retail.</li>
                            <li><strong>Penyedia Fulfillment Produk Digital (Digiflazz &amp; layanan cek ID):</strong> menerima kode produk dan nomor/ID tujuan pengiriman produk digital.</li>
                            <li><strong>Layanan Pengiriman Email Transaksional (Resend &amp; Brevo sebagai failover):</strong> menerima alamat email penerima dan konten notifikasi OTP/invoice.</li>
                            <li><strong>Infrastruktur Jaringan &amp; Aset (Cloudflare / R2):</strong> melindungi trafik situs dan melayani aset gambar publik secara aman.</li>
                        </ul>
                        <div class="favor-legal-note">
                            ALIGO tidak menjual data pribadi pengguna kepada pihak ketiga dan tidak membagikan data pelanggan untuk keperluan iklan eksternal di luar operasional layanan.
                        </div>
                    </section>

                    <section class="favor-legal-section" id="pasal-9">
                        <h2><span class="favor-legal-pasal">9</span> Penyimpanan dan Perlindungan Data</h2>
                        <ul>
                            <li>Kata sandi disimpan menggunakan enkripsi <em>hash</em> satu arah.</li>
                            <li>Akses panel internal dibatasi melalui kontrol hak akses berbasis peran (<em>Role-Based Access Control</em>) dan dipisahkan dari sesi pelanggan storefront.</li>
                            <li>Koneksi antara browser pengguna dan server dilindungi enkripsi HTTPS/TLS serta validasi tanda tangan kriptografis (HMAC-SHA256) pada callback pembayaran.</li>
                        </ul>
                    </section>

                    <section class="favor-legal-section" id="pasal-10">
                        <h2><span class="favor-legal-pasal">10</span> Masa Penyimpanan Data</h2>
                        <p>
                            Data akun disimpan selama akun Anda aktif. Data transaksi, invoice, bukti pembayaran, serta
                            ledger komisi affiliate dipertahankan sesuai kebutuhan rekonsiliasi keuangan, audit,
                            penyelesaian sengketa, dan kepatuhan administrasi yang berlaku.
                        </p>
                    </section>

                    <section class="favor-legal-section" id="pasal-11">
                        <h2><span class="favor-legal-pasal">11</span> Hak Pengguna atas Data Pribadi</h2>
                        <p>Anda berhak untuk:</p>
                        <ul>
                            <li>Mengakses dan memperbarui informasi profil akun Anda melalui halaman <strong>Profil &amp; Keamanan</strong> di dashboard pelanggan.</li>
                            <li>Meminta koreksi atas data pribadi yang tidak akurat.</li>
                            <li>Menghubungi tim ALIGO untuk mengajukan pertanyaan terkait pemrosesan data atau permintaan penonaktifan akun (dengan tetap mempertahankan catatan transaksi dan ledger keuangan yang wajib disimpan untuk keperluan audit/rekonsiliasi).</li>
                        </ul>
                    </section>

                    <section class="favor-legal-section" id="pasal-12">
                        <h2><span class="favor-legal-pasal">12</span> Analisis Penggunaan Situs (Google Analytics 4)</h2>
                        <p>
                            ALIGO menggunakan layanan <strong>Google Analytics 4 (GA4)</strong> untuk memahami trafik
                            pengunjung secara agregat dan meningkatkan kualitas layanan website. Data penggunaan yang
                            dicatat secara umum meliputi halaman yang dikunjungi, interaksi navigasi dan pemilihan produk,
                            jenis perangkat/browser, serta wilayah geografis umum.
                        </p>
                        <p>
                            ALIGO tidak mengirimkan data pribadi yang mengidentifikasi pengguna (seperti nama, nomor
                            telepon, alamat email, nomor rekening, atau ID akun game) ke Google Analytics, dan menonaktifkan
                            fitur personalisasi iklan (<em>advertising personalization</em>). Google dapat memproses data
                            penggunaan tersebut sesuai dengan
                            <a href="https://policies.google.com/privacy" target="_blank" rel="noopener noreferrer" style="color:#C6C62A;">Kebijakan Privasi Google</a>.
                        </p>
                        <p>
                            Anda dapat mengatur, membatasi, atau menonaktifkan cookie analitik kapan saja melalui
                            pengaturan browser yang Anda gunakan sesuai preferensi privasi Anda.
                        </p>
                    </section>

                    <section class="favor-legal-section" id="pasal-13">
                        <h2><span class="favor-legal-pasal">13</span> Pengungkapan Data kepada Pihak Lain</h2>
                        <p>
                            ALIGO hanya mengungkapkan data pribadi di luar operasional normal apabila diwajibkan oleh
                            ketentuan peraturan perundang-undangan yang berlaku, perintah sah aparat penegak hukum, atau
                            untuk melindungi hak serta keamanan pengguna dan sistem dari indikasi penipuan.
                        </p>
                    </section>

                    <section class="favor-legal-section" id="pasal-14">
                        <h2><span class="favor-legal-pasal">14</span> Perubahan Kebijakan</h2>
                        <p>
                            ALIGO dapat memperbarui Kebijakan Privasi ini sewaktu-waktu menyesuaikan perkembangan fitur
                            atau ketentuan hukum yang berlaku. Tanggal pembaruan terbaru selalu dicantumkan di bagian
                            atas halaman ini.
                        </p>
                    </section>

                    <section class="favor-legal-section" id="pasal-15">
                        <h2><span class="favor-legal-pasal">15</span> Kontak Resmi ALIGO</h2>
                        <p>Jika Anda memiliki pertanyaan terkait Kebijakan Privasi atau pengelolaan data pribadi, hubungi kami melalui kanal resmi:</p>
                        <ul>
                            @if ($email)
                                <li><strong>Email:</strong> <a href="mailto:{{ $email }}" style="color:#C6C62A;">{{ $email }}</a></li>
                            @endif
                            @if ($waLink)
                                <li><strong>WhatsApp:</strong> <a href="{{ $waLink }}" target="_blank" rel="noopener noreferrer" style="color:#C6C62A;">{{ $waDisplay }}</a></li>
                            @endif
                            @if ($address)
                                <li><strong>Alamat Operasional:</strong> {{ $address }}</li>
                            @endif
                        </ul>
                    </section>
                </article>
            </div>
        </div>
    </main>
@endsection
