@extends('store.layouts.app', ['page' => 'articles'])

@section('title', 'Informasi & Berita — ALIGO')
@section('description', 'Update produk, pilihan pembayaran terbaru, dan informasi penting seputar ALIGO.')
@section('canonical', route('storefront.articles.index'))

@push('head')
    <meta property="og:type" content="website">
    <meta property="og:title" content="Informasi & Berita — ALIGO">
    <meta property="og:description" content="Update produk, pilihan pembayaran terbaru, dan informasi penting seputar ALIGO.">
    <meta property="og:url" content="{{ route('storefront.articles.index') }}">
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
