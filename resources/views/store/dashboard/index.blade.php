@extends('store.dashboard.layout')

@section('title', 'Dashboard — ALIGO')

@section('dashboard')
    <div class="ag-page__head">
        <h1>Halo, {{ $customer->name }}</h1>
        <p>Ringkasan aktivitas akunmu hari ini.</p>
    </div>

    <div class="ag-card ag-profile-card">
        <span class="ag-avatar ag-avatar--lg">{{ Str::upper(Str::substr($customer->name, 0, 1)) }}</span>
        <div class="ag-profile-card__body">
            <p class="ag-profile-card__name">{{ $customer->name }}</p>
            <p class="ag-profile-card__meta">{{ '@' . $customer->username }} &middot; {{ $customer->phone }}</p>
        </div>
        <a href="{{ route('storefront.dashboard.profile') }}" class="ag-btn ag-btn--ghost">Ubah profil</a>
    </div>

    <section>
        <h2 class="ag-section-title">Transaksi hari ini</h2>

        <div class="ag-stat-grid ag-stat-grid--2">
            <div class="ag-stat-card">
                <p class="ag-stat-card__label">Total Transaksi</p>
                <p class="ag-stat-card__value">{{ number_format((int) $stats->total, 0, ',', '.') }}</p>
            </div>
            <div class="ag-stat-card">
                <p class="ag-stat-card__label">Total Belanja</p>
                <p class="ag-stat-card__value">Rp {{ number_format((int) $stats->revenue, 0, ',', '.') }}</p>
            </div>
        </div>

        <div class="ag-stat-grid ag-stat-grid--4">
            <div class="ag-stat-card ag-stat-card--waiting">
                <p class="ag-stat-card__label">Menunggu Pembayaran</p>
                <p class="ag-stat-card__value">{{ (int) $stats->unpaid }}</p>
            </div>
            <div class="ag-stat-card ag-stat-card--processing">
                <p class="ag-stat-card__label">Diproses</p>
                <p class="ag-stat-card__value">{{ (int) $stats->processing + (int) $stats->working }}</p>
            </div>
            <div class="ag-stat-card ag-stat-card--success">
                <p class="ag-stat-card__label">Selesai</p>
                <p class="ag-stat-card__value">{{ (int) $stats->success }}</p>
            </div>
            <div class="ag-stat-card ag-stat-card--failed">
                <p class="ag-stat-card__label">Gagal</p>
                <p class="ag-stat-card__value">{{ (int) $stats->failed }}</p>
            </div>
        </div>
    </section>

    <section>
        <h2 class="ag-section-title">Transaksi terbaru hari ini</h2>

        @include('store.dashboard.partials.transaction-table', [
            'transactions' => $transactions,
            'emptyText'    => 'Belum ada transaksi hari ini.',
        ])
    </section>
@endsection
