@php
    use App\Models\VipTransaction;

    // Kanal manual = transfer bank & QRIS statis merchant: sama-sama butuh
    // pelanggan mengunggah bukti bayar (VipTransaction::MANUAL_GROUPS).
    $isManual     = in_array($transaction->payment_group, VipTransaction::MANUAL_GROUPS, true);
    $isQrisManual = $transaction->payment_group === VipTransaction::GROUP_QRIS_MANUAL;
    $account      = $transaction->manualTransferAccount;

    $qrisImage    = data_get($transaction->meta, 'qris_manual_image_url');
    $qrisMerchant = data_get($transaction->meta, 'qris_manual_merchant_name');
    $qrisNmid     = data_get($transaction->meta, 'qris_manual_nmid');

    $hasManualDetail = $isQrisManual ? filled($qrisImage) : (bool) $account;

    $emailTitle = 'Detail Pesanan ' . $transaction->reference;
    $badge = 'INVOICE';
    $badgeSubtitle = 'Rincian Pesanan';
    $preheaderText = 'Pesanan ' . $transaction->reference . ' menunggu penyelesaian Rp'
        . number_format($transaction->payment_amount, 0, ',', '.')
        . ($transaction->payment_expired_at ? '. Batas waktu ' . $transaction->payment_expired_at->translatedFormat('d F Y, H:i') . ' WIB.' : '');
    $waMessage = "Halo Aligo, saya ingin menanyakan pesanan dengan nomor referensi {$transaction->reference}.";
@endphp

@extends('emails.layouts.base')

@section('content')
    <p style="margin:0;">Halo <strong style="color:#ffffff;">{{ $transaction->buyer_name }}</strong>,</p>
    <p style="margin:10px 0 0 0;color:#94a3b8;">
        Terima kasih telah bertransaksi di {{ config('app.name') }}. Pesanan Anda telah berhasil dibuat dan menunggu
        pembayaran.
    </p>

    <p style="margin:22px 0 8px 0;font-size:11px;font-weight:bold;letter-spacing:1px;color:#94a3b8;">DETAIL PESANAN</p>
    <table role="presentation" class="dtable" cellpadding="0" cellspacing="0">
        <tr>
            <td class="stack k">No. Referensi</td>
            <td class="stack stack-val v">{{ $transaction->reference }}</td>
        </tr>
        <tr>
            <td class="stack k">Layanan</td>
            <td class="stack stack-val v">{{ \App\Support\ServiceLabel::clean($transaction->service_name) }}</td>
        </tr>
        <tr>
            <td class="stack k">Tujuan</td>
            <td class="stack stack-val v">{{ $transaction->target }}{{ $transaction->zone ? ' (Zone: ' . $transaction->zone . ')' : '' }}</td>
        </tr>
        <tr>
            <td class="stack k">Harga produk</td>
            <td class="stack stack-val v">Rp{{ number_format($transaction->sell_price, 0, ',', '.') }}</td>
        </tr>
        @if ($transaction->payment_fee > 0)
            <tr>
                <td class="stack k">Biaya layanan</td>
                <td class="stack stack-val v">Rp{{ number_format($transaction->payment_fee, 0, ',', '.') }}</td>
            </tr>
        @endif
        @if ($transaction->payment_unique_code)
            <tr>
                <td class="stack k">Kode Unik</td>
                <td class="stack stack-val v">+Rp{{ number_format($transaction->payment_unique_code, 0, ',', '.') }}</td>
            </tr>
        @endif
        <tr class="total">
            <td class="stack k" style="color:#ffffff;">Total Bayar</td>
            <td class="stack stack-val v">Rp{{ number_format($transaction->payment_amount, 0, ',', '.') }}</td>
        </tr>
    </table>

    @if ($isManual && $hasManualDetail)
        <p style="margin:22px 0 10px 0;font-size:14px;font-weight:bold;color:#ffffff;">INFORMASI PEMBAYARAN:</p>
        <div class="panel">
            @if ($isQrisManual)
                <p style="font-size:11px;letter-spacing:1.5px;color:#94a3b8;font-weight:bold;">QRIS{{ $qrisMerchant ? ' — ' . strtoupper($qrisMerchant) : '' }}</p>
                {{-- Sebagian klien email memblokir gambar jarak jauh, jadi QR di sini
                     hanya pelengkap: tombol "Konfirmasi Pembayaran" di bawah selalu
                     mengarah ke halaman pembayaran yang memuat QR yang sama. --}}
                <img src="{{ $qrisImage }}" alt="QRIS" width="220"
                     style="display:block;margin:10px auto 0;width:220px;max-width:100%;height:auto;background:#ffffff;border-radius:8px;">
                @if ($qrisNmid)
                    <p style="font-size:12px;color:#cbd5e1;text-align:center;">NMID {{ $qrisNmid }}</p>
                @endif
            @else
                <p style="font-size:11px;letter-spacing:1.5px;color:#94a3b8;font-weight:bold;">{{ strtoupper($account->bank_name) }}</p>
                <p style="font-size:24px;font-weight:bold;letter-spacing:2px;color:#ffffff;">{{ $account->account_number }}</p>
                <p style="font-size:13px;color:#cbd5e1;">a.n. {{ $account->account_holder }}</p>
            @endif
        </div>

        <p style="margin:20px 0 0 0;font-size:11px;letter-spacing:1.2px;color:#94a3b8;font-weight:bold;">NOMINAL PEMBAYARAN</p>
        <p style="margin:6px 0 0 0;font-size:30px;font-weight:800;color:#00e676;">Rp{{ number_format($transaction->payment_amount, 0, ',', '.') }}</p>
        <p style="margin:12px 0 0 0;color:#94a3b8;">
            Mohon selesaikan dengan <strong style="color:#ffffff;">nominal presisi</strong> sesuai yang tertera di atas
            @if ($transaction->payment_unique_code)
                (sudah termasuk kode unik <strong style="color:#ffffff;">+Rp{{ number_format($transaction->payment_unique_code, 0, ',', '.') }}</strong>, jangan dibulatkan)
            @endif
            untuk mempercepat verifikasi otomatis.
        </p>
        @if ($transaction->payment_expired_at)
            <p style="margin:12px 0 0 0;color:#94a3b8;">
                Selesaikan konfirmasi sebelum
                <strong style="color:#ff6b6b;">{{ $transaction->payment_expired_at->translatedFormat('d F Y, H:i') }} WIB</strong>.
            </p>
        @endif

        <table role="presentation" cellpadding="0" cellspacing="0" border="0" class="btn cta-btn" style="margin:22px 0 0 0;">
            <tr>
                <td align="center" style="border-radius:8px;background:#6366f1;">
                    <a href="{{ $payUrl }}" target="_blank">Konfirmasi Pembayaran</a>
                </td>
            </tr>
        </table>

        <p style="margin:16px 0 0 0;font-size:12px;color:#64748b;">
            Setelah {{ $isQrisManual ? 'memindai QRIS dan membayar' : 'melakukan transfer' }}, buka tautan di atas untuk
            mengunggah bukti pembayaran agar pesanan Anda dapat segera diproses oleh tim kami.
        </p>
    @else
        @if ($transaction->payment_expired_at)
            <p style="margin:20px 0 0 0;color:#94a3b8;">
                Selesaikan transaksi Anda sebelum
                <strong style="color:#ff6b6b;">{{ $transaction->payment_expired_at->translatedFormat('d F Y, H:i') }} WIB</strong>.
            </p>
        @endif

        <table role="presentation" cellpadding="0" cellspacing="0" border="0" class="btn cta-btn" style="margin:22px 0 0 0;">
            <tr>
                <td align="center" style="border-radius:8px;background:#6366f1;">
                    <a href="{{ $payUrl }}" target="_blank">Petunjuk Pembayaran</a>
                </td>
            </tr>
        </table>

        <p style="margin:16px 0 0 0;font-size:12px;color:#64748b;">
            Halaman di atas berisi nomor Virtual Account / kode QR / kode pembayaran / rekening tujuan sesuai metode
            yang Anda pilih saat checkout. Pesanan akan otomatis diproses setelah pembayaran berhasil.
        </p>
    @endif

    <p style="margin:22px 0 4px 0;font-size:11px;font-weight:bold;letter-spacing:1px;color:#94a3b8;">SYARAT &amp; KETENTUAN</p>
    <p style="margin:0;font-size:11px;line-height:1.6;color:#475569;">
        Pastikan ID Akun dan Zone/Server yang dimasukkan sudah sesuai. Transaksi yang sudah diproses tidak dapat
        dibatalkan atau diubah.
    </p>
@endsection
