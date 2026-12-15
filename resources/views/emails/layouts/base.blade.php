@php
    /*
    | Kerangka HTML bersama untuk SEMUA email Aligo — dipakai lewat
    | @extends('emails.layouts.base'), bukan komponen mail::message Markdown.
    | Setiap email pemanggil mengisi:
    |   $emailTitle      : <title> tab email (wajib)
    |   $badge            : label besar di kop kanan, mis. "INVOICE" (wajib)
    |   $badgeSubtitle     : sub-label di bawah badge (opsional)
    |   $preheaderText    : teks preview singkat di inbox (opsional)
    |   $waMessage        : teks WhatsApp siap-kirim (opsional). Kalau diisi,
    |                       footer menampilkan tombol "Chat via WhatsApp" ke
    |                       config('mail-notifications.whatsapp_number') dengan
    |                       pesan ini sudah terisi otomatis. TIDAK diisi untuk
    |                       email notifikasi INTERNAL admin — WhatsApp CTA
    |                       hanya relevan untuk email yang dibaca pelanggan.
    |   @section('content'): isi utama.
    |
    | Satu sumber kebenaran styling supaya SEMUA email Aligo konsisten —
    | jangan salin blok <style> ini ke view lain, extend layout ini.
    */
    $waNumber = config('mail-notifications.whatsapp_number');
    $waLink = $waMessage ?? null;
    $waHref = $waLink ? 'https://wa.me/' . $waNumber . '?text=' . rawurlencode($waLink) : null;
@endphp
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml" lang="id">

<head>
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="x-apple-disable-message-reformatting" />
    <meta name="color-scheme" content="dark" />
    <meta name="supported-color-schemes" content="dark" />
    <title>{{ $emailTitle }}</title>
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
            color: #b6c3d4;
        }

        .badge {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 999px;
            font-family: 'Segoe UI', Arial, sans-serif;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.6px;
        }

        .badge-success {
            background: rgba(0, 230, 118, 0.14);
            color: #00e676;
        }

        .badge-error {
            background: rgba(239, 68, 68, 0.14);
            color: #ff6b6b;
        }

        .badge-pending {
            background: rgba(245, 158, 11, 0.14);
            color: #f59e0b;
        }

        /* Tabel label/nilai dipakai di seluruh email — satu gaya konsisten.
           Tanpa garis pemisah antar-baris: ritme dijaga lewat padding, bukan border. */
        .dtable {
            width: 100%;
            border-collapse: separate !important;
            border-spacing: 0;
            background: #0f1422;
            border-radius: 12px;
            font-family: 'Segoe UI', Arial, sans-serif;
            font-size: 13.5px;
            line-height: 1.55;
            table-layout: fixed;
        }

        .dtable td {
            padding: 9px 20px;
            vertical-align: top;
            word-wrap: break-word;
            overflow-wrap: break-word;
            word-break: normal;
        }

        .dtable tr:first-child td {
            padding-top: 20px;
        }

        .dtable tr:last-child td {
            padding-bottom: 20px;
        }

        .dtable td.k {
            color: #b6c3d4;
            width: 32%;
            padding-right: 12px;
        }

        .dtable td.v {
            color: #ffffff;
            font-weight: 600;
            text-align: right;
            padding-left: 12px;
        }

        .dtable tr.total td {
            background: #161c2e;
            padding-top: 16px;
            padding-bottom: 16px;
            font-weight: bold;
        }

        .dtable tr.total td.k {
            border-radius: 0 0 0 12px;
        }

        .dtable tr.total td.v {
            color: #00e676;
            font-size: 15px;
            border-radius: 0 0 12px 0;
        }

        .panel {
            background: #0f1422;
            border-radius: 12px;
            padding: 20px;
            margin: 16px 0;
            overflow-wrap: break-word;
            word-break: normal;
        }

        .panel p {
            margin: 8px 0 0 0;
        }

        .panel p:first-child {
            margin-top: 0;
        }

        .cta-btn a {
            display: inline-block;
            padding: 13px 30px;
            font-family: 'Segoe UI', Arial, sans-serif;
            font-size: 14px;
            font-weight: bold;
            color: #ffffff;
            text-decoration: none;
            border-radius: 8px;
            letter-spacing: 0.4px;
        }

        @media only screen and (max-width:620px) {
            .wrap {
                width: 100% !important;
            }

            .px {
                padding-left: 22px !important;
                padding-right: 22px !important;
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

            .dtable td.k {
                display: block !important;
                width: 100% !important;
                box-sizing: border-box;
                padding: 10px 20px 0 20px !important;
            }

            .dtable td.v {
                display: block !important;
                width: 100% !important;
                box-sizing: border-box;
                text-align: left !important;
                padding: 2px 20px 10px 20px !important;
            }

            .dtable tr:first-child td.k {
                padding-top: 18px !important;
            }

            .dtable tr:last-child td.v {
                padding-bottom: 18px !important;
            }

            .dtable tr.total td.k {
                padding-top: 14px !important;
                padding-bottom: 0 !important;
                border-radius: 0 !important;
            }

            .dtable tr.total td.v {
                padding-top: 2px !important;
                padding-bottom: 16px !important;
                border-radius: 0 0 12px 12px !important;
            }
        }
    </style>
</head>

<body style="margin:0;padding:0;background:#05070c;">

    <div style="display:none;font-size:1px;line-height:1px;max-height:0;max-width:0;opacity:0;overflow:hidden;mso-hide:all;">
        {{ $preheaderText ?? '' }}
    </div>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#05070c;">
        <tr>
            <td align="center" style="padding:24px 12px 36px 12px;">

                <table role="presentation" class="wrap" width="600" cellpadding="0" cellspacing="0" border="0"
                    style="width:600px;max-width:600px;background:#090c15;border-radius:12px;overflow:hidden;box-shadow:0 10px 30px rgba(0,0,0,0.5);">

                    <!-- HEADER -->
                    <tr>
                        <td class="px" style="background:#0f172a;padding:26px 32px;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td align="left" style="vertical-align:middle;">
                                        <img src="{{ config('mail-notifications.logo_url') }}" width="120"
                                            alt="{{ config('app.name') }}" style="display:block;border:0;" />
                                    </td>
                                    <td align="right" style="vertical-align:middle;font-family:'Segoe UI',Arial,sans-serif;">
                                        <span style="font-size:22px;font-weight:900;color:#ffffff;letter-spacing:1.5px;display:block;">{{ $badge }}</span>
                                        @isset($badgeSubtitle)
                                            <span style="font-size:12px;color:#b6c3d4;letter-spacing:0.5px;display:block;margin-top:2px;">{{ $badgeSubtitle }}</span>
                                        @endisset
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <!-- ISI -->
                    <tr>
                        <td class="px" style="padding:32px 32px 12px 32px;background:#090c15;font-family:'Segoe UI',Arial,sans-serif;font-size:14.5px;line-height:1.7;word-wrap:break-word;overflow-wrap:break-word;color:#e2e8f0;">
                            @yield('content')
                        </td>
                    </tr>

                    <!-- WHATSAPP CTA (hanya email pelanggan yang mengisi $waMessage) -->
                    @if ($waHref)
                        <tr>
                            <td class="px" style="padding:12px 32px 8px 32px;background:#090c15;">
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"
                                    style="background:#0f1422;border-radius:12px;">
                                    <tr>
                                        <td style="padding:20px;" valign="middle">
                                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                                <tr>
                                                    <td style="font-family:'Segoe UI',Arial,sans-serif;font-size:13px;line-height:1.6;color:#cbd5e1;">
                                                        Butuh bantuan cepat? Tim kami siap membantu lewat WhatsApp.
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td style="padding-top:14px;">
                                                        <table role="presentation" cellpadding="0" cellspacing="0" border="0" class="btn">
                                                            <tr>
                                                                <td align="center" style="border-radius:8px;background:#25d366;">
                                                                    <a href="{{ $waHref }}" target="_blank"
                                                                        style="display:inline-block;padding:12px 26px;font-family:'Segoe UI',Arial,sans-serif;font-size:13.5px;font-weight:bold;color:#06210f;text-decoration:none;border-radius:8px;letter-spacing:0.3px;">
                                                                        Chat via WhatsApp
                                                                    </a>
                                                                </td>
                                                            </tr>
                                                        </table>
                                                    </td>
                                                </tr>
                                            </table>
                                        </td>
                                    </tr>
                                </table>
                            </td>
                        </tr>
                    @endif

                    <tr>
                        <td class="px" style="padding:12px 32px 0 32px;background:#090c15;font-size:1px;line-height:1px;">&nbsp;</td>
                    </tr>

                    <!-- FOOTER -->
                    <tr>
                        <td class="px" style="padding:24px 32px;background:#06080e;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td align="center" style="font-family:'Segoe UI',Arial,sans-serif;font-size:13px;letter-spacing:3px;color:#cbd5e1;font-weight:600;">
                                        <a href="{{ config('app.url') }}" target="_blank" style="color:#cbd5e1;text-decoration:none;">{{ config('storefront.brand', 'FAVOR') }}</a>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                </table>

                <!-- Legal Notice -->
                <table role="presentation" class="wrap" width="600" cellpadding="0" cellspacing="0" border="0" style="width:600px;max-width:600px;">
                    <tr>
                        <td class="px" align="center" style="padding:16px 32px 0 32px;">
                            <p style="margin:0;font-family:'Segoe UI',Arial,sans-serif;font-size:12px;line-height:1.7;color:#7d8da3;">
                                Email ini dikirim otomatis oleh {{ config('app.name') }}. Mohon tidak membalas email ini —
                                gunakan tombol WhatsApp di atas atau hubungi kami lewat situs untuk bantuan lebih lanjut.
                            </p>
                        </td>
                    </tr>
                </table>

            </td>
        </tr>
    </table>

</body>

</html>
