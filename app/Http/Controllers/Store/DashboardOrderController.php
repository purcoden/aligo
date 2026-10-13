<?php

namespace App\Http\Controllers\Store;

use App\Models\ServiceCategory;
use App\Services\FlashSale\FlashSalePricing;
use App\Support\DashboardCategoryTiles;
use App\Support\FlashSaleIp;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Halaman order di dalam dashboard pelanggan (katalog per kategori + form beli).
 *
 * HANYA halaman. Tidak ada logika order/harga/validasi/checkout di sini:
 *  - daftar produk memakai StorefrontController::catalogTabs() (filter katalog
 *    aktif + ServiceCategory::storefront()), sama dengan beranda publik;
 *  - aturan "boleh dijual" memakai StorefrontController::sellableServices()
 *    (404 untuk nonaktif / diblokir / tanpa layanan), sama dengan /produk/{slug};
 *  - harga, nominal, Flash Sale, metode bayar, dan kontak berasal dari
 *    StorefrontController::purchasePayload(), dikirim ke purchase-panel.js yang
 *    sama dengan halaman publik;
 *  - checkout tetap POST /checkout (storefront.checkout) dan pembayaran tetap
 *    /pembayaran/* — tidak diubah.
 *
 * Mewarisi StorefrontController hanya untuk memakai method protected di atas
 * agar tidak ada salinan logika yang bisa menyimpang dari halaman publik.
 */
class DashboardOrderController extends StorefrontController
{
    /** Ambang daftar "Populer": hanya untuk katalog besar dan bila ada >= 3 yang populer. */
    private const POPULAR_MIN_CATEGORIES = 12;
    private const POPULAR_MIN_ITEMS      = 3;

    public function index(): RedirectResponse
    {
        $tiles = DashboardCategoryTiles::make($this->catalogTabs());

        if ($tiles === []) {
            return redirect()->route('storefront.dashboard.index');
        }

        return redirect($tiles[0]['href']);
    }

    public function catalog(Request $request, string $filterKey): View|RedirectResponse
    {
        $tabs = $this->catalogTabs();

        abort_unless(isset($tabs[$filterKey]), 404);

        $tab = $tabs[$filterKey];

        // Satu kategori saja: tidak ada gunanya halaman katalog berisi satu kartu.
        if ($tab['categories']->count() === 1) {
            return redirect()->route('storefront.dashboard.order.product', [
                'filterKey' => $filterKey,
                'category'  => $tab['categories']->first()->slug,
            ]);
        }

        $pricing = app(FlashSalePricing::class);
        $flash   = $pricing->bestByCategory($pricing->homepageItems(ipHash: FlashSaleIp::hashFor($request->ip())));

        $popular = collect();
        if ($tab['categories']->count() >= self::POPULAR_MIN_CATEGORIES) {
            $ids     = $tab['categories']->pluck('id')->all();
            $popular = $this->popularCategories()->filter(fn (ServiceCategory $c) => in_array($c->id, $ids, true))->values();

            if ($popular->count() < self::POPULAR_MIN_ITEMS) {
                $popular = collect();
            }
        }

        return view('store.dashboard.order.catalog', [
            'page'       => 'akun',
            'tiles'      => DashboardCategoryTiles::make($tabs),
            'activeKey'  => $filterKey,
            'tab'        => $tab,
            'categories' => $tab['categories'],
            'popular'    => $popular,
            'flash'      => $flash,
        ]);
    }

    public function form(Request $request, string $filterKey, ServiceCategory $category): View|RedirectResponse
    {
        // 404 bila nonaktif / diblokir dari penjualan / tak punya layanan — aturan yang sama dengan /produk/{slug}.
        $services = $this->sellableServices($category);

        $tabs     = $this->catalogTabs();
        $ownerKey = null;

        foreach ($tabs as $key => $tab) {
            if ($tab['categories']->contains('id', $category->id)) {
                $ownerKey = (string) $key;
                break;
            }
        }

        // Tidak ada di katalog aktif manapun = tidak boleh dijual lewat dashboard.
        abort_if($ownerKey === null, 404);

        // Kunci filter di URL hanya untuk navigasi; arahkan ke yang benar bila beda.
        if ($ownerKey !== $filterKey) {
            return redirect()->route('storefront.dashboard.order.product', [
                'filterKey' => $ownerKey,
                'category'  => $category->slug,
            ]);
        }

        return view('store.dashboard.order.show', [
            'page'      => 'akun',
            // pp-has-sticky-cta: sama dengan halaman produk publik. ag-dash-body--wide: konten
            // selebar kolom dashboard supaya hero/banner dan panel beli tampil persis seperti di publik.
            'bodyClass' => 'pp-has-sticky-cta ag-dash-body--wide',
            'category'  => $category,
            'detail'    => $this->purchasePayload($category, $services, FlashSaleIp::hashFor($request->ip())),
            'tab'       => $tabs[$ownerKey],
            'activeKey' => $ownerKey,
            'tabCount'  => $tabs[$ownerKey]['categories']->count(),
        ]);
    }
}
