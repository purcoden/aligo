@php
    // Menu Mutasi dan Afiliasi dari desain statis sengaja tidak ada:
    // keduanya butuh modul saldo/komisi yang tidak ada di database ini.
    // Profil dan Ubah Kata Sandi menggantikannya — datanya sudah tersedia
    // di tabel customers.
    $links = [
        ['route' => 'storefront.dashboard.index',    'icon' => 'grid',    'label' => 'Dashboard'],
        ['route' => 'storefront.dashboard.history',  'icon' => 'receipt', 'label' => 'Transaksi'],
        ['route' => 'storefront.dashboard.report',   'icon' => 'doc',     'label' => 'Laporan'],
        ['route' => 'storefront.dashboard.profile',  'icon' => 'user',    'label' => 'Profil'],
    ];
@endphp

<aside class="ag-dashboard__sidebar">
    @foreach ($links as $link)
        <a href="{{ route($link['route']) }}"
           class="ag-dashboard__link{{ request()->routeIs($link['route']) ? ' is-active' : '' }}"
           @if (request()->routeIs($link['route'])) aria-current="page" @endif>
            <x-ag-icon :name="$link['icon']" /><span>{{ $link['label'] }}</span>
        </a>
    @endforeach

    <div class="ag-dashboard__sep"></div>

    <form method="POST" action="{{ route('storefront.logout') }}" data-loading-title="Sedang keluar...">
        @csrf
        <button type="submit" class="ag-dashboard__link ag-dashboard__link--danger">
            <x-ag-icon name="logout" /><span>Keluar</span>
        </button>
    </form>
</aside>
