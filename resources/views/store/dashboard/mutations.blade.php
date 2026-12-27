@extends('store.layouts.dashboard')

@section('title', 'Mutasi Pembayaran — ALIGO')
@section('page_title', 'Mutasi Pembayaran')

@push('head')
<style>
    .mut-summary-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 16px;
        margin-bottom: 20px;
    }
    .mut-kpi-card {
        background: #ffffff;
        border: 1px solid #e6ebf1;
        border-radius: 14px;
        padding: 16px 18px;
        box-shadow: 0 2px 8px rgba(16, 36, 44, 0.04);
    }
    .mut-kpi-card__label {
        font-size: 0.78rem;
        font-weight: 600;
        color: #64748b;
        margin-bottom: 6px;
        text-transform: uppercase;
        letter-spacing: 0.03em;
    }
    .mut-kpi-card__value {
        font-size: 1.3rem;
        font-weight: 700;
        color: #10242C;
        line-height: 1.2;
        margin: 0;
    }
    .mut-kpi-card__value--out { color: #dc2626; }
    .mut-kpi-card__value--in { color: #059669; }

    .mut-badge-out {
        background: rgba(220, 38, 38, 0.12);
        color: #b91c1c;
        font-weight: 600;
    }
    .mut-badge-in {
        background: rgba(5, 150, 105, 0.12);
        color: #047857;
        font-weight: 600;
    }

    .mobile-mut-list {
        display: none;
    }
    .mobile-mut-card {
        background: #ffffff;
        border: 1px solid #e6ebf1;
        border-radius: 14px;
        padding: 14px 16px;
        margin-bottom: 12px;
        box-shadow: 0 2px 6px rgba(16, 36, 44, 0.04);
    }
    .mobile-mut-card__head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        margin-bottom: 10px;
        padding-bottom: 8px;
        border-bottom: 1px dashed #e6ebf1;
    }
    .mobile-mut-card__ref {
        font-weight: 700;
        color: #10242C;
        font-size: 0.88rem;
    }
    .mobile-mut-card__row {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 10px;
        font-size: 0.84rem;
        margin-bottom: 6px;
    }
    .mobile-mut-card__row:last-child {
        margin-bottom: 0;
    }
    .mobile-mut-card__key {
        color: #64748b;
        flex-shrink: 0;
    }
    .mobile-mut-card__val {
        color: #10242C;
        text-align: right;
        font-weight: 500;
        word-break: break-word;
    }

    @media (max-width: 767.98px) {
        .mut-summary-grid {
            grid-template-columns: 1fr;
            gap: 10px;
        }
        .mut-kpi-card {
            padding: 12px 14px;
        }
        .mut-kpi-card__value {
            font-size: 1.12rem;
        }
        .mut-desktop-table {
            display: none !important;
        }
        .mobile-mut-list {
            display: block;
        }
    }
</style>
@endpush

@section('content')
@php
    $hasFilters = !empty(array_filter($filters ?? []));
@endphp
<div class="container-fluid">
    <div class="row mb-3">
        <div class="col-12">
            <h4 class="main-title mb-1">Mutasi Pembayaran</h4>
            <p class="text-muted f-s-13 mb-0">
                Catatan kronologis pembayaran selesai (<strong>Keluar</strong>) dan pengembalian dana / refund (<strong>Masuk</strong>) dari transaksi Anda. Transaksi belum dibayar, pending, atau gagal tidak dicatat di sini.
            </p>
        </div>
    </div>

    {{-- Ringkasan Arus Pembayaran --}}
    <div class="mut-summary-grid">
        <div class="mut-kpi-card">
            <div class="mut-kpi-card__label">Total Mutasi</div>
            <p class="mut-kpi-card__value">{{ number_format((int) ($summary['total_count'] ?? 0), 0, ',', '.') }}</p>
        </div>
        <div class="mut-kpi-card">
            <div class="mut-kpi-card__label">Total Keluar (Pembayaran)</div>
            <p class="mut-kpi-card__value mut-kpi-card__value--out">- Rp {{ number_format((int) ($summary['total_out'] ?? 0), 0, ',', '.') }}</p>
        </div>
        <div class="mut-kpi-card">
            <div class="mut-kpi-card__label">Total Masuk (Refund)</div>
            <p class="mut-kpi-card__value mut-kpi-card__value--in">+ Rp {{ number_format((int) ($summary['total_in'] ?? 0), 0, ',', '.') }}</p>
        </div>
    </div>

    {{-- Filter & Pencarian --}}
    <div class="card mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('storefront.dashboard.mutations') }}" class="row g-2 align-items-end">
                <div class="col-12 col-md-3">
                    <label for="mut-q" class="form-label f-s-12 fw-semibold text-muted mb-1">Pencarian</label>
                    <input id="mut-q" type="search" name="q" class="form-control form-control-sm" value="{{ $filters['q'] ?? '' }}" placeholder="Referensi, layanan, metode...">
                </div>
                <div class="col-12 col-sm-4 col-md-2">
                    <label for="mut-type" class="form-label f-s-12 fw-semibold text-muted mb-1">Jenis Mutasi</label>
                    <select id="mut-type" name="type" class="form-select form-select-sm">
                        <option value="">Semua Jenis</option>
                        <option value="out" @selected(($filters['type'] ?? '') === 'out')>Keluar (Pembayaran)</option>
                        <option value="in" @selected(($filters['type'] ?? '') === 'in')>Masuk (Refund)</option>
                    </select>
                </div>
                <div class="col-6 col-sm-4 col-md-2">
                    <label for="mut-from" class="form-label f-s-12 fw-semibold text-muted mb-1">Dari Tanggal</label>
                    <input id="mut-from" type="date" name="from" class="form-control form-control-sm" value="{{ $filters['from'] ?? '' }}">
                </div>
                <div class="col-6 col-sm-4 col-md-2">
                    <label for="mut-to" class="form-label f-s-12 fw-semibold text-muted mb-1">Sampai</label>
                    <input id="mut-to" type="date" name="to" class="form-control form-control-sm" value="{{ $filters['to'] ?? '' }}">
                </div>
                <div class="col-12 col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-sm aligo-btn-primary flex-grow-1">Terapkan</button>
                    @if ($hasFilters)
                        <a href="{{ route('storefront.dashboard.mutations') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
                    @endif
                </div>
            </form>
        </div>
    </div>

    {{-- Tabel Desktop --}}
    <div class="card mut-desktop-table">
        <div class="card-header d-flex align-items-center justify-content-between">
            <h5 class="mb-0">Daftar Mutasi Pembayaran</h5>
            <span class="text-muted f-s-12">Urutan kronologis terbaru</span>
        </div>
        <div class="card-body">
            @if ($mutations->isEmpty())
                <div class="p-4 text-center text-muted border rounded">
                    Belum ada mutasi pembayaran atau refund yang tercatat.
                </div>
            @else
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Waktu</th>
                                <th>Referensi</th>
                                <th>Layanan</th>
                                <th>Metode</th>
                                <th>Jenis</th>
                                <th class="text-end">Nominal</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($mutations as $item)
                                @php
                                    $isRefund = $item->payment_status === \App\Models\VipTransaction::PAY_REFUND;
                                    $mutTime  = $item->mutation_at
                                        ? \Illuminate\Support\Carbon::parse($item->mutation_at)->timezone('Asia/Jakarta')
                                        : null;
                                    $methodLabel = $item->payment_method
                                        ? strtoupper(str_replace(['_', '-'], ' ', (string) $item->payment_method))
                                        : '-';
                                @endphp
                                <tr>
                                    <td class="text-nowrap">{{ $mutTime ? $mutTime->format('d/m/Y H:i') . ' WIB' : '-' }}</td>
                                    <td class="fw-semibold">{{ $item->reference }}</td>
                                    <td>{{ $item->service_name }}</td>
                                    <td>{{ $methodLabel }}</td>
                                    <td>
                                        @if ($isRefund)
                                            <span class="badge mut-badge-in">Masuk (Refund)</span>
                                        @else
                                            <span class="badge mut-badge-out">Keluar (Pembayaran)</span>
                                        @endif
                                    </td>
                                    <td class="text-end fw-semibold {{ $isRefund ? 'text-success' : 'text-danger' }}">
                                        {{ $isRefund ? '+' : '-' }} Rp {{ number_format((int) $item->sell_price, 0, ',', '.') }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3">
                    <small class="text-muted">
                        Menampilkan {{ $mutations->firstItem() }} sampai {{ $mutations->lastItem() }}
                        dari {{ number_format($mutations->total(), 0, ',', '.') }} data
                    </small>
                    @if ($mutations->hasPages())
                        <div role="navigation" aria-label="Navigasi halaman mutasi pembayaran">
                            <ul class="pagination pagination-sm mb-0">
                                <li class="page-item {{ $mutations->onFirstPage() ? 'disabled' : '' }}">
                                    <a class="page-link" href="{{ $mutations->previousPageUrl() ?? '#' }}" rel="prev">&lsaquo; Sebelumnya</a>
                                </li>
                                @foreach ($mutations->getUrlRange(max(1, $mutations->currentPage() - 2), min($mutations->lastPage(), $mutations->currentPage() + 2)) as $pageNum => $url)
                                    <li class="page-item {{ $pageNum === $mutations->currentPage() ? 'active' : '' }}">
                                        <a class="page-link" href="{{ $url }}">{{ $pageNum }}</a>
                                    </li>
                                @endforeach
                                <li class="page-item {{ $mutations->hasMorePages() ? '' : 'disabled' }}">
                                    <a class="page-link" href="{{ $mutations->nextPageUrl() ?? '#' }}" rel="next">Berikutnya &rsaquo;</a>
                                </li>
                            </ul>
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </div>

    {{-- Stacked Cards Mobile --}}
    <div class="mobile-mut-list">
        @forelse ($mutations as $item)
            @php
                $isRefund = $item->payment_status === \App\Models\VipTransaction::PAY_REFUND;
                $mutTime  = $item->mutation_at
                    ? \Illuminate\Support\Carbon::parse($item->mutation_at)->timezone('Asia/Jakarta')
                    : null;
                $methodLabel = $item->payment_method
                    ? strtoupper(str_replace(['_', '-'], ' ', (string) $item->payment_method))
                    : '-';
            @endphp
            <div class="mobile-mut-card">
                <div class="mobile-mut-card__head">
                    <span class="mobile-mut-card__ref">{{ $item->reference }}</span>
                    @if ($isRefund)
                        <span class="badge mut-badge-in">Masuk (Refund)</span>
                    @else
                        <span class="badge mut-badge-out">Keluar</span>
                    @endif
                </div>
                <div class="mobile-mut-card__row">
                    <span class="mobile-mut-card__key">Waktu</span>
                    <span class="mobile-mut-card__val">{{ $mutTime ? $mutTime->format('d/m/Y H:i') . ' WIB' : '-' }}</span>
                </div>
                <div class="mobile-mut-card__row">
                    <span class="mobile-mut-card__key">Layanan</span>
                    <span class="mobile-mut-card__val">{{ $item->service_name }}</span>
                </div>
                <div class="mobile-mut-card__row">
                    <span class="mobile-mut-card__key">Metode</span>
                    <span class="mobile-mut-card__val">{{ $methodLabel }}</span>
                </div>
                <div class="mobile-mut-card__row">
                    <span class="mobile-mut-card__key">Nominal</span>
                    <span class="mobile-mut-card__val fw-bold {{ $isRefund ? 'text-success' : 'text-danger' }}">
                        {{ $isRefund ? '+' : '-' }} Rp {{ number_format((int) $item->sell_price, 0, ',', '.') }}
                    </span>
                </div>
            </div>
        @empty
            <div class="card">
                <div class="card-body text-center py-4 text-muted f-s-13">
                    Belum ada mutasi pembayaran atau refund yang tercatat.
                </div>
            </div>
        @endforelse

        @if ($mutations->hasPages())
            <div class="d-flex flex-column align-items-center gap-2 mt-3">
                <small class="text-muted">
                    Menampilkan {{ $mutations->firstItem() }} sampai {{ $mutations->lastItem() }}
                    dari {{ number_format($mutations->total(), 0, ',', '.') }} data
                </small>
                <div role="navigation" class="d-flex justify-content-between align-items-center w-100 gap-2" aria-label="Halaman mutasi pembayaran">
                    @if ($mutations->onFirstPage())
                        <span class="btn btn-sm btn-outline-secondary disabled" aria-disabled="true">&lsaquo; Sebelumnya</span>
                    @else
                        <a href="{{ $mutations->previousPageUrl() }}" class="btn btn-sm btn-outline-secondary" rel="prev">&lsaquo; Sebelumnya</a>
                    @endif

                    <span class="small fw-semibold text-muted">
                        Hal {{ $mutations->currentPage() }} / {{ $mutations->lastPage() }}
                    </span>

                    @if ($mutations->hasMorePages())
                        <a href="{{ $mutations->nextPageUrl() }}" class="btn btn-sm btn-outline-secondary" rel="next">Berikutnya &rsaquo;</a>
                    @else
                        <span class="btn btn-sm btn-outline-secondary disabled" aria-disabled="true">Berikutnya &rsaquo;</span>
                    @endif
                </div>
            </div>
        @endif
    </div>

    <div class="mt-3 text-muted f-s-12">
        <i class="ph ph-info me-1"></i>
        Catatan: Data ini merupakan riwayat arus pembayaran transaksi (bukan saldo akun). Waktu pembayaran bersumber dari <code>paid_at</code>; untuk transaksi refund, waktu menggunakan pencatatan perubahan status terakhir karena tidak tersedia kolom waktu refund terpisah.
    </div>
</div>
@endsection
