@component('mail::message')
# Order Baru Masuk

@component('mail::panel')
**No. Referensi:** {{ $transaction->reference }}
**Pelanggan:** {{ $transaction->buyer_name }}
**Email:** {{ $transaction->customer_email ?: '-' }}
**WhatsApp:** {{ $transaction->customer_phone ?: '-' }}
**Layanan:** {{ $transaction->service_name }} ({{ strtoupper($transaction->kind) }})
**Tujuan:** {{ $transaction->target }}{{ $transaction->zone ? ' (Zone: ' . $transaction->zone . ')' : '' }}
**Jumlah:** Rp{{ number_format($transaction->sell_price, 0, ',', '.') }}
**Kanal:** {{ $transaction->channel === 'web' ? 'Storefront' : 'Input Admin' }}
**Status Bayar:** {{ $transaction->payment_status }}
@endcomponent

Pesanan ini {{ $transaction->payment_status === 'unpaid' ? 'masih menunggu pembayaran dari pelanggan' : 'sudah tercatat lunas' }}.

@component('mail::button', ['url' => url('/transactions')])
Buka Panel Transaksi
@endcomponent

{{ config('app.name') }}
@endcomponent
