@extends('store.layouts.app', ['page' => 'legal'])

@section('title', 'Syarat & Ketentuan — ALIGO')
@section('description', 'Syarat dan ketentuan penggunaan layanan ALIGO.')

@php
    $termsWaHref = config('storefront.whatsapp.link') . '?text=' . rawurlencode(
        'Halo Aligo, saya ingin bertanya untuk memperjelas salah satu poin di Syarat & Ketentuan.'
    );
@endphp

@section('content')
    <main class="ag-page">
        <div class="ag-shell">
            <div class="ag-legal">
                <h1>Syarat &amp; Ketentuan</h1>
                <p class="ag-legal__updated">Terakhir diperbarui: 4 September 2026</p>

                <p>
                    Dengan mengakses atau menggunakan layanan ALIGO, kamu dianggap telah membaca, memahami, dan
                    menyetujui syarat &amp; ketentuan berikut. Mohon dibaca dengan saksama sebelum melakukan
                    transaksi.
                </p>

                <h2>1. Tentang Layanan</h2>
                <p>
                    ALIGO adalah platform top up game dan penjualan voucher digital — diamond, UC, pulsa, paket
                    data, token listrik, hingga voucher e-wallet dan produk digital sejenis. Pesanan diproses
                    otomatis setelah pembayaran dikonfirmasi, dan diteruskan ke penyedia layanan pihak ketiga untuk
                    dikirimkan ke akun tujuanmu.
                </p>

                <h2>2. Akun Pelanggan</h2>
                <ul>
                    <li>Kamu boleh bertransaksi tanpa membuat akun, atau mendaftar akun ALIGO untuk melacak riwayat pesananmu.</li>
                    <li>Data yang kamu isi saat mendaftar (nama, username, email, nomor WhatsApp) harus benar dan menjadi tanggung jawabmu untuk menjaga kerahasiaan kata sandi akun.</li>
                    <li>Satu nomor WhatsApp dan satu alamat email hanya dapat digunakan untuk satu akun.</li>
                    <li>Kami berhak menonaktifkan akun yang terindikasi disalahgunakan, termasuk untuk transaksi ilegal atau upaya penipuan.</li>
                </ul>

                <h2>3. Data Pemesanan</h2>
                <p>
                    Kamu bertanggung jawab penuh atas kebenaran data yang dimasukkan saat memesan — termasuk namun
                    tidak terbatas pada ID akun game, Server/Zone, nomor tujuan, alamat email, dan nomor WhatsApp.
                    Untuk layanan yang mendukungnya, kami menyediakan fitur cek ID otomatis sebelum pesanan
                    dikonfirmasi; gunakan fitur ini untuk memastikan data tujuanmu benar. <strong>Pesanan yang
                    sudah diproses ke penyedia layanan tidak dapat dibatalkan</strong>, dan kesalahan data yang
                    kamu masukkan sendiri bukan tanggung jawab ALIGO.
                </p>

                <h2>4. Pembayaran</h2>
                <ul>
                    <li>Pembayaran dapat dilakukan lewat QRIS, e-wallet, virtual account bank, dan metode lain yang tersedia saat checkout.</li>
                    <li>Setiap tagihan memiliki batas waktu pembayaran. Tagihan yang tidak dibayar hingga kedaluwarsa akan otomatis dibatalkan, dan kamu perlu membuat pesanan baru.</li>
                    <li>Pesanan mulai diproses secara otomatis begitu pembayaran kami terima dan terkonfirmasi. Dalam kondisi tertentu — misalnya volume transaksi tinggi pada penyedia layanan — proses dapat memakan waktu lebih lama dari biasanya; status pesanan dapat kamu pantau lewat halaman <a href="{{ route('storefront.invoices') }}">Cek/Konfirmasi Pembayaran</a> atau dashboard akunmu.</li>
                </ul>

                <h2>5. Kebijakan Pembatalan &amp; Pengembalian Dana</h2>
                <ul>
                    <li>Pesanan yang datanya benar dan sudah berhasil diteruskan ke penyedia layanan <strong>tidak dapat dibatalkan atau di-refund</strong>, sesuai sifat produk digital yang langsung terkirim ke akun tujuan.</li>
                    <li>Bila pesanan gagal diproses akibat kesalahan sistem di pihak kami atau penyedia layanan — bukan akibat kesalahan data yang kamu masukkan — kami akan memproses pengembalian dana atau mengganti pesanan tanpa biaya tambahan.</li>
                    <li>Bila pembayaran sudah diterima namun pesanan tertunda karena kendala teknis sementara di sisi kami, pesanan tetap akan diproses begitu kendala teratasi. Kamu tidak perlu melakukan pembayaran ulang.</li>
                    <li>Pengaduan terkait pesanan yang bermasalah dapat diajukan melalui WhatsApp admin selambat-lambatnya 7×24 jam setelah transaksi dilakukan.</li>
                </ul>

                <h2>6. Batasan Tanggung Jawab</h2>
                <p>
                    ALIGO bertindak sebagai perantara antara kamu dan penyedia layanan pihak ketiga (termasuk
                    penerbit game dan mitra pembayaran). Kami tidak bertanggung jawab atas gangguan yang berasal
                    dari sistem pihak ketiga di luar kendali kami, termasuk keterlambatan, gangguan server penerbit
                    game, atau perubahan kebijakan dari pihak penerbit. Kami akan berupaya menginformasikan dan
                    membantu penyelesaian sewajarnya bila hal tersebut terjadi.
                </p>

                <h2>7. Perubahan Ketentuan</h2>
                <p>
                    Kami dapat memperbarui syarat &amp; ketentuan ini sewaktu-waktu untuk menyesuaikan dengan
                    perubahan layanan atau ketentuan hukum yang berlaku. Perubahan berlaku sejak tanggal
                    diperbarui yang tercantum di bagian atas halaman ini. Penggunaan layanan setelah perubahan
                    berarti kamu menyetujui ketentuan yang telah diperbarui.
                </p>

                <h2>8. Kontak</h2>
                <p>
                    Pertanyaan seputar syarat &amp; ketentuan ini dapat disampaikan melalui
                    <a href="{{ $termsWaHref }}" target="_blank" rel="noopener">WhatsApp admin</a>,
                    aktif 24 jam.
                </p>
            </div>
        </div>
    </main>
@endsection
