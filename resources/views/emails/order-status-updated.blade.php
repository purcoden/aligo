@component('mail::message')
@php $isSuccess = $transaction->status === \App\Models\VipTransaction::STATUS_SUCCESS; @endphp
<table width="100%" cellpadding="0" cellspacing="0" role="presentation" class="status-block">
<tr>
<td width="64" class="status-icon {{ $isSuccess ? 'status-icon-success' : 'status-icon-error' }}">{{ $isSuccess ? '✓' : '✕' }}</td>
<td class="status-text-cell">
<h1>{{ $isSuccess ? 'Pesanan Anda Berhasil' : 'Pesanan Anda Gagal Diproses' }}</h1>
<p>{{ $isSuccess ? 'Pesanan telah selesai diproses oleh penyedia layanan' : 'Pesanan tidak dapat diselesaikan oleh penyedia layanan' }}</p>
</td>
</tr>
</table>

Halo **{{ $transaction->buyer_name }}**,

@if ($isSuccess)
Pesanan Anda telah selesai diproses oleh penyedia layanan.
@else
Mohon maaf, pesanan Anda tidak dapat diselesaikan oleh penyedia layanan.
@endif

@component('mail::panel')
<span class="badge {{ $isSuccess ? 'badge-success' : 'badge-error' }}">{{ $isSuccess ? 'Berhasil' : 'Gagal' }}</span>

**No. Referensi:** {{ $transaction->reference }}
**Layanan:** {{ \App\Support\ServiceLabel::clean($transaction->service_name) }}
**Tujuan:** {{ $transaction->target }}{{ $transaction->zone ? ' (Zone: ' . $transaction->zone . ')' : '' }}
**Jumlah:** Rp{{ number_format($transaction->sell_price, 0, ',', '.') }}
**Diselesaikan:** {{ optional($transaction->last_status_at)->translatedFormat('d F Y, H:i') }} WIB
@endcomponent

@if (filled($transaction->note))
**Catatan dari penyedia layanan:**

<div class="provider-note">{{ $transaction->note }}</div>

@if ($isSuccess)
Simpan catatan di atas dengan baik. Untuk produk berupa voucher, kode akun, atau kredensial, isi catatan tersebut adalah barang yang Anda beli — kami tidak menyimpan salinan yang dapat dikirim ulang di kemudian hari.
@endif
@endif

@if (!$isSuccess)
Dana Anda akan kami tindaklanjuti sesuai kondisi pesanan. Silakan hubungi kami melalui WhatsApp dengan menyertakan nomor referensi di atas agar proses penanganan lebih cepat.
@endif

@component('mail::button', ['url' => $invoiceUrl, 'color' => 'primary'])
Lihat Detail Pesanan
@endcomponent

Salam hormat,<br>
Tim {{ config('app.name') }}
@endcomponent