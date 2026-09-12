@component('mail::message')
<table width="100%" cellpadding="0" cellspacing="0" role="presentation" class="status-block">
<tr>
<td width="64" class="status-icon status-icon-error">✕</td>
<td class="status-text-cell">
<h1>Bukti Transfer Ditolak</h1>
<p>Konfirmasi pembayaran belum dapat kami verifikasi</p>
</td>
</tr>
</table>

Halo **{{ $transaction->buyer_name }}**,

Mohon maaf, bukti transfer yang Anda kirimkan untuk pesanan berikut belum dapat kami verifikasi.

<div class="reference-box">
<span class="ref-label">No. Referensi</span>
<span class="ref-value">{{ $transaction->reference }}</span>
</div>

@component('mail::table')
| | |
|:--|--:|
| **Layanan** | {{ \App\Support\ServiceLabel::clean($transaction->service_name) }} |
@endcomponent

@component('mail::panel')
<span class="badge badge-error">Alasan Penolakan</span>

{{ $reason }}
@endcomponent

Pesanan ini kami batalkan. Apabila Anda merasa hal ini keliru, atau telah melakukan transfer sesuai nominal yang diminta, silakan hubungi kami melalui WhatsApp dengan menyertakan nomor referensi di atas. Anda juga dapat melakukan pemesanan baru dan memilih metode pembayaran lain.

@component('mail::button', ['url' => config('storefront.whatsapp.link'), 'color' => 'primary'])
Hubungi Kami via WhatsApp
@endcomponent

Salam hormat,<br>
Tim {{ config('app.name') }}
@endcomponent