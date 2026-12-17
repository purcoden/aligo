{{--
    Layout polos (standalone): head, CSS bundle, dan JS bundle SAMA dengan
    layouts/app.blade.php, tetapi tanpa header, footer, tombol WhatsApp melayang,
    maupun bottom nav storefront. Dipakai halaman masuk/daftar/reset kata sandi
    dan halaman legal (privasi, FAQ, kontak, syarat, refund).

    Yang diisi halaman: @section('title'), @section('description'),
    @section('canonical'), @push('head'), @push('scripts'), $bodyClass.
    Styling khusus ada di ALIGO-ui.css, dibatasi ke body.ag-body--bare.
--}}
@php
    $bodyClass = $bodyClass ?? '';

    // Bundle hasil scripts/build-storefront-assets.sh; ?v=mtime untuk cache-busting
    // supaya nginx bisa kirim Cache-Control immutable 1 tahun.
    $dist = static fn (string $file) => is_file($path = public_path("assets/dist/{$file}"))
        ? asset("assets/dist/{$file}") . '?v=' . filemtime($path)
        : null;
    $cssBundle = $dist('storefront.min.css');
    $jsBundle = $dist('storefront.min.js');
    $mediaOrigin = config('filesystems.disks.r2_public.url');
@endphp
<!doctype html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#13161C">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>@yield('title', 'ALIGO — Top Up Game & Voucher Digital Otomatis 24 Jam')</title>
    <meta name="description" content="@yield('description', 'Top up diamond, UC, dan voucher game dengan harga bersaing. Proses otomatis, buka 24 jam, dan metode pembayaran terlengkap di Indonesia.')">
    <link rel="canonical" href="@yield('canonical', url()->current())">
    @include('store.partials.seo-meta')

    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" type="image/png" href="{{ \App\Support\Media::publicUrl('assets/images/logo/favicon.png') }}">
    <link rel="apple-touch-icon" href="{{ \App\Support\Media::publicUrl('assets/seo/apple-touch-icon.png') }}">

    <link rel="preload" as="font" type="font/woff2" href="{{ asset('assets/fonts/barlow-latin-400-normal.woff2') }}" crossorigin>
    <link rel="preload" as="font" type="font/woff2" href="{{ asset('assets/fonts/chakra-petch-latin-600-normal.woff2') }}" crossorigin>

    @if ($mediaOrigin)
        <link rel="preconnect" href="{{ $mediaOrigin }}">
    @endif

    @if ($cssBundle)
        <link rel="stylesheet" href="{{ $cssBundle }}">
    @else
        <link rel="stylesheet" href="{{ asset('assets/css/aligo-ui.css') }}">
        <link rel="stylesheet" href="{{ asset('assets/css/storefront.css') }}">
        <link rel="stylesheet" href="{{ asset('assets/css/aligo-loading.css') }}">
    @endif

    @stack('head')
    <link rel="stylesheet" href="{{ asset('css/topupgamez-home.css') }}?v={{ @filemtime(public_path('css/topupgamez-home.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/tgz-mobile-nav.css') }}?v={{ @filemtime(public_path('css/tgz-mobile-nav.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/favor-topup-theme.css') }}?v={{ @filemtime(public_path('css/favor-topup-theme.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/floating-whatsapp.css') }}?v={{ @filemtime(public_path('css/floating-whatsapp.css')) }}">
</head>

<body class="ag-body ag-body--bare ag-scope {{ $bodyClass }}">

    @include('store.partials.bare-brand')

    @yield('content')

    @include('store.partials.tgz-mobile-nav')

    @include('partials.floating-whatsapp')


    {{-- Semua script eksternal: server produksi memasang CSP "script-src 'self'",
         jadi tidak ada satu pun blok <script> inline. --}}
    @if ($jsBundle)
        <script src="{{ $jsBundle }}"></script>
    @else
        <script src="{{ asset('assets/js/main.js') }}"></script>
        <script src="{{ asset('assets/js/aligo-ui.js') }}"></script>
        <script src="{{ asset('assets/js/aligo-loading.js') }}"></script>
        <script src="{{ asset('assets/js/hscroll-hint.js') }}"></script>
    @endif

    @stack('scripts')
</body>

</html>
