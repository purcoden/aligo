{{--
    Meta SEO bersama untuk SEMUA layout storefront (layouts/app + layouts/bare):
    robots (opsional), Open Graph, dan Twitter Card — diturunkan dari section
    yang sudah diisi tiap halaman, jadi halaman tidak perlu menulis ulang blok og:*.

    Section yang dibaca:
      title, description, canonical   (sama dengan yang dipakai <title>/<meta>)
      robots     opsional. Isi mis. 'noindex,follow' untuk halaman yang tidak
                 boleh masuk indeks. Tanpa section ini TIDAK ada meta robots
                 (perilaku default mesin pencari = index,follow).
      og_type    default 'website'
      og_image   default banner beranda

    Halaman yang butuh tag tambahan (article:*) tetap memakainya lewat @push('head');
    jangan menulis og:title/og:description/og:url/og:image sendiri di sana — akan dobel.
--}}
@php
    $seoDefaultTitle = 'ALIGO — Top Up Game & Voucher Digital Otomatis 24 Jam';
    $seoDefaultDescription = 'Top up diamond, UC, dan voucher game dengan harga bersaing. Proses otomatis, buka 24 jam, dan metode pembayaran terlengkap di Indonesia.';
@endphp
@hasSection('robots')
    <meta name="robots" content="@yield('robots')">
@else
    <meta name="robots" content="index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1">
@endif

<meta property="og:site_name" content="{{ config('storefront.brand') }}">
<meta property="og:locale" content="id_ID">
<meta property="og:type" content="@yield('og_type', 'website')">
<meta property="og:title" content="@yield('title', $seoDefaultTitle)">
<meta property="og:description" content="@yield('description', $seoDefaultDescription)">
<meta property="og:url" content="@yield('canonical', url()->current())">
<meta property="og:image" content="@yield('og_image', \App\Support\Media::publicUrl('assets/aligo/banners/banner-topup-game-desktop.webp'))">

<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="@yield('title', $seoDefaultTitle)">
<meta name="twitter:description" content="@yield('description', $seoDefaultDescription)">
<meta name="twitter:image" content="@yield('og_image', \App\Support\Media::publicUrl('assets/aligo/banners/banner-topup-game-desktop.webp'))">
