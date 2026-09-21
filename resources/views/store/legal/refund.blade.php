@extends('store.layouts.app', ['page' => 'legal'])

@section('title', 'Refund Policy — ALIGO')
@section('description', 'Kebijakan pengembalian dana dan pembatalan pesanan di ALIGO.')

@php
    $refundWaHref = config('storefront.whatsapp.link') . '?text=' . rawurlencode(
        'Halo Aligo, saya ingin mengajukan refund untuk pesanan saya. Berikut detail transaksi dan kendala yang saya alami: '
    );
@endphp

@section('content')
    <main class="ag-page">
        <div class="ag-shell">
            <div class="ag-legal">
                <h1>Refund Policy</h1>
                <p class="ag-legal__updated">Terakhir diperbarui: 22 September 2026</p>

                <p>
                    Halaman ini menjelaskan secara rinci kapan pesanan di ALIGO berhak mendapatkan pengembalian
                    dana (refund) atau penggantian, dan kapan tidak. Kebijakan ini melengkapi
                    <a href="{{ route('storefront.terms') }}">Syarat &amp; Ketentuan</a> kami.
                </p>

                <h2>1. Prinsip Dasar</h2>
                <p>
                    Produk yang dijual ALIGO — diamond, UC, pulsa, paket data, token listrik, voucher e-wallet,
                    dan produk digital sejenis — dikirim secara otomatis dan instan ke akun tujuan begitu
                    pembayaran terkonfirmasi. Karena sifatnya yang langsung terkirim dan tidak dapat "ditarik
                    kembali" dari akun tujuan, <strong>pesanan yang datanya benar dan sudah berhasil diproses
                    tidak dapat dibatalkan atau di-refund</strong>.
                </p>

                <h2>2. Kondisi yang Berhak Mendapat Refund atau Penggantian</h2>
                <ul>
                    <li><strong>Kesalahan sistem di pihak kami atau penyedia layanan</strong> — pesanan gagal diproses akibat gangguan teknis pada sistem ALIGO atau penyedia layanan, bukan karena kesalahan data yang kamu masukkan.</li>
                    <li><strong>Pembayaran berhasil tetapi pesanan tidak diproses</strong> — dana sudah kami terima namun pesanan tidak masuk ke sistem karena kendala teknis. Kamu tidak perlu membayar ulang; kami akan memproses pesanan begitu kendala teratasi, atau mengembalikan dana bila pesanan tidak dapat dipenuhi.</li>
                    <li><strong>Produk yang diterima tidak sesuai</strong> — nominal atau jenis produk yang terkirim ke akun tujuan berbeda dari yang kamu pesan, akibat kesalahan di sistem kami.</li>
                    <li><strong>Pesanan ganda akibat gangguan sistem</strong> — kamu terbebani pembayaran lebih dari satu kali untuk satu pesanan yang sama akibat gangguan teknis, bukan karena kamu memesan berulang secara sengaja.</li>
                </ul>

                <h2>3. Kondisi yang Tidak Dapat Direfund</h2>
                <ul>
                    <li>Pesanan yang datanya benar (ID akun, Server/Zone, nomor tujuan) dan sudah berhasil diproses serta diterima oleh akun tujuan.</li>
                    <li>Kesalahan data yang kamu masukkan sendiri saat memesan — ID akun salah, Server/Zone salah, atau nomor tujuan salah — yang menyebabkan produk terkirim ke akun yang tidak dimaksud.</li>
                    <li>Perubahan pikiran setelah pesanan dibuat dan diproses (misalnya ingin membeli nominal lain).</li>
                    <li>Kendala di luar kendali kami, seperti akun tujuan yang diblokir atau dibatasi oleh penerbit game/layanan setelah produk berhasil terkirim.</li>
                    <li>Tagihan yang sudah kedaluwarsa dan otomatis dibatalkan — dalam kondisi ini tidak ada dana yang terpotong sehingga tidak ada yang perlu dikembalikan.</li>
                </ul>
                <p>
                    Untuk layanan yang mendukungnya, selalu gunakan fitur cek ID otomatis sebelum menyelesaikan
                    pesanan agar data tujuanmu terverifikasi lebih dulu.
                </p>

                <h2>4. Cara Mengajukan Refund</h2>
                <ol>
                    <li>Hubungi admin lewat <a href="{{ $refundWaHref }}" target="_blank" rel="noopener">WhatsApp</a>, sertakan nomor referensi/invoice pesananmu.</li>
                    <li>Jelaskan kendala yang kamu alami — sertakan tangkapan layar bukti pembayaran atau status pesanan bila ada.</li>
                    <li>Tim kami akan memverifikasi kondisi pesanan sesuai poin 2 di atas.</li>
                    <li>Bila pengajuanmu memenuhi syarat, dana dikembalikan ke metode pembayaran asal, atau pesanan diproses ulang tanpa biaya tambahan — sesuai kondisi yang paling sesuai.</li>
                </ol>

                <h2>5. Estimasi Waktu Proses</h2>
                <p>
                    Lama verifikasi pengajuan refund tergantung kompleksitas kasus yang kamu laporkan. Proses
                    pengembalian dana ke metode pembayaran asal dapat memakan waktu tambahan tergantung
                    kebijakan masing-masing penyedia metode pembayaran. Pengaduan sebaiknya diajukan
                    selambat-lambatnya 7×24 jam setelah transaksi dilakukan.
                </p>

                <h2>6. Kontak</h2>
                <p>
                    Pertanyaan seputar refund atau pembatalan pesanan dapat disampaikan melalui
                    <a href="{{ $refundWaHref }}" target="_blank" rel="noopener">WhatsApp admin</a>,
                    aktif 24 jam, atau lihat halaman <a href="{{ route('storefront.faq') }}">FAQ</a> untuk
                    pertanyaan umum lainnya.
                </p>
            </div>
        </div>
    </main>
@endsection
