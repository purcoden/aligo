@component('mail::message')
# Bukti Transfer Masuk — Perlu Diverifikasi

Pelanggan sudah mengunggah bukti transfer manual untuk pesanan berikut. Periksa mutasi rekening, lalu setujui atau tolak lewat panel transaksi.

@component('mail::table')
| | |
|:--|--:|
| **No. Referensi** | {{ $transaction->reference }} |
| **Pelanggan** | {{ $transaction->buyer_name }} |
| **Email** | {{ $transaction->customer_email ?: '-' }} |
| **WhatsApp** | {{ $transaction->customer_phone ?: '-' }} |
| **Layanan** | {{ \App\Support\ServiceLabel::clean($transaction->service_name) }} |
| **Rekening Tujuan** | {{ optional($transaction->manualTransferAccount)->bank_name }} — {{ optional($transaction->manualTransferAccount)->account_number }} |
| **Jumlah Ditransfer** | Rp{{ number_format($transaction->payment_amount, 0, ',', '.') }} |
| **Diunggah** | {{ optional($transaction->payment_proof_uploaded_at)->translatedFormat('d F Y, H:i') }} WIB |
@endcomponent

@component('mail::button', ['url' => route('transactions.index')])
Buka Panel Transaksi
@endcomponent

{{ config('app.name') }}
@endcomponent
