{{--
    Ringkasan pesanan di bawah banner: pesanan aktif, menunggu pembayaran,
    sedang diproses, dan total belanja. Angka dari App\Support\CustomerOrderSummary
    (data transaksi akun sendiri); definisi lengkapnya ada di kelas itu.
    Setiap kartu menaut ke halaman yang menampilkan rinciannya. Variabel: $summary.
--}}
@php
    $waiting = $summary['awaiting_payment'] + $summary['awaiting_verification'];
    $cells = [
        ['href' => route('storefront.dashboard.history'), 'icon' => 'refresh', 'tone' => 'info',
         'label' => 'Pesanan aktif', 'value' => number_format($summary['active'], 0, ',', '.'),
         'sub' => $summary['active'] > 0 ? 'Belum selesai' : 'Tidak ada pesanan berjalan'],
        ['href' => route('storefront.dashboard.history', ['status' => 'unpaid']), 'icon' => 'wallet', 'tone' => 'warning',
         'label' => 'Menunggu bayar', 'value' => number_format($waiting, 0, ',', '.'),
         'sub' => $summary['awaiting_verification'] > 0
             ? $summary['awaiting_verification'] . ' menunggu verifikasi'
             : ($waiting > 0 ? 'Selesaikan pembayaran' : 'Semua sudah dibayar')],
        ['href' => route('storefront.dashboard.history'), 'icon' => 'bolt', 'tone' => 'success',
         'label' => 'Sedang diproses', 'value' => number_format($summary['in_progress'], 0, ',', '.'),
         'sub' => $summary['in_progress'] > 0 ? 'Pesanan sedang dikerjakan' : 'Tidak ada yang diproses'],
        ['href' => route('storefront.dashboard.report'), 'icon' => 'coins', 'tone' => 'neutral',
         'label' => 'Total belanja', 'value' => 'Rp ' . number_format($summary['spent'], 0, ',', '.'),
         'sub' => \App\Support\CustomerOrderSummary::SPENT_DAYS . ' hari terakhir, sudah dibayar'],
    ];
@endphp

<section class="ag-home__summary ag-summary" aria-label="Ringkasan pesanan">
    @foreach ($cells as $cell)
        <a href="{{ $cell['href'] }}" class="ag-summary__cell">
            <span class="ag-summary__icon ag-summary__icon--{{ $cell['tone'] }}" aria-hidden="true"><x-ag-icon :name="$cell['icon']" /></span>
            <span class="ag-summary__text">
                <span class="ag-summary__label">{{ $cell['label'] }}</span>
                <strong class="ag-summary__value">{{ $cell['value'] }}</strong>
                <small class="ag-summary__sub">{{ $cell['sub'] }}</small>
            </span>
        </a>
    @endforeach
</section>
