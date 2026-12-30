@php
    $page = $page ?? '';
    $bodyClass = trim('tgz-page ' . ($bodyClass ?? ''));

    $dist = static fn (string $file) => is_file($path = public_path("assets/dist/{$file}"))
        ? asset("assets/dist/{$file}") . '?v=' . filemtime($path)
        : null;
    $isHomeRoute = request()->routeIs('storefront.home');
    $homeCssBundle = $isHomeRoute ? $dist('home.min.css') : null;
    $cssBundle = $dist('storefront.min.css');
    $themeCssBundle = $dist('tgz-theme.min.css');
    $jsBundle = $dist('storefront.min.js');
    $mediaOrigin = config('filesystems.disks.r2_public.url');
    $tgzCssVer = is_file(public_path('css/topupgamez-home.css')) ? '?v=' . filemtime(public_path('css/topupgamez-home.css')) : '';
@endphp
<!doctype html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#090C11">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>@yield('title', 'ALIGO — Top Up Game & Produk Digital Otomatis 24 Jam')</title>
    <meta name="description" content="@yield('description', 'Top up diamond, UC, pulsa, dan paket data otomatis 24 jam dengan harga bersaing dan metode pembayaran terlengkap di Indonesia.')">
    <link rel="canonical" href="@yield('canonical', url()->current())">
    @include('store.partials.seo-meta')
    @include('store.partials.ga4')

    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" href="{{ \App\Support\Media::publicUrl('assets/seo/favicon-48x48.png') }}" type="image/png" sizes="48x48">
    <link rel="icon" href="{{ \App\Support\Media::publicUrl('assets/seo/favicon-32x32.png') }}" type="image/png" sizes="32x32">
    <link rel="icon" href="{{ \App\Support\Media::publicUrl('assets/seo/favicon-16x16.png') }}" type="image/png" sizes="16x16">
    <link rel="apple-touch-icon" href="{{ \App\Support\Media::publicUrl('assets/seo/apple-touch-icon.png') }}">
    <link rel="preload" as="font" type="font/woff2" href="{{ asset('assets/fonts/barlow-latin-400-normal.woff2') }}" crossorigin>
    <link rel="preload" as="font" type="font/woff2" href="{{ asset('assets/fonts/barlow-latin-600-normal.woff2') }}" crossorigin>
    <link rel="preload" as="font" type="font/woff2" href="{{ asset('assets/fonts/chakra-petch-latin-700-normal.woff2') }}" crossorigin>

    @if ($mediaOrigin)
        <link rel="preconnect" href="{{ $mediaOrigin }}">
    @endif

    @if ($homeCssBundle)
        <link rel="stylesheet" href="{{ $homeCssBundle }}">
    @else
        @if ($cssBundle)
            <link rel="stylesheet" href="{{ $cssBundle }}">
        @else
            <link rel="stylesheet" href="{{ asset('assets/css/aligo-ui.css') }}">
            <link rel="stylesheet" href="{{ asset('assets/css/storefront.css') }}">
            <link rel="stylesheet" href="{{ asset('assets/css/aligo-loading.css') }}">
        @endif

        @if ($themeCssBundle)
            <link rel="stylesheet" href="{{ $themeCssBundle }}">
        @else
            <link rel="stylesheet" href="{{ asset('css/topupgamez-home.css') }}{{ $tgzCssVer }}">
            <link rel="stylesheet" href="{{ asset('css/tgz-mobile-nav.css') }}?v={{ @filemtime(public_path('css/tgz-mobile-nav.css')) }}">
            <link rel="stylesheet" href="{{ asset('css/favor-topup-theme.css') }}?v={{ @filemtime(public_path('css/favor-topup-theme.css')) }}">
            <link rel="stylesheet" href="{{ asset('css/floating-whatsapp.css') }}?v={{ @filemtime(public_path('css/floating-whatsapp.css')) }}">
        @endif
    @endif

    @auth('customer')
        <link rel="stylesheet" href="{{ asset('assets/css/avatar.css') }}?v={{ @filemtime(public_path('assets/css/avatar.css')) }}">
    @endauth

    <link rel="stylesheet" href="{{ asset('assets/css/country-selector.css') }}?v={{ @filemtime(public_path('assets/css/country-selector.css')) }}">

    @stack('head')
</head>

<body class="ag-body ag-scope {{ $bodyClass }}">

    @include('store.partials.tgz-header')

    @yield('content')

    @include('store.partials.tgz-footer')

    @include('store.partials.tgz-mobile-nav')

    @include('store.partials.maintenance-popup')

    @include('partials.floating-whatsapp')

    @if ($jsBundle)
        <script src="{{ $jsBundle }}" @if ($isHomeRoute) defer @endif></script>
    @else
        <script src="{{ asset('assets/js/main.js') }}"></script>
        <script src="{{ asset('assets/js/aligo-ui.js') }}"></script>
        <script src="{{ asset('assets/js/aligo-loading.js') }}"></script>
        <script src="{{ asset('assets/js/hscroll-hint.js') }}"></script>
    @endif

    @stack('scripts')
</body>

</html>
