@extends('store.dashboard.layout')

@section('title', 'Dashboard — ALIGO')

@push('head')
<style>
    @media (max-width: 767.98px) {
        /* Samakan tepat padding container & skala tipografi KPI mobile dengan Admin Dashboard */
        body.aligo-customer-dash:has(.aligo-cust-home) .app-wrapper .app-content main {
            padding: 14px 0 24px !important;
        }
        .aligo-cust-home.container-fluid {
            padding-top: 14px;
            padding-left: 16px !important;
            padding-right: 16px !important;
        }
        .aligo-cust-home .eshop-cards-container .eshop-cards h3 {
            font-size: 30px !important;
            line-height: 42px !important;
            margin-bottom: 0 !important;
            white-space: nowrap;
        }
        .aligo-cust-home .eshop-cards-container .eshop-cards p.mg-b-35 {
            font-size: 15px !important;
            line-height: 24px !important;
            margin-bottom: 35px !important;
        }
        .aligo-cust-home .eshop-cards-container .eshop-cards .badge {
            font-size: 11.25px !important;
            padding: 3.375px 10.125px !important;
        }
        .aligo-cust-home .cust-activity-card {
            border-radius: 9.6px !important;
            box-shadow: 0 1.6px 8px rgba(40, 35, 45, 0.1) !important;
        }
        .aligo-cust-home .cust-activity-mobile-item {
            padding: 14px 16px;
            border-bottom: 1px solid #eef2f6;
        }
        .aligo-cust-home .cust-activity-mobile-item:last-child {
            border-bottom: 0;
        }
        .aligo-cust-home .cust-activity-mobile-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            margin-bottom: 6px;
        }
        .aligo-cust-home .cust-activity-mobile-ref {
            font-size: 0.85rem;
            font-weight: 700;
            color: #10242C;
            word-break: break-all;
        }
        .aligo-cust-home .cust-activity-mobile-service {
            font-size: 0.86rem;
            font-weight: 500;
            color: #334155;
            margin-bottom: 8px;
        }
        .aligo-cust-home .cust-activity-mobile-foot {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
        }
        .aligo-cust-home .cust-activity-mobile-meta {
            display: flex;
            flex-direction: column;
            gap: 2px;
        }
        .aligo-cust-home .cust-activity-mobile-price {
            font-size: 0.92rem;
            font-weight: 700;
            color: #10242C;
        }
        .aligo-cust-home .cust-activity-mobile-date {
            font-size: 0.74rem;
            color: #64748b;
        }
    }
</style>
@endpush

@section('dashboard')
<div class="container-fluid aligo-cust-home">
    <div class="row">
        {{-- 4 KPI CARDS — KOMPONEN ASLI DASHBOARD ADMIN ALIGO --}}
        <div class="col-12 eshop-cards-container">
            <div class="row">
                <div class="col-6 col-md-6 col-lg-3">
                    <div class="card">
                        <span class="bg-pink h-50 w-50 d-flex-center rounded-circle m-auto eshop-icon-box">
                            <i class="ph ph-receipt f-s-24"></i>
                        </span>
                        <div class="card-body eshop-cards text-center">
                            <span class="ripple-effect"></span>
                            <div class="overflow-hidden">
                                <h3 class="text-pink mb-0 font-weight-bold" style="color: #d63384 !important;">
                                    {{ number_format($kpi['total_transactions'], 0, ',', '.') }}
                                </h3>
                                <p class="mg-b-35 f-w-600 text-dark-800 txt-ellipsis-1">Total Transaksi</p>
                                <a href="{{ route('storefront.dashboard.history') }}" class="badge bg-light-pink text-pink">Lihat Semua</a>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-6 col-md-6 col-lg-3">
                    <div class="card">
                        <span class="bg-green h-50 w-50 d-flex-center rounded-circle m-auto eshop-icon-box">
                            <i class="ph-duotone ph-check-circle f-s-24"></i>
                        </span>
                        <div class="card-body eshop-cards text-center">
                            <span class="ripple-effect"></span>
                            <div class="overflow-hidden">
                                <h3 class="text-green mb-0 font-weight-bold" style="color: #198754 !important;">
                                    {{ number_format($kpi['success_count'], 0, ',', '.') }}
                                </h3>
                                <p class="mg-b-35 f-w-600 text-dark-800 txt-ellipsis-1">Transaksi Berhasil</p>
                                <a href="{{ route('storefront.dashboard.history', ['status' => 'success']) }}" class="badge bg-light-green text-green">Lihat Semua</a>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-6 col-md-6 col-lg-3">
                    <div class="card">
                        <span class="bg-orange h-50 w-50 d-flex-center rounded-circle m-auto eshop-icon-box">
                            <i class="ph-duotone ph-clock-countdown f-s-24"></i>
                        </span>
                        <div class="card-body eshop-cards text-center">
                            <span class="ripple-effect"></span>
                            <div class="overflow-hidden">
                                <h3 class="text-orange mb-0 font-weight-bold" style="color: #fd7e14 !important;">
                                    {{ number_format($kpi['processing_count'], 0, ',', '.') }}
                                </h3>
                                <p class="mg-b-35 f-w-600 text-dark-800 txt-ellipsis-1">Sedang Diproses</p>
                                <a href="{{ route('storefront.dashboard.history', ['status' => 'processing']) }}" class="badge bg-light-orange text-orange">Lihat Semua</a>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-6 col-md-6 col-lg-3">
                    <div class="card">
                        <span class="bg-blue h-50 w-50 d-flex-center rounded-circle m-auto eshop-icon-box">
                            <i class="ph-duotone ph-currency-circle-dollar f-s-24"></i>
                        </span>
                        <div class="card-body eshop-cards text-center">
                            <span class="ripple-effect"></span>
                            <div class="overflow-hidden">
                                <h3 class="text-blue mb-0 font-weight-bold" style="color: #0d6efd !important;">
                                    Rp{{ number_format($kpi['total_spend'], 0, ',', '.') }}
                                </h3>
                                <p class="mg-b-35 f-w-600 text-dark-800 txt-ellipsis-1">Total Pengeluaran</p>
                                <a href="{{ route('storefront.dashboard.history') }}" class="badge bg-light-blue text-blue">Lihat Semua</a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- AKTIVITAS TERBARU — KOMPONEN CARD TABEL ASLI ADMIN --}}
        <div class="col-12">
            <div class="card cust-activity-card">
                <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <h5 class="mb-0">Aktivitas Terbaru</h5>
                    <a href="{{ route('storefront.dashboard.history') }}" class="badge bg-light-blue text-blue text-decoration-none">
                        Lihat Semua
                    </a>
                </div>
                <div class="card-body p-0">
                    @if ($transactions->isEmpty())
                        <div class="p-4 text-center text-muted">
                            Belum ada aktivitas transaksi pada akun Anda.
                        </div>
                    @else
                        {{-- Desktop table (100% utuh) --}}
                        <div class="table-responsive d-none d-md-block">
                            <table class="table table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Referensi</th>
                                        <th>Tanggal</th>
                                        <th>Produk</th>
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

                        {{-- Mobile list (bebas terpotong / bebas scroll horizontal) --}}
                        <div class="d-md-none">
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
                                <div class="cust-activity-mobile-item">
                                    <div class="cust-activity-mobile-head">
                                        <span class="cust-activity-mobile-ref">{{ $tx->reference }}</span>
                                        <span class="badge {{ $badgeClass }}">{{ $badge['label'] ?? ucfirst((string) $tx->status) }}</span>
                                    </div>
                                    <div class="cust-activity-mobile-service">{{ $tx->service_name }}</div>
                                    <div class="cust-activity-mobile-foot">
                                        <div class="cust-activity-mobile-meta">
                                            <span class="cust-activity-mobile-price">Rp{{ number_format((int) $tx->sell_price, 0, ',', '.') }}</span>
                                            <span class="cust-activity-mobile-date">{{ $dt?->format('d/m/Y H:i') }} WIB</span>
                                        </div>
                                        <a href="{{ route('storefront.payment.show', $tx->reference) }}" class="btn btn-sm btn-outline-secondary px-3">Detail</a>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
