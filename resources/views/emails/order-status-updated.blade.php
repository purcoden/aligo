@php
    $brandName     = config('storefront.brand', 'ALIGO');
    $isSuccess     = isset($isSuccess) ? (bool) $isSuccess : $transaction->isEffectivelySuccess();
    $isCorrection  = (bool) ($isCorrection ?? false);
    $wasPaid       = $transaction->payment_status === \App\Models\VipTransaction::PAY_PAID;
    $productPrice  = (int) $transaction->sell_price;
    $serviceFee    = (int) $transaction->payment_fee;
    $displayAmount = $transaction->payment_amount > 0 ? (int) $transaction->payment_amount : $productPrice;
    $completedAt   = $completedAt ?? $transaction->effectiveFinishedAt();
    $providerSn    = $providerSn ?? ($isSuccess ? $transaction->effectiveProviderSn() : null);
    $showSnRow     = $isSuccess && empty($plnToken['formatted']) && filled($providerSn) && (($result['type'] ?? 'STATUS_ONLY') === 'STATUS_ONLY');
    $refundUrl     = $refundPolicyUrl ?? url('/refund-policy');
    $hasPlnToken   = $isSuccess && !empty($plnToken['formatted']);
    $hasPlnPostpaid = $isSuccess && !empty($plnPostpaid);
    $buyerDisplay  = $plnCustomerName ?: ($transaction->buyer_name ?: 'Pelanggan');

    $emailTitle    = $hasPlnToken
        ? 'Token Listrik PLN — ' . $transaction->reference
        : ($hasPlnPostpaid
            ? 'Tagihan Listrik PLN Lunas — ' . $transaction->reference
            : (($isSuccess ? 'Pembelian Berhasil' : 'Pesanan Belum Berhasil') . ' — ' . $transaction->reference));
    $badge         = $isSuccess ? 'PEMBELIAN BERHASIL' : 'PESANAN GAGAL';
    $badgeSubtitle = 'Status Pesanan';
    $preheaderText = $hasPlnToken
        ? 'Token Listrik PLN 20 digit kamu untuk pesanan ' . $transaction->reference . ' sudah siap digunakan.'
        : ($isSuccess
            ? 'Pembelian kamu untuk pesanan ' . $transaction->reference . ' sudah berhasil diproses.'
            : 'Pesanan ' . $transaction->reference . ' belum berhasil diproses. Periksa detail transaksi di dalam email ini.');
    $waMessage     = $isSuccess
        ? "Halo {$brandName}, saya ingin menanyakan pesanan dengan nomor referensi {$transaction->reference}."
        : "Halo {$brandName}, pesanan saya dengan nomor referensi {$transaction->reference} belum berhasil diproses. Mohon bantuannya.";
@endphp

@extends('emails.layouts.base')

@section('content')
    <p style="margin:0;">Halo <strong style="color:#F5F5F5;">{{ $buyerDisplay }}</strong>,</p>

    @if ($hasPlnToken)
        <p style="margin:10px 0 0 0;color:#B7B4B4;">
            Pembelian Token Listrik PLN kamu sudah berhasil. Berikut nomor token 20 digit yang bisa langsung dimasukkan ke meteran listrik.
        </p>

        <div class="panel" style="margin-top:18px;border-color:#38BDF8;background-color:#0B1E30;text-align:center;">
            <p style="margin:0;font-size:11px;font-weight:700;letter-spacing:1px;color:#93C5FD;">NOMOR TOKEN LISTRIK (20 DIGIT)</p>
            <p class="code-token" style="margin:10px 0 0 0;font-family:'Courier New',Courier,monospace;font-size:21px;font-weight:800;letter-spacing:1.2px;color:#38BDF8;word-break:break-word;user-select:all;-webkit-user-select:all;">
                {{ $plnToken['formatted'] }}
            </p>
            <p style="margin:8px 0 0 0;font-size:11.5px;line-height:1.5;color:#94A3B8;">
                Pilih atau tekan dan tahan token untuk menyalin, atau salin cepat lewat tombol <strong style="color:#E2E8F0;">Lihat Detail Pesanan</strong> di bawah.
            </p>
        </div>

        <div class="panel" style="margin-top:14px;border-color:#26384B;background-color:#112334;">
            <p style="margin:0;font-size:12px;font-weight:700;color:#F5F5F5;">Cara Memasukkan Token ke Meteran PLN:</p>
            <ol style="margin:8px 0 0 0;padding-left:18px;font-size:13px;line-height:1.6;color:#CBD5E1;">
                <li>Ketik <strong>20 digit nomor token</strong> di atas pada keypad meteran listrik.</li>
                <li>Tekan tombol <strong>Enter</strong> (ikon panah masuk / tombol hijau).</li>
                <li>Tunggu layar meteran menampilkan <strong>BENAR / ACCEPT</strong> dan kWh bertambah.</li>
            </ol>
        </div>
    @elseif ($isSuccess)
        @if ($isCorrection)
            <p style="margin:10px 0 0 0;color:#B7B4B4;">
                Mohon maaf atas ketidaksesuaian nomor referensi dan nominal pada email pemberitahuan sebelumnya. Berikut adalah bukti konfirmasi resmi yang benar untuk pesanan asli kamu <strong style="color:#F5F5F5;">{{ $transaction->reference }}</strong>. Tidak ada transaksi atau tagihan tambahan — pesanan kamu sudah berhasil diproses.
            </p>
        @else
            <p style="margin:10px 0 0 0;color:#B7B4B4;">
                Pembelian kamu berhasil. Berikut informasi produk yang kamu terima untuk pesanan <strong style="color:#F5F5F5;">{{ $transaction->reference }}</strong>.
            </p>
        @endif
    @else
        <p style="margin:10px 0 0 0;color:#B7B4B4;">
            Pesanan kamu dengan nomor referensi <strong style="color:#F5F5F5;">{{ $transaction->reference }}</strong> belum berhasil diproses. Periksa detail transaksi berikut untuk mengetahui langkah selanjutnya.
        </p>
    @endif

    <p style="margin:22px 0 8px 0;font-size:11px;font-weight:700;letter-spacing:1px;color:#C6C62A;">DETAIL TRANSAKSI</p>
    <table role="presentation" class="dtable" cellpadding="0" cellspacing="0">
        <tr>
            <td class="stack k">No. Referensi</td>
            <td class="stack stack-val v">{{ $transaction->reference }}</td>
        </tr>
        <tr>
            <td class="stack k">Produk</td>
            <td class="stack stack-val v">{{ \App\Support\ServiceLabel::clean($transaction->service_name) }}</td>
        </tr>
        <tr>
            <td class="stack k">{{ ($hasPlnToken || $hasPlnPostpaid) ? 'Nomor Meter / ID Pelanggan' : 'Tujuan' }}</td>
            <td class="stack stack-val v">{{ $transaction->target }}{{ $transaction->display_zone ? ' (Server: ' . $transaction->display_zone . ')' : '' }}</td>
        </tr>
        @if (!empty($plnCustomerName))
            <tr>
                <td class="stack k">Nama Pelanggan PLN</td>
                <td class="stack stack-val v">{{ $plnCustomerName }}</td>
            </tr>
        @endif
        @if (!empty($plnSegmentPower))
            <tr>
                <td class="stack k">Tarif / Daya</td>
                <td class="stack stack-val v">{{ $plnSegmentPower }}</td>
            </tr>
        @endif
        @if ($hasPlnPostpaid && !empty($plnPostpaid['period']))
            <tr>
                <td class="stack k">Periode Tagihan</td>
                <td class="stack stack-val v">{{ $plnPostpaid['period'] }}</td>
            </tr>
        @endif
        @if ($completedAt)
            <tr>
                <td class="stack k">Tanggal Transaksi</td>
                <td class="stack stack-val v">{{ $completedAt->timezone('Asia/Jakarta')->translatedFormat('d F Y, H:i') }} WIB</td>
            </tr>
        @endif
        <tr>
            <td class="stack k">Status</td>
            <td class="stack stack-val v">
                <span class="badge {{ $isSuccess ? 'badge-success' : 'badge-error' }}">{{ $isSuccess ? 'Berhasil' : 'Belum Berhasil' }}</span>
            </td>
        </tr>
        @if ($showSnRow)
            <tr>
                <td class="stack k">Serial Number (SN)</td>
                <td class="stack stack-val v" style="font-family:'Courier New',Courier,monospace;word-break:break-word;">{{ $providerSn }}</td>
            </tr>
        @endif
        <tr>
            <td class="stack k">Harga Produk</td>
            <td class="stack stack-val v">Rp{{ number_format($productPrice, 0, ',', '.') }}</td>
        </tr>
        <tr>
            <td class="stack k">Biaya Layanan</td>
            <td class="stack stack-val v">Rp{{ number_format($serviceFee, 0, ',', '.') }}</td>
        </tr>
        <tr class="total">
            <td class="stack k" style="color:#F5F5F5;">Total Pembayaran</td>
            <td class="stack stack-val v">Rp{{ number_format($displayAmount, 0, ',', '.') }}</td>
        </tr>
    </table>

    @if ($isSuccess && !$hasPlnToken)
        @include('emails.partials.fulfillment-result', ['result' => $result, 'includeSecrets' => $includeSecrets])
    @endif

    @if (!$isSuccess)
        <div class="panel" style="margin-top:20px;border-color:#B42D6C;background-color:#2E1120;">
            <p style="margin:0;font-size:12px;font-weight:700;letter-spacing:0.8px;color:#F9A8D4;">LANGKAH SELANJUTNYA</p>
            <p style="margin:8px 0 0 0;font-size:13.5px;line-height:1.6;color:#F5F5F5;">
                @if ($wasPaid)
                    Pembayaran kamu sudah tercatat di sistem. Tim kami akan membantu memeriksa transaksi ini dan menindaklanjuti sesuai
                    <a href="{{ $refundUrl }}" target="_blank" style="color:#C6C62A;text-decoration:underline;">Kebijakan {{ $brandName }}</a>.
                @else
                    Belum ada pembayaran yang tercatat untuk pesanan ini. Jika kamu merasa sudah melakukan pembayaran, hubungi tim bantuan kami dengan menyertakan nomor referensi di atas.
                @endif
            </p>
        </div>
    @endif

    <table role="presentation" cellpadding="0" cellspacing="0" border="0" class="btn cta-btn" style="margin:22px 0 0 0;">
        <tr>
            <td align="center" style="border-radius:8px;background-color:#C6C62A;">
                <a href="{{ $resultUrl ?: $invoiceUrl }}" target="_blank" style="color:#10242C;text-decoration:none;">Lihat Detail Pesanan</a>
            </td>
        </tr>
    </table>
@endsection
