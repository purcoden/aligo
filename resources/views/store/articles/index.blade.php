@extends('store.layouts.app', ['page' => 'articles'])

@php
    // Halaman 2+ memakai canonical sendiri (bukan menunjuk ke halaman 1) dan judul
    // yang dibedakan, supaya tidak dianggap duplikat.
    $currentPage = $articles->currentPage();
    $indexCanonical = $currentPage > 1
        ? route('storefront.articles.index', ['page' => $currentPage])
        : route('storefront.articles.index');
@endphp

@section('title', $currentPage > 1 ? "Informasi & Berita ALIGO — Halaman {$currentPage}" : 'Informasi & Berita Top Up Game dan Voucher — ALIGO')
@section('description', 'Update produk, promo, pilihan pembayaran terbaru, dan panduan top up game dan voucher digital dari ALIGO.')
@section('canonical', $indexCanonical)

@push('head')
    {{-- CollectionPage + ItemList: cermin daftar artikel yang tampil pada halaman ini. --}}
    <script type="application/ld+json">
        {!! json_encode([
            '@@context' => 'https://schema.org',
            '@type' => 'CollectionPage',
            'name' => 'Informasi & Berita ALIGO',
            'url' => $indexCanonical,
            'inLanguage' => 'id-ID',
            'mainEntity' => [
                '@type' => 'ItemList',
                'itemListElement' => $articles->values()->map(fn ($a, $i) => [
                    '@type' => 'ListItem',
                    'position' => $articles->firstItem() + $i,
                    'name' => $a->title,
                    'url' => route('storefront.articles.show', $a->slug),
                ])->all(),
            ],
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}
    </script>
@endpush

@section('content')
    <main class="ag-main">
        <section class="ag-section">
            <div class="ag-shell">
                <div class="ag-page__head">
                    <h1>Informasi &amp; Berita</h1>
                    <p>Update produk, pilihan pembayaran terbaru, dan informasi penting seputar ALIGO.</p>
                </div>

                @if ($articles->isEmpty())
                    <p class="ag-empty-state">Belum ada artikel yang dipublikasikan.</p>
                @else
                    @php
                        $monthShortId = [
                            1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun',
                            7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
                        ];
                    @endphp

                    {{-- H2 tak terlihat: menjaga hierarchy h1 > h2 > h3 (judul kartu h3) tanpa mengubah tampilan. --}}
                    <h2 class="ag-sr">Daftar artikel</h2>
                    <div class="ag-news">
                        @foreach ($articles as $item)
                            <article class="ag-news__card">
                                <a href="{{ route('storefront.articles.show', $item->slug) }}" class="ag-news__thumb ag-news__thumb--cover">
                                    <img src="{{ $item->thumb_url }}" alt="{{ $item->title }}" loading="lazy">
                                    <span class="ag-news__cat">{{ $item->category }}</span>
                                </a>

                                <div class="ag-news__body">
                                    <time class="ag-news__date" datetime="{{ $item->published_at->toDateString() }}">
                                        {{ $item->published_at->format('d') }} {{ $monthShortId[(int) $item->published_at->format('n')] }} {{ $item->published_at->format('Y') }}
                                    </time>
                                    <h3><a href="{{ route('storefront.articles.show', $item->slug) }}">{{ $item->title }}</a></h3>
                                    <p>{{ $item->excerpt }}</p>
                                </div>
                            </article>
                        @endforeach
                    </div>

                    @if ($articles->hasPages())
                        <div class="ag-pagination ag-actions-row">
                            <span class="ag-muted">
                                Menampilkan {{ $articles->firstItem() }}–{{ $articles->lastItem() }}
                                dari {{ number_format($articles->total(), 0, ',', '.') }} artikel
                            </span>

                            @if ($articles->onFirstPage())
                                <span class="ag-btn ag-btn--outline">Sebelumnya</span>
                            @else
                                <a href="{{ $articles->previousPageUrl() }}" class="ag-btn ag-btn--ghost">Sebelumnya</a>
                            @endif

                            @if ($articles->hasMorePages())
                                <a href="{{ $articles->nextPageUrl() }}" class="ag-btn ag-btn--ghost">Berikutnya</a>
                            @else
                                <span class="ag-btn ag-btn--outline">Berikutnya</span>
                            @endif
                        </div>
                    @endif
                @endif
            </div>
        </section>
    </main>
@endsection
