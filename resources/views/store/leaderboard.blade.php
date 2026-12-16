@extends('store.layouts.app', ['page' => 'leaderboard', 'bodyClass' => 'tgz-page tgz-leaderboard'])

@section('title', 'Papan Peringkat — Top 10 Pembelian Terbanyak di ALIGO')
@section('description', 'Peringkat 10 pembelian terbanyak pelanggan ALIGO untuk periode hari ini, minggu ini, dan bulan ini.')
@section('canonical', route('storefront.leaderboard'))
@section('robots', 'noindex,follow')

@php
    $assetVer = static fn (string $path) => is_file($p = public_path($path)) ? '?v=' . filemtime($p) : '';
    $avatarUrl = \App\Support\Media::publicUrl('assets/topupgamez/ui/lb-avatar.gif');
@endphp

@push('head')
    <link rel="stylesheet" href="{{ asset('css/topupgamez-home.css') }}{{ $assetVer('css/topupgamez-home.css') }}">
    <link rel="stylesheet" href="{{ asset('css/topupgamez-invoices.css') }}{{ $assetVer('css/topupgamez-invoices.css') }}">
    <link rel="stylesheet" href="{{ asset('css/topupgamez-leaderboard.css') }}{{ $assetVer('css/topupgamez-leaderboard.css') }}">
@endpush

@section('content')
    <main class="ag-main tgz-lb-main">
        <div class="tgz-shell">
            <div class="tgz-trx-layout">
                {{-- ======================= LEFT COLUMN (70%) ======================= --}}
                <div class="tgz-trx-left">
                    {{-- Hero Banner Card (exact --trx-background-image) --}}
                    <section class="tgz-trx-hero">
                        <h1>Papan Peringkat</h1>
                        <p>
                            Saatnya jadi juara! Raih posisi Top 10 di papan peringkat transaksi Top Up terbanyak di ALIGO.
                        </p>
                    </section>

                    {{-- Master Room Header --}}
                    <div class="tgz-lb-welcome">
                        <h2>Selamat Datang di Master Room!</h2>
                        <p>Berikut adalah Top Up Master di ALIGO</p>
                    </div>

                    {{-- Period Leaderboard Cards (100% from ALIGO backend $periods) --}}
                    @foreach ($periods as $period)
                        @php
                            $rows = collect($period['rows'] ?? []);
                            $top3 = $rows->take(3)->values();
                            $rest = $rows->slice(3)->values();
                        @endphp
                        <section class="tgz-lb-card">
                            <h3 class="tgz-lb-card__title">{{ $period['label'] }}</h3>

                            @if ($top3->isNotEmpty())
                                <div class="tgz-podium">
                                    @foreach ($top3 as $idx => $row)
                                        @php
                                            $rankNum = $idx + 1;
                                            $rankLabel = match ($rankNum) {
                                                1 => '1st',
                                                2 => '2nd',
                                                3 => '3rd',
                                                default => $rankNum . 'th',
                                            };
                                        @endphp
                                        <div class="tgz-podium__slot tgz-podium__slot--{{ $rankNum }}">
                                            @if ($rankNum === 1)
                                                <svg class="tgz-podium__crown" viewBox="0 0 256 256" fill="currentColor" aria-hidden="true">
                                                    <path d="M248,80a28,28,0,1,0-51.12,15.77l-26.79,33L146,73.4a28,28,0,1,0-36.06,0L85.91,128.74l-26.79-33a28,28,0,1,0-26.6,12L47,194.63A16,16,0,0,0,62.78,208H193.22A16,16,0,0,0,209,194.63l14.47-86.85A28,28,0,0,0,248,80ZM128,40a12,12,0,1,1-12,12A12,12,0,0,1,128,40ZM24,80A12,12,0,1,1,36,92,12,12,0,0,1,24,80ZM220,92a12,12,0,1,1,12-12A12,12,0,0,1,220,92Z"/>
                                                </svg>
                                            @endif
                                            <div class="tgz-podium__rank">{{ $rankLabel }}</div>
                                            <div class="tgz-podium__avatar">
                                                <img src="{{ $avatarUrl }}" alt="{{ $row['name'] }}" width="64" height="64" loading="lazy">
                                            </div>
                                            <div class="tgz-podium__meta">
                                                <div class="tgz-podium__name">{{ $row['name'] }}</div>
                                                <div class="tgz-podium__amount">Rp. {{ number_format($row['amount'], 0, ',', '.') }}</div>
                                                <div class="tgz-podium__count">{{ number_format((int) ($row['transactions_count'] ?? 0), 0, ',', '.') }} transaksi</div>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            @endif

                            @if ($rest->isNotEmpty())
                                <div class="tgz-lb-list">
                                    @foreach ($rest as $row)
                                        <div class="tgz-lb-row">
                                            <div class="tgz-lb-row__left">
                                                <span class="tgz-lb-row__num">{{ $row['rank'] }}</span>
                                                <div class="tgz-lb-row__avatar">
                                                    <img src="{{ $avatarUrl }}" alt="{{ $row['name'] }}" width="36" height="36" loading="lazy">
                                                </div>
                                                <span class="tgz-lb-row__name">{{ $row['name'] }}</span>
                                            </div>
                                            <div class="tgz-lb-row__right">
                                                <span class="tgz-lb-row__count">{{ number_format((int) ($row['transactions_count'] ?? 0), 0, ',', '.') }} trx</span>
                                                <span class="tgz-lb-row__amount">Rp. {{ number_format($row['amount'], 0, ',', '.') }}</span>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            @endif

                            @if ($rows->isEmpty())
                                <p class="tgz-empty">Belum ada data peringkat untuk periode ini.</p>
                            @endif
                        </section>
                    @endforeach
                </div>

                {{-- ======================= RIGHT STICKY SIDEBAR (30%) ======================= --}}
                <aside class="tgz-trx-right">
                    <div class="tgz-reseller-card">
                        <div class="tgz-reseller-card__content">
                            <h1>Top Up Instan 24 Jam, Cepat &amp; Aman!</h1>
                            <h2>Pilih game dan produk digital favoritmu dengan proses otomatis dan pembayaran lengkap.</h2>
                            <a href="{{ route('storefront.home') }}#katalog" class="tgz-reseller-card__btn">Top Up Sekarang</a>
                        </div>
                    </div>

                    <div class="tgz-side-card">
                        <div>
                            <h3>Ikuti sosial media kami!</h3>
                            <p>Dapatkan informasi promo dan update game terbaru setiap hari.</p>
                        </div>
                        <img src="{{ \App\Support\Media::publicUrl('assets/topupgamez/ui/socialmedia.png') }}" alt="Sosial Media" loading="lazy">
                    </div>
                </aside>
            </div>
        </div>
    </main>
@endsection
