@php
    use App\Models\VipTransaction;

    $isManual = $transaction->payment_group === VipTransaction::GROUP_MANUAL_TRANSFER;
    $account = $transaction->manualTransferAccount;
@endphp
<!DOCTYPE html
    PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml" lang="id">

<head>
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="x-apple-disable-message-reformatting" />
    <meta name="color-scheme" content="dark" />
    <meta name="supported-color-schemes" content="dark" />
    <title>Detail Pesanan {{ $transaction->reference }}</title>
    <!--[if mso]>
<style type="text/css">
body,table,td,a,p,span{font-family:Arial,Helvetica,sans-serif !important;}
</style>
<![endif]-->
    <style type="text/css">
        body {
            margin: 0;
            padding: 0;
            width: 100% !important;
            background: #05070c;
        }

        img {
            border: 0;
            outline: none;
            text-decoration: none;
            -ms-interpolation-mode: bicubic;
            display: block;
        }

        table {
            border-collapse: collapse !important;
        }

        a {
            color: #8a2be2;
        }

        .lbl {
            color: #8f98a8;
        }

        @media only screen and (max-width:620px) {
            .wrap {
                width: 100% !important;
            }

            .px {
                padding-left: 22px !important;
                padding-right: 22px !important;
            }

            .h1 {
                font-size: 24px !important;
            }

            .amount {
                font-size: 28px !important;
            }

            .acct {
                font-size: 22px !important;
                letter-spacing: 1px !important;
            }

            .stack {
                display: block !important;
                width: 100% !important;
            }

            .stack-val {
                padding-top: 4px !important;
                padding-left: 0 !important;
                text-align: left !important;
            }

            .btn a {
                display: block !important;
            }

            .site {
                font-size: 11px !important;
                letter-spacing: 3px !important;
            }

            .footcol {
                display: block !important;
                width: 100% !important;
                text-align: center !important;
                padding: 0 0 14px 0 !important;
            }

            .footcol table {
                float: none !important;
                margin: 0 auto !important;
            }
        }
    </style>
</head>

<body style="margin:0;padding:0;background:#05070c;">

    <div
        style="display:none;font-size:1px;line-height:1px;max-height:0;max-width:0;opacity:0;overflow:hidden;mso-hide:all;">
        Pesanan {{ $transaction->reference }} menunggu penyelesaian
        Rp{{ number_format($transaction->payment_amount, 0, ',', '.') }}@if ($transaction->payment_expired_at)
            . Batas waktu {{ $transaction->payment_expired_at->translatedFormat('d F Y, H:i') }} WIB.
        @endif
    </div>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"
        style="background:#05070c;">
        <tr>
            <td align="center" style="padding:24px 12px 36px 12px;">

                <table role="presentation" class="wrap" width="600" cellpadding="0" cellspacing="0" border="0"
                    style="width:600px;max-width:600px;background:#090c15;border-radius:12px;overflow:hidden;box-shadow: 0 10px 30px rgba(0,0,0,0.5);">

                    <!-- ============ HEADER SECTION ============ -->
                    <tr>
                        <td class="px"
                            style="background:#0f172a;padding:24px 32px;border-bottom: 2px solid #334155;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td align="left" style="vertical-align:middle;">
                                        <img src="https://aligo.id/assets/images/general/logo.webp" width="120"
                                            alt="{{ config('app.name') }}" style="display:block;border:0;" />
                                    </td>
                                    <td align="right"
                                        style="vertical-align:middle;font-family:'Segoe UI',Arial,sans-serif;">
                                        <span
                                            style="font-size:24px;font-weight:900;color:#ffffff;letter-spacing:2px;display:block;">INVOICE</span>
                                        <span
                                            style="font-size:12px;color:#94a3b8;letter-spacing:1px;display:block;margin-top:2px;">Rincian
                                            Pesanan</span>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <!-- Brand & Date Header Section -->
                    <tr>
                        <td class="px" style="padding:20px 32px 0 32px;background:#090c15;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td align="right"
                                        style="vertical-align:middle;font-family:'Segoe UI',Arial,sans-serif;font-size:12px;color:#94a3b8;line-height:1.5;">
                                        <strong style="color:#ffffff;">TANGGAL:</strong>
                                        {{ optional($transaction->created_at)->translatedFormat('d M Y') ?? date('d M Y') }}<br />
                                        <strong style="color:#ffffff;">PELANGGAN:</strong>
                                        {{ strtoupper($transaction->buyer_name) }}
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <!-- ============ ISI ============ -->
                    <tr>
                        <td class="px" style="padding:18px 32px 0 32px;background:#090c15;">
                            <p
                                style="margin:0;font-family:'Segoe UI',Arial,sans-serif;font-size:15px;line-height:1.6;color:#e6e9f0;">
                                Halo <strong style="color:#ffffff;">{{ $transaction->buyer_name }}</strong>,
                            </p>
                            <p
                                style="margin:10px 0 0 0;font-family:'Segoe UI',Arial,sans-serif;font-size:14px;line-height:1.7;color:#94a3b8;">
                                Terima kasih telah bertransaksi di {{ config('app.name') }}. Pesanan Anda telah berhasil
                                dibuat dan menunggu pembayaran.
                            </p>
                        </td>
                    </tr>

                    <!-- Detail Pesanan -->
                    <tr>
                        <td class="px" style="padding:24px 32px 0 32px;background:#090c15;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"
                                style="border-radius:8px;overflow:hidden;background:#0f1422;border:1px solid #1e293b;">
                                <tr style="background:#1e293b;">
                                    <td
                                        style="padding:12px 16px;font-family:'Segoe UI',Arial,sans-serif;font-size:12px;font-weight:bold;color:#ffffff;letter-spacing:1px;">
                                        DESKRIPSI ITEM</td>
                                    <td align="right"
                                        style="padding:12px 16px;font-family:'Segoe UI',Arial,sans-serif;font-size:12px;font-weight:bold;color:#ffffff;letter-spacing:1px;">
                                        RINCIAN / HARGA</td>
                                </tr>

                                <tr>
                                    <td class="stack lbl" width="45%"
                                        style="padding:14px 16px;background:#0d111a;font-family:'Segoe UI',Arial,sans-serif;font-size:13px;color:#94a3b8;border-bottom:1px solid #1a2035;">
                                        No. Referensi</td>
                                    <td class="stack stack-val" align="right"
                                        style="padding:14px 16px;background:#0d111a;font-family:'Segoe UI',Arial,sans-serif;font-size:13px;color:#ffffff;font-weight:600;border-bottom:1px solid #1a2035;">
                                        {{ $transaction->reference }}</td>
                                </tr>

                                <tr>
                                    <td class="stack lbl" width="45%"
                                        style="padding:14px 16px;background:#111625;font-family:'Segoe UI',Arial,sans-serif;font-size:13px;color:#94a3b8;border-bottom:1px solid #1a2035;">
                                        Layanan</td>
                                    <td class="stack stack-val" align="right"
                                        style="padding:14px 16px;background:#111625;font-family:'Segoe UI',Arial,sans-serif;font-size:13px;color:#ffffff;font-weight:600;border-bottom:1px solid #1a2035;">
                                        {{ \App\Support\ServiceLabel::clean($transaction->service_name) }}</td>
                                </tr>

                                <tr>
                                    <td class="stack lbl" width="45%"
                                        style="padding:14px 16px;background:#0d111a;font-family:'Segoe UI',Arial,sans-serif;font-size:13px;color:#94a3b8;border-bottom:1px solid #1a2035;">
                                        Tujuan</td>
                                    <td class="stack stack-val" align="right"
                                        style="padding:14px 16px;background:#0d111a;font-family:'Segoe UI',Arial,sans-serif;font-size:13px;color:#ffffff;font-weight:600;border-bottom:1px solid #1a2035;">
                                        {{ $transaction->target }}{{ $transaction->zone ? ' (Zone: ' . $transaction->zone . ')' : '' }}
                                    </td>
                                </tr>

                                <tr>
                                    <td class="stack lbl" width="45%"
                                        style="padding:14px 16px;background:#111625;font-family:'Segoe UI',Arial,sans-serif;font-size:13px;color:#94a3b8;border-bottom:1px solid #1a2035;">
                                        Harga produk</td>
                                    <td class="stack stack-val" align="right"
                                        style="padding:14px 16px;background:#111625;font-family:'Segoe UI',Arial,sans-serif;font-size:13px;color:#ffffff;font-weight:600;border-bottom:1px solid #1a2035;">
                                        Rp{{ number_format($transaction->sell_price, 0, ',', '.') }}</td>
                                </tr>

                                @if ($transaction->payment_fee > 0)
                                    <tr>
                                        <td class="stack lbl" width="45%"
                                            style="padding:14px 16px;background:#0d111a;font-family:'Segoe UI',Arial,sans-serif;font-size:13px;color:#94a3b8;border-bottom:1px solid #1a2035;">
                                            Biaya layanan</td>
                                        <td class="stack stack-val" align="right"
                                            style="padding:14px 16px;background:#0d111a;font-family:'Segoe UI',Arial,sans-serif;font-size:13px;color:#ffffff;font-weight:600;border-bottom:1px solid #1a2035;">
                                            Rp{{ number_format($transaction->payment_fee, 0, ',', '.') }}</td>
                                    </tr>
                                @endif

                                <tr>
                                    <td class="stack lbl" width="45%"
                                        style="padding:16px 16px;background:#161c2e;font-family:'Segoe UI',Arial,sans-serif;font-size:14px;font-weight:bold;color:#ffffff;">
                                        Total Bayar</td>
                                    <td class="stack stack-val" align="right"
                                        style="padding:16px 16px;background:#161c2e;font-family:'Segoe UI',Arial,sans-serif;font-size:16px;font-weight:bold;color:#00e676;">
                                        Rp{{ number_format($transaction->payment_amount, 0, ',', '.') }}</td>
                                </tr>

                            </table>
                        </td>
                    </tr>

                    @if ($isManual && $account)
                        <!-- Rekening Transfer Manual -->
                        <tr>
                            <td class="px" style="padding:28px 32px 0 32px;background:#090c15;">
                                <p
                                    style="margin:0 0 12px 0;font-family:'Segoe UI',Arial,sans-serif;font-size:14px;font-weight:bold;color:#ffffff;letter-spacing:0.5px;">
                                    INFORMASI PEMBAYARAN:
                                </p>

                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0"
                                    border="0"
                                    style="background:#0f1422;border:1px solid #1e293b;border-radius:10px;">
                                    <tr>
                                        <td style="padding:20px 22px;">
                                            <p
                                                style="margin:0;font-family:'Segoe UI',Arial,sans-serif;font-size:11px;letter-spacing:1.5px;color:#94a3b8;font-weight:bold;">
                                                {{ strtoupper($account->bank_name) }}
                                            </p>
                                            <p class="acct"
                                                style="margin:8px 0 0 0;font-family:'Segoe UI',Arial,sans-serif;font-size:26px;font-weight:bold;letter-spacing:3px;color:#ffffff;">
                                                {{ $account->account_number }}
                                            </p>
                                            <p
                                                style="margin:8px 0 0 0;font-family:'Segoe UI',Arial,sans-serif;font-size:13px;color:#cbd5e1;">
                                                a.n. {{ $account->account_holder }}
                                            </p>
                                        </td>
                                    </tr>
                                </table>
                            </td>
                        </tr>

                        <!-- Nominal Transfer Manual -->
                        <tr>
                            <td class="px" style="padding:24px 32px 0 32px;background:#090c15;">
                                <p
                                    style="margin:0;font-family:'Segoe UI',Arial,sans-serif;font-size:11px;letter-spacing:1.4px;color:#94a3b8;font-weight:bold;">
                                    NOMINAL PEMBAYARAN
                                </p>
                                <p class="amount"
                                    style="margin:6px 0 0 0;font-family:'Segoe UI',Arial,sans-serif;font-size:34px;font-weight:800;color:#00e676;">
                                    Rp{{ number_format($transaction->payment_amount, 0, ',', '.') }}
                                </p>
                                <p
                                    style="margin:14px 0 0 0;font-family:'Segoe UI',Arial,sans-serif;font-size:13px;line-height:1.7;color:#94a3b8;">
                                    Mohon selesaikan dengan <strong style="color:#ffffff;">nominal presisi</strong>
                                    sesuai yang tertera di atas untuk mempercepat verifikasi otomatis.
                                </p>
                                @if ($transaction->payment_expired_at)
                                    <p
                                        style="margin:12px 0 0 0;font-family:'Segoe UI',Arial,sans-serif;font-size:13px;line-height:1.7;color:#94a3b8;">
                                        Selesaikan konfirmasi sebelum <strong
                                            style="color:#ff4757;">{{ $transaction->payment_expired_at->translatedFormat('d F Y, H:i') }}
                                            WIB</strong>.
                                    </p>
                                @endif
                            </td>
                        </tr>

                        <!-- CTA Manual Transfer -->
                        <tr>
                            <td class="px" style="padding:28px 32px 0 32px;background:#090c15;">
                                <table role="presentation" cellpadding="0" cellspacing="0" border="0"
                                    class="btn">
                                    <tr>
                                        <td align="center" style="border-radius:8px;background:#6366f1;">
                                            <a href="{{ $payUrl }}" target="_blank"
                                                style="display:inline-block;padding:14px 32px;font-family:'Segoe UI',Arial,sans-serif;font-size:14px;font-weight:bold;color:#ffffff;text-decoration:none;border-radius:8px;letter-spacing:0.5px;">
                                                Konfirmasi Pembayaran
                                            </a>
                                        </td>
                                    </tr>
                                </table>
                            </td>
                        </tr>

                        <!-- Instruksi Lanjutan Transfer Manual -->
                        <tr>
                            <td class="px" style="padding:20px 32px 20px 32px;background:#090c15;">
                                <p
                                    style="margin:0;font-family:'Segoe UI',Arial,sans-serif;font-size:12px;line-height:1.7;color:#64748b;">
                                    Setelah melakukan transaksi, buka tautan di atas untuk mengunggah bukti pembayaran
                                    agar pesanan Anda dapat segera diproses oleh tim kami.
                                </p>
                            </td>
                        </tr>
                    @else
                        <!-- Skenario Pembayaran Otomatis (VA / QRIS / Payment Gateway) -->
                        @if ($transaction->payment_expired_at)
                            <tr>
                                <td class="px" style="padding:24px 32px 0 32px;background:#090c15;">
                                    <p
                                        style="margin:0;font-family:'Segoe UI',Arial,sans-serif;font-size:13px;line-height:1.7;color:#94a3b8;">
                                        Selesaikan transaksi Anda sebelum <strong
                                            style="color:#ff4757;">{{ $transaction->payment_expired_at->translatedFormat('d F Y, H:i') }}
                                            WIB</strong>.
                                    </p>
                                </td>
                            </tr>
                        @endif

                        <!-- CTA Gateway -->
                        <tr>
                            <td class="px" style="padding:28px 32px 0 32px;background:#090c15;">
                                <table role="presentation" cellpadding="0" cellspacing="0" border="0"
                                    class="btn">
                                    <tr>
                                        <td align="center" style="border-radius:8px;background:#6366f1;">
                                            <a href="{{ $payUrl }}" target="_blank"
                                                style="display:inline-block;padding:14px 32px;font-family:'Segoe UI',Arial,sans-serif;font-size:14px;font-weight:bold;color:#ffffff;text-decoration:none;border-radius:8px;letter-spacing:0.5px;">
                                                Petunjuk Pembayaran
                                            </a>
                                        </td>
                                    </tr>
                                </table>
                            </td>
                        </tr>

                        <!-- Instruksi Pembayaran Otomatis -->
                        <tr>
                            <td class="px" style="padding:20px 32px 20px 32px;background:#090c15;">
                                <p
                                    style="margin:0;font-family:'Segoe UI',Arial,sans-serif;font-size:12px;line-height:1.7;color:#64748b;">
                                    Halaman di atas berisi informasi kode instruksi pembayaran sesuai metode yang Anda
                                    pilih. Pesanan akan otomatis diproses setelah transaksi berhasil.
                                </p>
                            </td>
                        </tr>
                    @endif

                    <!-- TERMS AND CONDITIONS SECTION -->
                    <tr>
                        <td class="px" style="padding:10px 32px 20px 32px;background:#090c15;">
                            <p
                                style="margin:0 0 6px 0;font-family:'Segoe UI',Arial,sans-serif;font-size:11px;font-weight:bold;letter-spacing:1px;color:#94a3b8;">
                                SYARAT & KETENTUAN:
                            </p>
                            <p
                                style="margin:0;font-family:'Segoe UI',Arial,sans-serif;font-size:11px;line-height:1.6;color:#475569;">
                                Pastikan ID Akun dan Zone ID yang dimasukkan sudah sesuai. Transaksi yang sudah diproses
                                tidak dapat dibatalkan atau diubah.
                            </p>
                        </td>
                    </tr>

                    <!-- FOOTER -->
                    <tr>
                        <td class="px" style="padding:24px 32px;background:#06080e;border-top:1px solid #1e293b;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0"
                                border="0">
                                <tr>
                                    <td align="center"
                                        style="font-family:'Segoe UI',Arial,sans-serif;font-size:13px;letter-spacing:3px;color:#cbd5e1;font-weight:600;">
                                        <a href="{{ config('app.url') }}" target="_blank"
                                            style="color:#cbd5e1;text-decoration:none;">ALIGO.ID</a>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                </table>

                <!-- Legal Notice -->
                <table role="presentation" class="wrap" width="600" cellpadding="0" cellspacing="0"
                    border="0" style="width:600px;max-width:600px;">
                    <tr>
                        <td class="px" align="center" style="padding:16px 32px 0 32px;">
                            <p
                                style="margin:0;font-family:'Segoe UI',Arial,sans-serif;font-size:12px;line-height:1.7;color:#475569;">
                                Email ini dikirim otomatis oleh {{ config('app.name') }}. Butuh bantuan? Silakan
                                hubungi tim layanan pelanggan kami.
                            </p>
                        </td>
                    </tr>
                </table>

            </td>
        </tr>
    </table>

</body>

</html>
