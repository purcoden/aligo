@php
    $isDone = $transaction->status === 'success';
    $emailTitle = 'Pesanan ' . $transaction->reference . ' Sedang Diproses';
    $badge = $isDone ? 'BERHASIL' : 'DIPROSES';
    $badgeSubtitle = 'Status Pesanan';
    $preheaderText = 'Pembayaran pesanan ' . $transaction->reference . ' sudah diterima dan sedang diproses.';
    $waMessage = "Halo Aligo, saya ingin menanyakan status pesanan dengan nomor referensi {$transaction->reference}.";
@endphp

@extends('emails.layouts.base')

@section('content')
    <p style="margin:0;">Halo <strong style="color:#ffffff;">{{ $transaction->buyer_name }}</strong>,</p>
    <p style="margin:10px 0 0 0;color:#b6c3d4;">
        Pembayaran Anda sudah kami terima dan pesanan sedang diproses oleh sistem kami.
    </p>

    <table role="presentation" class="dtable" cellpadding="0" cellspacing="0" style="margin-top:20px;">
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
        <tr class="total">
            <td class="stack k" style="color:#ffffff;">Jumlah Dibayar</td>
            <td class="stack stack-val v">Rp{{ number_format($transaction->sell_price, 0, ',', '.') }}</td>
        </tr>
        <tr>
            <td class="stack k">Status</td>
            <td class="stack stack-val v">
                <span class="badge {{ $isDone ? 'badge-success' : 'badge-pending' }}">{{ $isDone ? 'Berhasil' : 'Sedang diproses' }}</span>
            </td>
        </tr>
    </table>

    @if (!$isDone)
        <p style="margin:20px 0 0 0;color:#b6c3d4;">
            Proses biasanya selesai dalam beberapa menit. Anda dapat memeriksa status terbaru kapan saja menggunakan
            nomor referensi di atas.
        </p>
    @else
        <p style="margin:20px 0 0 0;color:#b6c3d4;">
            Pesanan Anda telah berhasil diselesaikan. Terima kasih telah berbelanja di {{ config('app.name') }}.
        </p>
    @endif
@endsection
