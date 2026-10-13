<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="x-apple-disable-message-reformatting">
    <title>Kode verifikasi email — {{ $brand }}</title>
</head>
<body style="margin:0;padding:0;background:#f4f6f8;font-family:Arial,Helvetica,sans-serif;color:#1c2733;">
    {{-- Teks pratinjau pendek tanpa kode --}}
    <div style="display:none;max-height:0;overflow:hidden;opacity:0;">Kode verifikasi email {{ $brand }} kamu berlaku {{ $ttl }} menit.</div>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f4f6f8;">
        <tr>
            <td align="center" style="padding:24px 12px;">
                <table role="presentation" width="480" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:480px;background:#ffffff;border:1px solid #dfe5ec;border-radius:10px;">
                    <tr>
                        <td style="padding:28px 28px 8px 28px;font-size:15px;line-height:1.6;">
                            <p style="margin:0 0 12px 0;font-size:13px;font-weight:bold;letter-spacing:.06em;color:#4a5b6c;">{{ strtoupper($brand) }}</p>
                            <p style="margin:0 0 12px 0;">Halo {{ $name }},</p>
                            <p style="margin:0 0 16px 0;">
                                @if ($isChange)
                                    Gunakan kode berikut untuk memverifikasi alamat email baru akun {{ $brand }} kamu:
                                @else
                                    Gunakan kode berikut untuk memverifikasi alamat email akun {{ $brand }} kamu:
                                @endif
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <td align="center" style="padding:0 28px;">
                            <p style="margin:0;padding:14px 0;background:#f1f4f8;border-radius:8px;font-family:'Courier New',Courier,monospace;font-size:32px;font-weight:bold;letter-spacing:10px;color:#0b1622;">{{ $code }}</p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:16px 28px 28px 28px;font-size:14px;line-height:1.6;color:#33414f;">
                            <p style="margin:0 0 10px 0;">Kode berlaku <strong>{{ $ttl }} menit</strong> dan hanya bisa dipakai sekali.</p>
                            <p style="margin:0 0 10px 0;"><strong>Jangan bagikan kode ini kepada siapa pun</strong>, termasuk yang mengaku dari {{ $brand }}.</p>
                            <p style="margin:0;">Jika kamu tidak merasa mendaftar atau meminta kode ini, abaikan email ini. Ada pertanyaan? Balas email ini atau hubungi {{ $replyTo }}.</p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
