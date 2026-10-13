@extends('store.dashboard.layout')

@section('title', 'Riwayat Transaksi — ALIGO')

@section('dashboard')
    @php
        $statusGroups = \App\Support\CustomerOrderStatus::filterGroups();
        $perPage      = (int) ($filters['per_page'] ?? 10);

        // Chip filter aktif: tiap chip menautkan ke URL tanpa filter itu.
        $chips = [];
        if (! empty($filters['status']))         { $chips['status']         = 'Status: ' . ($statusGroups[$filters['status']]['label'] ?? $filters['status']); }
        if (! empty($filters['payment_status'])) { $chips['payment_status'] = 'Pembayaran: ' . ($filters['payment_status'] === 'paid' ? 'Dibayar' : 'Dikembalikan'); }
        if (! empty($filters['from']))           { $chips['from']           = 'Dari ' . $filters['from']; }
        if (! empty($filters['to']))             { $chips['to']             = 'Sampai ' . $filters['to']; }
        if (! empty($filters['q']))              { $chips['q']              = 'Cari: ' . \Illuminate\Support\Str::limit($filters['q'], 24); }

        $removeUrl = fn (string $key) => route('storefront.dashboard.history', array_diff_key(
            request()->query(),
            [$key => 1, 'page' => 1]
        ));

        // Filter lanjutan terbuka bila salah satunya sedang dipakai.
        $advancedOpen = isset($chips['status']) || isset($chips['payment_status']) || isset($chips['from']) || isset($chips['to']);

        // Nomor halaman bergaya referensi: « 1 2 3 » dengan jendela di sekitar halaman aktif.
        $current = $transactions->currentPage();
        $last    = $transactions->lastPage();
        $window  = collect([1, $last])->merge(range(max(1, $current - 1), min($last, $current + 1)))->unique()->sort()->values();
    @endphp

    {{-- Legenda status: arti setiap label, seperti kotak keterangan di referensi. --}}
    <div class="ag-legend" data-role="status-legend" role="note">
        <ul class="ag-legend__list">
            <li><span class="ag-legend__icon ag-legend__icon--warning" aria-hidden="true"><x-ag-icon name="clock" /></span><strong>Menunggu Pembayaran:</strong> pesanan belum dibayar atau menunggu verifikasi transfer.</li>
            <li><span class="ag-legend__icon ag-legend__icon--info" aria-hidden="true"><x-ag-icon name="refresh" /></span><strong>Diproses:</strong> pembayaran diterima dan pesanan sedang dikerjakan.</li>
            <li><span class="ag-legend__icon ag-legend__icon--success" aria-hidden="true"><x-ag-icon name="check" /></span><strong>Berhasil:</strong> pesanan sudah berhasil diproses.</li>
            <li><span class="ag-legend__icon ag-legend__icon--danger" aria-hidden="true"><x-ag-icon name="ban" /></span><strong>Belum berhasil / Dibatalkan:</strong> pesanan tidak dapat diproses atau dibatalkan.</li>
        </ul>
        <button type="button" class="ag-legend__close" data-role="status-legend-close" aria-label="Tutup keterangan status">×</button>
    </div>

    <section class="ag-card ag-history" aria-labelledby="history-title">
        <h1 class="ag-history__title" id="history-title">Riwayat Transaksi</h1>

        {{-- GET, bukan POST: filter bisa di-bookmark dan di-refresh tanpa dialog "kirim ulang formulir". --}}
        <form method="GET" action="{{ route('storefront.dashboard.history') }}" class="ag-history__form" data-role="history-form" data-loading-title="Memuat riwayat transaksi...">
            <div class="ag-history__toolbar">
                <label class="ag-history__show">
                    <span>Tampilkan</span>
                    <select name="per_page" class="ag-select" data-role="history-per-page" aria-label="Jumlah data per halaman">
                        @foreach ([10, 25, 50, 100] as $n)
                            <option value="{{ $n }}" @selected($perPage === $n)>{{ $n }}</option>
                        @endforeach
                    </select>
                    <span>data</span>
                </label>

                <div class="ag-history__search">
                    <label for="fQ">Cari:</label>
                    <input id="fQ" type="search" name="q" class="ag-input" value="{{ $filters['q'] ?? '' }}"
                           placeholder="Invoice, layanan, atau tujuan" autocomplete="off">
                    <button type="submit" class="ag-btn ag-btn--primary ag-btn--sm ag-history__go">Cari</button>
                </div>
            </div>

            <details class="ag-filter-more" @if ($advancedOpen) open @endif>
                <summary>Filter lainnya</summary>

                <div class="ag-filter-grid">
                    <div class="ag-filter-field">
                        <label for="fStatus">Status</label>
                        <select id="fStatus" name="status" class="ag-select">
                            <option value="">Semua</option>
                            @foreach ($statusGroups as $key => $group)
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
                </div>

                <button type="submit" class="ag-btn ag-btn--ghost ag-btn--sm">Terapkan filter</button>
            </details>

            @if ($chips !== [])
                <div class="ag-filter-chips" aria-label="Filter aktif">
                    @foreach ($chips as $key => $label)
                        <a href="{{ $removeUrl($key) }}" class="ag-filter-chip" aria-label="Hapus filter {{ $label }}">
                            <span>{{ $label }}</span><span aria-hidden="true">×</span>
                        </a>
                    @endforeach
                    <a href="{{ route('storefront.dashboard.history') }}" class="ag-filter-reset">Reset semua</a>
                </div>
            @endif
        </form>

        @include('store.dashboard.partials.transaction-table', [
            'transactions' => $transactions,
            'emptyText'    => $chips !== []
                ? 'Tidak ada transaksi yang cocok dengan filter ini.'
                : 'Kamu belum punya transaksi.',
        ])

        @if ($transactions->total() > 0)
            <div class="ag-history__foot">
                <p class="ag-muted" role="status">
                    Menampilkan {{ $transactions->firstItem() }} sampai {{ $transactions->lastItem() }}
                    dari {{ number_format($transactions->total(), 0, ',', '.') }} data
                </p>

                @if ($transactions->hasPages())
                    <nav class="ag-pager" aria-label="Halaman riwayat transaksi">
                        @if ($transactions->onFirstPage())
                            <span class="ag-pager__item is-disabled" aria-disabled="true" aria-label="Halaman sebelumnya">«</span>
                        @else
                            <a class="ag-pager__item" href="{{ $transactions->previousPageUrl() }}" rel="prev" aria-label="Halaman sebelumnya">«</a>
                        @endif

                        @php $prev = 0; @endphp
                        @foreach ($window as $page)
                            @if ($page - $prev > 1)
                                <span class="ag-pager__gap" aria-hidden="true">…</span>
                            @endif
                            @if ($page === $current)
                                <span class="ag-pager__item is-active" aria-current="page">{{ $page }}</span>
                            @else
                                <a class="ag-pager__item" href="{{ $transactions->url($page) }}" aria-label="Halaman {{ $page }}">{{ $page }}</a>
                            @endif
                            @php $prev = $page; @endphp
                        @endforeach

                        @if ($transactions->hasMorePages())
                            <a class="ag-pager__item" href="{{ $transactions->nextPageUrl() }}" rel="next" aria-label="Halaman berikutnya">»</a>
                        @else
                            <span class="ag-pager__item is-disabled" aria-disabled="true" aria-label="Halaman berikutnya">»</span>
                        @endif
                    </nav>
                @endif
            </div>
        @endif
    </section>

    {{-- Jendela "Detail Pesanan" (meniru modal "Order Details" referensi). Satu
         <dialog> dipakai bersama; isinya diisi dashboard-history.js dari data-detail
         tombol baris (textContent, bukan innerHTML). --}}
    <dialog class="ag-dialog" data-role="trx-dialog" aria-labelledby="trxDialogTitle">
        <div class="ag-dialog__panel">
            <header class="ag-dialog__head">
                <h2 id="trxDialogTitle">Detail Pesanan</h2>
                <button type="button" class="ag-dialog__x" data-role="trx-close" aria-label="Tutup">×</button>
            </header>

            <div class="ag-dialog__body">
                <table class="ag-dialog__table">
                    <tbody data-role="trx-rows"></tbody>
                </table>
            </div>

            <footer class="ag-dialog__actions">
                <button type="button" class="ag-btn ag-dialog__close" data-role="trx-close">Tutup</button>
                <a href="#" class="ag-btn ag-btn--ghost" data-role="trx-open">Halaman pesanan</a>
                <a href="#" class="ag-btn ag-btn--primary" data-role="trx-pay" hidden>Bayar</a>
                <button type="button" class="ag-btn ag-btn--primary ag-dialog__print" data-role="trx-print">Cetak</button>
            </footer>
        </div>
    </dialog>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/dashboard-history.js') }}?v={{ @filemtime(public_path('assets/js/dashboard-history.js')) ?: 1 }}" defer></script>
@endpush
