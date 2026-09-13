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
Pesanan ini dibayar lewat transfer manual, jadi belum ada konfirmasi otomatis dari sistem pembayaran. Pelanggan perlu mengirim bukti transfer terlebih dahulu, dan pesanan baru diteruskan ke penyedia layanan setelah Anda menyetujui buktinya di panel. Notifikasi baru akan masuk begitu bukti transfer dikirim pelanggan.
@else
Pesanan ini {{ $transaction->payment_status === 'unpaid' ? 'masih menunggu pembayaran dari pelanggan' : 'sudah tercatat lunas' }}.
@endif

@component('mail::button', ['url' => route('transactions.index')])
Buka Panel Transaksi
@endcomponent

{{ config('app.name') }}
@endcomponent