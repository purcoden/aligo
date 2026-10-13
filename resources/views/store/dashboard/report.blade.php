@extends('store.dashboard.layout')

@section('title', 'Laporan — ALIGO')

@section('dashboard')
    <div class="ag-page__head">
        <h1>Laporan</h1>
        <p>Rekap belanja per hari. Hanya transaksi yang sudah dibayar yang dihitung.</p>
    </div>

    <form method="GET" action="{{ route('storefront.dashboard.report') }}" class="ag-card ag-filter-card" data-loading-title="Memuat laporan...">
        <div class="ag-filter-grid">
            <div class="ag-filter-field">
                <label for="rFrom">Tanggal Mulai</label>
                <input id="rFrom" type="date" name="from" class="ag-input" value="{{ $from }}">
            </div>
            <div class="ag-filter-field">
                <label for="rTo">Tanggal Akhir</label>
                <input id="rTo" type="date" name="to" class="ag-input" value="{{ $to }}">
            </div>
        </div>

        <div class="ag-actions-row">
            <a href="{{ route('storefront.dashboard.report') }}" class="ag-btn ag-btn--ghost">Reset</a>
            <button type="submit" class="ag-btn ag-btn--primary">Terapkan</button>
        </div>
    </form>

    @php
        $totalTrx    = $rows->sum('total');
        $totalAmount = $rows->sum('amount');
    @endphp

    <div class="ag-stat-row ag-stat-row--2">
        @include('store.dashboard.partials.stat', [
            'icon' => 'receipt', 'tone' => 'neutral', 'label' => 'Total Transaksi',
            'value' => number_format((int) $totalTrx, 0, ',', '.'),
        ])
        @include('store.dashboard.partials.stat', [
            'icon' => 'coins', 'tone' => 'neutral', 'label' => 'Total Belanja',
            'value' => 'Rp ' . number_format((int) $totalAmount, 0, ',', '.'),
        ])
    </div>

    <div class="ag-table-wrap ag-report-table">
        <table class="ag-table">
            <thead>
                <tr>
                    <th scope="col">Tanggal</th>
                    <th scope="col">Total Transaksi</th>
                    <th scope="col">Total Jumlah</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    <tr>
                        <td>{{ \Illuminate\Support\Carbon::parse($row->date)->format('d/m/Y') }}</td>
                        <td>{{ number_format((int) $row->total, 0, ',', '.') }}</td>
                        <td>Rp {{ number_format((int) $row->amount, 0, ',', '.') }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="3">
                            <div class="ag-empty ag-empty--inline">
                                <span class="ag-empty__icon" aria-hidden="true"><x-ag-icon name="chart" /></span>
                                <p class="ag-empty__text">Belum ada transaksi berbayar pada periode ini.</p>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
