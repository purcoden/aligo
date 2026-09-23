@php
    use App\Models\VipTransaction;

    $isManual     = in_array($transaction->payment_group, VipTransaction::MANUAL_GROUPS, true);
    $isQrisManual = $transaction->payment_group === VipTransaction::GROUP_QRIS_MANUAL;
    $emailTitle = 'Order Baru — ' . $transaction->reference;
    $badge = 'ORDER BARU';
    $badgeSubtitle = 'Notifikasi Internal';
    $preheaderText = 'Order baru masuk: ' . $transaction->reference . ' senilai Rp' . number_format($transaction->payment_amount, 0, ',', '.');
@endphp

@extends('emails.layouts.base')

@section('content')
    <p style="margin:0 0 16px 0;color:#b6c3d4;">Ada pesanan baru masuk ke sistem.</p>

    <table role="presentation" class="dtable" cellpadding="0" cellspacing="0">
        <tr>
            <td class="stack k">No. Referensi</td>
            <td class="stack stack-val v">{{ $transaction->reference }}</td>
        </tr>
        <tr>
            <td class="stack k">Pelanggan</td>
            <td class="stack stack-val v">{{ $transaction->buyer_name }}</td>
        </tr>
        <tr>
            <td class="stack k">Email</td>
            <td class="stack stack-val v">{!! str_replace(['@', '.'], ['<wbr>@', '<wbr>.'], e($transaction->customer_email ?: '-')) !!}</td>
        </tr>
        <tr>
            <td class="stack k">WhatsApp</td>
            <td class="stack stack-val v">{{ $transaction->customer_phone ?: '-' }}</td>
        </tr>
        <tr>
            <td class="stack k">Layanan</td>
            <td class="stack stack-val v">{{ \App\Support\ServiceLabel::clean($transaction->service_name) }} ({{ strtoupper($transaction->kind) }})</td>
        </tr>
        <tr>
            <td class="stack k">Tujuan</td>
            <td class="stack stack-val v">{{ $transaction->target }}{{ $transaction->display_zone ? ' (Server: ' . $transaction->display_zone . ')' : '' }}</td>
        </tr>
        <tr>
            <td class="stack k">Kanal</td>
            <td class="stack stack-val v">{{ $transaction->channel === 'web' ? 'Storefront' : 'Input Admin' }}</td>
        </tr>
        <tr>
            <td class="stack k">Metode Bayar</td>
            <td class="stack stack-val v">{{ $transaction->payment_group ? ucwords(str_replace('_', ' ', $transaction->payment_group)) : ($transaction->payment_gateway ?: '-') }}</td>
        </tr>
        <tr>
            <td class="stack k">Status Bayar</td>
            <td class="stack stack-val v">{{ $transaction->payment_status }}</td>
        </tr>
        @if ($isQrisManual)
            <tr>
                <td class="stack k">Tujuan Bayar</td>
                <td class="stack stack-val v">
                    QRIS Manual{{ data_get($transaction->meta, 'qris_manual_merchant_name') ? ' — ' . data_get($transaction->meta, 'qris_manual_merchant_name') : '' }}
                    @if (data_get($transaction->meta, 'qris_manual_nmid'))
                        <br><span style="color:#b6c3d4;">NMID {{ data_get($transaction->meta, 'qris_manual_nmid') }}</span>
                    @endif
                </td>
            </tr>
        @elseif ($isManual && $transaction->manualTransferAccount)
            <tr>
                <td class="stack k">Rekening Tujuan</td>
                <td class="stack stack-val v">{{ $transaction->manualTransferAccount->bank_name }} — {{ $transaction->manualTransferAccount->account_number }}</td>
            </tr>
        @endif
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
            <td class="stack k" style="color:#ffffff;">Total</td>
            <td class="stack stack-val v">Rp{{ number_format($transaction->payment_amount, 0, ',', '.') }}</td>
        </tr>
    </table>

    @if ($isManual)
        <p style="margin:18px 0 0 0;color:#b6c3d4;">
            Pesanan ini dibayar lewat kanal manual, jadi belum ada konfirmasi otomatis dari sistem pembayaran.
            Pelanggan perlu mengirim bukti bayar terlebih dahulu, dan pesanan baru diteruskan ke penyedia layanan
            setelah Anda menyetujui buktinya di panel. Notifikasi baru akan masuk begitu bukti dikirim pelanggan.
        </p>
    @else
        <p style="margin:18px 0 0 0;color:#b6c3d4;">
            Pesanan ini {{ $transaction->payment_status === 'unpaid' ? 'masih menunggu pembayaran dari pelanggan' : 'sudah tercatat lunas' }}.
        </p>
    @endif

    <table role="presentation" cellpadding="0" cellspacing="0" border="0" class="btn cta-btn" style="margin:22px 0 0 0;">
        <tr>
            <td align="center" style="border-radius:8px;background:#6366f1;">
                <a href="{{ route('transactions.index') }}" target="_blank">Buka Panel Transaksi</a>
            </td>
        </tr>
    </table>
@endsection
