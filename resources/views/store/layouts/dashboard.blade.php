{{--
    Shell dashboard pelanggan (user login). BUKAN layouts/app: tanpa ticker,
    navbar marketing, footer wave, dan bottom bar publik. Halaman publik dan
    alur order tamu tetap memakai layouts/app dan tidak tersentuh.

    CSS dasar (token --ag-*, tombol, kartu, tabel) tetap bundel storefront;
    khusus shell ada di assets/css/dashboard.css (dimuat terpisah dan tidak
    masuk bundel dist, sehingga bundel publik tidak berubah).

    Halaman turunan: @extends('store.dashboard.layout') -> @section('dashboard').
    Variabel opsional: $bodyClass; @push('head'), @push('scripts').
--}}
@php
    $bodyClass = $bodyClass ?? '';
    $customer  = auth('customer')->user();

    $dist = static fn (string $file) => is_file($path = public_path("assets/dist/{$file}"))
        ? asset("assets/dist/{$file}") . '?v=' . filemtime($path)
        : null;
    $cssBundle = $dist('storefront.min.css');
    $jsBundle  = $dist('storefront.min.js');
    $ver       = static fn (string $file) => '?v=' . (@filemtime(public_path($file)) ?: 1);

    $bottom  = \App\Support\DashboardNav::bottom();
    $current = \App\Support\DashboardNav::activeLabel();
@endphp
<!doctype html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#13161C">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex,nofollow">

    <title>@yield('title', 'Dashboard — ALIGO')</title>

    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" type="image/png" href="{{ \App\Support\Media::publicUrl('assets/images/logo/favicon.png') }}">
    <link rel="apple-touch-icon" href="{{ \App\Support\Media::publicUrl('assets/seo/apple-touch-icon.png') }}">

    <link rel="preload" as="font" type="font/woff2" href="{{ asset('assets/fonts/barlow-latin-400-normal.woff2') }}" crossorigin>
    <link rel="preload" as="font" type="font/woff2" href="{{ asset('assets/fonts/chakra-petch-latin-600-normal.woff2') }}" crossorigin>

    @if ($cssBundle)
        <link rel="stylesheet" href="{{ $cssBundle }}">
    @else
        <link rel="stylesheet" href="{{ asset('assets/css/aligo-ui.css') }}">
        <link rel="stylesheet" href="{{ asset('assets/css/storefront.css') }}">
        <link rel="stylesheet" href="{{ asset('assets/css/aligo-loading.css') }}">
    @endif
    <link rel="stylesheet" href="{{ asset('assets/css/avatar.css') }}{{ $ver('assets/css/avatar.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}{{ $ver('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('css/favor-topup-theme.css') }}{{ $ver('css/favor-topup-theme.css') }}">
    <link rel="stylesheet" href="{{ asset('css/favor-dashboard.css') }}{{ $ver('css/favor-dashboard.css') }}">

    @stack('head')
</head>

<body class="ag-body ag-scope ag-dash-body {{ $bodyClass }}">

    <a href="#dash-main" class="ag-skip">Lewati ke konten</a>

    <div class="ag-dash">

        {{-- Sidebar desktop (>=1280px) dan rail ikon (768-1279px). Disembunyikan di mobile. --}}
        <aside class="ag-dash__side">
            <a href="{{ route('storefront.dashboard.index') }}" class="fv-dash-brand" aria-label="Dashboard ALIGO">
                <img src="{{ \App\Support\Media::publicUrl('assets/images/logo/logo-aligo.webp') }}" alt="ALIGO" class="fv-dash-brand__logo" loading="eager">
                <span class="fv-dash-brand__wordmark">ALIGO</span>
                <span class="fv-dash-brand__badge">Akun</span>
            </a>

            @include('store.dashboard.partials.nav', ['variant' => 'side'])

            <div class="ag-dash__user">
                <x-ag-avatar :customer="$customer" size="md" />
                <span class="ag-dash__user-text">
                    <strong>{{ Str::limit($customer->name, 22) }}</strong>
                    <small>{{ '@' . $customer->username }}</small>
                </span>
                <form method="POST" action="{{ route('storefront.logout') }}" data-loading-title="Sedang keluar...">
                    @csrf
                    <button type="submit" class="ag-dash__logout" aria-label="Keluar" title="Keluar">
                        <x-ag-icon name="logout" />
                    </button>
                </form>
            </div>
        </aside>

        <div class="ag-dash__body">
            <header class="ag-dash__top">
                <button type="button" class="ag-iconbtn ag-dash__menu" aria-label="Buka menu"
                        aria-expanded="false" aria-controls="dash-drawer" data-role="mobile-menu-toggle">
                    <x-ag-icon name="menu" />
                </button>

                <p class="ag-dash__crumb">{{ $current ?? 'Dashboard' }}</p>

                <div class="ag-dash__top-actions">
                    <a href="{{ route('storefront.home') }}" class="ag-dash__site-link">Lihat situs</a>
                    <a href="{{ route('storefront.dashboard.profile') }}" class="ag-dash__me" aria-label="Profil {{ $customer->name }}">
                        <x-ag-avatar :customer="$customer" size="sm" />
                    </a>
                </div>
            </header>

            <main id="dash-main" class="ag-dash__main" tabindex="-1">
                @if (session('status'))
                    <div class="ag-toast page-toast" role="status">
                        <x-ag-icon name="info" />
                        <span>{{ session('status') }}</span>
                    </div>
                @endif

                @yield('content')
            </main>
        </div>
    </div>

    {{-- Drawer mobile. Hook data-role sama dengan yang dipakai ALIGO-ui.js
         (membuka/menutup, Escape, backdrop, inert); fokus ditangani
         dashboard-shell.js. --}}
    <div class="ag-dash-drawer" id="dash-drawer" data-role="mobile-drawer" inert>
        <div class="ag-dash-drawer__backdrop" data-role="mobile-drawer-backdrop"></div>

        <div class="ag-dash-drawer__panel" role="dialog" aria-modal="true" aria-label="Menu dashboard">
            <div class="fv-drawer-brand">
                <span class="fv-drawer-brand__lockup">
                    <img src="{{ \App\Support\Media::publicUrl('assets/images/logo/logo-aligo.webp') }}" alt="ALIGO" class="fv-dash-brand__logo">
                    <span class="fv-dash-brand__wordmark">ALIGO</span>
                </span>
                <button type="button" class="fv-drawer-close" data-role="mobile-drawer-close" aria-label="Tutup menu">
                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <line x1="18" y1="6" x2="6" y2="18"></line>
                        <line x1="6" y1="6" x2="18" y2="18"></line>
                    </svg>
                </button>
            </div>
            <div class="ag-dash-drawer__head">
                <x-ag-avatar :customer="$customer" size="lg" />
                <div>
                    <strong>{{ Str::limit($customer->name, 24) }}</strong>
                    <small>{{ '@' . $customer->username }}</small>
                </div>
            </div>

            <div class="ag-dash-drawer__body">
                @include('store.dashboard.partials.nav', ['variant' => 'drawer'])

                <form method="POST" action="{{ route('storefront.logout') }}" data-loading-title="Sedang keluar...">
                    @csrf
                    <button type="submit" class="ag-dash-nav__link ag-dash-nav__link--danger">
                        <x-ag-icon name="logout" /><span class="ag-dash-nav__text">Keluar</span>
                    </button>
                </form>
            </div>
        </div>
    </div>

    @if ($bottom !== [])
        <nav class="ag-bottombar ag-bottombar--{{ count($bottom) }}" aria-label="Navigasi cepat dashboard">
            @foreach ($bottom as $tab)
                <a href="{{ $tab['href'] }}" class="ag-tab{{ $tab['main'] ? ' ag-tab--main' : '' }}{{ $tab['active'] && ! $tab['main'] ? ' is-active' : '' }}"
                   @if ($tab['active']) aria-current="page" @endif>
                    @if ($tab['main'])
                        <span class="ag-tab__fab"><x-ag-icon :name="$tab['icon']" /></span>
                    @else
                        <x-ag-icon :name="$tab['icon']" />
                    @endif
                    <span>{{ $tab['short'] }}</span>
                </a>
            @endforeach
        </nav>
    @endif

    @if ($jsBundle)
        <script src="{{ $jsBundle }}"></script>
    @else
        <script src="{{ asset('assets/js/main.js') }}"></script>
        <script src="{{ asset('assets/js/aligo-ui.js') }}"></script>
        <script src="{{ asset('assets/js/aligo-loading.js') }}"></script>
        <script src="{{ asset('assets/js/hscroll-hint.js') }}"></script>
    @endif

    <script src="{{ asset('assets/js/dashboard-shell.js') }}{{ $ver('assets/js/dashboard-shell.js') }}" defer></script>

    @stack('scripts')
</body>

</html>
