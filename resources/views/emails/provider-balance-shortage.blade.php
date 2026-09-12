@component('mail::message')
# [SALDO HABIS] Saldo VIP Reseller Perlu Diisi

Pesanan ini **sudah dibayar pelanggan** lewat Midtrans, tetapi belum bisa diteruskan ke VIP Reseller karena saldo reseller tidak mencukupi.

Pesanan sengaja dibiarkan berstatus **pending**, bukan gagal — begitu saldo diisi, tekan **Kirim Ulang** di modul Transaksi dan pesanan akan diproses seperti biasa. Pelanggan tidak menerima pemberitahuan apa pun soal ini.

@component('mail::table')
| | |
|:--|--:|
| **No. Referensi** | {{ $transaction->reference }} |
| **Pelanggan** | {{ $transaction->customer_name ?: '-' }} |
| **Email** | {{ $transaction->customer_email ?: '-' }} |
| **WhatsApp** | {{ $transaction->customer_phone ?: '-' }} |
| **Layanan** | {{ \App\Support\ServiceLabel::clean($transaction->service_name) }} ({{ strtoupper($transaction->kind) }}) |
| Kode Layanan | {{ $transaction->service_code }} |
| **Tujuan** | {{ $transaction->target }}{{ $transaction->zone ? ' (Zone: ' . $transaction->zone . ')' : '' }} |
| Sudah Dibayar Pelanggan | Rp{{ number_format($transaction->sell_price, 0, ',', '.') }} |
| **Modal Dibutuhkan** | **Rp{{ number_format($transaction->cost_price, 0, ',', '.') }}** |
@endcomponent

@component('mail::panel')
<span class="badge badge-pending">Pesan Provider</span>

{{ $reason }}
@endcomponent

@component('mail::button', ['url' => route('transactions.show', $transaction)])
Buka Pesanan Ini
@endcomponent

{{ config('app.name') }}
@endcomponent
