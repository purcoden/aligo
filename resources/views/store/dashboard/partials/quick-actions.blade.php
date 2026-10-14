{{--
    Akses cepat beranda. Hanya tujuan yang TIDAK punya kartu/ringkasan sendiri di
    beranda: Order, Konfirmasi Pembayaran, dan Chat Admin. Riwayat, Laporan, dan
    Profil sudah ada di menu samping dan tidak diulang di sini.
--}}
@php
    $actions = [
        ['href' => route('storefront.dashboard.order'), 'icon' => 'plus', 'label' => 'Order / Top Up', 'hint' => 'Pilih produk dan pesan', 'external' => false],
        ['href' => route('storefront.payment-confirmation'), 'icon' => 'wallet', 'label' => 'Konfirmasi Pembayaran', 'hint' => 'Sudah transfer? Konfirmasi di sini', 'external' => false],
    ];
    if (config('storefront.whatsapp.link')) {
        $actions[] = ['href' => config('storefront.whatsapp.link'), 'icon' => 'whatsapp', 'label' => 'Chat Admin', 'hint' => 'Butuh bantuan? Hubungi kami', 'external' => true];
    }
@endphp

<nav class="ag-home__quick ag-quick" aria-label="Akses cepat">
    @foreach ($actions as $a)
        <a href="{{ $a['href'] }}" class="ag-quick__item"
           @if ($a['external']) target="_blank" rel="noopener noreferrer" @endif>
            <span class="ag-quick__icon" aria-hidden="true"><x-ag-icon :name="$a['icon']" /></span>
            <span class="ag-quick__text">
                <strong>{{ $a['label'] }}</strong>
                <small>{{ $a['hint'] }}</small>
            </span>
        </a>
    @endforeach
</nav>
