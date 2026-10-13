{{--
    Kartu ringkasan di bawah banner: "Pesanan aktif" dan "Total belanja".
    Angka dari App\Support\CustomerOrderSummary (data transaksi akun sendiri);
    definisi lengkapnya ada di kelas itu. Variabel: $summary.
--}}
@php
    $parts = [];
    if ($summary['awaiting_payment'] > 0)      { $parts[] = $summary['awaiting_payment'] . ' menunggu bayar'; }
    if ($summary['awaiting_verification'] > 0) { $parts[] = $summary['awaiting_verification'] . ' menunggu verifikasi'; }
    if ($summary['in_progress'] > 0)           { $parts[] = $summary['in_progress'] . ' diproses'; }
@endphp

<section class="ag-home__summary ag-summary" aria-label="Ringkasan akun">
    <a href="{{ route('storefront.dashboard.history') }}" class="ag-summary__cell">
        <span class="ag-summary__icon ag-summary__icon--info" aria-hidden="true"><x-ag-icon name="refresh" /></span>
        <span class="ag-summary__text">
            <span class="ag-summary__label">Pesanan aktif</span>
            <strong class="ag-summary__value">{{ number_format($summary['active'], 0, ',', '.') }}</strong>
            <small class="ag-summary__sub">{{ $parts !== [] ? implode(' · ', $parts) : 'Tidak ada pesanan berjalan' }}</small>
        </span>
    </a>

    <a href="{{ route('storefront.dashboard.report') }}" class="ag-summary__cell">
        <span class="ag-summary__icon ag-summary__icon--neutral" aria-hidden="true"><x-ag-icon name="coins" /></span>
        <span class="ag-summary__text">
            <span class="ag-summary__label">Total belanja</span>
            <strong class="ag-summary__value">Rp {{ number_format($summary['spent'], 0, ',', '.') }}</strong>
            <small class="ag-summary__sub">{{ \App\Support\CustomerOrderSummary::SPENT_DAYS }} hari terakhir, pesanan yang sudah dibayar</small>
        </span>
    </a>
</section>
