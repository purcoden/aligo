@extends('store.layouts.app', ['page' => 'legal'])

@section('title', 'Kebijakan Privasi — ALIGO')
@section('description', 'Bagaimana ALIGO mengumpulkan, menggunakan, dan melindungi data pribadimu.')

@section('content')
    <main class="ag-page">
        <div class="ag-shell">
            <div class="ag-legal">
                <h1>Kebijakan Privasi</h1>
                <p class="ag-legal__updated">Terakhir diperbarui: 4 September 2026</p>

                <p>
                    Kebijakan ini menjelaskan data apa saja yang ALIGO kumpulkan saat kamu menggunakan layanan
                    kami, bagaimana data itu digunakan, dan hak yang kamu miliki atas datamu.
                </p>

                <h2>1. Data yang Kami Kumpulkan</h2>
                <ul>
                    <li><strong>Data akun</strong> — nama, username, alamat email, dan nomor WhatsApp, saat kamu mendaftar akun ALIGO.</li>
                    <li><strong>Data transaksi</strong> — ID/akun tujuan top up, nomor Server/Zone (untuk game yang memerlukannya), nominal dan layanan yang dibeli, serta status pesanan.</li>
                    <li><strong>Data pembayaran</strong> — metode pembayaran yang kamu pilih dan status transaksinya. Detail kartu, nomor rekening, atau kredensial e-wallet <strong>tidak pernah kami simpan</strong> — seluruh proses pembayaran ditangani langsung oleh mitra payment gateway kami (Midtrans), sesuai standar keamanan industri.</li>
                    <li><strong>Data teknis</strong> — alamat IP dan waktu akses, dikumpulkan otomatis untuk keperluan keamanan (misalnya mencegah penyalahgunaan sistem) dan pencatatan log.</li>
                </ul>

                <h2>2. Bagaimana Data Digunakan</h2>
                <ul>
                    <li>Memproses dan mengirimkan pesananmu ke penyedia layanan yang bersangkutan.</li>
                    <li>Mengirim konfirmasi pesanan, tagihan pembayaran, dan notifikasi status transaksi ke email/WhatsApp yang kamu daftarkan.</li>
                    <li>Menyediakan riwayat transaksi dan dashboard akun bila kamu login.</li>
                    <li>Mencegah penyalahgunaan layanan, termasuk deteksi transaksi mencurigakan dan pembatasan percobaan login/reset kata sandi yang berlebihan.</li>
                    <li>Menjawab pertanyaan atau keluhan yang kamu ajukan melalui layanan bantuan kami.</li>
                </ul>
                <p>
                    Kami tidak menggunakan data pribadimu untuk tujuan pemasaran pihak ketiga, dan tidak
                    memperjualbelikan data pelanggan kepada siapa pun.
                </p>

                <h2>3. Penyimpanan &amp; Perlindungan Data</h2>
                <ul>
                    <li>Kata sandi akun disimpan dalam bentuk terenkripsi satu arah (hash) — bukan teks biasa, dan tidak dapat dibaca ulang oleh siapa pun termasuk tim kami.</li>
                    <li>Akses ke data pelanggan pada sistem internal kami dibatasi hanya untuk operator yang memerlukannya untuk memproses pesanan.</li>
                    <li>Data transaksi disimpan selama akun kamu aktif dan selama diperlukan untuk keperluan pembukuan serta kepatuhan terhadap ketentuan hukum yang berlaku.</li>
                </ul>

                <h2>4. Berbagi Data ke Pihak Ketiga</h2>
                <p>Data kamu hanya dibagikan sebatas yang diperlukan untuk memproses transaksimu, kepada:</p>
                <ul>
                    <li><strong>Penyedia layanan/provider game dan voucher</strong> — hanya data tujuan yang kamu masukkan sendiri saat memesan (ID akun, Server/Zone, atau nomor tujuan), diperlukan agar pesanan dapat dikirimkan.</li>
                    <li><strong>Mitra payment gateway (Midtrans)</strong> — untuk memproses pembayaranmu. Midtrans memiliki kebijakan privasinya sendiri untuk data pembayaran yang kamu masukkan di halaman pembayaran mereka.</li>
                    <li><strong>Pihak berwenang</strong> — hanya bila diwajibkan oleh hukum yang berlaku, misalnya dalam proses hukum yang sah.</li>
                </ul>

                <h2>5. Hak Kamu atas Data</h2>
                <ul>
                    <li>Kamu dapat melihat dan memperbarui data akunmu (nama, username, email, nomor WhatsApp) kapan saja melalui halaman Profil di dashboard.</li>
                    <li>Kamu dapat meminta penghapusan akun dan data pribadimu dengan menghubungi admin melalui WhatsApp, kecuali data yang wajib kami simpan untuk kepatuhan hukum (misalnya catatan transaksi untuk keperluan pembukuan).</li>
                    <li>Kamu berhak mengetahui data apa saja yang kami simpan tentang dirimu dengan mengajukan permintaan melalui kontak di bawah.</li>
                </ul>

                <h2>6. Perubahan Kebijakan</h2>
                <p>
                    Kami dapat memperbarui kebijakan privasi ini dari waktu ke waktu untuk menyesuaikan dengan
                    perubahan layanan atau ketentuan hukum. Perubahan berlaku sejak tanggal diperbarui yang
                    tercantum di bagian atas halaman ini.
                </p>

                <h2>7. Kontak</h2>
                <p>
                    Pertanyaan seputar kebijakan privasi ini atau permintaan terkait datamu dapat disampaikan
                    melalui <a href="{{ config('storefront.whatsapp.link') }}" target="_blank" rel="noopener">WhatsApp admin</a>,
                    aktif 24 jam.
                </p>
            </div>
        </div>
    </main>
@endsection
