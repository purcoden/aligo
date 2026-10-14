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
            '@@context' => 'https://schema.org',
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
            '@@context' => 'https://schema.org',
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
                            <span>Ditulis oleh <strong>Tim {{ config('storefront.brand') }}</strong></span>
                        </span>
                        <span aria-hidden="true">•</span>
                        <time class="ag-article__date" datetime="{{ $article->published_at->toIso8601String() }}">
                            {{ $dateLabel($article->published_at) }}
                        </time>
                    </div>

                    <div class="ag-share" role="group" aria-label="Bagikan artikel">
                        <a class="ag-share__btn ag-share__btn--wa" target="_blank" rel="noopener noreferrer"
                           href="https://wa.me/?text={{ $shareText }}%20{{ $shareLink }}" aria-label="Bagikan ke WhatsApp" title="Bagikan ke WhatsApp"><svg class="ag-share__icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413Z"/></svg></a>
                        <a class="ag-share__btn ag-share__btn--fb" target="_blank" rel="noopener noreferrer"
                           href="https://www.facebook.com/sharer/sharer.php?u={{ $shareLink }}" aria-label="Bagikan ke Facebook" title="Bagikan ke Facebook"><svg class="ag-share__icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M9.101 23.691v-7.98H6.627v-3.667h2.474v-1.58c0-4.085 1.848-5.978 5.858-5.978.401 0 .955.042 1.468.103a8.68 8.68 0 0 1 1.141.195v3.325a8.623 8.623 0 0 0-.653-.036 26.805 26.805 0 0 0-.733-.009c-.707 0-1.259.096-1.675.309a1.686 1.686 0 0 0-.679.622c-.258.42-.374.995-.374 1.752v1.297h3.919l-.386 2.103-.287 1.564h-3.246v8.245C19.396 23.238 24 18.179 24 12.044c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.628 3.874 10.35 9.101 11.647Z"/></svg></a>
                        <a class="ag-share__btn ag-share__btn--x" target="_blank" rel="noopener noreferrer"
                           href="https://twitter.com/intent/tweet?text={{ $shareText }}&amp;url={{ $shareLink }}" aria-label="Bagikan ke X" title="Bagikan ke X"><svg class="ag-share__icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M18.901 1.153h3.68l-8.04 9.19L24 22.846h-7.406l-5.8-7.584-6.638 7.584H.474l8.6-9.83L0 1.154h7.594l5.243 6.932ZM17.61 20.644h2.039L6.486 3.24H4.298Z"/></svg></a>
                        <a class="ag-share__btn ag-share__btn--tg" target="_blank" rel="noopener noreferrer"
                           href="https://t.me/share/url?url={{ $shareLink }}&amp;text={{ $shareText }}" aria-label="Bagikan ke Telegram" title="Bagikan ke Telegram"><svg class="ag-share__icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M11.944 0A12 12 0 0 0 0 12a12 12 0 0 0 12 12 12 12 0 0 0 12-12A12 12 0 0 0 12 0a12 12 0 0 0-.056 0zm4.962 7.224c.1-.002.321.023.465.14a.506.506 0 0 1 .171.325c.016.093.036.306.02.472-.18 1.898-.962 6.502-1.36 8.627-.168.9-.499 1.201-.82 1.23-.696.065-1.225-.46-1.9-.902-1.056-.693-1.653-1.124-2.678-1.8-1.185-.78-.417-1.21.258-1.91.177-.184 3.247-2.977 3.307-3.23.007-.032.014-.15-.056-.212s-.174-.041-.249-.024c-.106.024-1.793 1.14-5.061 3.345-.48.33-.913.49-1.302.48-.428-.008-1.252-.241-1.865-.44-.752-.245-1.349-.374-1.297-.789.027-.216.325-.437.893-.663 3.498-1.524 5.83-2.529 6.998-3.014 3.332-1.386 4.025-1.627 4.476-1.635z"/></svg></a>
                        <button type="button" class="ag-share__btn" data-copy-link="{{ $shareUrl }}" aria-label="Salin tautan artikel" title="Salin tautan artikel"><svg class="ag-share__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M10 13a5 5 0 0 0 7.07 0l3-3a5 5 0 0 0-7.07-7.07l-1.7 1.7"/><path d="M14 11a5 5 0 0 0-7.07 0l-3 3a5 5 0 0 0 7.07 7.07l1.7-1.7"/></svg></button>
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
                                <ul class="ag-article__topup">
                                    @foreach ($topup as $category)
                                        <li>
                                            <a href="{{ route('storefront.product', $category->slug) }}">
                                                <img src="{{ $category->display_image }}" alt="" loading="lazy" width="36" height="36">
                                                <strong>{{ $category->label }}</strong>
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
                    var old = btn.getAttribute('aria-label');
                    btn.setAttribute('aria-label', 'Tautan tersalin');
                    btn.title = 'Tautan tersalin';
                    btn.classList.add('is-copied');
                    setTimeout(function () {
                        btn.setAttribute('aria-label', old);
                        btn.title = old;
                        btn.classList.remove('is-copied');
                    }, 1800);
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
