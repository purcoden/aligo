@extends('store.dashboard.layout')

@section('title', 'Riwayat Transaksi — ALIGO')

@push('head')
    @include('vipayment.partials.table-styles')
@endpush

@section('dashboard')
@php
    $statusGroups = \App\Support\CustomerOrderStatus::filterGroups();
    $perPage      = (int) ($filters['per_page'] ?? 10);
    $hasFilters   = !empty(array_filter($filters ?? []));
@endphp

<div class="container-fluid">
    {{-- DESKTOP VIEW (100% UTUH SEPERTI SEKARANG) --}}
    <div class="card d-none d-md-block">
        <div class="card-header">
            <h5 class="mb-0">Riwayat Transaksi</h5>
        </div>
        <div class="card-body">
            <form method="GET" action="{{ route('storefront.dashboard.history') }}" class="row g-2 align-items-end mb-3">
                <div class="col-12 col-md-2">
                    <label for="tx-q" class="form-label mb-1">Pencarian</label>
                    <input id="tx-q" type="search" name="q" class="form-control form-control-sm" value="{{ $filters['q'] ?? '' }}" placeholder="Referensi, produk, tujuan...">
                </div>
                <div class="col-6 col-md-2">
                    <label for="tx-cat" class="form-label mb-1">Kategori</label>
                    <select id="tx-cat" name="category" class="form-select form-select-sm">
                        <option value="">Semua Kategori</option>
                        <option value="{{ \App\Models\VipService::KIND_GAME }}" @selected(($filters['category'] ?? '') === \App\Models\VipService::KIND_GAME)>Game &amp; Streaming</option>
                        <option value="{{ \App\Models\VipService::KIND_PREPAID }}" @selected(($filters['category'] ?? '') === \App\Models\VipService::KIND_PREPAID)>Pulsa &amp; PPOB</option>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label for="tx-status" class="form-label mb-1">Status</label>
                    <select id="tx-status" name="status" class="form-select form-select-sm">
                        <option value="">Semua Status</option>
                        @foreach ($statusGroups as $key => $group)
                            <option value="{{ $key }}" @selected(($filters['status'] ?? '') === $key)>{{ $group['label'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label for="tx-from" class="form-label mb-1">Dari Tanggal</label>
                    <input id="tx-from" type="date" name="from" class="form-control form-control-sm" value="{{ $filters['from'] ?? '' }}">
                </div>
                <div class="col-6 col-md-2">
                    <label for="tx-to" class="form-label mb-1">Sampai</label>
                    <input id="tx-to" type="date" name="to" class="form-control form-control-sm" value="{{ $filters['to'] ?? '' }}">
                </div>
                <div class="col-12 col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-sm aligo-btn-primary flex-grow-1">Terapkan</button>
                    @if ($hasFilters)
                        <a href="{{ route('storefront.dashboard.history') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
                    @endif
                </div>
            </form>

            @if ($transactions->isEmpty())
                <div class="p-4 text-center text-muted border rounded">
                    Belum ada riwayat transaksi yang sesuai.
                </div>
            @else
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Referensi</th>
                                <th>Tanggal</th>
                                <th>Produk</th>
                                <th>Tujuan</th>
                                <th>Harga</th>
                                <th>Status</th>
                                <th class="text-end">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($transactions as $tx)
                                @php
                                    $badge = \App\Support\CustomerOrderStatus::resolve($tx);
                                    $dt = $tx->created_at?->timezone('Asia/Jakarta');
                                    $badgeClass = match ((string) $tx->status) {
                                        \App\Models\VipTransaction::STATUS_SUCCESS => 'bg-light-green text-green',
                                        \App\Models\VipTransaction::STATUS_PROCESSING => 'bg-light-blue text-blue',
                                        \App\Models\VipTransaction::STATUS_ERROR, \App\Models\VipTransaction::STATUS_CANCELED => 'bg-light-pink text-pink',
                                        default => 'bg-light-orange text-orange',
                                    };
                                @endphp
                                <tr>
                                    <td class="fw-semibold">{{ $tx->reference }}</td>
                                    <td>{{ $dt?->format('d/m/Y H:i') }} WIB</td>
                                    <td>{{ $tx->service_name }}</td>
                                    <td>{{ $tx->target }}</td>
                                    <td class="fw-semibold">Rp{{ number_format((int) $tx->sell_price, 0, ',', '.') }}</td>
                                    <td><span class="badge {{ $badgeClass }}">{{ $badge['label'] ?? ucfirst((string) $tx->status) }}</span></td>
                                    <td class="text-end">
                                        <a href="{{ route('storefront.payment.show', $tx->reference) }}" class="btn btn-sm btn-outline-secondary">Detail</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3">
                    <small class="text-muted">
                        Menampilkan {{ $transactions->firstItem() }} sampai {{ $transactions->lastItem() }}
                        dari {{ number_format($transactions->total(), 0, ',', '.') }} data
                    </small>
                    @if ($transactions->hasPages())
                        <div role="navigation" aria-label="Navigasi halaman riwayat transaksi">
                            <ul class="pagination pagination-sm mb-0">
                                <li class="page-item {{ $transactions->onFirstPage() ? 'disabled' : '' }}">
                                    <a class="page-link" href="{{ $transactions->previousPageUrl() ?? '#' }}" rel="prev">&lsaquo; Sebelumnya</a>
                                </li>
                                @foreach ($transactions->getUrlRange(max(1, $transactions->currentPage() - 2), min($transactions->lastPage(), $transactions->currentPage() + 2)) as $pageNum => $url)
                                    <li class="page-item {{ $pageNum === $transactions->currentPage() ? 'active' : '' }}">
                                        <a class="page-link" href="{{ $url }}">{{ $pageNum }}</a>
                                    </li>
                                @endforeach
                                <li class="page-item {{ $transactions->hasMorePages() ? '' : 'disabled' }}">
                                    <a class="page-link" href="{{ $transactions->nextPageUrl() ?? '#' }}" rel="next">Berikutnya &rsaquo;</a>
                                </li>
                            </ul>
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </div>

    {{-- MOBILE VIEW — MENGIKUTI POLA ASLI HALAMAN TRANSAKSI ADMIN (https://aligo.id/admin/transactions) --}}
    <div class="d-md-none">
        <div class="mb-3">
            <h5 class="mb-0 fw-bold">Riwayat Transaksi</h5>
            <span class="text-muted small">Seluruh riwayat pembelian produk digital pada akun Anda</span>
        </div>

        {{-- Accordion Filter & Pencarian (pola asli admin/transactions) --}}
        <div class="accordion border-0 mb-3" id="customerTxFilterAcc">
            <div class="accordion-item border-0 shadow-sm" style="border-radius:12px; overflow:hidden;">
                <h2 class="accordion-header">
                    <button class="accordion-button bg-white fw-bold px-3 py-3 {{ $hasFilters ? '' : 'collapsed' }}"
                            type="button"
                            data-bs-toggle="collapse"
                            data-bs-target="#collapseCustomerTxFilter"
                            aria-expanded="{{ $hasFilters ? 'true' : 'false' }}"
                            style="color:#082F32 !important; font-size:14px;">
                        <i class="ph-duotone ph-funnel me-2" style="color:#ec008c;"></i> Filter &amp; Pencarian
                    </button>
                </h2>
                <div id="collapseCustomerTxFilter" class="accordion-collapse collapse {{ $hasFilters ? 'show' : '' }}" data-bs-parent="#customerTxFilterAcc">
                    <div class="accordion-body bg-white pt-1 px-3 pb-3">
                        <form method="GET" action="{{ route('storefront.dashboard.history') }}" class="row g-2">
                            <div class="col-12">
                                <label for="m-tx-q" class="form-label small fw-bold text-secondary mb-1">Cari</label>
                                <input id="m-tx-q" type="search" name="q" class="form-control ios-input" value="{{ $filters['q'] ?? '' }}" placeholder="Referensi, produk, tujuan...">
                            </div>
                            <div class="col-6">
                                <label for="m-tx-cat" class="form-label small fw-bold text-secondary mb-1">Kategori</label>
                                <select id="m-tx-cat" name="category" class="form-select ios-input">
                                    <option value="">- Semua -</option>
                                    <option value="{{ \App\Models\VipService::KIND_GAME }}" @selected(($filters['category'] ?? '') === \App\Models\VipService::KIND_GAME)>Game &amp; Streaming</option>
                                    <option value="{{ \App\Models\VipService::KIND_PREPAID }}" @selected(($filters['category'] ?? '') === \App\Models\VipService::KIND_PREPAID)>Pulsa &amp; PPOB</option>
                                </select>
                            </div>
                            <div class="col-6">
                                <label for="m-tx-status" class="form-label small fw-bold text-secondary mb-1">Status</label>
                                <select id="m-tx-status" name="status" class="form-select ios-input">
                                    <option value="">- Semua -</option>
                                    @foreach ($statusGroups as $key => $group)
                                        <option value="{{ $key }}" @selected(($filters['status'] ?? '') === $key)>{{ $group['label'] }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-6">
                                <label for="m-tx-from" class="form-label small fw-bold text-secondary mb-1">Dari Tanggal</label>
                                <input id="m-tx-from" type="date" name="from" class="form-control ios-input" value="{{ $filters['from'] ?? '' }}">
                            </div>
                            <div class="col-6">
                                <label for="m-tx-to" class="form-label small fw-bold text-secondary mb-1">Sampai Tanggal</label>
                                <input id="m-tx-to" type="date" name="to" class="form-control ios-input" value="{{ $filters['to'] ?? '' }}">
                            </div>
                            <div class="col-12 d-flex gap-2 pt-2 mt-1 border-top">
                                <button type="submit" class="btn aligo-btn-primary flex-grow-1">Terapkan</button>
                                @if ($hasFilters)
                                    <a href="{{ route('storefront.dashboard.history') }}" class="btn btn-ios-danger px-3">Reset</a>
                                @endif
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        {{-- Daftar Kartu Transaksi Mobile (.mobile-task-card — pola asli admin/transactions) --}}
        @if ($transactions->isEmpty())
            <div class="card mobile-task-card">
                <div class="card-body py-4 text-center text-muted">
                    Belum ada riwayat transaksi yang sesuai.
                </div>
            </div>
        @else
            <div class="row g-2">
                @foreach ($transactions as $tx)
                    @php
                        $badge = \App\Support\CustomerOrderStatus::resolve($tx);
                        $dt = $tx->created_at?->timezone('Asia/Jakarta');
                        $pillClass = match ((string) $tx->status) {
                            \App\Models\VipTransaction::STATUS_SUCCESS => 'available',
                            \App\Models\VipTransaction::STATUS_PROCESSING => 'processing',
                            \App\Models\VipTransaction::STATUS_ERROR, \App\Models\VipTransaction::STATUS_CANCELED => 'failed',
                            \App\Models\VipTransaction::STATUS_WAITING, \App\Models\VipTransaction::STATUS_PENDING => 'waiting',
                            default => 'empty',
                        };
                    @endphp
                    <div class="col-12">
                        <div class="card mobile-task-card mb-0">
                            <div class="card-body p-3">
                                <div class="d-flex align-items-center justify-content-between gap-2 mb-2 pb-2 border-bottom">
                                    <span class="service-code text-pink-brand">{{ $tx->reference }}</span>
                                    <span class="stage-pill {{ $pillClass }}">{{ $badge['label'] ?? ucfirst((string) $tx->status) }}</span>
                                </div>
                                <div class="mtc-row">
                                    <span class="mtc-key">Waktu</span>
                                    <span class="mtc-val">{{ $dt?->format('d/m/Y H:i') }} WIB</span>
                                </div>
                                <div class="mtc-row">
                                    <span class="mtc-key">Layanan</span>
                                    <span class="mtc-val">{{ $tx->service_name }}</span>
                                </div>
                                <div class="mtc-row">
                                    <span class="mtc-key">Tujuan</span>
                                    <span class="mtc-val">{{ $tx->target }}</span>
                                </div>
                                <div class="mtc-row">
                                    <span class="mtc-key">Harga</span>
                                    <span class="mtc-val text-pink-brand">Rp{{ number_format((int) $tx->sell_price, 0, ',', '.') }}</span>
                                </div>
                                <div class="mtc-actions">
                                    <a href="{{ route('storefront.payment.show', $tx->reference) }}" class="btn btn-ios-secondary">
                                        <i class="ph ph-eye me-1"></i> Detail
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="d-flex flex-column align-items-center gap-2 mt-3">
                <small class="text-muted">
                    Menampilkan {{ $transactions->firstItem() }} sampai {{ $transactions->lastItem() }}
                    dari {{ number_format($transactions->total(), 0, ',', '.') }} data
                </small>
                @if ($transactions->hasPages())
                    <div role="navigation" class="d-flex justify-content-between align-items-center w-100 gap-2" aria-label="Halaman riwayat transaksi">
                        @if ($transactions->onFirstPage())
                            <span class="btn btn-sm btn-ios-secondary disabled" aria-disabled="true">&lsaquo; Sebelumnya</span>
                        @else
                            <a href="{{ $transactions->previousPageUrl() }}" class="btn btn-sm btn-ios-secondary" rel="prev">&lsaquo; Sebelumnya</a>
                        @endif

                        <span class="small fw-semibold text-muted">
                            Halaman {{ $transactions->currentPage() }} dari {{ $transactions->lastPage() }}
                        </span>

                        @if ($transactions->hasMorePages())
                            <a href="{{ $transactions->nextPageUrl() }}" class="btn btn-sm btn-ios-secondary" rel="next">Berikutnya &rsaquo;</a>
                        @else
                            <span class="btn btn-sm btn-ios-secondary disabled" aria-disabled="true">Berikutnya &rsaquo;</span>
                        @endif
                    </div>
                @endif
            </div>
        @endif
    </div>
</div>
@endsection
