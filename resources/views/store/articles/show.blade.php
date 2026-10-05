@extends('store.layouts.app', ['page' => 'articles'])

@section('title', $article->seo_title . ' — ALIGO')
@section('description', $article->seo_description)
@section('canonical', route('storefront.articles.show', $article->slug))
@section('og_type', 'article')
@if ($article->og_image_url)
    @section('og_image', $article->og_image_url)
@endif

@push('head')
    {{-- og:title/description/url/image + Twitter Card dibuat partials/seo-meta dari
         section di atas (teks sama dengan hasil pencarian). Di sini hanya tag
         khusus artikel. --}}
    <meta property="article:published_time" content="{{ $article->published_at->toIso8601String() }}">
    @if ($article->updated_at->gt($article->published_at))
        <meta property="article:modified_time" content="{{ $article->updated_at->toIso8601String() }}">
    @endif
    <meta property="article:section" content="{{ $article->category }}">

    {{-- JSON-LD Article schema — membantu Google menampilkan hasil pencarian
         yang lebih kaya (tanggal terbit, gambar) untuk halaman ini. Dibangun
         manual sebagai array PHP lalu di-json_encode dengan flag JSON_HEX_*:
         isi artikel berasal dari admin (input form), bukan dianggap string
         aman untuk disisipkan mentah ke dalam <script type="application/ld+json">. --}}
    <script type="application/ld+json">
        {!! json_encode([
            '@context' => 'https://schema.org',
            '@type' => 'Article',
            'headline' => $article->title,
            'description' => $article->excerpt,
            'image' => array_values(array_filter([$article->og_image_url])),
            'datePublished' => $article->published_at->toIso8601String(),
            'dateModified' => $article->updated_at->toIso8601String(),
            'author' => [
                '@type' => 'Organization',
                '@id' => route('storefront.home') . '#organization',
                'name' => config('storefront.brand'),
                'url' => route('storefront.home'),
            ],
            'publisher' => [
                '@type' => 'Organization',
                '@id' => route('storefront.home') . '#organization',
                'name' => config('storefront.brand'),
                'logo' => [
                    '@type' => 'ImageObject',
                    'url' => asset('assets/images/general/logo.webp'),
                ],
            ],
            'mainEntityOfPage' => [
                '@type' => 'WebPage',
                '@id' => route('storefront.articles.show', $article->slug),
            ],
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}
    </script>

    {{-- BreadcrumbList — cermin persis breadcrumb yang tampil di halaman. --}}
    <script type="application/ld+json">
        {!! json_encode([
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Beranda', 'item' => route('storefront.home')],
                ['@type' => 'ListItem', 'position' => 2, 'name' => 'Informasi & Berita', 'item' => route('storefront.articles.index')],
                ['@type' => 'ListItem', 'position' => 3, 'name' => $article->title],
            ],
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}
    </script>
@endpush

@section('content')
    <main class="ag-main">
        <article class="ag-section ag-article">
            <div class="ag-shell ag-article__shell">
                {{-- Breadcrumb — juga membantu SEO (jejak navigasi terlihat di
                     hasil pencarian) di samping membantu pengunjung. --}}
                <nav class="ag-breadcrumb" aria-label="Navigasi jejak">
                    <a href="{{ route('storefront.home') }}">Beranda</a>
                    <span aria-hidden="true">/</span>
                    <a href="{{ route('storefront.articles.index') }}">Informasi &amp; Berita</a>
                    <span aria-hidden="true">/</span>
                    <span aria-current="page">{{ Str::limit($article->title, 40) }}</span>
                </nav>

                <header class="ag-article__head">
                    <span class="ag-badge ag-badge--info">{{ $article->category }}</span>
                    <h1>{{ $article->title }}</h1>
                    <time class="ag-article__date" datetime="{{ $article->published_at->toDateString() }}">
                        Dipublikasikan {{ $article->published_at->format('d') }}
                        {{ ['','Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'][(int) $article->published_at->format('n')] }}
                        {{ $article->published_at->format('Y') }}
                    </time>
                </header>

                <img src="{{ $article->image_url }}" alt="{{ $article->title }}" class="ag-article__cover"
                     width="1280" height="800" fetchpriority="high">

                {{-- $article->body adalah HTML yang admin tulis lewat editor WYSIWYG
                     di panel admin (lihat resources/views/articles/partials/modals.blade.php)
                     — tetap disanitasi (App\Support\HtmlSanitizer) sebelum dirender,
                     karena halaman ini satu origin dengan panel admin.
                     Kelas .ag-legal dipakai kembali di sini: sudah menata h2/p/ul/strong
                     dengan baik untuk isi artikel prosa, tidak perlu kelas baru. --}}
                <div class="ag-article__body ag-legal">
                    {!! $article->safe_body !!}
                </div>
            </div>
        </article>

        @if ($related->isNotEmpty())
            <section class="ag-section ag-section--tight">
                <div class="ag-shell">
                    <div class="ag-sechead">
                        <div>
                            <h2>Artikel Lainnya</h2>
                        </div>
                    </div>

                    <div class="ag-news">
                        @foreach ($related as $item)
                            <article class="ag-news__card">
                                <a href="{{ route('storefront.articles.show', $item->slug) }}" class="ag-news__thumb ag-news__thumb--cover">
                                    <img src="{{ $item->thumb_url }}" alt="{{ $item->title }}" loading="lazy">
                                    <span class="ag-news__cat">{{ $item->category }}</span>
                                </a>
                                <div class="ag-news__body">
                                    <h3><a href="{{ route('storefront.articles.show', $item->slug) }}">{{ $item->title }}</a></h3>
                                    <p>{{ $item->excerpt }}</p>
                                </div>
                            </article>
                        @endforeach
                    </div>
                </div>
            </section>
        @endif
    </main>
@endsection
