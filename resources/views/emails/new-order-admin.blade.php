@component('mail::message')
# Order Baru Masuk

@component('mail::table')
| | |
|:--|--:|
| **No. Referensi** | {{ $transaction->reference }} |
| **Pelanggan** | {{ $transaction->buyer_name }} |
| **Email** | {{ $transaction->customer_email ?: '-' }} |
| **WhatsApp** | {{ $transaction->customer_phone ?: '-' }} |
| **Layanan** | {{ \App\Support\ServiceLabel::clean($transaction->service_name) }} ({{ strtoupper($transaction->kind) }}) |
| **Tujuan** | {{ $transaction->target }}{{ $transaction->zone ? ' (Zone: ' . $transaction->zone . ')' : '' }} |
| Harga produk | Rp{{ number_format($transaction->sell_price, 0, ',', '.') }} |
@if ($transaction->payment_fee > 0)
| Biaya layanan | Rp{{ number_format($transaction->payment_fee, 0, ',', '.') }} |
@endif
| **Total** | **Rp{{ number_format($transaction->payment_amount, 0, ',', '.') }}** |
| **Kanal** | {{ $transaction->channel === 'web' ? 'Storefront' : 'Input Admin' }} |
| **Metode Bayar** | {{ $transaction->payment_group ? ucwords(str_replace('_', ' ', $transaction->payment_group)) : ($transaction->payment_gateway ?: '-') }} |
| **Status Bayar** | {{ $transaction->payment_status }} |
@if ($transaction->payment_group === \App\Models\VipTransaction::GROUP_MANUAL_TRANSFER && $transaction->manualTransferAccount)
| **Rekening Tujuan** | {{ $transaction->manualTransferAccount->bank_name }} — {{ $transaction->manualTransferAccount->account_number }} |
@endif
@endcomponent

@if ($transaction->payment_group === \App\Models\VipTransaction::GROUP_MANUAL_TRANSFER)
Metodenya **transfer manual**: tidak ada webhook gateway untuk pesanan ini. Pelanggan harus mengonfirmasi sendiri, lalu Anda menyetujuinya di panel sebelum pesanan diteruskan ke VIP Reseller. Email terpisah akan masuk begitu konfirmasinya dikirim.
@else
Pesanan ini {{ $transaction->payment_status === 'unpaid' ? 'masih menunggu pembayaran dari pelanggan' : 'sudah tercatat lunas' }}.
@endif

@component('mail::button', ['url' => route('transactions.index')])
Buka Panel Transaksi
@endcomponent

{{ config('app.name') }}
@endcomponent
