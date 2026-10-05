@extends('store.layouts.app', ['page' => 'leaderboard'])

@section('title', 'Leaderboard — Top 10 Pembelian Terbanyak di ALIGO')
@section('description', 'Peringkat 10 pembelian terbanyak pelanggan ALIGO untuk periode hari ini, minggu ini, dan bulan ini.')
@section('canonical', route('storefront.leaderboard'))
{{-- Data papan peringkat masih dummy (lihat App\Support\LeaderboardBoard): tidak diindeks dan tidak masuk sitemap sampai memakai transaksi nyata. --}}
@section('robots', 'noindex,follow')

@section('content')
    <main class="ag-page">
        <div class="ag-shell">
            <div class="ag-lb">
                <div class="ag-lb__head">
                    <p class="ag-lb__eyebrow">Leaderboard</p>
                    <h1 class="ag-lb__title">Top 10 Pembelian Terbanyak di ALIGO</h1>
                    <p class="ag-lb__lead">
                        Berikut daftar 10 pembelian terbanyak yang dilakukan pelanggan ALIGO. Papan peringkat ini diperbarui berkala.
                    </p>
                </div>

                <div class="ag-lb__grid">
                    @foreach ($periods as $period)
                        <div class="ag-board">
                            <h2 class="ag-board__tab">Top 10 &middot; {{ $period['label'] }}</h2>
                            <div class="ag-board__card">
                                <ol class="ag-board__list">
                                    @foreach ($period['rows'] as $row)
                                        <li class="ag-board__row">
                                            <span class="ag-board__player">
                                                <span class="ag-board__rank">{{ $row['rank'] }}.</span>
                                                {{ $row['name'] }}
                                                @if ($row['rank'] === 1) 🥇
                                                @elseif ($row['rank'] === 2) 🥈
                                                @elseif ($row['rank'] === 3) 🥉
                                                @endif
                                            </span>
                                            <span class="ag-board__amount">Rp&nbsp;{{ number_format($row['amount'], 0, ',', '.') }}</span>
                                        </li>
                                    @endforeach
                                </ol>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </main>
@endsection
