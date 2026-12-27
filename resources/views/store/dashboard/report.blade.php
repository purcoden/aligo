@extends('store.layouts.dashboard')

@section('title', 'Laporan Transaksi — ALIGO')
@section('page_title', 'Laporan Transaksi')

@push('head')
<style>
    .rep-filter-card .form-control {
        font-size: 0.875rem;
        border-radius: 10px;
    }
    .rep-summary-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 16px;
        margin-bottom: 20px;
    }
    .rep-kpi-card {
        background: #ffffff;
        border: 1px solid #e6ebf1;
        border-radius: 14px;
        padding: 16px 18px;
        box-shadow: 0 2px 8px rgba(16, 36, 44, 0.04);
    }
    .rep-kpi-card__label {
        font-size: 0.78rem;
        font-weight: 600;
        color: #64748b;
        margin-bottom: 6px;
        text-transform: uppercase;
        letter-spacing: 0.03em;
    }
    .rep-kpi-card__value {
        font-size: 1.35rem;
        font-weight: 700;
        color: #10242C;
        line-height: 1.2;
        margin: 0;
    }
    .rep-kpi-card__value--success { color: #059669; }
    .rep-kpi-card__value--danger { color: #dc2626; }

    .mobile-rep-list {
        display: none;
    }
    .mobile-rep-card {
        background: #ffffff;
        border: 1px solid #e6ebf1;
        border-radius: 14px;
        padding: 14px 16px;
        margin-bottom: 12px;
        box-shadow: 0 2px 6px rgba(16, 36, 44, 0.04);
    }
    .mobile-rep-card__head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        margin-bottom: 10px;
        padding-bottom: 8px;
        border-bottom: 1px dashed #e6ebf1;
    }
    .mobile-rep-card__date {
        font-weight: 700;
        color: #10242C;
        font-size: 0.92rem;
    }
    .mobile-rep-card__amount {
        font-weight: 700;
        color: #10242C;
        font-size: 0.92rem;
    }
    .mobile-rep-card__stats {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 8px;
        text-align: center;
    }
    .mobile-rep-card__stat {
        background: #f8fafc;
        border-radius: 10px;
        padding: 8px 6px;
    }
    .mobile-rep-card__stat span {
        display: block;
        font-size: 0.72rem;
        color: #64748b;
        margin-bottom: 2px;
    }
    .mobile-rep-card__stat strong {
        font-size: 0.9rem;
        color: #10242C;
    }

    @media (max-width: 991.98px) {
        .rep-summary-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px;
        }
    }
    @media (max-width: 767.98px) {
        .rep-kpi-card {
            padding: 12px 14px;
        }
        .rep-kpi-card__value {
            font-size: 1.1rem;
        }
        .rep-desktop-table {
            display: none !important;
        }
        .mobile-rep-list {
            display: block;
        }
    }
</style>
@endpush

@section('content')
<div class="container-fluid">
    <div class="row mb-3">
        <div class="col-12">
            <h4 class="main-title mb-1">Laporan Transaksi</h4>
            <p class="text-muted f-s-13 mb-0">
                Rekapitulasi transaksi berdasarkan periode tanggal. Total pengeluaran hanya menghitung transaksi berbayar.
            </p>
        </div>
    </div>

    {{-- Filter Periode --}}
    <div class="card rep-filter-card mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('storefront.dashboard.report') }}" class="row g-2 align-items-end">
                <div class="col-12 col-sm-5 col-md-4">
                    <label for="repFrom" class="form-label f-s-12 fw-semibold text-muted mb-1">Tanggal Mulai</label>
                    <input id="repFrom" type="date" name="from" class="form-control" value="{{ $from }}">
                </div>
                <div class="col-12 col-sm-5 col-md-4">
                    <label for="repTo" class="form-label f-s-12 fw-semibold text-muted mb-1">Tanggal Akhir</label>
                    <input id="repTo" type="date" name="to" class="form-control" value="{{ $to }}">
                </div>
                <div class="col-12 col-sm-2 col-md-4 d-flex gap-2">
                    <button type="submit" class="btn aligo-btn-primary flex-grow-1 flex-md-grow-0 px-4">
                        Terapkan
                    </button>
                    <a href="{{ route('storefront.dashboard.report') }}" class="btn btn-outline-secondary">
                        Reset
                    </a>
                </div>
            </form>
        </div>
    </div>

    {{-- Ringkasan Periode --}}
    <div class="rep-summary-grid">
        <div class="rep-kpi-card">
            <div class="rep-kpi-card__label">Total Transaksi</div>
            <p class="rep-kpi-card__value">{{ number_format((int) ($summary['total'] ?? 0), 0, ',', '.') }}</p>
        </div>
        <div class="rep-kpi-card">
            <div class="rep-kpi-card__label">Berhasil</div>
            <p class="rep-kpi-card__value rep-kpi-card__value--success">{{ number_format((int) ($summary['success'] ?? 0), 0, ',', '.') }}</p>
        </div>
        <div class="rep-kpi-card">
            <div class="rep-kpi-card__label">Gagal / Dibatalkan</div>
            <p class="rep-kpi-card__value rep-kpi-card__value--danger">{{ number_format((int) ($summary['failed'] ?? 0), 0, ',', '.') }}</p>
        </div>
        <div class="rep-kpi-card">
            <div class="rep-kpi-card__label">Total Pengeluaran</div>
            <p class="rep-kpi-card__value">Rp {{ number_format((int) ($summary['total_spend'] ?? 0), 0, ',', '.') }}</p>
        </div>
    </div>

    {{-- Rekap Harian Desktop --}}
    <div class="card rep-desktop-table">
        <div class="card-header d-flex align-items-center justify-content-between">
            <h5 class="mb-0">Rekap Harian</h5>
            <span class="badge text-bg-light text-secondary">
                {{ \Illuminate\Support\Carbon::parse($from)->format('d M Y') }} – {{ \Illuminate\Support\Carbon::parse($to)->format('d M Y') }}
            </span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Tanggal</th>
                            <th class="text-end">Total Transaksi</th>
                            <th class="text-end">Berhasil</th>
                            <th class="text-end">Gagal</th>
                            <th class="text-end">Total Pengeluaran</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($rows as $row)
                            <tr>
                                <td class="fw-medium">{{ \Illuminate\Support\Carbon::parse($row->date)->format('d/m/Y') }}</td>
                                <td class="text-end">{{ number_format((int) $row->total, 0, ',', '.') }}</td>
                                <td class="text-end text-success fw-medium">{{ number_format((int) $row->success_count, 0, ',', '.') }}</td>
                                <td class="text-end text-danger fw-medium">{{ number_format((int) $row->failed_count, 0, ',', '.') }}</td>
                                <td class="text-end fw-semibold">Rp {{ number_format((int) $row->amount, 0, ',', '.') }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="text-center py-5 text-muted">
                                    Belum ada transaksi pada periode {{ \Illuminate\Support\Carbon::parse($from)->format('d/m/Y') }} – {{ \Illuminate\Support\Carbon::parse($to)->format('d/m/Y') }}.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- Rekap Harian Mobile --}}
    <div class="mobile-rep-list">
        @forelse ($rows as $row)
            <div class="mobile-rep-card">
                <div class="mobile-rep-card__head">
                    <span class="mobile-rep-card__date">{{ \Illuminate\Support\Carbon::parse($row->date)->format('d/m/Y') }}</span>
                    <span class="mobile-rep-card__amount">Rp {{ number_format((int) $row->amount, 0, ',', '.') }}</span>
                </div>
                <div class="mobile-rep-card__stats">
                    <div class="mobile-rep-card__stat">
                        <span>Total</span>
                        <strong>{{ number_format((int) $row->total, 0, ',', '.') }}</strong>
                    </div>
                    <div class="mobile-rep-card__stat">
                        <span>Berhasil</span>
                        <strong class="text-success">{{ number_format((int) $row->success_count, 0, ',', '.') }}</strong>
                    </div>
                    <div class="mobile-rep-card__stat">
                        <span>Gagal</span>
                        <strong class="text-danger">{{ number_format((int) $row->failed_count, 0, ',', '.') }}</strong>
                    </div>
                </div>
            </div>
        @empty
            <div class="card">
                <div class="card-body text-center py-4 text-muted f-s-13">
                    Belum ada transaksi pada periode {{ \Illuminate\Support\Carbon::parse($from)->format('d/m/Y') }} – {{ \Illuminate\Support\Carbon::parse($to)->format('d/m/Y') }}.
                </div>
            </div>
        @endforelse
    </div>
</div>
@endsection
