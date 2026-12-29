@php
    $maintenanceTitle = trim((string) ($setting->full_maintenance_title ?? ''));
    $maintenanceMessage = trim((string) ($setting->full_maintenance_message ?? ''));
    $pageTitle = $maintenanceTitle !== '' ? $maintenanceTitle . ' — ALIGO' : 'Maintenance — ALIGO';
    $heroAsset = $setting->fullMaintenanceImageUrl();
    $logoAsset = \App\Support\Media::publicUrl('assets/images/logo/logo-aligo-240.webp') ?: asset('assets/images/logo/logo-aligo-240.webp');
@endphp
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#090C11">
    <title>{{ $pageTitle }}</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="preload" as="font" type="font/woff2" href="{{ asset('assets/fonts/chakra-petch-latin-700-normal.woff2') }}" crossorigin>
    <link rel="preload" as="font" type="font/woff2" href="{{ asset('assets/fonts/barlow-latin-400-normal.woff2') }}" crossorigin>
    <link rel="preload" as="font" type="font/woff2" href="{{ asset('assets/fonts/barlow-latin-600-normal.woff2') }}" crossorigin>
    @if ($heroAsset)
        <link rel="preload" as="image" href="{{ $heroAsset }}">
    @endif
    <style>
        @font-face {
            font-family: 'Chakra Petch';
            src: url('{{ asset('assets/fonts/chakra-petch-latin-700-normal.woff2') }}') format('woff2');
            font-weight: 700;
            font-style: normal;
            font-display: swap;
        }
        @font-face {
            font-family: 'Barlow';
            src: url('{{ asset('assets/fonts/barlow-latin-400-normal.woff2') }}') format('woff2');
            font-weight: 400;
            font-style: normal;
            font-display: swap;
        }
        @font-face {
            font-family: 'Barlow';
            src: url('{{ asset('assets/fonts/barlow-latin-600-normal.woff2') }}') format('woff2');
            font-weight: 600;
            font-style: normal;
            font-display: swap;
        }

        /* Warna & tipografi selaras dengan halaman H2H ALIGO (public/css/aligo-h2h.css) */
        :root {
            --h2h-bg: #090C11;
            --h2h-accent: #C6C62A;
            --h2h-text: #FFFFFF;
            --h2h-muted: #9DA5AB;
            --h2h-subtle: #64748B;
        }

        *, *::before, *::after {
            box-sizing: border-box;
        }

        html, body {
            margin: 0;
            padding: 0;
            background-color: var(--h2h-bg);
            color: var(--h2h-text);
        }

        body {
            min-height: 100svh;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: space-between;
            padding: clamp(28px, 5vw, 48px) clamp(20px, 5vw, 32px) clamp(24px, 4vw, 36px);
            background-color: var(--h2h-bg);
            font-family: 'Barlow', ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            -webkit-font-smoothing: antialiased;
            overflow-x: hidden;
        }

        .maint-header {
            width: 100%;
            max-width: 720px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .maint-header img {
            height: 32px;
            width: auto;
            display: block;
        }

        .maint-stage {
            width: 100%;
            max-width: 640px;
            margin: auto 0;
            padding: clamp(32px, 6vh, 56px) 0;
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
        }

        .maint-visual {
            width: min(320px, 72vw);
            max-height: 300px;
            margin: 0 auto clamp(28px, 4.5vw, 40px);
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .maint-visual img {
            max-width: 100%;
            max-height: 300px;
            width: auto;
            height: auto;
            object-fit: contain;
            display: block;
            filter: drop-shadow(0 24px 32px rgba(0, 0, 0, 0.55));
            animation: maintFloat 6s ease-in-out infinite;
            user-select: none;
            -webkit-user-drag: none;
        }

        @keyframes maintFloat {
            0%, 100% { transform: translateY(0); }
            50% { transform: translateY(-6px); }
        }

        .maint-status {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 16px;
            color: var(--h2h-accent);
            font-family: 'Chakra Petch', system-ui, sans-serif;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 0.14em;
            text-transform: uppercase;
        }

        .maint-status__dot {
            width: 7px;
            height: 7px;
            border-radius: 999px;
            background-color: var(--h2h-accent);
            box-shadow: 0 0 0 0 rgba(198, 198, 42, 0.55);
            animation: maintPulse 2.4s ease-out infinite;
        }

        @keyframes maintPulse {
            0% { box-shadow: 0 0 0 0 rgba(198, 198, 42, 0.55); }
            70% { box-shadow: 0 0 0 8px rgba(198, 198, 42, 0); }
            100% { box-shadow: 0 0 0 0 rgba(198, 198, 42, 0); }
        }

        .maint-title {
            margin: 0;
            max-width: 18ch;
            font-family: 'Chakra Petch', system-ui, sans-serif;
            font-size: clamp(1.75rem, 4.2vw, 2.5rem);
            font-weight: 700;
            line-height: 1.18;
            letter-spacing: -0.015em;
            color: var(--h2h-text);
            text-wrap: balance;
        }

        .maint-message {
            margin: 18px auto 0;
            max-width: 48ch;
            font-size: clamp(0.975rem, 2.2vw, 1.0625rem);
            font-weight: 400;
            line-height: 1.72;
            color: var(--h2h-muted);
            white-space: pre-line;
            word-break: break-word;
        }

        .maint-footer {
            width: 100%;
            max-width: 720px;
            text-align: center;
            font-size: 12.5px;
            color: var(--h2h-subtle);
            letter-spacing: 0.02em;
        }

        @media (max-width: 480px) {
            .maint-header img {
                height: 28px;
            }
            .maint-stage {
                padding: 28px 0;
            }
            .maint-visual {
                width: min(230px, 64vw);
                max-height: 220px;
                margin-bottom: 24px;
            }
            .maint-visual img {
                max-height: 220px;
            }
            .maint-status {
                margin-bottom: 14px;
            }
            .maint-message {
                margin-top: 14px;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            .maint-visual img,
            .maint-status__dot {
                animation: none;
            }
        }
    </style>
</head>
<body>
    <header class="maint-header">
        <img src="{{ $logoAsset }}" alt="ALIGO" width="120" height="34" decoding="async">
    </header>

    <main class="maint-stage" role="main">
        @if ($heroAsset)
            <div class="maint-visual">
                <img
                    src="{{ $heroAsset }}"
                    alt="Ilustrasi Pemeliharaan Sistem ALIGO"
                    decoding="async"
                    fetchpriority="high"
                >
            </div>
        @endif

        <div class="maint-status">
            <span class="maint-status__dot" aria-hidden="true"></span>
            <span>Maintenance</span>
        </div>

        @if ($maintenanceTitle !== '')
            <h1 class="maint-title">{{ $maintenanceTitle }}</h1>
        @endif

        @if ($maintenanceMessage !== '')
            <p class="maint-message">{{ $maintenanceMessage }}</p>
        @endif
    </main>

    <footer class="maint-footer">
        &copy; {{ date('Y') }} ALIGO
    </footer>
</body>
</html>
