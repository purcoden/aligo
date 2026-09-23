@php
    $emailTitle = 'Konfirmasi Transfer Perlu Diverifikasi — ' . $transaction->reference;
    $badge = 'PERLU VERIFIKASI';
    $badgeSubtitle = 'Notifikasi Internal';
    $preheaderText = 'Pelanggan sudah mengonfirmasi transfer untuk pesanan ' . $transaction->reference . '.';
@endphp

@extends('emails.layouts.base')

@section('content')
    <p style="margin:0 0 16px 0;color:#b6c3d4;">
        Pelanggan sudah mengonfirmasi pembayaran transfer manual. Cocokkan data di bawah dengan mutasi rekening, lalu
        setujui atau tolak lewat panel transaksi.
    </p>

    @if ($transaction->is_late_payment)
        <p style="margin:0 0 16px 0;color:#ffb020;font-weight:600;">
            Pembayaran terlambat: bukti dikirim setelah batas waktu pesanan. Pastikan dana sudah masuk ke
            rekening/QRIS sebelum menyetujui. Pesanan tidak diproses otomatis.
        </p>
    @endif

    <table role="presentation" class="dtable" cellpadding="0" cellspacing="0">
        <tr>
            <td class="stack k">No. Referensi</td>
            <td class="stack stack-val v">{{ $transaction->reference }}</td>
        </tr>
        <tr>
            <td class="stack k">Pelanggan</td>
            <td class="stack stack-val v">{{ $transaction->buyer_name }}{{ $transaction->customer_id ? '' : ' (tamu)' }}</td>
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
            <td class="stack stack-val v">{{ \App\Support\ServiceLabel::clean($transaction->service_name) }}</td>
        </tr>
        <tr>
            <td class="stack k">Tujuan</td>
            <td class="stack stack-val v">{{ $transaction->target }}{{ $transaction->display_zone ? ' (Server: ' . $transaction->display_zone . ')' : '' }}</td>
        </tr>
        <tr>
            <td class="stack k">Tujuan Bayar</td>
            <td class="stack stack-val v">
                @if ($transaction->manualTransferAccount)
                    {{ $transaction->manualTransferAccount->bank_name }} — {{ $transaction->manualTransferAccount->account_number }}
                @else
                    {{-- QRIS manual: tidak ada rekening tujuan, QR-nya satu untuk semua transaksi. --}}
                    QRIS Manual{{ data_get($transaction->meta, 'qris_manual_merchant_name') ? ' — ' . data_get($transaction->meta, 'qris_manual_merchant_name') : '' }}
                @endif
            </td>
        </tr>
        @if ($transaction->payment_unique_code)
            <tr>
                <td class="stack k">Kode Unik</td>
                <td class="stack stack-val v">+Rp{{ number_format($transaction->payment_unique_code, 0, ',', '.') }}</td>
            </tr>
        @endif
        <tr class="total">
            <td class="stack k" style="color:#ffffff;">Tagihan</td>
            <td class="stack stack-val v">Rp{{ number_format($transaction->payment_amount, 0, ',', '.') }}</td>
        </tr>
    </table>

    <p style="margin:20px 0 8px 0;font-size:11px;font-weight:bold;letter-spacing:1px;color:#b6c3d4;">DATA YANG DIISI PELANGGAN</p>
    <table role="presentation" class="dtable" cellpadding="0" cellspacing="0">
        <tr>
            <td class="stack k">Nama pengirim</td>
            <td class="stack stack-val v">{{ $transaction->transfer_sender_name ?: '-' }}</td>
        </tr>
        <tr>
            <td class="stack k">Bank / e-wallet pengirim</td>
            <td class="stack stack-val v">{{ $transaction->transfer_sender_bank ?: '-' }}</td>
        </tr>
        <tr>
            <td class="stack k">Nominal ditransfer</td>
            <td class="stack stack-val v">Rp{{ number_format((int) $transaction->transfer_amount, 0, ',', '.') }}</td>
        </tr>
        <tr>
            <td class="stack k">Tanggal transfer</td>
            <td class="stack stack-val v">{{ optional($transaction->transferred_at)->translatedFormat('d F Y') ?: '-' }}</td>
        </tr>
        <tr>
            <td class="stack k">Waktu konfirmasi</td>
            <td class="stack stack-val v">{{ optional($transaction->payment_proof_uploaded_at)->translatedFormat('d F Y, H:i') }} WIB</td>
        </tr>
    </table>

    @if ($transaction->transfer_difference !== null && $transaction->transfer_difference !== 0)
        <div class="panel">
            <span class="badge badge-error">Selisih Nominal</span>
            <p style="color:#e2e8f0;">
                Nominal yang dikonfirmasi
                <strong style="color:#ffffff;">{{ $transaction->transfer_difference > 0 ? 'LEBIH' : 'KURANG' }}
                    Rp{{ number_format(abs($transaction->transfer_difference), 0, ',', '.') }}</strong>
                dari tagihan. Periksa mutasi sebelum menyetujui.
            </p>
        </div>
    @endif

    @if (filled($transaction->transfer_note))
        <p style="margin:16px 0 0 0;color:#b6c3d4;"><strong style="color:#ffffff;">Catatan pelanggan:</strong> {{ $transaction->transfer_note }}</p>
    @endif

    <p style="margin:16px 0 0 0;color:#b6c3d4;">
        Bukti transfernya terlampir di panel — buka detail transaksi, gambar tampil di bagian Verifikasi.
    </p>

    <table role="presentation" cellpadding="0" cellspacing="0" border="0" class="btn cta-btn" style="margin:22px 0 0 0;">
        <tr>
            <td align="center" style="border-radius:8px;background:#6366f1;">
                <a href="{{ route('transactions.index') }}" target="_blank">Buka Panel Transaksi</a>
            </td>
        </tr>
    </table>
@endsection
