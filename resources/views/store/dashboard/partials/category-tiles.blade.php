{{--
    Tile kategori produk beranda dashboard. Daftar berasal dari filter katalog
    AKTIF (App\Support\DashboardCategoryTiles) — tidak ditulis tangan. Satu
    kategori di sebuah filter langsung menuju form beli.
    Variabel: $tiles.
--}}
<section class="ag-home__cats" aria-labelledby="dash-cats">
    <h2 class="ag-section-title" id="dash-cats">Kategori produk</h2>

    @if ($tiles === [])
        <div class="ag-empty">
            <span class="ag-empty__icon" aria-hidden="true"><x-ag-icon name="grid" /></span>
            <p class="ag-empty__text">Belum ada produk yang tersedia saat ini.</p>
        </div>
    @else
        <ul class="ag-cats">
            @foreach ($tiles as $tile)
                <li>
                    <a href="{{ $tile['href'] }}" class="ag-cat ag-cat--{{ $tile['tone'] }}">
                        <span class="ag-cat__icon" aria-hidden="true"><x-ag-icon :name="$tile['icon']" /></span>
                        <span class="ag-cat__text">
                            <strong class="ag-cat__label">{{ $tile['label'] }}</strong>
                            <small class="ag-cat__count">{{ number_format($tile['count'], 0, ',', '.') }} produk</small>
                        </span>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</section>
