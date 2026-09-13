@component('mail::message')
@php
    $isSuccess = $transaction->status === \App\Models\VipTransaction::STATUS_SUCCESS;
@endphp
# {{ $isSuccess ? 'Pesanan Anda Berhasil' : 'Pesanan Anda Gagal Diproses' }}

Halo {{ $transaction->buyer_name }},

@if ($isSuccess)
Pesanan Anda sudah selesai diproses oleh sistem kami.
@else
Mohon maaf, pesanan Anda tidak dapat diselesaikan oleh sistem kami.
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
**Catatan pesanan:**

<div class="provider-note">{{ $transaction->note }}</div>

@if ($isSuccess)
Simpan catatan di atas. Untuk produk berupa voucher, kode akun, atau data login, isi catatan tersebut adalah barang yang Anda beli — kami tidak menyimpan salinan yang bisa dikirim ulang di kemudian hari.
@endif
@endif

@if (!$isSuccess)
Dana akan kami tindaklanjuti sesuai kondisi pesanan. Hubungi kami melalui WhatsApp dengan menyertakan nomor referensi di atas agar prosesnya lebih cepat.
@endif

@component('mail::button', ['url' => $invoiceUrl])
Lihat Detail Pesanan
@endcomponent

Terima kasih,<br>
{{ config('app.name') }}
@endcomponent