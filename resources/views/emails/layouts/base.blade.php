@php
    /*
    | Kerangka HTML bersama untuk SEMUA email ALIGO — ALIGO Dark Color System
    | Canvas #090C11, Header/Footer #121721, Card #181F27, Accent #C6C62A (#10242C ink)
    */
    $brandName    = config('storefront.brand', 'ALIGO');
    $supportEmail = config('storefront.email', 'halo@aligo.id');
    $defaultLogo  = rtrim((string) config('app.url', 'https://aligo.id'), '/') . '/assets/images/logo/logo-aligo.png';
    $logoUrl      = trim((string) config('mail-notifications.logo_url', '')) ?: $defaultLogo;
    $waNumber     = config('mail-notifications.whatsapp_number');
    $waLink       = $waMessage ?? null;
    $waHref       = ($waLink && $waNumber) ? 'https://wa.me/' . $waNumber . '?text=' . rawurlencode($waLink) : null;
@endphp
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml" lang="id">

<head>
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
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
            background-color: #090C11;
            -webkit-text-size-adjust: 100%;
            -ms-text-size-adjust: 100%;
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
            mso-table-lspace: 0pt;
            mso-table-rspace: 0pt;
        }

        a {
            color: #C6C62A;
        }

        .lbl {
            color: #B7B4B4;
        }

        .badge {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 999px;
            font-family: 'Segoe UI', Arial, Helvetica, sans-serif;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.5px;
        }

        .badge-success {
            background-color: #0E2A1B;
            color: #4ADE80;
            border: 1px solid #22C55E;
        }

        .badge-error {
            background-color: #2E1120;
            color: #F9A8D4;
            border: 1px solid #B42D6C;
        }

        .badge-pending {
            background-color: #2D2509;
            color: #FACC15;
            border: 1px solid #EAB308;
        }

        .badge-info {
            background-color: #0E1F3A;
            color: #BFDBFE;
            border: 1px solid #3B82F6;
        }

        .dtable {
            width: 100%;
            border-collapse: separate !important;
            border-spacing: 0;
            background-color: #121721;
            border: 1px solid #363636;
            border-radius: 12px;
            font-family: 'Segoe UI', Arial, Helvetica, sans-serif;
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
            padding-top: 18px;
        }

        .dtable tr:last-child td {
            padding-bottom: 18px;
        }

        .dtable td.k {
            color: #B7B4B4;
            width: 36%;
            padding-right: 12px;
        }

        .dtable td.v {
            color: #F5F5F5;
            font-weight: 600;
            text-align: right;
            padding-left: 12px;
        }

        .dtable tr.total td {
            background-color: #2E3B48;
            padding-top: 15px;
            padding-bottom: 15px;
            font-weight: 700;
        }

        .dtable tr.total td.k {
            color: #F5F5F5;
        }

        .dtable tr.total td.v {
            color: #C6C62A;
            font-size: 15.5px;
        }

        .panel {
            background-color: #121721;
            border: 1px solid #363636;
            border-radius: 12px;
            padding: 18px 20px;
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
            padding: 13px 28px;
            font-family: 'Segoe UI', Arial, Helvetica, sans-serif;
            font-size: 14px;
            font-weight: 700;
            color: #10242C;
            text-decoration: none;
            border-radius: 8px;
            letter-spacing: 0.3px;
        }

        @media only screen and (max-width:620px) {
            .wrap { width: 100% !important; max-width: 100% !important; }
            .px { padding-left: 16px !important; padding-right: 16px !important; }
            .hdr-col { display: block !important; width: 100% !important; text-align: left !important; }
            .hdr-badge { padding-top: 10px !important; }
            .code-token { font-size: 16.5px !important; letter-spacing: 0.8px !important; }
            .code-otp { font-size: 26px !important; letter-spacing: 6px !important; }
            .code-voucher { font-size: 16px !important; letter-spacing: 0.6px !important; }
            .stack { display: block !important; width: 100% !important; }
            .stack-val { padding-top: 4px !important; padding-left: 0 !important; text-align: left !important; }
            .btn a { display: block !important; text-align: center !important; }
            .dtable td.k { display: block !important; width: 100% !important; box-sizing: border-box; padding: 10px 16px 0 16px !important; }
            .dtable td.v { display: block !important; width: 100% !important; box-sizing: border-box; text-align: left !important; padding: 2px 16px 10px 16px !important; }
            .dtable tr:first-child td.k { padding-top: 14px !important; }
            .dtable tr:last-child td.v { padding-bottom: 14px !important; }
            .dtable tr.total td.k { padding-top: 12px !important; padding-bottom: 0 !important; }
            .dtable tr.total td.v { padding-top: 2px !important; padding-bottom: 12px !important; }
        }
    </style>
</head>

<body style="margin:0;padding:0;background-color:#090C11;">

    <div style="display:none;font-size:1px;line-height:1px;max-height:0;max-width:0;opacity:0;overflow:hidden;mso-hide:all;">
        {{ $preheaderText ?? '' }}&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;
    </div>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#090C11;">
        <tr>
            <td align="center" style="padding:24px 12px 36px 12px;">

                <table role="presentation" class="wrap" width="100%" cellpadding="0" cellspacing="0" border="0"
                    style="width:100%;max-width:600px;table-layout:fixed;background-color:#181F27;border:1px solid #363636;border-radius:14px;overflow:hidden;">

                    <!-- BRAND ACCENT BAR (Vein Gold #C6C62A) -->
                    <tr>
                        <td style="height:4px;line-height:4px;font-size:1px;background-color:#C6C62A;">&nbsp;</td>
                    </tr>

                    <!-- HEADER (#121721) -->
                    <tr>
                        <td class="px" style="background-color:#121721;padding:24px 32px;border-bottom:1px solid #363636;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td class="hdr-col" align="left" style="vertical-align:middle;">
                                        <a href="{{ config('app.url') }}" target="_blank" style="text-decoration:none;display:inline-block;">
                                            <img src="{{ $logoUrl }}" width="116" alt="{{ $brandName }}"
                                                style="display:block;border:0;max-width:116px;height:auto;font-family:'Segoe UI',Arial,Helvetica,sans-serif;font-size:20px;font-weight:900;letter-spacing:2px;color:#F5F5F5;" />
                                        </a>
                                        <span style="font-family:'Segoe UI',Arial,Helvetica,sans-serif;font-size:10px;font-weight:600;letter-spacing:1px;color:#C6C62A;display:block;margin-top:4px;">
                                            TOP UP GAME &amp; VOUCHER DIGITAL
                                        </span>
                                    </td>
                                    <td class="hdr-col hdr-badge" align="right" style="vertical-align:middle;font-family:'Segoe UI',Arial,Helvetica,sans-serif;">
                                        <span style="font-size:15px;font-weight:800;color:#F5F5F5;letter-spacing:0.8px;display:block;">{{ $badge }}</span>
                                        @isset($badgeSubtitle)
                                            <span style="font-size:11.5px;color:#B7B4B4;letter-spacing:0.3px;display:block;margin-top:2px;">{{ $badgeSubtitle }}</span>
                                        @endisset
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <!-- ISI (#181F27) -->
                    <tr>
                        <td class="px" style="padding:30px 32px 16px 32px;background-color:#181F27;font-family:'Segoe UI',Arial,Helvetica,sans-serif;font-size:14.5px;line-height:1.7;word-wrap:break-word;overflow-wrap:break-word;color:#F5F5F5;">
                            @yield('content')
                        </td>
                    </tr>

                    <!-- WHATSAPP CTA -->
                    @if ($waHref)
                        <tr>
                            <td class="px" style="padding:10px 32px 22px 32px;background-color:#181F27;">
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"
                                    style="background-color:#121721;border:1px solid #363636;border-radius:12px;">
                                    <tr>
                                        <td style="padding:18px 20px;" valign="middle">
                                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                                <tr>
                                                    <td style="font-family:'Segoe UI',Arial,Helvetica,sans-serif;font-size:13px;line-height:1.6;color:#B7B4B4;">
                                                        Butuh bantuan terkait pesanan Anda? Tim dukungan {{ $brandName }} siap membantu melalui WhatsApp.
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td style="padding-top:12px;">
                                                        <table role="presentation" cellpadding="0" cellspacing="0" border="0" class="btn">
                                                            <tr>
                                                                <td align="center" style="border-radius:8px;background-color:#22C55E;">
                                                                    <a href="{{ $waHref }}" target="_blank"
                                                                        style="display:inline-block;padding:11px 24px;font-family:'Segoe UI',Arial,Helvetica,sans-serif;font-size:13.5px;font-weight:700;color:#052E16;text-decoration:none;border-radius:8px;">
                                                                        Hubungi Bantuan via WhatsApp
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

                    <!-- FOOTER (#121721) -->
                    <tr>
                        <td class="px" style="padding:22px 32px;background-color:#121721;border-top:1px solid #363636;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td align="center" style="font-family:'Segoe UI',Arial,Helvetica,sans-serif;font-size:13px;letter-spacing:2.5px;color:#F5F5F5;font-weight:700;">
                                        <a href="{{ config('app.url') }}" target="_blank" style="color:#F5F5F5;text-decoration:none;">{{ $brandName }}</a>
                                    </td>
                                </tr>
                                <tr>
                                    <td align="center" style="padding-top:8px;font-family:'Segoe UI',Arial,Helvetica,sans-serif;font-size:12px;line-height:1.6;color:#B7B4B4;">
                                        Bantuan: <a href="mailto:{{ $supportEmail }}" style="color:#C6C62A;text-decoration:none;">{{ $supportEmail }}</a>
                                        &nbsp;&bull;&nbsp;
                                        <a href="{{ config('app.url') }}" target="_blank" style="color:#C6C62A;text-decoration:none;">{{ preg_replace('#^https?://#', '', (string) config('app.url')) }}</a>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                </table>

                <table role="presentation" class="wrap" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px;table-layout:fixed;">
                    <tr>
                        <td class="px" align="center" style="padding:16px 24px 0 24px;">
                            <p style="margin:0;font-family:'Segoe UI',Arial,Helvetica,sans-serif;font-size:11.5px;line-height:1.7;color:#B7B4B4;">
                                Email ini dikirim otomatis oleh sistem {{ $brandName }}. Mohon tidak membalas email ini secara langsung —
                                gunakan tombol bantuan di atas atau hubungi {{ $supportEmail }}.
                            </p>
                        </td>
                    </tr>
                </table>

            </td>
        </tr>
    </table>

</body>

</html>
