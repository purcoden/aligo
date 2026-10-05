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
    @php
        $months = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        $dateLabel = fn ($d) => $d->format('j') . ' ' . $months[(int) $d->format('n')] . ' ' . $d->format('Y');
        $shareUrl = route('storefront.articles.show', $article->slug);
        $shareText = rawurlencode($article->title);
        $shareLink = rawurlencode($shareUrl);
    @endphp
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
                    <a href="{{ route('storefront.articles.index') }}" class="ag-badge ag-badge--info ag-article__cat">{{ $article->category }}</a>
                    <h1>{{ $article->title }}</h1>
                    @if ($article->excerpt)
                        <p class="ag-article__lead">{{ $article->excerpt }}</p>
                    @endif
                    <div class="ag-article__meta">
                        <span class="ag-article__author">
                            <img src="{{ asset('assets/images/general/logo.webp') }}" alt="" width="32" height="32" class="ag-article__avatar">
                            <span>Oleh <strong>Tim {{ config('storefront.brand') }}</strong></span>
                        </span>
                        <span aria-hidden="true">•</span>
                        <time class="ag-article__date" datetime="{{ $article->published_at->toIso8601String() }}">
                            {{ $dateLabel($article->published_at) }}
                        </time>
                    </div>

                    <div class="ag-share" role="group" aria-label="Bagikan artikel">
                        <a class="ag-share__btn ag-share__btn--wa" target="_blank" rel="noopener noreferrer"
                           href="https://wa.me/?text={{ $shareText }}%20{{ $shareLink }}">WhatsApp</a>
                        <a class="ag-share__btn ag-share__btn--fb" target="_blank" rel="noopener noreferrer"
                           href="https://www.facebook.com/sharer/sharer.php?u={{ $shareLink }}">Facebook</a>
                        <a class="ag-share__btn ag-share__btn--x" target="_blank" rel="noopener noreferrer"
                           href="https://twitter.com/intent/tweet?text={{ $shareText }}&amp;url={{ $shareLink }}">X</a>
                        <a class="ag-share__btn ag-share__btn--tg" target="_blank" rel="noopener noreferrer"
                           href="https://t.me/share/url?url={{ $shareLink }}&amp;text={{ $shareText }}">Telegram</a>
                        <button type="button" class="ag-share__btn" data-copy-link="{{ $shareUrl }}">Salin Link</button>
                    </div>
                </header>

                <div class="ag-article__layout">
                    <div class="ag-article__main">
                        @if ($article->image_url)
                            <figure class="ag-article__figure">
                                <img src="{{ $article->image_url }}" alt="{{ $article->title }}" class="ag-article__cover"
                                     width="1280" height="720" fetchpriority="high">
                            </figure>
                        @endif

                    {{-- $article->body adalah HTML yang admin tulis lewat editor WYSIWYG
                         di panel admin (lihat resources/views/articles/partials/modals.blade.php)
                         — tetap disanitasi (App\Support\HtmlSanitizer) sebelum dirender,
                         karena halaman ini satu origin dengan panel admin.
                         Kelas .ag-legal dipakai kembali di sini: sudah menata h2/p/ul/strong. --}}
                    <div class="ag-article__body ag-legal">
                        {!! $article->safe_body !!}
                    </div>
                    </div>

                    <aside class="ag-article__side" aria-label="Sidebar artikel">
                        @if ($latest->isNotEmpty())
                            <section class="ag-article__widget" aria-labelledby="ag-latest-title">
                                <h2 id="ag-latest-title">Berita Terbaru</h2>
                                <ol class="ag-article__latest">
                                    @foreach ($latest as $item)
                                        <li>
                                            <a href="{{ route('storefront.articles.show', $item->slug) }}">
                                                <img src="{{ $item->thumb_url }}" alt="" loading="lazy" width="96" height="64">
                                                <span>
                                                    <em class="ag-article__latest-cat">{{ $item->category }}</em>
                                                    <strong>{{ $item->title }}</strong>
                                                    <small>{{ $dateLabel($item->published_at) }}</small>
                                                </span>
                                            </a>
                                        </li>
                                    @endforeach
                                </ol>
                            </section>
                        @endif

                        @if (!empty($topup) && $topup->isNotEmpty())
                            <section class="ag-article__widget" aria-labelledby="ag-topup-title">
                                <h2 id="ag-topup-title">Top Up Game</h2>
                                <ul class="ag-article__latest ag-article__topup">
                                    @foreach ($topup as $category)
                                        <li>
                                            <a href="{{ route('storefront.product', $category->slug) }}">
                                                <img src="{{ $category->display_image }}" alt="" loading="lazy" width="56" height="56">
                                                <span>
                                                    <strong>{{ $category->label }}</strong>
                                                    <small>{{ $category->subtitle }}</small>
                                                </span>
                                            </a>
                                        </li>
                                    @endforeach
                                </ul>
                            </section>
                        @endif
                    </aside>
                </div>
            </div>
        </article>

        @if ($related->isNotEmpty())
            <section class="ag-section ag-section--tight">
                <div class="ag-shell">
                    <div class="ag-sechead">
                        <div>
                            <h2>Artikel Terkait</h2>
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
                                    <time class="ag-article__date" datetime="{{ $item->published_at->toIso8601String() }}">{{ $dateLabel($item->published_at) }}</time>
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

    <script>
        document.querySelectorAll('[data-copy-link]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var url = btn.getAttribute('data-copy-link');
                var done = function () {
                    var old = btn.textContent;
                    btn.textContent = 'Tersalin!';
                    setTimeout(function () { btn.textContent = old; }, 1800);
                };
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(url).then(done);
                } else {
                    var t = document.createElement('textarea');
                    t.value = url; document.body.appendChild(t); t.select();
                    try { document.execCommand('copy'); done(); } catch (e) {}
                    document.body.removeChild(t);
                }
            });
        });
    </script>
@endsection
