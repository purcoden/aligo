@php
    $maintenanceTitle = trim((string) ($setting->full_maintenance_title ?? ''));
    $maintenanceMessage = trim((string) ($setting->full_maintenance_message ?? ''));
    $pageTitle = $maintenanceTitle !== '' ? $maintenanceTitle . ' — ALIGO' : 'Maintenance — ALIGO';
    $heroAsset = $setting->fullMaintenanceImageUrl();
    $iconAsset = asset('assets/images/logo/aligo-icon.png');
@endphp
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#FDFDFD">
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

        :root {
            --maint-bg: #FDFDFD;
            --maint-heading: #1A345F;
            --maint-text: #334155;
            --maint-accent: #0050C1;
        }

        *, *::before, *::after {
            box-sizing: border-box;
        }

        html, body {
            margin: 0;
            padding: 0;
            background-color: var(--maint-bg);
            color: var(--maint-heading);
            font-family: 'Barlow', ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            -webkit-font-smoothing: antialiased;
            overflow-x: hidden;
        }

        .maintenance {
            min-height: 100vh;
            width: 100%;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 40px;
            padding: 80px 24px;
            text-align: center;
            background-color: var(--maint-bg);
        }

        .maintenance__brand {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }

        .maintenance__logo {
            width: 46px;
            height: 46px;
            object-fit: contain;
            display: block;
        }

        .maintenance__brand-name {
            font-family: 'Chakra Petch', system-ui, sans-serif;
            font-weight: 700;
            font-size: 30px;
            line-height: 1;
            letter-spacing: 0.04em;
            color: var(--maint-heading);
        }

        .maint-visual {
            width: 712px;
            max-width: 100%;
            height: auto;
            display: block;
            object-fit: contain;
            user-select: none;
            -webkit-user-drag: none;
        }

        .maintenance__content {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 16px;
            width: 100%;
            max-width: 685px;
        }

        .maintenance__title {
            margin: 0;
            width: 100%;
            font-family: 'Chakra Petch', system-ui, sans-serif;
            font-weight: 700;
            font-size: 48px;
            line-height: 1.5;
            letter-spacing: -0.007em;
            color: var(--maint-heading);
            text-wrap: balance;
        }

        .maint-message {
            margin: 0;
            width: 100%;
            font-family: 'Barlow', ui-sans-serif, system-ui, sans-serif;
            font-weight: 400;
            font-size: 18px;
            line-height: 1.55;
            letter-spacing: 0.0025em;
            color: var(--maint-text);
            white-space: pre-line;
            word-break: break-word;
        }

        @media (max-width: 768px) {
            .maintenance {
                gap: 32px;
                padding: 56px 20px;
            }
            .maintenance__title {
                font-size: 32px;
                line-height: 40px;
            }
            .maint-message {
                font-size: 16px;
                line-height: 22px;
                letter-spacing: 0.25px;
            }
        }

        @media (max-width: 420px) {
            .maintenance__logo {
                width: 38px;
                height: 38px;
            }
            .maintenance__brand-name {
                font-size: 25px;
            }
            .maintenance__title {
                font-size: 26px;
                line-height: 34px;
            }
        }
    </style>
</head>
<body>
    <main class="maintenance" role="main">
        <div class="maintenance__brand" aria-label="ALIGO">
            <img
                class="maintenance__logo"
                src="{{ $iconAsset }}"
                alt="Logo ALIGO"
                width="46"
                height="46"
                decoding="async"
            >
            <span class="maintenance__brand-name">ALIGO</span>
        </div>

        @if ($heroAsset)
            <img
                class="maint-visual"
                src="{{ $heroAsset }}"
                alt="Ilustrasi Pemeliharaan Sistem ALIGO"
                width="712"
                height="458"
                decoding="async"
                fetchpriority="high"
            >
        @endif

        @if ($maintenanceTitle !== '' || $maintenanceMessage !== '')
            <div class="maintenance__content">
                @if ($maintenanceTitle !== '')
                    <h1 class="maintenance__title">{{ $maintenanceTitle }}</h1>
                @endif

                @if ($maintenanceMessage !== '')
                    <p class="maint-message">{{ $maintenanceMessage }}</p>
                @endif
            </div>
        @endif
    </main>
</body>
</html>
