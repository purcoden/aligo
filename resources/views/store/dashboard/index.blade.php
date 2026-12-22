@extends('store.dashboard.layout')

@section('title', 'Dashboard — ALIGO')

@section('dashboard')
<div class="ag-aff">
    {{-- 1. Greeting & Identitas Pelanggan --}}
    <section class="ag-aff__card" style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:14px;">
        <div>
            <h1 class="ag-aff__title">Halo, {{ $customer->name }}</h1>
            <p class="ag-aff__subtitle">
                {{ '@' . $customer->username }} &middot; {{ $customer->email }}
            </p>
        </div>
        <div>
            @if ($customer->hasVerifiedEmail())
                <span class="ag-aff__pill ag-aff__pill--active">Akun Terverifikasi</span>
            @else
                <a href="{{ route('storefront.dashboard.profile') }}" class="ag-aff__pill ag-aff__pill--inactive">Email Belum Diverifikasi</a>
            @endif
        </div>
    </section>

    {{-- 2. KPI Ringkasan Akun (4 Kolom Proporsional — selaras Admin Dashboard) --}}
    <div class="ag-aff__stats-4 ag-summary">
        <div class="ag-aff__stat ag-aff__stat--kpi">
            <div class="ag-aff__stat-head">
                <span class="ag-aff__stat-label">Total Transaksi</span>
                <span class="ag-aff__stat-ico ag-aff__stat-ico--gold" aria-hidden="true"><x-ag-icon name="receipt" /></span>
            </div>
            <span class="ag-aff__stat-val">{{ number_format($kpi['total_transactions'], 0, ',', '.') }}</span>
        </div>
        <div class="ag-aff__stat ag-aff__stat--kpi">
            <div class="ag-aff__stat-head">
                <span class="ag-aff__stat-label">Transaksi Berhasil</span>
                <span class="ag-aff__stat-ico ag-aff__stat-ico--green" aria-hidden="true"><x-ag-icon name="check" /></span>
            </div>
            <span class="ag-aff__stat-val ag-aff__stat-val--lime">{{ number_format($kpi['success_count'], 0, ',', '.') }}</span>
        </div>
        <div class="ag-aff__stat ag-aff__stat--kpi">
            <div class="ag-aff__stat-head">
                <span class="ag-aff__stat-label">Transaksi Diproses</span>
                <span class="ag-aff__stat-ico ag-aff__stat-ico--amber" aria-hidden="true"><x-ag-icon name="clock" /></span>
            </div>
            <span class="ag-aff__stat-val ag-aff__stat-val--amber">{{ number_format($kpi['processing_count'], 0, ',', '.') }}</span>
        </div>
        <div class="ag-aff__stat ag-aff__stat--kpi">
            <div class="ag-aff__stat-head">
                <span class="ag-aff__stat-label">Total Pengeluaran</span>
                <span class="ag-aff__stat-ico ag-aff__stat-ico--blue" aria-hidden="true"><x-ag-icon name="wallet" /></span>
            </div>
            <span class="ag-aff__stat-val">Rp{{ number_format($kpi['total_spend'], 0, ',', '.') }}</span>
        </div>
    </div>

    {{-- 3. Ringkasan 3 Transaksi Terbaru + 4. Ringkasan Status Program Affiliate --}}
    <div class="ag-aff__forms" style="grid-template-columns:minmax(0,2fr) minmax(0,1fr);">
        <section class="ag-aff__card">
            <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;margin-bottom:14px;">
                <h2 class="ag-aff__card-title" style="margin:0;">Transaksi Terbaru</h2>
                <a href="{{ route('storefront.dashboard.history') }}" style="font-size:13px;font-weight:600;color:var(--tgz-primary,#c6c62a);">
                    Lihat Riwayat Transaksi &rarr;
                </a>
            </div>

            @if ($transactions->isEmpty())
                <p class="ag-aff__card-desc" style="margin:0;">Belum ada transaksi pada akun Anda.</p>
            @else
                <div class="ag-aff__table-wrap">
                    <table class="ag-aff__table">
                        <thead>
                            <tr>
                                <th>Referensi</th>
                                <th>Produk</th>
                                <th class="is-num">Total</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($transactions as $tx)
                                @php $badge = \App\Support\CustomerOrderStatus::resolve($tx); @endphp
                                <tr>
                                    <td>{{ $tx->reference }}</td>
                                    <td>{{ $tx->service_name }}</td>
                                    <td class="is-num">Rp{{ number_format((int) $tx->sell_price, 0, ',', '.') }}</td>
                                    <td>{{ $badge['label'] ?? ucfirst((string) $tx->status) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <section class="ag-aff__card ag-aff__form-card">
            <div>
                <h2 class="ag-aff__card-title">Program Affiliate</h2>
                <p class="ag-aff__card-desc">Ringkasan status keanggotaan dan komisi affiliate Anda.</p>

                <div style="margin-bottom:14px;">
                    <span class="ag-aff__meta-label">Status Keanggotaan</span>
                    @if ($affiliate)
                        <span class="ag-aff__pill {{ $affiliate->isActive() ? 'ag-aff__pill--active' : 'ag-aff__pill--inactive' }}">
                            {{ strtoupper($affiliate->status) }}
                        </span>
                    @else
                        <span class="ag-aff__pill" style="background:rgba(148,163,184,0.14);color:#cbd5e1;border:1px solid rgba(148,163,184,0.28);">
                            BELUM BERGABUNG
                        </span>
                    @endif
                </div>

                <div class="ag-aff__balance-box" style="margin-bottom:0;">
                    <div>
                        <span class="ag-aff__meta-label" style="margin-bottom:2px;">Komisi Tersedia</span>
                        <strong style="font-size:18px;color:#7fdb4d;">Rp{{ number_format($affiliateAvailable, 0, ',', '.') }}</strong>
                    </div>
                </div>
            </div>

            <div>
                <a href="{{ route('storefront.dashboard.affiliate') }}" class="ag-btn ag-btn--primary" style="width:100%;justify-content:center;">
                    {{ $affiliate ? 'Kelola Program Affiliate' : 'Gabung Program Affiliate' }}
                </a>
            </div>
        </section>
    </div>
</div>
@endsection
