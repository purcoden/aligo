@extends('store.layouts.app', ['page' => 'leaderboard', 'bodyClass' => 'tgz-page tgz-leaderboard vs-lb-page'])

@section('title', 'Leaderboard — Top 10 Pembelian Terbanyak di ALIGO')
@section('description', 'Daftar 10 pembelian terbanyak pelanggan ALIGO untuk periode hari ini, minggu ini, dan bulan ini.')
@section('canonical', route('storefront.leaderboard'))
@section('robots', 'noindex,follow')

@php
    $assetVer = static fn (string $path) => is_file($p = public_path($path)) ? '?v=' . filemtime($p) : '';
@endphp

@push('head')
    <link rel="stylesheet" href="{{ asset('css/topupgamez-leaderboard.css') }}{{ $assetVer('css/topupgamez-leaderboard.css') }}">
@endpush

@section('content')
    <main class="vs-lb-main">
        <section id="leaderboard" class="vs-lb-section">
            <div class="vs-lb-container">
                <header class="vs-lb-header">
                    <p class="vs-lb-eyebrow">Leaderboard</p>
                    <h1 class="vs-lb-title">Top 10 Pembelian Terbanyak di ALIGO</h1>
                    <p class="vs-lb-desc">
                        Berikut ini adalah daftar 10 pembelian terbanyak yang dilakukan oleh pelanggan kami.
                        Data ini diambil dari sistem kami dan selalu diperbaharui.
                    </p>
                </header>

                <div class="vs-lb-grid">
                    @foreach ($periods as $period)
                        @php
                            $rows = collect($period['rows'] ?? [])->take(10)->values();
                            $tabLabel = (string) ($period['label'] ?? 'Top 10');
                        @endphp
                        <div class="vs-lb-panel">
                            <h2 class="vs-lb-tab">{{ $tabLabel }}</h2>
                            <div class="vs-lb-card">
                                @if ($rows->isNotEmpty())
                                    <ul class="vs-lb-list">
                                        @foreach ($rows as $idx => $row)
                                            @php
                                                $rank = (int) ($row['rank'] ?? ($idx + 1));
                                                $medal = match ($rank) {
                                                    1 => '🥇',
                                                    2 => '🥈',
                                                    3 => '🥉',
                                                    default => null,
                                                };
                                            @endphp
                                            <li class="vs-lb-row{{ $rank <= 3 ? ' is-top' : '' }}">
                                                <div class="vs-lb-row__left">
                                                    <span class="vs-lb-row__rank">{{ $rank }}.</span>
                                                    <span class="vs-lb-row__name">{{ $row['name'] }}</span>
                                                    @if ($medal)
                                                        <span class="vs-lb-row__medal" aria-label="Peringkat {{ $rank }}">{{ $medal }}</span>
                                                    @endif
                                                </div>
                                                <div class="vs-lb-row__right">
                                                    <span class="vs-lb-row__amount">Rp {{ number_format((int) ($row['amount'] ?? 0), 0, ',', '.') }}</span>
                                                    <span class="vs-lb-row__count">{{ number_format((int) ($row['transactions_count'] ?? 0), 0, ',', '.') }} transaksi</span>
                                                </div>
                                            </li>
                                        @endforeach
                                    </ul>
                                @else
                                    <p class="vs-lb-empty">Belum ada data peringkat untuk periode ini.</p>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>
    </main>
@endsection
