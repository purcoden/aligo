@extends('store.layouts.app', ['page' => 'legal', 'bodyClass' => 'tgz-page favor-legal-page'])

@section('title', 'Kebijakan Refund — ALIGO')
@section('description', 'Kebijakan Refund ALIGO mengenai transaksi berhasil, gagal, pending, pembayaran ganda, verifikasi pengajuan, dan mekanisme pengembalian dana.')
@section('canonical', route('storefront.refund'))

@php
    $waLink = config('storefront.whatsapp.link');
    $waDisplay = config('storefront.whatsapp.display');
    $email = config('storefront.email');
    $refundWaHref = filled($waLink)
        ? $waLink . '?text=' . rawurlencode('Halo ALIGO, saya ingin mengajukan pengecekan/refund transaksi. Nomor invoice saya: ')
        : null;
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
                ['@type' => 'ListItem', 'position' => 2, 'name' => 'Kebijakan Refund', 'item' => route('storefront.refund')],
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
                    <h1>Kebijakan Refund</h1>
                    <p class="favor-legal-lead">
                        Kebijakan Refund ini menjelaskan ketentuan penanganan transaksi gagal, pending, pembayaran ganda,
                        serta prosedur verifikasi dan pengembalian dana pada platform ALIGO sebagai bagian dari
                        <a href="{{ route('storefront.terms') }}" style="color:#C6C62A;text-decoration:underline;text-underline-offset:3px;">Syarat &amp; Ketentuan</a>.
                    </p>
                    <div class="favor-legal-meta">
                        <p class="favor-legal-updated">Terakhir diperbarui: 22 Desember 2026</p>
                        <nav class="favor-legal-tabs" aria-label="Dokumen legal lainnya">
                            <a href="{{ route('storefront.privacy') }}" class="favor-legal-tab">Kebijakan Privasi</a>
                            <a href="{{ route('storefront.terms') }}" class="favor-legal-tab">Syarat &amp; Ketentuan</a>
                            <a href="{{ route('storefront.refund') }}" class="favor-legal-tab is-active" aria-current="page">Kebijakan Refund</a>
                            <a href="{{ route('storefront.referral') }}" class="favor-legal-tab">Program Referral</a>
                        </nav>
                    </div>
                </section>

                <article class="favor-legal-card">
                    <section class="favor-legal-section" id="pasal-1">
                        <h2><span class="favor-legal-pasal">1</span> Ruang Lingkup Kebijakan Refund</h2>
                        <p>
                            Kebijakan ini berlaku untuk seluruh pesanan produk digital di ALIGO, baik melalui pembayaran
                            otomatis (Virtual Account, QRIS Otomatis, e-wallet, gerai retail) maupun pembayaran
                            manual (Transfer Bank Manual dan QRIS Manual).
                        </p>
                    </section>

                    <section class="favor-legal-section" id="pasal-2">
                        <h2><span class="favor-legal-pasal">2</span> Kondisi Transaksi Berhasil</h2>
                        <p>
                            Karena sifat produk digital yang langsung terkirim dan tidak dapat ditarik kembali setelah
                            diterima akun/nomor tujuan, pesanan yang telah berstatus <strong>berhasil (<code>SUCCESS</code>)</strong>
                            sesuai data pesanan pelanggan tidak dapat dibatalkan maupun dikembalikan dananya.
                        </p>
                    </section>

                    <section class="favor-legal-section" id="pasal-3">
                        <h2><span class="favor-legal-pasal">3</span> Kondisi Transaksi Gagal</h2>
                        <p>
                            Apabila pembayaran telah terkonfirmasi lunas (<code>PAID</code>), namun pesanan gagal
                            diproses secara permanen oleh sistem atau mitra penyedia layanan karena gangguan
                            provider atau stok tidak tersedia, pelanggan berhak mengajukan pemrosesan ulang atau
                            pengembalian dana setelah diverifikasi tim ALIGO.
                        </p>
                    </section>

                    <section class="favor-legal-section" id="pasal-4">
                        <h2><span class="favor-legal-pasal">4</span> Kondisi Transaksi Pending atau Processing</h2>
                        <p>
                            Transaksi yang masih berstatus <code>WAITING</code> atau <code>PROCESSING</code> berarti
                            pesanan sedang diproses oleh penyedia layanan atau menunggu konfirmasi status final. Refund
                            belum dapat diputuskan selama status final dari penyedia layanan belum diterima, untuk
                            mencegah pengiriman ganda dan refund ganda secara bersamaan.
                        </p>
                    </section>

                    <section class="favor-legal-section" id="pasal-5">
                        <h2><span class="favor-legal-pasal">5</span> Produk Belum Diterima</h2>
                        <p>
                            Jika status transaksi menunjukkan berhasil namun item belum terlihat pada akun tujuan,
                            pelanggan dapat melakukan <em>re-login</em> pada aplikasi/game terkait lalu menghubungi tim
                            bantuan ALIGO dengan menyertakan nomor invoice dan tangkapan layar riwayat akun agar kami
                            dapat melakukan pengecekan ke penyedia layanan.
                        </p>
                    </section>

                    <section class="favor-legal-section" id="pasal-6">
                        <h2><span class="favor-legal-pasal">6</span> Kesalahan Input Data Pelanggan</h2>
                        <p>
                            Kesalahan pengisian ID game, Zone/Server, atau nomor tujuan oleh pelanggan saat checkout
                            berada di luar tanggung jawab ALIGO. Jika produk berhasil terkirim ke akun/nomor yang
                            dimasukkan pelanggan, transaksi tidak memenuhi syarat refund.
                        </p>
                    </section>

                    <section class="favor-legal-section" id="pasal-7">
                        <h2><span class="favor-legal-pasal">7</span> Pembayaran Ganda</h2>
                        <p>
                            Apabila terjadi pendebitan dana lebih dari satu kali untuk satu pesanan yang sama akibat
                            gangguan teknis jalur pembayaran (bukan karena pelanggan membuat beberapa pesanan berbeda),
                            pelanggan dapat melaporkan kejadian tersebut dengan melampirkan bukti mutasi/pembayaran
                            untuk diverifikasi dan dikembalikan kelebihannya.
                        </p>
                    </section>

                    <section class="favor-legal-section" id="pasal-8">
                        <h2><span class="favor-legal-pasal">8</span> Pembatalan Transaksi</h2>
                        <ul>
                            <li>Pesanan yang belum dibayar (<code>UNPAID</code>) akan otomatis dibatalkan/kadaluarsa apabila melewati batas waktu pembayaran tanpa biaya apa pun.</li>
                            <li>Pesanan yang sudah lunas dan telah diteruskan ke penyedia layanan tidak dapat dibatalkan sepihak oleh pelanggan.</li>
                            <li>Untuk pembayaran manual/QRIS manual yang ditolak admin karena bukti tidak valid atau dana tidak masuk, pesanan dibatalkan tanpa pemrosesan produk.</li>
                        </ul>
                    </section>

                    <section class="favor-legal-section" id="pasal-9">
                        <h2><span class="favor-legal-pasal">9</span> Pemeriksaan dan Verifikasi Pengajuan Refund</h2>
                        <p>
                            Saat ini ALIGO <strong>tidak menyediakan fitur refund otomatis secara mandiri</strong> di
                            sisi pengguna. Setiap pengajuan refund diperiksa dan diverifikasi secara manual oleh tim
                            admin ALIGO dengan mencocokkan nomor invoice, status pembayaran (payment gateway atau mutasi rekening
                            manual), serta log status fulfillment dari penyedia layanan.
                        </p>
                    </section>

                    <section class="favor-legal-section" id="pasal-10">
                        <h2><span class="favor-legal-pasal">10</span> Metode Pengembalian Dana</h2>
                        <p>
                            Setelah pengajuan refund disetujui berdasarkan hasil verifikasi, pengembalian dana diproses
                            secara manual oleh admin ALIGO melalui transfer ke rekening bank atau e-wallet milik
                            pelanggan yang diverifikasi sesuai dengan data pemesan/pengirim. Transaksi yang di-refund
                            secara otomatis juga membatalkan/me-reversal komisi affiliate terkait apabila transaksi
                            tersebut berasal dari referral.
                        </p>
                    </section>

                    <section class="favor-legal-section" id="pasal-11">
                        <h2><span class="favor-legal-pasal">11</span> Estimasi Proses Berdasarkan Prosedur Aktual</h2>
                        <p>
                            Durasi penanganan bergantung pada kelengkapan data dari pelanggan serta waktu konfirmasi
                            status akhir dari penyedia pembayaran (payment gateway/bank) dan mitra penyedia produk digital.
                            Tim ALIGO akan memberikan pembaruan status pengecekan melalui kanal komunikasi resmi yang
                            Anda gunakan saat melapor.
                        </p>
                    </section>

                    <section class="favor-legal-section" id="pasal-12">
                        <h2><span class="favor-legal-pasal">12</span> Kondisi yang Tidak Memenuhi Syarat Refund</h2>
                        <ul>
                            <li>Pesanan telah berstatus berhasil (<code>SUCCESS</code>) dan terkirim sesuai data pada invoice.</li>
                            <li>Kesalahan penulisan ID game, Zone/Server, atau nomor tujuan oleh pelanggan.</li>
                            <li>Perubahan keputusan pelanggan setelah pembayaran terkonfirmasi.</li>
                            <li>Pembatasan, pemblokiran, atau sanksi pada akun game/penerima oleh pihak penerbit setelah produk berhasil dikirim.</li>
                            <li>Pengajuan tanpa bukti transaksi/invoice yang dapat diverifikasi.</li>
                        </ul>
                    </section>

                    <section class="favor-legal-section" id="pasal-13">
                        <h2><span class="favor-legal-pasal">13</span> Kontak Bantuan Resmi</h2>
                        <p>Sertakan <strong>nomor invoice</strong>, bukti pembayaran, dan kronologi singkat saat menghubungi tim bantuan ALIGO:</p>
                        <ul>
                            @if ($refundWaHref)
                                <li><strong>WhatsApp Bantuan:</strong> <a href="{{ $refundWaHref }}" target="_blank" rel="noopener noreferrer" style="color:#C6C62A;">{{ $waDisplay }}</a></li>
                            @endif
                            @if ($email)
                                <li><strong>Email Resmi:</strong> <a href="mailto:{{ $email }}" style="color:#C6C62A;">{{ $email }}</a></li>
                            @endif
                        </ul>
                    </section>
                </article>
            </div>
        </div>
    </main>
@endsection
