@php
    $emailTitle = 'Saldo VIP Reseller Perlu Diisi — ' . $transaction->reference;
    $badge = 'SALDO KURANG';
    $badgeSubtitle = 'Notifikasi Internal';
    $preheaderText = 'Saldo VIP Reseller tidak mencukupi untuk memproses pesanan ' . $transaction->reference . '.';
@endphp

@extends('emails.layouts.base')

@section('content')
    <p style="margin:0 0 12px 0;color:#b6c3d4;">
        Pesanan ini <strong style="color:#ffffff;">sudah dibayar pelanggan</strong> lewat Tripay, tetapi belum bisa
        diteruskan ke VIP Reseller karena saldo reseller tidak mencukupi.
    </p>
    <p style="margin:0 0 16px 0;color:#b6c3d4;">
        Pesanan sengaja dibiarkan berstatus <strong style="color:#ffffff;">pending</strong>, bukan gagal — begitu
        saldo diisi, tekan <strong style="color:#ffffff;">Kirim Ulang</strong> di modul Transaksi dan pesanan akan
        diproses seperti biasa. Pelanggan tidak menerima pemberitahuan apa pun soal ini.
    </p>

    <table role="presentation" class="dtable" cellpadding="0" cellspacing="0">
        <tr>
            <td class="stack k">No. Referensi</td>
            <td class="stack stack-val v">{{ $transaction->reference }}</td>
        </tr>
        <tr>
            <td class="stack k">Pelanggan</td>
            <td class="stack stack-val v">{{ $transaction->customer_name ?: '-' }}</td>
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
            <td class="stack k">Kode Layanan</td>
            <td class="stack stack-val v">{{ $transaction->service_code }}</td>
        </tr>
        <tr>
            <td class="stack k">Tujuan</td>
            <td class="stack stack-val v">{{ $transaction->target }}{{ $transaction->display_zone ? ' (Server: ' . $transaction->display_zone . ')' : '' }}</td>
        </tr>
        <tr>
            <td class="stack k">Sudah Dibayar Pelanggan</td>
            <td class="stack stack-val v">Rp{{ number_format($transaction->sell_price, 0, ',', '.') }}</td>
        </tr>
        <tr class="total">
            <td class="stack k" style="color:#ffffff;">Modal Dibutuhkan</td>
            <td class="stack stack-val v">Rp{{ number_format($transaction->cost_price, 0, ',', '.') }}</td>
        </tr>
    </table>

    <div class="panel">
        <span class="badge badge-pending">Pesan Provider</span>
        <p style="color:#e2e8f0;">{{ $reason }}</p>
    </div>

    <table role="presentation" cellpadding="0" cellspacing="0" border="0" class="btn cta-btn" style="margin:22px 0 0 0;">
        <tr>
            <td align="center" style="border-radius:8px;background:#6366f1;">
                <a href="{{ route('transactions.show', $transaction) }}" target="_blank">Buka Pesanan Ini</a>
            </td>
        </tr>
    </table>
@endsection
