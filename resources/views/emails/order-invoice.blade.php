@component('mail::message')
@php
    use App\Models\VipTransaction;
    $isManual = $transaction->payment_group === VipTransaction::GROUP_MANUAL_TRANSFER;
    $account  = $transaction->manualTransferAccount;
@endphp
<table width="100%" cellpadding="0" cellspacing="0" role="presentation" class="status-block">
<tr>
<td width="64" class="status-icon status-icon-pending">$</td>
<td class="status-text-cell">
<h1>Tagihan Pesanan Anda</h1>
<p>Selesaikan pembayaran untuk melanjutkan pesanan</p>
</td>
</tr>
</table>

Halo **{{ $transaction->buyer_name }}**,

Terima kasih telah melakukan pemesanan di {{ config('app.name') }}. Pesanan Anda telah kami catat dan menunggu pembayaran.

<div class="reference-box">
<span class="ref-label">No. Referensi</span>
<span class="ref-value">{{ $transaction->reference }}</span>
</div>

@component('mail::table')
| | |
|:--|--:|
| **Layanan** | {{ \App\Support\ServiceLabel::clean($transaction->service_name) }} |
| **Tujuan** | {{ $transaction->target }}{{ $transaction->zone ? ' (Zone: ' . $transaction->zone . ')' : '' }} |
| Harga produk | Rp{{ number_format($transaction->sell_price, 0, ',', '.') }} |
@if ($transaction->payment_fee > 0)
| Biaya layanan | Rp{{ number_format($transaction->payment_fee, 0, ',', '.') }} |
@endif
| **Total Bayar** | **Rp{{ number_format($transaction->payment_amount, 0, ',', '.') }}** |
@endcomponent

@if ($isManual && $account)
**Silakan transfer ke rekening berikut:**

<div class="bank-box">
<p class="bank-name">{{ $account->bank_name }}</p>
<p class="bank-number">{{ $account->account_number }}</p>
<p class="bank-holder">a.n. {{ $account->account_holder }}</p>
<p class="amount-label">Nominal yang harus ditransfer</p>
<p class="amount-due">Rp{{ number_format($transaction->payment_amount, 0, ',', '.') }}</p>
</div>

Mohon transfer **tepat** sejumlah nominal di atas. Nominal yang berbeda akan memperlambat proses verifikasi karena harus dicocokkan secara manual dengan mutasi rekening.

@if ($transaction->payment_expired_at)
Selesaikan transfer dan konfirmasi sebelum **{{ $transaction->payment_expired_at->translatedFormat('d F Y, H:i') }} WIB**. Melewati batas waktu tersebut, pesanan akan ditutup otomatis dan Anda perlu melakukan pemesanan ulang.
@endif

@component('mail::button', ['url' => $payUrl, 'color' => 'primary'])
Konfirmasi Pembayaran
@endcomponent

Setelah melakukan transfer, buka tautan di atas dan lengkapi nama pengirim, bank, nominal, tanggal transfer, serta unggah bukti transfer. **Pesanan baru akan diproses setelah konfirmasi ini diterima dan diverifikasi oleh admin** — transfer saja belum cukup, karena sistem tidak membaca mutasi rekening secara otomatis.

Belum memiliki akun? Tidak masalah. Halaman konfirmasi dapat diakses tanpa login melalui menu **Konfirmasi Bayar** di situs kami dengan menyertakan nomor referensi di atas.
@else
@if ($transaction->payment_expired_at)
Selesaikan pembayaran sebelum **{{ $transaction->payment_expired_at->translatedFormat('d F Y, H:i') }} WIB**.
@endif

@component('mail::button', ['url' => $payUrl, 'color' => 'primary'])
Lihat Instruksi Pembayaran
@endcomponent

Halaman di atas menampilkan nomor Virtual Account, kode QR, atau kode pembayaran sesuai metode yang Anda pilih saat checkout.

Pesanan akan diproses secara otomatis setelah pembayaran kami terima. Anda akan menerima email konfirmasi terpisah setelahnya.
@endif

Abaikan email ini apabila Anda tidak merasa melakukan pemesanan ini.

Salam hormat,<br>
Tim {{ config('app.name') }}
@endcomponent