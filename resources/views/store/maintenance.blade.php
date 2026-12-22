<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#090C11">
    <title>{{ $setting->full_maintenance_title ?: 'ALIGO Sedang Dalam Pemeliharaan' }}</title>
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
            background: radial-gradient(640px 320px at 85% 0%, rgba(0, 80, 193, 0.22), transparent 70%),
                        radial-gradient(500px 260px at 10% 100%, rgba(198, 198, 42, 0.12), transparent 72%),
                        #090C11;
            color: #F1F5F9;
            font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
        }
        .card {
            width: 100%;
            max-width: 540px;
            background: #121721;
            border: 1px solid rgba(255, 255, 255, 0.10);
            border-radius: 20px;
            padding: 40px 32px;
            text-align: center;
            box-shadow: 0 24px 60px rgba(0, 0, 0, 0.45);
        }
        .visual {
            width: 84px;
            height: 84px;
            margin: 0 auto 20px;
            border-radius: 22px;
            background: linear-gradient(135deg, rgba(0, 80, 193, 0.26), rgba(198, 198, 42, 0.18));
            border: 1px solid rgba(198, 198, 42, 0.34);
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 6px 14px;
            border-radius: 999px;
            background: rgba(198, 198, 42, 0.14);
            border: 1px solid rgba(198, 198, 42, 0.35);
            color: #E8E85A;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            margin-bottom: 18px;
        }
        h1 {
            margin: 0 0 14px;
            font-size: clamp(1.5rem, 3vw, 1.95rem);
            font-weight: 800;
            line-height: 1.25;
            color: #FFFFFF;
        }
        p {
            margin: 0 0 24px;
            font-size: 15px;
            line-height: 1.65;
            color: #CBD5E1;
            white-space: pre-line;
        }
        .note {
            background: #181F27;
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 12px;
            padding: 14px 16px;
            font-size: 13px;
            color: #94A3B8;
            line-height: 1.55;
        }
    </style>
</head>
<body>
    <main class="card">
        <div class="visual" aria-hidden="true">
            <svg width="46" height="46" viewBox="0 0 48 48" fill="none">
                <rect x="6" y="9" width="36" height="24" rx="5" stroke="#93C5FD" stroke-width="2.4"/>
                <path d="M16 39h16M24 33v6" stroke="#93C5FD" stroke-width="2.4" stroke-linecap="round"/>
                <path d="M29.5 16.5a5.5 5.5 0 0 0-7.4 7.4l-4.6 4.6a1.7 1.7 0 0 0 2.4 2.4l4.6-4.6a5.5 5.5 0 0 0 7.4-7.4l-2.6 2.6-2.4-2.4 2.6-2.6Z" stroke="#C6C62A" stroke-width="2.1" stroke-linejoin="round"/>
            </svg>
        </div>
        <div class="badge">Maintenance Mode · ALIGO</div>
        <h1>{{ $setting->full_maintenance_title ?: \App\Models\SiteMaintenanceSetting::DEFAULT_MAINTENANCE_TITLE }}</h1>
        <p>{{ $setting->full_maintenance_message ?: \App\Models\SiteMaintenanceSetting::DEFAULT_MAINTENANCE_MESSAGE }}</p>
        <div class="note">
            Transaksi yang sudah dibayar tetap diproses secara normal oleh sistem kami. Terima kasih atas kesabaran Anda.
        </div>
    </main>
</body>
</html>
