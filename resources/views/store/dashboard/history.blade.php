@extends('store.dashboard.layout')

@section('title', 'Riwayat Transaksi — ALIGO')

@section('dashboard')
    <div class="ag-page__head">
        <h1>Riwayat Transaksi</h1>
        <p>Semua transaksi yang pernah kamu lakukan pada periode yang dipilih.</p>
    </div>

    {{-- GET, bukan POST: filter harus bisa di-bookmark dan di-refresh tanpa
         dialog "kirim ulang formulir". --}}
    <form method="GET" action="{{ route('storefront.dashboard.history') }}" class="ag-card ag-filter-card" data-loading-title="Memuat riwayat transaksi...">
        <div class="ag-filter-grid">
            <div class="ag-filter-field">
                <label for="fStatus">Status</label>
                <select id="fStatus" name="status" class="ag-select">
                    <option value="">Semua</option>
                    @foreach (\App\Support\CustomerOrderStatus::filterGroups() as $key => $group)
                        <option value="{{ $key }}" @selected(($filters['status'] ?? '') === $key)>{{ $group['label'] }}</option>
                    @endforeach
                </select>
            </div>

            <div class="ag-filter-field">
                <label for="fPay">Status Pembayaran</label>
                <select id="fPay" name="payment_status" class="ag-select">
                    <option value="">Semua</option>
                    <option value="paid" @selected(($filters['payment_status'] ?? '') === 'paid')>Dibayar</option>
                    <option value="refund" @selected(($filters['payment_status'] ?? '') === 'refund')>Dikembalikan</option>
                </select>
            </div>

            <div class="ag-filter-field">
                <label for="fFrom">Tanggal Mulai</label>
                <input id="fFrom" type="date" name="from" class="ag-input" value="{{ $filters['from'] ?? '' }}">
            </div>

            <div class="ag-filter-field">
                <label for="fTo">Tanggal Akhir</label>
                <input id="fTo" type="date" name="to" class="ag-input" value="{{ $filters['to'] ?? '' }}">
            </div>

            <div class="ag-filter-field ag-filter-field--full">
                <label for="fQ">Cari</label>
                <input id="fQ" type="text" name="q" class="ag-input" value="{{ $filters['q'] ?? '' }}"
                       placeholder="Nomor invoice, nama layanan, atau tujuan">
            </div>
        </div>

        <div class="ag-actions-row">
            <select name="per_page" class="ag-select" aria-label="Jumlah baris">
                @foreach ([10, 25, 50, 100] as $n)
                    <option value="{{ $n }}" @selected((int) ($filters['per_page'] ?? 10) === $n)>{{ $n }} baris</option>
                @endforeach
            </select>
            <a href="{{ route('storefront.dashboard.history') }}" class="ag-btn ag-btn--ghost">Reset</a>
            <button type="submit" class="ag-btn ag-btn--primary">Terapkan</button>
        </div>
    </form>

    @include('store.dashboard.partials.transaction-table', [
        'transactions' => $transactions,
        'emptyText'    => 'Tidak ada transaksi yang cocok dengan filter ini.',
    ])

    {{-- Paginator bawaan Laravel merender markup Tailwind, dan style.css
         tidak dimuat di storefront — jadi prev/next ditulis manual. --}}
    @if ($transactions->hasPages())
        <div class="ag-pagination ag-actions-row">
            <span class="ag-muted">
                Menampilkan {{ $transactions->firstItem() }}–{{ $transactions->lastItem() }}
                dari {{ number_format($transactions->total(), 0, ',', '.') }} transaksi
            </span>

            @if ($transactions->onFirstPage())
                <span class="ag-btn ag-btn--outline">Sebelumnya</span>
            @else
                <a href="{{ $transactions->previousPageUrl() }}" class="ag-btn ag-btn--ghost">Sebelumnya</a>
            @endif

            @if ($transactions->hasMorePages())
                <a href="{{ $transactions->nextPageUrl() }}" class="ag-btn ag-btn--ghost">Berikutnya</a>
            @else
                <span class="ag-btn ag-btn--outline">Berikutnya</span>
            @endif
        </div>
    @endif
@endsection
