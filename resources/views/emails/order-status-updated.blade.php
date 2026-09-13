@component('mail::message')
@php
    $isSuccess = $transaction->status === \App\Models\VipTransaction::STATUS_SUCCESS;
@endphp
<h1>{{ $isSuccess ? 'Pesanan Anda Berhasil' : 'Pesanan Anda Gagal Diproses' }}</h1>

<p>Halo {{ $transaction->buyer_name }},</p>

@if ($isSuccess)
<p>Pesanan Anda sudah selesai diproses oleh sistem kami.</p>
@else
<p>Mohon maaf, pesanan Anda tidak dapat diselesaikan oleh sistem kami.</p>
@endif

@component('mail::panel')
<span class="badge {{ $isSuccess ? 'badge-success' : 'badge-error' }}">{{ $isSuccess ? 'Berhasil' : 'Gagal' }}</span>
<p><strong>No. Referensi:</strong> {{ $transaction->reference }}</p>
<p><strong>Layanan:</strong> {{ \App\Support\ServiceLabel::clean($transaction->service_name) }}</p>
<p><strong>Tujuan:</strong> {{ $transaction->target }}{{ $transaction->zone ? ' (Zone: ' . $transaction->zone . ')' : '' }}</p>
<p><strong>Jumlah:</strong> Rp{{ number_format($transaction->sell_price, 0, ',', '.') }}</p>
<p><strong>Diselesaikan:</strong> {{ optional($transaction->last_status_at)->translatedFormat('d F Y, H:i') }} WIB</p>
@endcomponent

@if (filled($transaction->note))
<p><strong>Catatan pesanan:</strong></p>

<div class="provider-note">{{ $transaction->note }}</div>

@if ($isSuccess)
<p>Simpan catatan di atas. Untuk produk berupa voucher, kode akun, atau data login, isi catatan tersebut adalah barang yang Anda beli — kami tidak menyimpan salinan yang bisa dikirim ulang di kemudian hari.</p>
@endif
@endif

@if (!$isSuccess)
<p>Dana akan kami tindaklanjuti sesuai kondisi pesanan. Hubungi kami melalui WhatsApp dengan menyertakan nomor referensi di atas agar prosesnya lebih cepat.</p>
@endif

@component('mail::button', ['url' => $invoiceUrl])
Lihat Detail Pesanan
@endcomponent

<p>Terima kasih,<br>
{{ config('app.name') }}</p>
@endcomponent