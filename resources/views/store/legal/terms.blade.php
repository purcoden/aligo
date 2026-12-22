@extends('store.layouts.app', ['page' => 'legal', 'bodyClass' => 'tgz-page favor-legal-page'])

@section('title', 'Syarat & Ketentuan — ALIGO')
@section('description', 'Syarat dan Ketentuan penggunaan layanan top up game, produk digital, pembayaran, serta Program Referral/Affiliate ALIGO.')
@section('canonical', route('storefront.terms'))

@php
    $waLink = config('storefront.whatsapp.link');
    $waDisplay = config('storefront.whatsapp.display');
    $email = config('storefront.email');
    $affSettings = \App\Models\AffiliateSetting::current();
    $commissionPct = rtrim(rtrim(number_format((float) $affSettings->commission_percent, 2, ',', '.'), '0'), ',');
    $minMargin = number_format((int) $affSettings->min_margin_rupiah, 0, ',', '.');
    $minWithdraw = number_format((int) $affSettings->min_withdrawal_rupiah, 0, ',', '.');
    $clearanceHours = (int) $affSettings->clearance_hours;
    $attributionDays = (int) $affSettings->attribution_days;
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
                ['@type' => 'ListItem', 'position' => 2, 'name' => 'Syarat & Ketentuan', 'item' => route('storefront.terms')],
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
                    <h1>Syarat &amp; Ketentuan</h1>
                    <p class="favor-legal-lead">
                        Dengan mengakses situs <strong>aligo.id</strong>, membuat akun pelanggan, melakukan pemesanan
                        produk digital, atau bergabung dengan Program Referral/Affiliate ALIGO, Anda menyetujui seluruh
                        ketentuan yang tercantum di bawah ini.
                    </p>
                    <div class="favor-legal-meta">
                        <p class="favor-legal-updated">Terakhir diperbarui: 22 Desember 2026</p>
                        <nav class="favor-legal-tabs" aria-label="Dokumen legal lainnya">
                            <a href="{{ route('storefront.privacy') }}" class="favor-legal-tab">Kebijakan Privasi</a>
                            <a href="{{ route('storefront.terms') }}" class="favor-legal-tab is-active" aria-current="page">Syarat &amp; Ketentuan</a>
                            <a href="{{ route('storefront.refund') }}" class="favor-legal-tab">Kebijakan Refund</a>
                            <a href="{{ route('storefront.referral') }}" class="favor-legal-tab">Program Referral</a>
                        </nav>
                    </div>
                </section>

                <article class="favor-legal-card">
                    <section class="favor-legal-section" id="pasal-1">
                        <h2><span class="favor-legal-pasal">1</span> Definisi dan Ruang Lingkup Layanan</h2>
                        <p>
                            ALIGO (Sistem Elektronik: <strong>ALIGO DIGITAL</strong>) menyediakan platform daring untuk
                            pemesanan produk digital berupa top up game, pulsa, paket data, token PLN prabayar, e-wallet,
                            dan voucher digital. Pemesanan diteruskan ke penyedia layanan digital resmi setelah pembayaran
                            terkonfirmasi.
                        </p>
                    </section>

                    <section class="favor-legal-section" id="pasal-2">
                        <h2><span class="favor-legal-pasal">2</span> Pendaftaran dan Keamanan Akun</h2>
                        <ul>
                            <li>Anda dapat bertransaksi sebagai tamu tanpa login, atau mendaftar akun pelanggan ALIGO untuk memantau riwayat transaksi dan mengikuti Program Referral/Affiliate.</li>
                            <li>Pendaftaran akun memerlukan data yang akurat dan verifikasi kepemilikan email melalui kode OTP.</li>
                            <li>Anda bertanggung jawab penuh menjaga kerahasiaan kata sandi, kode OTP, dan keamanan perangkat yang digunakan.</li>
                        </ul>
                    </section>

                    <section class="favor-legal-section" id="pasal-3">
                        <h2><span class="favor-legal-pasal">3</span> Ketentuan Pemesanan Produk Digital</h2>
                        <ul>
                            <li>Harga dan ketersediaan produk dapat berubah sewaktu-waktu mengikuti pembaruan katalog dari penyedia layanan.</li>
                            <li>Sebelum menekan konfirmasi pesanan, pelanggan wajib memastikan produk, nominal, ID game, Zone/Server, atau nomor tujuan sudah benar.</li>
                            <li>Untuk produk yang menyediakan fitur <strong>Cek ID</strong>, pelanggan disarankan memverifikasi nama akun tujuan sebelum melanjutkan pembayaran.</li>
                        </ul>
                    </section>

                    <section class="favor-legal-section" id="pasal-4">
                        <h2><span class="favor-legal-pasal">4</span> Ketentuan Pembayaran</h2>
                        <ul>
                            <li><strong>Pembayaran Otomatis (Duitku):</strong> tersedia melalui Virtual Account, QRIS Otomatis, e-wallet, dan gerai retail sesuai kanal aktif. Biaya administrasi payment gateway ditanggung pelanggan dan ditampilkan sebelum konfirmasi pembayaran.</li>
                            <li><strong>Transfer Bank Manual &amp; QRIS Manual:</strong> dana ditransfer langsung ke rekening/QRIS resmi ALIGO, lalu pelanggan mengunggah bukti pembayaran untuk diverifikasi secara manual oleh admin.</li>
                            <li>Pembayaran wajib dilakukan sesuai nominal tagihan sebelum batas waktu kadaluarsa invoice.</li>
                        </ul>
                    </section>

                    <section class="favor-legal-section" id="pasal-5">
                        <h2><span class="favor-legal-pasal">5</span> Ketentuan Pemrosesan Transaksi</h2>
                        <p>
                            Setelah status pembayaran terkonfirmasi lunas (<code>PAID</code>), sistem meneruskan pesanan
                            ke penyedia layanan digital (Digiflazz). Waktu pemrosesan umumnya berlangsung otomatis, namun
                            dapat tertunda sementara apabila terjadi antrean atau gangguan pada penyedia layanan maupun
                            penerbit game/operator.
                        </p>
                    </section>

                    <section class="favor-legal-section" id="pasal-6">
                        <h2><span class="favor-legal-pasal">6</span> Kewajiban dan Tanggung Jawab Pelanggan</h2>
                        <ul>
                            <li>Memberikan data akun tujuan dan kontak yang valid serta aktif.</li>
                            <li>Menyimpan nomor referensi invoice dan bukti pembayaran untuk keperluan pengecekan atau bantuan.</li>
                            <li>Tidak menggunakan layanan ALIGO untuk aktivitas melanggar hukum, pencucian uang, atau transaksi tidak sah.</li>
                        </ul>
                    </section>

                    <section class="favor-legal-section" id="pasal-7">
                        <h2><span class="favor-legal-pasal">7</span> Produk Digital yang Sudah Berhasil Dikirim</h2>
                        <p>
                            Produk digital bersifat langsung terkirim ke akun atau nomor tujuan dan tidak dapat ditarik
                            kembali. Pesanan yang telah berstatus berhasil (<code>SUCCESS</code>) sesuai data yang
                            dimasukkan pelanggan dianggap selesai dan tunduk pada <a href="{{ route('storefront.refund') }}" style="color:#C6C62A;text-decoration:underline;">Kebijakan Refund</a>.
                        </p>
                    </section>

                    <section class="favor-legal-section" id="pasal-8">
                        <h2><span class="favor-legal-pasal">8</span> Penyalahgunaan Layanan</h2>
                        <p>
                            Segala bentuk manipulasi permintaan checkout, penyalahgunaan voucher, penggunaan bot/scraping
                            berlebihan, percobaan <em>self-referral</em>, atau pemalsuan bukti transfer manual dilarang
                            keras dan dapat mengakibatkan penolakan transaksi maupun pembatasan akun.
                        </p>
                    </section>

                    <section class="favor-legal-section" id="pasal-9">
                        <h2><span class="favor-legal-pasal">9</span> Program Referral / Affiliate ALIGO</h2>
                        <ul>
                            <li>Terbuka bagi pelanggan terdaftar ALIGO yang alamat emailnya telah terverifikasi (<em>open affiliate</em>, satu tingkat / <em>single-level</em>).</li>
                            <li>Atribusi referral menggunakan mekanisme <em>last-click cookie</em> selama <strong>{{ $attributionDays }} hari</strong> sebelum registrasi dan terkunci permanen pada akun pelanggan baru saat pendaftaran selesai.</li>
                            <li><em>Self-referral</em> (termasuk penggunaan akun, email, atau nomor telepon yang sama) diblokir secara otomatis oleh sistem dan tidak menghasilkan komisi.</li>
                        </ul>
                    </section>

                    <section class="favor-legal-section" id="pasal-10">
                        <h2><span class="favor-legal-pasal">10</span> Perhitungan dan Pencairan Komisi</h2>
                        <ul>
                            <li><strong>Formula Komisi:</strong> sebesar <strong>{{ $commissionPct }}%</strong> dari margin bersih transaksi (<code>harga jual - harga modal</code> setelah diskon) dengan pembulatan ke bawah dalam integer Rupiah (<code>floor</code>), berlaku untuk produk dengan margin minimal <strong>Rp{{ $minMargin }}</strong>.</li>
                            <li><strong>Syarat Transaksi:</strong> komisi hanya dicatat apabila transaksi referral berstatus pembayaran lunas (<code>PAID</code>) <strong>dan</strong> fulfillment berhasil (<code>SUCCESS</code>).</li>
                            <li><strong>Clearance &amp; Reversal:</strong> komisi masuk status <em>pending clearance</em> selama <strong>{{ $clearanceHours }} jam</strong> sebelum menjadi saldo tersedia. Transaksi yang gagal, dibatalkan, atau di-refund tidak menghasilkan komisi; refund atas transaksi tercatat menimbulkan entri reversal pada ledger immutable.</li>
                            <li><strong>Pencairan:</strong> minimal penarikan sebesar <strong>Rp{{ $minWithdraw }}</strong> melalui pengajuan di Dashboard Affiliate dan diproses secara manual oleh admin ke rekening bank atau e-wallet terdaftar.</li>
                            <li>Perubahan persentase komisi di kemudian hari hanya berlaku untuk transaksi baru dan tidak mengubah histori komisi sebelumnya.</li>
                        </ul>
                    </section>

                    <section class="favor-legal-section" id="pasal-11">
                        <h2><span class="favor-legal-pasal">11</span> Status Affiliate (ACTIVE, SUSPENDED, DISABLED)</h2>
                        <ul>
                            <li><strong>ACTIVE:</strong> link referral aktif, menerima atribusi referral baru, komisi baru, serta dapat mengelola rekening dan mengajukan pencairan.</li>
                            <li><strong>SUSPENDED:</strong> atribusi referral baru, komisi baru, perubahan rekening, dan pengajuan pencairan baru ditangguhkan sementara. Saldo, referral lama, dan histori ledger tetap dipertahankan; aktivasi kembali dilakukan oleh admin.</li>
                            <li><strong>DISABLED:</strong> keikutsertaan program dinonaktifkan. Link tidak berlaku untuk atribusi maupun komisi baru, histori tetap tersimpan, dan aktivasi kembali hanya dapat dilakukan oleh admin yang berwenang.</li>
                        </ul>
                    </section>

                    <section class="favor-legal-section" id="pasal-12">
                        <h2><span class="favor-legal-pasal">12</span> Pembatasan dan Penutupan Akun</h2>
                        <p>
                            ALIGO berhak menangguhkan atau menonaktifkan akun pelanggan maupun keikutsertaan affiliate
                            apabila ditemukan pelanggaran terhadap ketentuan ini, indikasi fraud, atau penyalahgunaan
                            sistem.
                        </p>
                    </section>

                    <section class="favor-legal-section" id="pasal-13">
                        <h2><span class="favor-legal-pasal">13</span> Perubahan Ketentuan</h2>
                        <p>
                            ALIGO dapat memperbarui Syarat &amp; Ketentuan ini sewaktu-waktu. Versi terbaru mulai
                            berlaku sejak dipublikasikan pada halaman ini dengan tanggal pembaruan yang tercantum di atas.
                        </p>
                    </section>

                    <section class="favor-legal-section" id="pasal-14">
                        <h2><span class="favor-legal-pasal">14</span> Kontak Resmi ALIGO</h2>
                        <ul>
                            @if ($email)
                                <li><strong>Email:</strong> <a href="mailto:{{ $email }}" style="color:#C6C62A;">{{ $email }}</a></li>
                            @endif
                            @if ($waLink)
                                <li><strong>WhatsApp:</strong> <a href="{{ $waLink }}" target="_blank" rel="noopener noreferrer" style="color:#C6C62A;">{{ $waDisplay }}</a></li>
                            @endif
                        </ul>
                    </section>
                </article>
            </div>
        </div>
    </main>
@endsection
