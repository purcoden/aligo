@extends('store.layouts.bare')

@section('title', 'FAQ ALIGO — Cara Top Up, Pembayaran QRIS & Cek Status Pesanan')
@section('description', 'Jawaban lengkap seputar cara top up game tanpa login, metode pembayaran QRIS/VA/e-wallet, batas waktu tagihan, dan cek status transaksi 24 jam di ALIGO.')
@section('canonical', route('storefront.faq'))

@push('head')
    @php
        $faqSchemaItems = [
            ['Apa itu ALIGO?', 'ALIGO adalah platform top up game dan voucher digital — diamond, UC, pulsa, paket data, token listrik, hingga voucher e-wallet dan produk digital sejenis. Pesanan diproses otomatis setelah pembayaran dikonfirmasi.'],
            ['Apakah saya wajib membuat akun untuk bertransaksi?', 'Tidak. Kamu bisa langsung memesan tanpa akun. Membuat akun ALIGO bersifat opsional, gunanya supaya kamu bisa melacak riwayat pesanan dan mengelola data pribadi lewat dashboard.'],
            ['Apakah ALIGO buka 24 jam?', 'Ya. Sistem pemesanan, pembayaran, dan layanan informasi otomatis melalui Asisten Virtual ALIGO berjalan 24 jam, termasuk hari libur. Tim ALIGO siap membantu lewat WhatsApp setiap hari pukul 08:00–23:00 WIB; di luar jam tersebut, permintaan yang memerlukan penanganan langsung akan dicatat untuk ditindaklanjuti saat Tim ALIGO tersedia.'],
            ['Bagaimana cara memesan top up di ALIGO?', 'Pilih produk yang kamu inginkan di halaman katalog, masukkan ID akun/nomor tujuan (dan Server untuk game yang memerlukannya), pilih nominal, lalu selesaikan pembayaran. Pesanan diproses otomatis begitu pembayaran terkonfirmasi.'],
            ['Saya salah memasukkan ID akun atau Server, bagaimana?', 'Untuk layanan yang mendukungnya, gunakan fitur cek ID otomatis sebelum menyelesaikan pesanan untuk memastikan data tujuanmu benar. Pesanan yang sudah berhasil diproses ke akun tujuan tidak dapat dibatalkan, jadi selalu periksa ulang data sebelum membayar.'],
            ['Bisakah saya membatalkan pesanan yang sudah dibuat?', 'Pesanan yang belum dibayar akan otomatis dibatalkan begitu tagihan kedaluwarsa. Pesanan yang sudah dibayar dan diteruskan ke penyedia layanan tidak dapat dibatalkan karena produk langsung terkirim ke akun tujuan.'],
            ['Metode pembayaran apa saja yang tersedia?', 'ALIGO mendukung QRIS, e-wallet, virtual account bank, dan pembayaran tunai lewat gerai retail. Metode yang tersedia bisa berbeda tergantung nominal transaksi, dan akan tampil otomatis saat kamu checkout.'],
            ['Apakah ada batas waktu pembayaran?', 'Ya, setiap tagihan memiliki batas waktu yang ditampilkan di halaman pembayaran. Kalau tagihan kedaluwarsa sebelum dibayar, tagihan itu otomatis dibatalkan dan kamu perlu membuat pesanan baru.'],
            ['Saya sudah bayar tapi pesanan belum masuk, apa yang harus dilakukan?', 'Pantau status pesananmu di halaman Cek Transaksi. Jika status masih menunggu setelah pembayaran berhasil, kamu bisa mengonfirmasi pembayaran lewat halaman Konfirmasi Pembayaran atau langsung menghubungi admin lewat WhatsApp.'],
            ['Berapa lama proses pesanan sampai ke akun saya?', 'Pesanan diproses otomatis begitu pembayaran kami terima dan terkonfirmasi. Dalam kondisi tertentu — misalnya volume transaksi tinggi pada penyedia layanan — proses dapat memakan waktu lebih lama dari biasanya.'],
            ['Bagaimana cara mengecek status pesanan saya?', 'Buka halaman Cek Transaksi dan masukkan nomor referensi atau data pesananmu. Kamu juga bisa melihat seluruh riwayat pesanan lewat dashboard akun bila sudah login.'],
            ['Apa perbedaan katalog Global dan Indonesia atau Regional di ALIGO?', 'Produk dengan ikon bola dunia (Global) seperti Mobile Legends Global, PUBG Mobile Global, Free Fire Global, dan Delta Force Global ditujukan untuk akun server Global yang memiliki pembatasan region top up. Produk dengan bendera negara ditujukan untuk region negara tersebut, sedangkan produk tanpa ikon bola dunia maupun bendera ditujukan untuk pengguna Indonesia atau game lintas region tanpa region-lock top up.'],
            ['Apakah ALIGO menyediakan layanan API H2H untuk reseller?', 'Ya. ALIGO menyediakan layanan Mitra H2H (Host to Host) bagi pemilik website, aplikasi, maupun server top up yang ingin mengintegrasikan katalog game, pulsa, data, e-wallet, dan PLN melalui API. Informasi lengkap dan daftar harga tersedia di halaman Mitra H2H.'],
        ];
    @endphp
    <script type="application/ld+json">
        {!! json_encode([
            '@@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => array_map(fn ($qa) => [
                '@type' => 'Question',
                'name' => $qa[0],
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => $qa[1]],
            ], $faqSchemaItems),
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}
    </script>
    <script type="application/ld+json">
        {!! json_encode([
            '@@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Beranda', 'item' => route('storefront.home')],
                ['@type' => 'ListItem', 'position' => 2, 'name' => 'FAQ', 'item' => route('storefront.faq')],
            ],
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}
    </script>
@endpush

@section('content')
    <main class="ag-page">
        <div class="ag-shell">
            <div class="ag-legal">
                <h1>Pertanyaan yang Sering Diajukan</h1>
                <p class="ag-legal__updated">Terakhir diperbarui: 1 Januari 2027</p>

                <p>
                    Kumpulan jawaban untuk pertanyaan yang paling sering ditanyakan pelanggan ALIGO. Layanan
                    sistem otomatis berjalan 24 jam, dan kalau butuh bantuan lebih lanjut kamu bisa menghubungi
                    Tim ALIGO lewat WhatsApp setiap hari pukul 08:00–23:00 WIB.
                </p>

                <h2>Umum</h2>
                <div class="ag-faq">
                    <details class="ag-faq__item">
                        <summary>Apa itu ALIGO?</summary>
                        <p>
                            ALIGO adalah platform top up game dan voucher digital — diamond, UC, pulsa, paket
                            data, token listrik, hingga voucher e-wallet dan produk digital sejenis. Pesanan
                            diproses otomatis setelah pembayaran dikonfirmasi.
                        </p>
                    </details>
                    <details class="ag-faq__item">
                        <summary>Apakah saya wajib membuat akun untuk bertransaksi?</summary>
                        <p>
                            Tidak. Kamu bisa langsung memesan tanpa akun. Membuat akun ALIGO bersifat opsional,
                            gunanya supaya kamu bisa melacak riwayat pesanan dan mengelola data pribadi lewat
                            dashboard.
                        </p>
                    </details>
                    <details class="ag-faq__item">
                        <summary>Apakah ALIGO buka 24 jam?</summary>
                        <p>
                            Ya. Sistem pemesanan, pembayaran, dan layanan informasi otomatis melalui Asisten Virtual
                            ALIGO berjalan 24 jam, termasuk hari libur. Tim ALIGO siap membantu lewat WhatsApp setiap
                            hari pukul 08:00–23:00 WIB; di luar jam tersebut, permintaan yang memerlukan penanganan
                            langsung akan dicatat untuk ditindaklanjuti saat Tim ALIGO tersedia.
                        </p>
                    </details>
                </div>

                <h2>Pemesanan</h2>
                <div class="ag-faq">
                    <details class="ag-faq__item">
                        <summary>Bagaimana cara memesan top up di ALIGO?</summary>
                        <p>
                            Pilih produk yang kamu inginkan di halaman katalog, masukkan ID akun/nomor tujuan
                            (dan Server untuk game yang memerlukannya), pilih nominal, lalu selesaikan
                            pembayaran. Pesanan diproses otomatis begitu pembayaran terkonfirmasi.
                        </p>
                    </details>
                    <details class="ag-faq__item">
                        <summary>Saya salah memasukkan ID akun atau Server, bagaimana?</summary>
                        <p>
                            Untuk layanan yang mendukungnya, gunakan fitur cek ID otomatis sebelum menyelesaikan
                            pesanan untuk memastikan data tujuanmu benar. Pesanan yang sudah berhasil diproses ke
                            akun tujuan tidak dapat dibatalkan, jadi selalu periksa ulang data sebelum membayar.
                        </p>
                    </details>
                    <details class="ag-faq__item">
                        <summary>Bisakah saya membatalkan pesanan yang sudah dibuat?</summary>
                        <p>
                            Pesanan yang belum dibayar akan otomatis dibatalkan begitu tagihan kedaluwarsa.
                            Pesanan yang sudah dibayar dan diteruskan ke penyedia layanan tidak dapat dibatalkan
                            karena produk langsung terkirim ke akun tujuan. Selengkapnya di halaman
                            <a href="{{ route('storefront.refund') }}">Refund Policy</a>.
                        </p>
                    </details>
                </div>

                <h2>Pembayaran</h2>
                <div class="ag-faq">
                    <details class="ag-faq__item">
                        <summary>Metode pembayaran apa saja yang tersedia?</summary>
                        <p>
                            ALIGO mendukung QRIS, e-wallet, virtual account bank, dan pembayaran tunai lewat
                            gerai retail. Metode yang tersedia bisa berbeda tergantung nominal transaksi, dan
                            akan tampil otomatis saat kamu checkout.
                        </p>
                    </details>
                    <details class="ag-faq__item">
                        <summary>Apakah ada batas waktu pembayaran?</summary>
                        <p>
                            Ya, setiap tagihan memiliki batas waktu yang ditampilkan di halaman pembayaran.
                            Kalau tagihan kedaluwarsa sebelum dibayar, tagihan itu otomatis dibatalkan dan kamu
                            perlu membuat pesanan baru.
                        </p>
                    </details>
                    <details class="ag-faq__item">
                        <summary>Saya sudah bayar tapi pesanan belum masuk, apa yang harus dilakukan?</summary>
                        <p>
                            Pantau status pesananmu di halaman
                            <a href="{{ route('storefront.invoices') }}">Cek Transaksi</a>. Jika status masih
                            menunggu setelah pembayaran berhasil, kamu bisa mengonfirmasi pembayaran lewat
                            halaman <a href="{{ route('storefront.payment-confirmation') }}">Konfirmasi
                            Pembayaran</a> atau langsung menghubungi admin lewat WhatsApp.
                        </p>
                    </details>
                </div>

                <h2>Status &amp; Pengiriman Pesanan</h2>
                <div class="ag-faq">
                    <details class="ag-faq__item">
                        <summary>Berapa lama proses pesanan sampai ke akun saya?</summary>
                        <p>
                            Pesanan diproses otomatis begitu pembayaran kami terima dan terkonfirmasi. Dalam
                            kondisi tertentu — misalnya volume transaksi tinggi pada penyedia layanan — proses
                            dapat memakan waktu lebih lama dari biasanya.
                        </p>
                    </details>
                    <details class="ag-faq__item">
                        <summary>Bagaimana cara mengecek status pesanan saya?</summary>
                        <p>
                            Buka halaman <a href="{{ route('storefront.invoices') }}">Cek Transaksi</a> dan
                            masukkan nomor referensi atau data pesananmu. Kamu juga bisa melihat seluruh riwayat
                            pesanan lewat dashboard akun bila sudah login.
                        </p>
                    </details>
                </div>

                <h2>Katalog Global, Regional &amp; Mitra H2H</h2>
                <div class="ag-faq">
                    <details class="ag-faq__item">
                        <summary>Apa perbedaan katalog Global dan Indonesia atau Regional di ALIGO?</summary>
                        <p>
                            Produk dengan ikon bola dunia (Global) seperti Mobile Legends Global, PUBG Mobile Global,
                            Free Fire Global, dan Delta Force Global ditujukan untuk akun server Global yang memiliki
                            pembatasan region top up. Produk dengan bendera negara ditujukan untuk region negara
                            tersebut, sedangkan produk tanpa ikon bola dunia maupun bendera ditujukan untuk pengguna
                            Indonesia atau game lintas region tanpa region-lock top up.
                        </p>
                    </details>
                    <details class="ag-faq__item">
                        <summary>Apakah ALIGO menyediakan layanan API H2H untuk reseller?</summary>
                        <p>
                            Ya. ALIGO menyediakan layanan <a href="{{ route('storefront.h2h') }}">Mitra H2H (Host to Host)</a>
                            bagi pemilik website, aplikasi, maupun server top up yang ingin mengintegrasikan katalog
                            game, pulsa, data, e-wallet, dan PLN melalui API. Informasi lengkap dan daftar harga
                            tersedia di halaman <a href="{{ route('storefront.h2h') }}">Mitra H2H</a>.
                        </p>
                    </details>
                </div>

                <h2>Butuh bantuan lain?</h2>
                <div class="ag-contact-grid">
                    @include('store.partials.product-help', [
                        'waMessage' => 'Halo ALIGO, saya sudah baca FAQ tapi masih ada yang ingin saya tanyakan.',
                    ])
                </div>
            </div>
        </div>
    </main>
@endsection
