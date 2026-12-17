@php
    use App\Models\VipTransaction;

    $isManual     = in_array($transaction->payment_group, VipTransaction::MANUAL_GROUPS, true);
    $isQrisManual = $transaction->payment_group === VipTransaction::GROUP_QRIS_MANUAL;
    $account      = $transaction->manualTransferAccount;

    $qrisImage    = data_get($transaction->meta, 'qris_manual_image_url');
    $qrisMerchant = data_get($transaction->meta, 'qris_manual_merchant_name');
    $qrisNmid     = data_get($transaction->meta, 'qris_manual_nmid');

    $hasManualDetail = $isQrisManual ? filled($qrisImage) : (bool) $account;

    $brandName     = config('storefront.brand', 'ALIGO');
    $methodLabel   = $paymentMethodLabel ?? \App\Support\TransactionalMailIdempotency::paymentMethodLabel($transaction);
    $emailTitle    = 'Pesanan Dibuat — ' . $transaction->reference;
    $badge         = 'PESANAN DIBUAT';
    $badgeSubtitle = 'Menunggu Pembayaran';
    $preheaderText = 'Pesanan ' . $transaction->reference . ' via ' . $methodLabel . ' menunggu pembayaran Rp'
        . number_format($transaction->payment_amount, 0, ',', '.')
        . ($transaction->payment_expired_at ? '. Batas waktu ' . $transaction->payment_expired_at->translatedFormat('d F Y, H:i') . ' WIB.' : '.');
    $waMessage     = "Halo {$brandName}, saya ingin menanyakan pesanan dengan nomor referensi {$transaction->reference}.";
@endphp

@extends('emails.layouts.base')

@section('content')
    <p style="margin:0;">Halo <strong style="color:#F5F5F5;">{{ $transaction->buyer_name }}</strong>,</p>
    <p style="margin:10px 0 0 0;color:#B7B4B4;">
        Terima kasih telah bertransaksi di {{ config('app.name') }}. Pesanan Anda telah berhasil dibuat dan menunggu
        pembayaran.
    </p>

    <p style="margin:22px 0 8px 0;font-size:11px;font-weight:bold;letter-spacing:1px;color:#C6C62A;">DETAIL PESANAN</p>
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
            <td class="stack stack-val v">{{ $transaction->target }}{{ $transaction->display_zone ? ' (Server: ' . $transaction->display_zone . ')' : '' }}</td>
        </tr>
        <tr>
            <td class="stack k">Metode Pembayaran</td>
            <td class="stack stack-val v">{{ $methodLabel }}</td>
        </tr>
        <tr>
            <td class="stack k">Status</td>
            <td class="stack stack-val v"><span class="badge badge-pending">Menunggu Pembayaran</span></td>
        </tr>
        @if ($transaction->payment_expired_at)
            <tr>
                <td class="stack k">Batas Pembayaran</td>
                <td class="stack stack-val v" style="color:#EAB308;">{{ $transaction->payment_expired_at->translatedFormat('d F Y, H:i') }} WIB</td>
            </tr>
        @endif
        <tr>
            <td class="stack k">Harga Produk</td>
            <td class="stack stack-val v">Rp{{ number_format($transaction->sell_price, 0, ',', '.') }}</td>
        </tr>
        @if ($transaction->payment_fee > 0)
            <tr>
                <td class="stack k">Biaya layanan</td>
                <td class="stack stack-val v">Rp{{ number_format($transaction->payment_fee, 0, ',', '.') }}</td>
            </tr>
        @endif
        <tr class="total">
            <td class="stack k" style="color:#F5F5F5;">Total Bayar</td>
            <td class="stack stack-val v">Rp{{ number_format($transaction->payment_amount, 0, ',', '.') }}</td>
        </tr>
    </table>

    @if ($isManual && $hasManualDetail)
        <p style="margin:22px 0 10px 0;font-size:14px;font-weight:bold;color:#F5F5F5;">INFORMASI PEMBAYARAN:</p>
        <div class="panel">
            @if ($isQrisManual)
                <p style="font-size:11px;letter-spacing:1.5px;color:#B7B4B4;font-weight:bold;">QRIS{{ $qrisMerchant ? ' — ' . strtoupper($qrisMerchant) : '' }}</p>
                <img src="{{ $qrisImage }}" alt="QRIS" width="220"
                     style="display:block;margin:10px auto 0;width:220px;max-width:100%;height:auto;background:#FFFFFF;border-radius:8px;">
                @if ($qrisNmid)
                    <p style="font-size:12px;color:#B7B4B4;text-align:center;">NMID {{ $qrisNmid }}</p>
                @endif
            @else
                <p style="font-size:11px;letter-spacing:1.5px;color:#B7B4B4;font-weight:bold;">{{ strtoupper($account->bank_name) }}</p>
                <p style="font-size:24px;font-weight:bold;letter-spacing:2px;color:#C6C62A;">{{ $account->account_number }}</p>
                <p style="font-size:13px;color:#B7B4B4;">a.n. {{ $account->account_holder }}</p>
            @endif
        </div>

        @if ($transaction->payment_unique_code)
            @php $verb = $isQrisManual ? 'dibayar' : 'ditransfer'; @endphp
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"
                style="margin:20px 0 0 0;background:#121721;border:1px solid #363636;border-radius:12px;">
                <tr>
                    <td style="padding:18px 18px 6px 18px;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                            <tr>
                                <td style="padding:6px 2px;font-size:14px;color:#B7B4B4;">Nominal pesanan</td>
                                <td align="right" style="padding:6px 2px;font-size:15px;font-weight:600;color:#F5F5F5;">Rp{{ number_format($transaction->payment_amount - $transaction->payment_unique_code, 0, ',', '.') }}</td>
                            </tr>
                        </table>
                    </td>
                </tr>
                <tr>
                    <td style="padding:6px 18px;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"
                            style="background:#2D2509;border:1px solid #EAB308;border-radius:10px;">
                            <tr>
                                <td style="padding:12px 14px;font-size:14px;font-weight:600;color:#F5F5F5;">Kode unik</td>
                                <td align="right" style="padding:12px 14px;font-size:20px;font-weight:800;color:#FACC15;">+Rp{{ number_format($transaction->payment_unique_code, 0, ',', '.') }}</td>
                            </tr>
                        </table>
                    </td>
                </tr>
                <tr>
                    <td align="center" style="padding:16px 18px 6px 18px;">
                        <span style="display:block;font-size:13.5px;font-weight:600;color:#B7B4B4;">Total yang harus {{ $verb }}</span>
                        <span style="display:block;margin-top:4px;font-size:30px;line-height:1.2;font-weight:800;color:#C6C62A;">Rp{{ number_format($transaction->payment_amount, 0, ',', '.') }}</span>
                    </td>
                </tr>
                <tr>
                    <td align="center" style="padding:6px 18px 18px 18px;font-size:13px;line-height:1.55;color:#B7B4B4;">
                        Silakan {{ $isQrisManual ? 'bayar' : 'transfer' }} tepat sesuai total di atas.
                        Kode unik digunakan untuk membantu proses pencocokan pembayaran.
                    </td>
                </tr>
            </table>
        @else
            <p style="margin:20px 0 0 0;font-size:11px;letter-spacing:1.2px;color:#B7B4B4;font-weight:bold;">NOMINAL PEMBAYARAN</p>
            <p style="margin:6px 0 0 0;font-size:30px;font-weight:800;color:#C6C62A;">Rp{{ number_format($transaction->payment_amount, 0, ',', '.') }}</p>
            <p style="margin:12px 0 0 0;color:#B7B4B4;">
                Silakan lakukan pembayaran sesuai nominal yang tertera untuk mempercepat verifikasi.
            </p>
        @endif
        @if ($transaction->payment_expired_at)
            <p style="margin:12px 0 0 0;color:#B7B4B4;">
                Selesaikan konfirmasi sebelum
                <strong style="color:#F9A8D4;">{{ $transaction->payment_expired_at->translatedFormat('d F Y, H:i') }} WIB</strong>.
            </p>
        @endif

        <table role="presentation" cellpadding="0" cellspacing="0" border="0" class="btn cta-btn" style="margin:22px 0 0 0;">
            <tr>
                <td align="center" style="border-radius:8px;background-color:#C6C62A;">
                    <a href="{{ $payUrl }}" target="_blank" style="color:#10242C;text-decoration:none;">Konfirmasi Pembayaran</a>
                </td>
            </tr>
        </table>

        <p style="margin:16px 0 0 0;font-size:12px;color:#B7B4B4;">
            Setelah {{ $isQrisManual ? 'memindai QRIS dan membayar' : 'melakukan transfer' }}, buka tautan di atas untuk
            mengunggah bukti pembayaran agar pesanan Anda dapat segera diproses oleh tim kami.
            Pembayaran manual diverifikasi setelah bukti pembayaran kami terima, oleh admin secara manual; lama prosesnya tidak dapat dipastikan.
        </p>
    @else
        @if ($transaction->payment_expired_at)
            <p style="margin:20px 0 0 0;color:#B7B4B4;">
                Selesaikan transaksi Anda sebelum
                <strong style="color:#F9A8D4;">{{ $transaction->payment_expired_at->translatedFormat('d F Y, H:i') }} WIB</strong>.
            </p>
        @endif

        <table role="presentation" cellpadding="0" cellspacing="0" border="0" class="btn cta-btn" style="margin:22px 0 0 0;">
            <tr>
                <td align="center" style="border-radius:8px;background-color:#C6C62A;">
                    <a href="{{ $payUrl }}" target="_blank" style="color:#10242C;text-decoration:none;">Selesaikan Pembayaran</a>
                </td>
            </tr>
        </table>

        <p style="margin:16px 0 0 0;font-size:12px;color:#B7B4B4;">
            Halaman di atas berisi nomor Virtual Account / kode QR / kode pembayaran / rekening tujuan sesuai metode
            yang Anda pilih saat checkout. Pesanan akan otomatis diproses setelah pembayaran berhasil.
        </p>
    @endif

    <p style="margin:22px 0 4px 0;font-size:11px;font-weight:bold;letter-spacing:1px;color:#C6C62A;">SYARAT &amp; KETENTUAN</p>
    <p style="margin:0;font-size:11px;line-height:1.6;color:#B7B4B4;">
        Pastikan ID Akun dan Server yang dimasukkan sudah sesuai. Transaksi yang sudah diproses tidak dapat
        dibatalkan atau diubah.
    </p>
@endsection
