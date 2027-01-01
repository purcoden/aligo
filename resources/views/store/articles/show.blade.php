@extends('store.layouts.app', ['page' => 'articles', 'bodyClass' => 'tgz-page'])

@section('title', $article->seo_title . ' — ALIGO')
@section('description', $article->seo_description)
@section('canonical', route('storefront.articles.show', $article->slug))
@section('og_type', 'article')
@if ($article->og_image_url)
    @section('og_image', $article->og_image_url)
@endif

@push('head')
    <meta property="article:published_time" content="{{ $article->published_at->toIso8601String() }}">
    @if ($article->updated_at->gt($article->published_at))
        <meta property="article:modified_time" content="{{ $article->updated_at->toIso8601String() }}">
    @endif
    <meta property="article:section" content="{{ $article->category }}">
    @if ($article->og_image_url)
        <meta property="og:image:alt" content="{{ $article->title }}">
        <meta name="twitter:image:alt" content="{{ $article->title }}">
    @endif

    <script type="application/ld+json">
        {!! json_encode([
            '@@context' => 'https://schema.org',
            '@type' => 'Article',
            'inLanguage' => 'id-ID',
            'articleSection' => $article->category,
            'headline' => $article->title,
            'description' => $article->seo_description,
            'wordCount' => str_word_count(strip_tags($article->safe_body)),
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
                    'url' => \App\Support\Media::publicUrl('assets/images/logo/logo-aligo.webp'),
                ],
            ],
            'mainEntityOfPage' => [
                '@type' => 'WebPage',
                '@id' => route('storefront.articles.show', $article->slug),
            ],
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}
    </script>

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

    <style>
        .ag-art-page {
            padding: 36px 0 64px;
            color: #F8FAFC;
        }
        .ag-art-container {
            max-width: 1280px;
            margin: 0 auto;
            padding: 0 24px;
        }
        .ag-art-grid {
            display: grid;
            grid-template-columns: minmax(0, 8fr) minmax(0, 4fr);
            gap: 28px;
            align-items: start;
        }
        .ag-art-main {
            display: flex;
            flex-direction: column;
            gap: 24px;
            min-width: 0;
        }
        .ag-art-breadcrumb {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 6px;
            font-size: 14px;
            line-height: 20px;
            color: #94A3B8;
        }
        .ag-art-breadcrumb a {
            color: #E2E8F0;
            text-decoration: none;
            transition: color .15s ease;
        }
        .ag-art-breadcrumb a:hover { color: #C6C62A; }
        .ag-art-breadcrumb__sep {
            width: 14px;
            height: 14px;
            color: #64748B;
            flex-shrink: 0;
        }
        .ag-art-breadcrumb__current {
            color: #94A3B8;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .ag-art-head {
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            gap: 14px;
        }
        .ag-art-cat {
            display: inline-flex;
            align-items: center;
            padding: 4px 12px;
            border-radius: 6px;
            background: #C6C62A;
            color: #10242C;
            font-size: 12.5px;
            font-weight: 800;
            letter-spacing: 0.02em;
            text-decoration: none;
            transition: background .15s ease;
        }
        .ag-art-cat:hover { background: #D7D73C; color: #10242C; }
        .ag-art-title {
            margin: 0;
            font-size: clamp(1.5rem, 2.8vw, 2.25rem);
            font-weight: 800;
            line-height: 1.22;
            color: #FFFFFF;
            letter-spacing: -0.01em;
        }
        .ag-art-meta {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 10px;
            font-size: 14.5px;
            line-height: 1.5;
            color: #CBD5E1;
        }
        .ag-art-meta__avatar {
            width: 28px;
            height: 28px;
            border-radius: 999px;
            object-fit: cover;
            border: 1px solid rgba(255, 255, 255, 0.16);
        }
        .ag-art-meta strong { color: #FFFFFF; font-weight: 700; }
        .ag-art-share {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
        }
        .ag-art-share__btn {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            height: 38px;
            padding: 0 14px;
            border-radius: 6px;
            border: 0;
            color: #FFFFFF;
            font-size: 13.5px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            transition: opacity .15s ease, transform .12s ease;
        }
        .ag-art-share__btn:hover { opacity: 0.9; transform: translateY(-1px); color: #FFFFFF; }
        .ag-art-share__btn svg { width: 16px; height: 16px; flex-shrink: 0; }
        .ag-art-share__btn--wa { background: #16A34A; }
        .ag-art-share__btn--fb { background: #2563EB; }
        .ag-art-share__btn--x { background: #1E293B; border: 1px solid rgba(255, 255, 255, 0.16); }
        .ag-art-share__btn--tg { background: #0284C7; }
        .ag-art-share__btn--copy { background: #475569; }
        .ag-art-figure {
            margin: 0;
            width: 100%;
            max-width: 100%;
            border-radius: 12px;
            overflow: hidden;
            background: #121721;
            border: 1px solid rgba(255, 255, 255, 0.08);
        }
        .ag-art-figure img {
            width: 100%;
            height: auto;
            max-width: 100%;
            display: block;
        }
        .ag-art-body {
            font-size: 16px;
            line-height: 1.8;
            color: #E2E8F0;
            overflow-wrap: break-word;
        }
        .ag-art-body img {
            width: 100%;
            height: auto;
            max-width: 100%;
            object-fit: contain;
            border-radius: 10px;
            display: block;
            margin: 16px 0;
        }
        .ag-art-body figure {
            margin: 16px 0;
            max-width: 100%;
        }
        .ag-art-body table {
            display: block;
            width: 100%;
            max-width: 100%;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
            border-collapse: collapse;
            margin: 16px 0 22px;
            font-size: 14px;
            line-height: 1.55;
        }
        .ag-art-body th,
        .ag-art-body td {
            padding: 10px 12px;
            border: 1px solid rgba(255, 255, 255, 0.12);
            text-align: left;
            vertical-align: top;
        }
        .ag-art-body th {
            background: rgba(198, 198, 42, 0.12);
            color: #FFFFFF;
            font-weight: 700;
            white-space: nowrap;
        }
        .ag-art-body p { margin: 0 0 20px; }
        .ag-art-body h2 {
            margin: 28px 0 12px;
            font-size: 22px;
            font-weight: 800;
            line-height: 1.35;
            color: #FFFFFF;
        }
        .ag-art-body h3 {
            margin: 22px 0 10px;
            font-size: 18px;
            font-weight: 700;
            line-height: 1.4;
            color: #FFFFFF;
        }
        .ag-art-body ul, .ag-art-body ol {
            margin: 0 0 20px;
            padding-left: 24px;
        }
        .ag-art-body li {
            margin-bottom: 8px;
            line-height: 1.75;
        }
        .ag-art-body strong { color: #FFFFFF; }
        .ag-art-body a { color: #C6C62A; text-decoration: underline; text-underline-offset: 3px; }
        .ag-art-tags {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
            padding-top: 8px;
        }
        .ag-art-tag {
            display: inline-flex;
            align-items: center;
            padding: 4px 12px;
            border-radius: 9999px;
            background: rgba(198, 198, 42, 0.14);
            border: 1px solid rgba(198, 198, 42, 0.34);
            color: #E8E85A;
            font-size: 12.5px;
            font-weight: 700;
            text-decoration: none;
        }
        .ag-art-side {
            position: sticky;
            top: 144px;
            display: flex;
            flex-direction: column;
            gap: 28px;
            min-width: 0;
        }
        .ag-art-widget__title {
            margin: 0 0 16px;
            font-size: 20px;
            font-weight: 800;
            line-height: 1.3;
            color: #FFFFFF;
            letter-spacing: -0.01em;
        }
        .ag-art-pop-list {
            list-style: none;
            margin: 0;
            padding: 0;
            display: flex;
            flex-direction: column;
            gap: 16px;
        }
        .ag-art-pop-card {
            display: flex;
            flex-direction: row;
            align-items: flex-start;
            gap: 16px;
            padding: 16px;
            border-radius: 16px;
            background: #1B2330;
            border: 0;
            text-decoration: none;
            transition: box-shadow .15s ease, transform .12s ease;
        }
        .ag-art-pop-card:hover {
            box-shadow: 0 0 0 2px #C6C62A;
            transform: translateY(-1px);
        }
        .ag-art-pop-card__media {
            flex: 0 0 40%;
            width: 40%;
            aspect-ratio: 16 / 10;
            border-radius: 8px;
            overflow: hidden;
            background: #0F141C;
        }
        .ag-art-pop-card__thumb {
            width: 100%;
            height: 100%;
            object-fit: contain;
            display: block;
        }
        .ag-art-pop-card__meta {
            flex: 1 1 60%;
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            min-width: 0;
        }
        .ag-art-pop-card__cat {
            display: inline-flex;
            align-items: center;
            padding: 2px 10px;
            margin-bottom: 8px;
            border-radius: 6px;
            background: #C6C62A;
            color: #10242C;
            font-size: 12px;
            font-weight: 700;
            line-height: 18px;
            transition: opacity .15s ease;
        }
        .ag-art-pop-card:hover .ag-art-pop-card__cat { opacity: 0.88; }
        .ag-art-pop-card__title {
            margin: 0;
            font-size: 17px;
            font-weight: 600;
            line-height: 25px;
            min-height: 50px;
            color: #FAFAF9;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
            transition: color .15s ease;
        }
        .ag-art-pop-card:hover .ag-art-pop-card__title { color: #C6C62A; }
        .ag-art-pop-card__date {
            margin-top: 8px;
            font-size: 14px;
            font-weight: 500;
            line-height: 20px;
            color: rgba(250, 250, 249, 0.55);
        }
        .ag-art-topup-list {
            list-style: none;
            margin: 0;
            padding: 0;
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        .ag-art-topup-btn {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            width: 100%;
            padding: 12px 16px;
            border-radius: 14px;
            background: #121721;
            border: 1.5px solid rgba(255, 255, 255, 0.14);
            color: #F8FAFC;
            text-decoration: none;
            font-size: 14px;
            font-weight: 700;
            transition: border-color .15s ease, background .15s ease;
        }
        .ag-art-topup-btn:hover {
            border-color: #C6C62A;
            background: rgba(198, 198, 42, 0.08);
            color: #FFFFFF;
        }
        .ag-art-topup-btn__left {
            display: flex;
            align-items: center;
            gap: 12px;
            min-width: 0;
        }
        .ag-art-topup-btn img {
            width: 34px;
            height: 34px;
            border-radius: 8px;
            object-fit: cover;
            flex-shrink: 0;
        }
        .ag-art-related {
            margin-top: 48px;
            padding-top: 8px;
        }
        .ag-art-related__grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 20px;
        }
        .ag-art-rel-card {
            display: flex;
            flex-direction: column;
            padding: 14px;
            border-radius: 16px;
            background: #161D28;
            border: 1px solid rgba(255, 255, 255, 0.08);
            text-decoration: none;
            transition: border-color .15s ease, transform .12s ease, box-shadow .15s ease;
        }
        .ag-art-rel-card:hover {
            border-color: #C6C62A;
            box-shadow: 0 0 0 1px #C6C62A;
            transform: translateY(-2px);
        }
        .ag-art-rel-card__thumb {
            width: 100%;
            aspect-ratio: 16 / 10;
            border-radius: 10px;
            overflow: hidden;
            margin-bottom: 12px;
            background: #0F141C;
        }
        .ag-art-rel-card__thumb img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            display: block;
        }
        .ag-art-rel-card__cat {
            display: inline-block;
            align-self: flex-start;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            color: #C6C62A;
            margin-bottom: 6px;
        }
        .ag-art-rel-card__title {
            margin: 0 0 8px;
            font-size: 16px;
            font-weight: 700;
            line-height: 1.4;
            color: #FFFFFF;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }
        .ag-art-rel-card:hover .ag-art-rel-card__title { color: #C6C62A; }
        .ag-art-rel-card__date {
            margin-top: auto;
            font-size: 12.5px;
            color: #94A3B8;
        }

        @media (max-width: 1024px) {
            .ag-art-grid { grid-template-columns: minmax(0, 1fr); gap: 32px; }
            .ag-art-side { position: static; }
            .ag-art-related__grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        @media (max-width: 640px) {
            .ag-art-page { padding: 20px 0 48px; }
            .ag-art-container { padding: 0 16px; }
            .ag-art-title { font-size: 1.35rem; line-height: 1.32; }
            .ag-art-meta { font-size: 13.5px; }
            .ag-art-share__btn { height: 36px; padding: 0 12px; font-size: 13px; }
            .ag-art-pop-card { flex-direction: column; }
            .ag-art-pop-card__media { flex: 0 0 auto; width: 100%; }
            .ag-art-pop-card__meta { flex: 1 1 auto; width: 100%; }
            .ag-art-pop-card__title { font-size: 16px; line-height: 24px; min-height: 48px; }
            .ag-art-related__grid { grid-template-columns: minmax(0, 1fr); }
        }
    </style>
@endpush

@section('content')
    @php
        $months = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        $dateLabel = fn ($d) => $d->format('j') . ' ' . $months[(int) $d->format('n')] . ' ' . $d->format('Y');
        $shareUrl = route('storefront.articles.show', $article->slug);
        $shareText = rawurlencode($article->title);
        $shareLink = rawurlencode($shareUrl);

        $tagChips = collect([$article->category, config('storefront.brand')])
            ->filter()
            ->unique()
            ->values();
    @endphp

    <main class="ag-main ag-art-page">
        <div class="ag-art-container">
            <div class="ag-art-grid">
                {{-- KOLOM UTAMA ARTIKEL (8/12) --}}
                <article class="ag-art-main">
                    <nav class="ag-art-breadcrumb" aria-label="Navigasi jejak">
                        <a href="{{ route('storefront.home') }}">Beranda</a>
                        <svg class="ag-art-breadcrumb__sep" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                        <a href="{{ route('storefront.articles.index') }}">Informasi &amp; Berita</a>
                        <svg class="ag-art-breadcrumb__sep" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                        <span class="ag-art-breadcrumb__current" aria-current="page">{{ Str::limit($article->title, 52) }}</span>
                    </nav>

                    <header class="ag-art-head">
                        <a href="{{ route('storefront.articles.index') }}" class="ag-art-cat">{{ $article->category }}</a>
                        <h1 class="ag-art-title">{{ $article->title }}</h1>
                        <div class="ag-art-meta">
                            <img src="{{ \App\Support\Media::publicUrl('assets/images/logo/favicon.png') }}" alt="" width="28" height="28" class="ag-art-meta__avatar">
                            <span>Ditulis oleh <strong>Tim {{ config('storefront.brand') }}</strong> pada <time datetime="{{ $article->published_at->toIso8601String() }}">{{ $dateLabel($article->published_at) }}</time></span>
                        </div>
                    </header>

                    {{-- Top Share Bar --}}
                    <div class="ag-art-share" role="group" aria-label="Bagikan artikel">
                        <a class="ag-art-share__btn ag-art-share__btn--wa" target="_blank" rel="noopener noreferrer" href="https://wa.me/?text={{ $shareText }}%20{{ $shareLink }}">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413Z"/></svg>
                            <span>WhatsApp</span>
                        </a>
                        <a class="ag-art-share__btn ag-art-share__btn--fb" target="_blank" rel="noopener noreferrer" href="https://www.facebook.com/sharer/sharer.php?u={{ $shareLink }}">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M9.101 23.691v-7.98H6.627v-3.667h2.474v-1.58c0-4.085 1.848-5.978 5.858-5.978.401 0 .955.042 1.468.103a8.68 8.68 0 0 1 1.141.195v3.325a8.623 8.623 0 0 0-.653-.036 26.805 26.805 0 0 0-.733-.009c-.707 0-1.259.096-1.675.309a1.686 1.686 0 0 0-.679.622c-.258.42-.374.995-.374 1.752v1.297h3.919l-.386 2.103-.287 1.564h-3.246v8.245C19.396 23.238 24 18.179 24 12.044c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.628 3.874 10.35 9.101 11.647Z"/></svg>
                            <span>Facebook</span>
                        </a>
                        <a class="ag-art-share__btn ag-art-share__btn--x" target="_blank" rel="noopener noreferrer" href="https://twitter.com/intent/tweet?text={{ $shareText }}&amp;url={{ $shareLink }}">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M18.901 1.153h3.68l-8.04 9.19L24 22.846h-7.406l-5.8-7.584-6.638 7.584H.474l8.6-9.83L0 1.154h7.594l5.243 6.932ZM17.61 20.644h2.039L6.486 3.24H4.298Z"/></svg>
                            <span>X</span>
                        </a>
                        <a class="ag-art-share__btn ag-art-share__btn--tg" target="_blank" rel="noopener noreferrer" href="https://t.me/share/url?url={{ $shareLink }}&amp;text={{ $shareText }}">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M11.944 0A12 12 0 0 0 0 12a12 12 0 0 0 12 12 12 12 0 0 0 12-12A12 12 0 0 0 12 0a12 12 0 0 0-.056 0zm4.962 7.224c.1-.002.321.023.465.14a.506.506 0 0 1 .171.325c.016.093.036.306.02.472-.18 1.898-.962 6.502-1.36 8.627-.168.9-.499 1.201-.82 1.23-.696.065-1.225-.46-1.9-.902-1.056-.693-1.653-1.124-2.678-1.8-1.185-.78-.417-1.21.258-1.91.177-.184 3.247-2.977 3.307-3.23.007-.032.014-.15-.056-.212s-.174-.041-.249-.024c-.106.024-1.793 1.14-5.061 3.345-.48.33-.913.49-1.302.48-.428-.008-1.252-.241-1.865-.44-.752-.245-1.349-.374-1.297-.789.027-.216.325-.437.893-.663 3.498-1.524 5.83-2.529 6.998-3.014 3.332-1.386 4.025-1.627 4.476-1.635z"/></svg>
                            <span>Telegram</span>
                        </a>
                        <button type="button" class="ag-art-share__btn ag-art-share__btn--copy" data-copy-link="{{ $shareUrl }}">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.07 0l3-3a5 5 0 0 0-7.07-7.07l-1.7 1.7"/><path d="M14 11a5 5 0 0 0-7.07 0l-3 3a5 5 0 0 0 7.07 7.07l1.7-1.7"/></svg>
                            <span>Salin Link</span>
                        </button>
                    </div>

                    @if ($article->image_url)
                        <figure class="ag-art-figure">
                            <img src="{{ $article->image_url }}" alt="{{ $article->title }}" width="1280" height="800" fetchpriority="high">
                        </figure>
                    @endif

                    <div class="ag-art-body">
                        {!! $article->safe_body !!}
                    </div>

                    <div class="ag-art-tags" aria-label="Tag artikel">
                        @foreach ($tagChips as $chip)
                            <a href="{{ route('storefront.articles.index') }}" class="ag-art-tag">#{{ Str::slug($chip, '') }}</a>
                        @endforeach
                    </div>

                    {{-- Bottom Share Bar --}}
                    <div class="ag-art-share" role="group" aria-label="Bagikan artikel">
                        <a class="ag-art-share__btn ag-art-share__btn--wa" target="_blank" rel="noopener noreferrer" href="https://wa.me/?text={{ $shareText }}%20{{ $shareLink }}">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413Z"/></svg>
                            <span>WhatsApp</span>
                        </a>
                        <a class="ag-art-share__btn ag-art-share__btn--fb" target="_blank" rel="noopener noreferrer" href="https://www.facebook.com/sharer/sharer.php?u={{ $shareLink }}">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M9.101 23.691v-7.98H6.627v-3.667h2.474v-1.58c0-4.085 1.848-5.978 5.858-5.978.401 0 .955.042 1.468.103a8.68 8.68 0 0 1 1.141.195v3.325a8.623 8.623 0 0 0-.653-.036 26.805 26.805 0 0 0-.733-.009c-.707 0-1.259.096-1.675.309a1.686 1.686 0 0 0-.679.622c-.258.42-.374.995-.374 1.752v1.297h3.919l-.386 2.103-.287 1.564h-3.246v8.245C19.396 23.238 24 18.179 24 12.044c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.628 3.874 10.35 9.101 11.647Z"/></svg>
                            <span>Facebook</span>
                        </a>
                        <a class="ag-art-share__btn ag-art-share__btn--x" target="_blank" rel="noopener noreferrer" href="https://twitter.com/intent/tweet?text={{ $shareText }}&amp;url={{ $shareLink }}">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M18.901 1.153h3.68l-8.04 9.19L24 22.846h-7.406l-5.8-7.584-6.638 7.584H.474l8.6-9.83L0 1.154h7.594l5.243 6.932ZM17.61 20.644h2.039L6.486 3.24H4.298Z"/></svg>
                            <span>X</span>
                        </a>
                        <a class="ag-art-share__btn ag-art-share__btn--tg" target="_blank" rel="noopener noreferrer" href="https://t.me/share/url?url={{ $shareLink }}&amp;text={{ $shareText }}">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M11.944 0A12 12 0 0 0 0 12a12 12 0 0 0 12 12 12 12 0 0 0 12-12A12 12 0 0 0 12 0a12 12 0 0 0-.056 0zm4.962 7.224c.1-.002.321.023.465.14a.506.506 0 0 1 .171.325c.016.093.036.306.02.472-.18 1.898-.962 6.502-1.36 8.627-.168.9-.499 1.201-.82 1.23-.696.065-1.225-.46-1.9-.902-1.056-.693-1.653-1.124-2.678-1.8-1.185-.78-.417-1.21.258-1.91.177-.184 3.247-2.977 3.307-3.23.007-.032.014-.15-.056-.212s-.174-.041-.249-.024c-.106.024-1.793 1.14-5.061 3.345-.48.33-.913.49-1.302.48-.428-.008-1.252-.241-1.865-.44-.752-.245-1.349-.374-1.297-.789.027-.216.325-.437.893-.663 3.498-1.524 5.83-2.529 6.998-3.014 3.332-1.386 4.025-1.627 4.476-1.635z"/></svg>
                            <span>Telegram</span>
                        </a>
                        <button type="button" class="ag-art-share__btn ag-art-share__btn--copy" data-copy-link="{{ $shareUrl }}">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.07 0l3-3a5 5 0 0 0-7.07-7.07l-1.7 1.7"/><path d="M14 11a5 5 0 0 0-7.07 0l-3 3a5 5 0 0 0 7.07 7.07l1.7-1.7"/></svg>
                            <span>Salin Link</span>
                        </button>
                    </div>
                </article>

                {{-- SIDEBAR STICKY (4/12) --}}
                <aside class="ag-art-side" aria-label="Sidebar artikel">
                    @if ($latest->isNotEmpty())
                        <section aria-labelledby="ag-art-pop-heading">
                            <h2 id="ag-art-pop-heading" class="ag-art-widget__title">Berita Terbaru</h2>
                            <ol class="ag-art-pop-list">
                                @foreach ($latest as $item)
                                    <li>
                                        <a href="{{ route('storefront.articles.show', $item->slug) }}" class="ag-art-pop-card">
                                            <span class="ag-art-pop-card__media">
                                                <img src="{{ $item->thumb_url }}" alt="{{ $item->title }}" loading="lazy" width="480" height="300" class="ag-art-pop-card__thumb">
                                            </span>
                                            <span class="ag-art-pop-card__meta">
                                                <span class="ag-art-pop-card__cat">{{ $item->category }}</span>
                                                <strong class="ag-art-pop-card__title">{{ $item->title }}</strong>
                                                <small class="ag-art-pop-card__date">{{ $dateLabel($item->published_at) }}</small>
                                            </span>
                                        </a>
                                    </li>
                                @endforeach
                            </ol>
                        </section>
                    @endif

                    @if (!empty($topup) && $topup->isNotEmpty())
                        <section aria-labelledby="ag-art-topup-heading">
                            <h2 id="ag-art-topup-heading" class="ag-art-widget__title">Top Up Game</h2>
                            <ul class="ag-art-topup-list">
                                @foreach ($topup as $category)
                                    <li>
                                        <a href="{{ route('storefront.product', $category->slug) }}" class="ag-art-topup-btn">
                                            <span class="ag-art-topup-btn__left">
                                                <img src="{{ $category->display_image }}" alt="{{ $category->label }}" loading="lazy" width="34" height="34">
                                                <span>{{ $category->label }}</span>
                                            </span>
                                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    @endif
                </aside>
            </div>

            {{-- ARTIKEL TERKAIT (FULL WIDTH 3-COL GRID) --}}
            @if ($related->isNotEmpty())
                <section class="ag-art-related" aria-labelledby="ag-art-rel-heading">
                    <h2 id="ag-art-rel-heading" class="ag-art-widget__title">Artikel Terkait</h2>
                    <div class="ag-art-related__grid">
                        @foreach ($related->take(3) as $item)
                            <a href="{{ route('storefront.articles.show', $item->slug) }}" class="ag-art-rel-card">
                                <div class="ag-art-rel-card__thumb">
                                    <img src="{{ $item->thumb_url }}" alt="{{ $item->title }}" loading="lazy" width="480" height="300">
                                </div>
                                <span class="ag-art-rel-card__cat">{{ $item->category }}</span>
                                <h3 class="ag-art-rel-card__title">{{ $item->title }}</h3>
                                <span class="ag-art-rel-card__date">{{ $dateLabel($item->published_at) }}</span>
                            </a>
                        @endforeach
                    </div>
                </section>
            @endif
        </div>
    </main>
@endsection

@push('scripts')
    <script nonce="{{ request()->attributes->get('csp_nonce') }}">
        (function () {
            document.querySelectorAll('[data-copy-link]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var url = btn.getAttribute('data-copy-link') || window.location.href;
                    var span = btn.querySelector('span');
                    var orig = span ? span.textContent : 'Salin Link';
                    if (navigator.clipboard && navigator.clipboard.writeText) {
                        navigator.clipboard.writeText(url).then(function () {
                            if (span) {
                                span.textContent = 'Tersalin!';
                                setTimeout(function () { span.textContent = orig; }, 1800);
                            }
                        }).catch(function () {});
                    }
                });
            });
        })();
    </script>
@endpush
