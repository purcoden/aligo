{{--
    Layout storefront. Menggantikan pola include header.php / footer.php milik
    situs statis: di Blade, satu layout dengan @yield jauh lebih murah daripada
    dua partial yang masing-masing membuka dan menutup setengah dokumen.

    Variabel yang bisa diisi halaman:
      @section('title'), @section('description'), @section('canonical')
      $page      slug halaman aktif (home|invoices|leaderboard|akun|...)
      $bodyClass kelas tambahan di <body>
      @push('head'), @push('scripts')

    style.css (bundle Tailwind lama, 77 KB) sengaja TIDAK dimuat: seluruh
    tampilan storefront sekarang berasal dari aligo-ui.css yang berdiri
    sendiri — punya reset .ag-scope dan @font-face sendiri.
--}}
@php
    $page = $page ?? '';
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
    <meta name="theme-color" content="#0b1622">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>@yield('title', 'ALIGO — Top Up Game & Voucher Digital Otomatis 24 Jam')</title>
    <meta name="description" content="@yield('description', 'Top up diamond, UC, dan voucher game dengan harga bersaing. Proses otomatis, buka 24 jam, dan metode pembayaran terlengkap di Indonesia.')">
    @hasSection('keywords')
    <meta name="keywords" content="@yield('keywords')">
    @endif
    <link rel="canonical" href="@yield('canonical', url()->current())">
    @include('store.partials.seo-meta')

    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('assets/seo/favicon-32x32.png') }}">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('assets/seo/favicon-16x16.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('assets/seo/apple-touch-icon.png') }}">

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

    <link rel="stylesheet" href="{{ asset('assets/css/assistant.css') }}?v={{ @filemtime(public_path('assets/css/assistant.css')) }}">

    {{-- Avatar maskot akun di navbar: hanya dimuat untuk pelanggan yang login. --}}
    @auth('customer')
        <link rel="stylesheet" href="{{ asset('assets/css/avatar.css') }}?v={{ @filemtime(public_path('assets/css/avatar.css')) }}">
    @endauth

    @stack('head')
</head>

<body class="ag-body ag-scope {{ $bodyClass }}">

    @include('store.partials.header', ['page' => $page])

    @yield('content')

    @include('store.partials.footer', ['page' => $page])

    @include('store.partials.assistant')

    {{-- Semua script eksternal: server produksi memasang CSP "script-src 'self'",
         jadi tidak ada satu pun blok <script> inline di storefront. --}}
    @if ($jsBundle)
        <script src="{{ $jsBundle }}"></script>
    @else
        <script src="{{ asset('assets/js/main.js') }}"></script>
        <script src="{{ asset('assets/js/aligo-ui.js') }}"></script>
        <script src="{{ asset('assets/js/aligo-loading.js') }}"></script>
        <script src="{{ asset('assets/js/hscroll-hint.js') }}"></script>
    @endif

    @if (config('assistant.enabled'))
        <script src="{{ asset('assets/js/assistant.js') }}?v={{ @filemtime(public_path('assets/js/assistant.js')) }}" defer></script>
    @endif

    @stack('scripts')
</body>

</html>
