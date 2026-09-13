@component('mail::message')
# Konfirmasi Pembayaran Diterima

Halo {{ $transaction->buyer_name }},

Terima kasih. Konfirmasi pembayaran untuk pesanan **{{ $transaction->reference }}** sudah kami terima dan sedang diperiksa admin.

@component('mail::panel')
<span class="badge badge-pending">Menunggu Verifikasi</span>

**Layanan:** {{ \App\Support\ServiceLabel::clean($transaction->service_name) }}
**Tujuan:** {{ $transaction->target }}{{ $transaction->zone ? ' (Zone: ' . $transaction->zone . ')' : '' }}
**Tagihan:** Rp{{ number_format($transaction->payment_amount, 0, ',', '.') }}
@endcomponent

Data yang Anda kirim:

@component('mail::table')
| | |
|:--|--:|
| Nama pengirim | {{ $transaction->transfer_sender_name ?: '-' }} |
| Bank / e-wallet | {{ $transaction->transfer_sender_bank ?: '-' }} |
| Nominal ditransfer | Rp{{ number_format((int) $transaction->transfer_amount, 0, ',', '.') }} |
| Tanggal transfer | {{ optional($transaction->transferred_at)->translatedFormat('d F Y') ?: '-' }} |
| Waktu konfirmasi | {{ optional($transaction->payment_proof_uploaded_at)->translatedFormat('d F Y, H:i') }} WIB |
@endcomponent

@if ($transaction->transfer_difference !== null && $transaction->transfer_difference !== 0)
Catatan: nominal yang Anda tulis berbeda
{{ $transaction->transfer_difference > 0 ? 'lebih' : 'kurang' }}
Rp{{ number_format(abs($transaction->transfer_difference), 0, ',', '.') }}
dari tagihan. Admin akan memeriksa dana yang masuk ke rekening kami terlebih dahulu sebelum memutuskan, jadi
tidak perlu mengirim ulang konfirmasi kecuali memang ada yang keliru.
@endif

Verifikasi biasanya selesai dalam beberapa jam pada jam kerja. Begitu disetujui, pesanan otomatis diteruskan ke penyedia layanan dan Anda menerima email berikutnya.

@component('mail::button', ['url' => $statusUrl])
Lihat Status Pesanan
@endcomponent

Ada data yang keliru? Buka tautan di atas dan kirim ulang konfirmasi selama admin belum memutuskan.

Terima kasih,<br>
{{ config('app.name') }}
@endcomponent