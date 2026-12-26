<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Token Listrik PLN — ALIGO</title>
</head>
<body style="margin:0;padding:0;background-color:#0b1120;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#e2e8f0;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#0b1120;padding:28px 16px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;background-color:#111827;border:1px solid #1f2937;border-radius:16px;overflow:hidden;">
                    <tr>
                        <td style="padding:24px 28px;background:linear-gradient(135deg,#0f172a 0%,#1d4ed8 100%);text-align:left;">
                            <div style="font-size:12px;font-weight:700;letter-spacing:0.08em;text-transform:uppercase;color:#93c5fd;">ALIGO TOP UP</div>
                            <h1 style="margin:6px 0 0;font-size:20px;font-weight:700;color:#ffffff;">Token Listrik PLN Anda Siap</h1>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:24px 28px;">
                            <p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#cbd5e1;">
                                Halo <strong style="color:#ffffff;">{{ $customerName }}</strong>, pembelian Token Listrik PLN Anda telah berhasil diproses. Berikut nomor token 20 digit Anda:
                            </p>

                            <div style="margin:18px 0 22px;padding:18px 16px;background-color:#0f172a;border:1px solid #2563eb;border-radius:12px;text-align:center;">
                                <div style="font-size:11px;font-weight:700;letter-spacing:0.08em;text-transform:uppercase;color:#93c5fd;margin-bottom:8px;">NOMOR TOKEN LISTRIK (20 DIGIT)</div>
                                <div style="font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:24px;font-weight:800;letter-spacing:0.06em;color:#38bdf8;word-break:break-all;">
                                    {{ $tokenFormatted }}
                                </div>
                            </div>

                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border-collapse:collapse;font-size:13.5px;margin-bottom:20px;">
                                <tr>
                                    <td style="padding:8px 0;color:#94a3b8;border-bottom:1px solid #1f2937;">ID Transaksi</td>
                                    <td style="padding:8px 0;color:#f8fafc;font-weight:600;text-align:right;border-bottom:1px solid #1f2937;">{{ $transaction->reference }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:8px 0;color:#94a3b8;border-bottom:1px solid #1f2937;">Nomor Meter / ID Pelanggan</td>
                                    <td style="padding:8px 0;color:#f8fafc;font-weight:600;text-align:right;border-bottom:1px solid #1f2937;">{{ $transaction->target }}</td>
                                </tr>
                                @if (!empty($segmentPower))
                                <tr>
                                    <td style="padding:8px 0;color:#94a3b8;border-bottom:1px solid #1f2937;">Tarif / Daya</td>
                                    <td style="padding:8px 0;color:#f8fafc;font-weight:600;text-align:right;border-bottom:1px solid #1f2937;">{{ $segmentPower }}</td>
                                </tr>
                                @endif
                                <tr>
                                    <td style="padding:8px 0;color:#94a3b8;border-bottom:1px solid #1f2937;">Nominal Token</td>
                                    <td style="padding:8px 0;color:#f8fafc;font-weight:600;text-align:right;border-bottom:1px solid #1f2937;">{{ $transaction->service_name }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:8px 0;color:#94a3b8;">Tanggal Transaksi</td>
                                    <td style="padding:8px 0;color:#f8fafc;font-weight:600;text-align:right;">{{ ($transaction->last_status_at ?? $transaction->updated_at ?? now())->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</td>
                                </tr>
                            </table>

                            <div style="padding:14px 16px;background-color:#1e293b;border-radius:10px;margin-bottom:20px;">
                                <div style="font-size:12.5px;font-weight:700;color:#f8fafc;margin-bottom:6px;">Cara Memasukkan Token ke Meteran PLN:</div>
                                <ol style="margin:0;padding-left:18px;font-size:13px;line-height:1.6;color:#cbd5e1;">
                                    <li>Ketik <strong>20 digit nomor token</strong> di atas pada keypad meteran listrik Anda.</li>
                                    <li>Tekan tombol <strong>Enter</strong> (ikon panah masuk / tombol hijau).</li>
                                    <li>Tunggu hingga layar meteran menampilkan tulisan <strong>BENAR / ACCEPT</strong> dan kWh bertambah.</li>
                                </ol>
                            </div>

                            <div style="text-align:center;">
                                <a href="{{ $orderUrl }}" style="display:inline-block;padding:11px 22px;background-color:#2563eb;color:#ffffff;text-decoration:none;border-radius:10px;font-size:13.5px;font-weight:600;">Lihat Detail Pesanan</a>
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:16px 28px;background-color:#0f172a;border-top:1px solid #1f2937;font-size:12px;color:#64748b;text-align:center;">
                            Email ini dikirim otomatis oleh ALIGO (aligo.id). Simpan email ini sebagai bukti pembelian Anda.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
