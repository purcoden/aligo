<?php

namespace App\Http\Controllers;

use App\Helpers\LogHelper;
use App\Models\FlashSale;
use App\Models\FlashSaleItem;
use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Services\FlashSale\FlashSalePricing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Admin Flash Sale (/admin/flash-sales). Otorisasi lewat middleware
 * checkAccess:flash-sales,<aksi> di routes/web.php, sama seperti modul lain.
 *
 * Halaman server-rendered (form biasa + redirect), bukan DataTables/modal AJAX:
 * satu Flash Sale punya daftar item sendiri yang dikelola di halaman edit.
 *
 * Tidak ada yang di sini menyentuh vip_services.sell_price — harga promo hidup
 * di flash_sale_items dan baru berlaku lewat OrderService::draft().
 */
class FlashSaleController extends Controller
{
    public function index()
    {
        return view('flash-sales.index', [
            'sales' => FlashSale::query()
                ->withCount('items')
                ->orderByDesc('starts_at')
                ->orderByDesc('id')
                ->paginate(20),
        ]);
    }

    public function create()
    {
        return view('flash-sales.form', [
            'sale' => new FlashSale(['is_active' => true]),
            'items' => collect(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $sale = new FlashSale($this->validatedSale($request));
        $sale->created_by = $request->user()->id;
        $sale->save();

        LogHelper::storeLog('Create Flash Sale', "Membuat Flash Sale \"{$sale->title}\".");

        return redirect()->route('flash-sales.edit', $sale)
            ->with('success', 'Flash Sale dibuat. Tambahkan produknya di bawah.');
    }

    public function edit(FlashSale $flashSale)
    {
        $items = $flashSale->items()->with('service.serviceCategory')->get();

        $live = $items->mapWithKeys(fn(FlashSaleItem $item) => [$item->id => $item->liveOrderCount()]);

        return view('flash-sales.form', [
            'sale'  => $flashSale,
            'items' => $items,
            'live'  => $live,
            // Filter Game/Brand untuk picker produk: hanya kategori yang punya produk yang
            // boleh masuk Flash Sale.
            'categories' => ServiceCategory::query()
                ->storefront()
                ->whereIn('kind', FlashSalePricing::ELIGIBLE_KINDS)
                ->orderBy('label')
                ->get(['id', 'label']),
        ]);
    }

    public function update(Request $request, FlashSale $flashSale): RedirectResponse
    {
        $flashSale->update($this->validatedSale($request));

        LogHelper::storeLog('Update Flash Sale', "Mengubah Flash Sale \"{$flashSale->title}\".");

        return back()->with('success', 'Flash Sale diperbarui.');
    }

    public function toggle(FlashSale $flashSale): RedirectResponse
    {
        $flashSale->update(['is_active' => !$flashSale->is_active]);

        LogHelper::storeLog('Toggle Flash Sale', "Flash Sale \"{$flashSale->title}\" " . ($flashSale->is_active ? 'diaktifkan.' : 'dinonaktifkan.'));

        return back()->with('success', $flashSale->is_active ? 'Flash Sale diaktifkan.' : 'Flash Sale dinonaktifkan.');
    }

    public function destroy(FlashSale $flashSale): RedirectResponse
    {
        $title = $flashSale->title;
        $flashSale->delete();

        LogHelper::storeLog('Delete Flash Sale', "Menghapus Flash Sale \"{$title}\".");

        return redirect()->route('flash-sales.index')->with('success', "Flash Sale \"{$title}\" dihapus.");
    }

    // ------------------------------------------------------------------
    // Item
    // ------------------------------------------------------------------

    public function itemStore(Request $request, FlashSale $flashSale): RedirectResponse
    {
        $data = $request->validate([
            'vip_service_id' => [
                'required', 'integer',
                Rule::exists('vip_services', 'id'),
                Rule::unique('flash_sale_items', 'vip_service_id')->where('flash_sale_id', $flashSale->id),
            ],
            ...$this->itemRules(),
        ], [
            'vip_service_id.required' => 'Pilih produk dari hasil pencarian.',
            'vip_service_id.unique'   => 'Produk ini sudah ada di Flash Sale ini.',
        ]);

        $service = VipService::findOrFail($data['vip_service_id']);

        $this->assertServiceAllowed($service, $data);

        $data['sort_order'] ??= (int) $flashSale->items()->max('sort_order') + 1;

        $item = new FlashSaleItem([
            'flash_sale_id'  => $flashSale->id,
            'vip_service_id' => $service->id,
            ...$this->itemAttributes($data),
        ]);
        $item->save();

        LogHelper::storeLog('Create Flash Sale Item', "Menambah {$service->code} ke Flash Sale \"{$flashSale->title}\".");

        return back()->with('success', 'Produk ditambahkan.' . $this->belowCostNote($service, $data['promo_price']));
    }

    /**
     * Picker produk: memilih produk langsung memasukkannya ke Flash Sale dengan nilai awal
     * yang aman, lalu admin menyesuaikan harga/kuota di barisnya.
     *
     * Item masuk NONAKTIF: harga promo awal hanyalah tebakan (10% di bawah harga jual) dan
     * tidak boleh langsung tayang di storefront sebelum admin mengaturnya. Semua aturan harga
     * (promo harus lebih murah dari harga jual, hanya game/prepaid non-joki) tetap sama dengan
     * jalur form biasa — pricing sesungguhnya tetap FlashSalePricing saat checkout.
     */
    public function itemPick(Request $request, FlashSale $flashSale): JsonResponse
    {
        $data = $request->validate([
            'vip_service_id' => [
                'required', 'integer',
                Rule::exists('vip_services', 'id'),
                Rule::unique('flash_sale_items', 'vip_service_id')->where('flash_sale_id', $flashSale->id),
            ],
        ], [
            'vip_service_id.unique' => 'Produk ini sudah ada di Flash Sale ini.',
        ]);

        $service = VipService::sellable()->find($data['vip_service_id']);

        if ($service === null) {
            throw ValidationException::withMessages(['vip_service_id' => 'Produk ini tidak tersedia untuk Flash Sale.']);
        }

        $normal = (int) $service->sell_price;

        // Promo >= Rp1 dan default-nya di bawah harga jual (diskon awal jelas), jadi minimal Rp2.
        if ($normal < 2) {
            throw ValidationException::withMessages(['vip_service_id' => 'Harga jual produk ini terlalu kecil untuk Flash Sale.']);
        }

        $promo = max(1, (int) floor($normal * 0.9));

        if ($promo >= $normal) {
            $promo = $normal - 1;
        }

        $defaults = [
            'promo_price'      => $promo,
            'compare_at_price' => $normal, // anchor marketing awal; admin bebas mengubahnya
            'quota'            => 100,
            'sold_offset'      => 0,
            'sort_order'       => (int) $flashSale->items()->max('sort_order') + 1,
            'is_active'        => false,
        ];

        $this->assertServiceAllowed($service, $defaults);

        $item = new FlashSaleItem([
            'flash_sale_id'  => $flashSale->id,
            'vip_service_id' => $service->id,
            ...$this->itemAttributes($defaults),
        ]);
        $item->save();
        $item->load('service.serviceCategory');

        LogHelper::storeLog('Create Flash Sale Item', "Memilih {$service->code} untuk Flash Sale \"{$flashSale->title}\".");

        return response()->json([
            'message' => 'Produk ditambahkan (nonaktif). Atur harga promo lalu aktifkan.',
            'item_id' => $item->id,
            'html'    => view('flash-sales.partials.item-row', [
                'sale'      => $flashSale,
                'item'      => $item,
                'live'      => collect([$item->id => 0]),
                'canEdit'   => true,
                'canDelete' => true,
            ])->render(),
        ], 201);
    }

    public function itemUpdate(Request $request, FlashSale $flashSale, FlashSaleItem $item): RedirectResponse
    {
        $this->assertBelongs($flashSale, $item);

        $data = $request->validate($this->itemRules());
        $data['sort_order'] ??= $item->sort_order;

        $this->assertServiceAllowed($item->service, $data);

        $item->update($this->itemAttributes($data));

        LogHelper::storeLog('Update Flash Sale Item', "Mengubah item #{$item->id} di Flash Sale \"{$flashSale->title}\".");

        return back()->with('success', 'Item diperbarui.' . $this->belowCostNote($item->service, $data['promo_price']));
    }

    public function itemToggle(FlashSale $flashSale, FlashSaleItem $item): RedirectResponse
    {
        $this->assertBelongs($flashSale, $item);

        $item->update(['is_active' => !$item->is_active]);

        return back()->with('success', $item->is_active ? 'Item diaktifkan.' : 'Item dinonaktifkan.');
    }

    public function itemDestroy(FlashSale $flashSale, FlashSaleItem $item): RedirectResponse
    {
        $this->assertBelongs($flashSale, $item);

        $item->delete();

        LogHelper::storeLog('Delete Flash Sale Item', "Menghapus item #{$item->id} dari Flash Sale \"{$flashSale->title}\".");

        return back()->with('success', 'Item dihapus.');
    }

    /**
     * Pencarian produk untuk picker. Hanya yang BISA mendapat harga Flash Sale (game/prepaid,
     * bukan joki) dan sedang bisa dijual; layanan lain tidak boleh dipilih karena tidak akan
     * pernah memakai harga promo. Produk yang sudah ada di Flash Sale ini ($flash_sale) tidak
     * ikut muncul. Filter: nama/kode ($q, min. 2 huruf) dan Game/Brand ($category_id).
     */
    public function searchServices(Request $request): JsonResponse
    {
        $params = $request->validate([
            'q'           => 'nullable|string|min:2|max:60',
            'category_id' => 'nullable|integer|exists:service_categories,id',
            'flash_sale'  => 'nullable|integer|exists:flash_sales,id',
        ]);

        $q = trim((string) ($params['q'] ?? ''));

        if ($q === '' && empty($params['category_id'])) {
            throw ValidationException::withMessages(['q' => 'Ketik nama/kode produk atau pilih Game/Brand.']);
        }

        $query = VipService::query()
            ->sellable()
            ->where('sell_price', '>', 1)
            ->whereIn('kind', FlashSalePricing::ELIGIBLE_KINDS)
            ->with('serviceCategory');

        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $query->where(fn($w) => $w->where('name', 'like', $like)->orWhere('code', 'like', $like)->orWhere('category', 'like', $like));
        }

        if (!empty($params['category_id'])) {
            $query->where('service_category_id', $params['category_id']);
        }

        if (!empty($params['flash_sale'])) {
            $query->whereNotIn('id', FlashSaleItem::query()->where('flash_sale_id', $params['flash_sale'])->select('vip_service_id'));
        }

        $services = $query->orderBy('category')->orderBy('sell_price')->limit(30)->get();

        return response()->json([
            'data' => $services->map(fn(VipService $s) => [
                'id'         => $s->id,
                'name'       => $s->display_name,
                'game'       => $s->serviceCategory?->label ?? $s->category,
                'code'       => $s->code,
                'sell_price' => $s->sell_price,
                'base_price' => $s->base_price,
            ])->values(),
        ]);
    }

    // ------------------------------------------------------------------

    /** @return array<string, mixed> */
    private function validatedSale(Request $request): array
    {
        $data = $request->validate([
            'title'     => 'required|string|max:120',
            'starts_at' => 'required|date',
            'ends_at'   => 'required|date|after:starts_at',
            'is_active' => 'nullable|boolean',
        ], [
            'ends_at.after' => 'Waktu berakhir harus setelah waktu mulai.',
        ]);

        return [
            'title'     => trim($data['title']),
            'starts_at' => $data['starts_at'],
            'ends_at'   => $data['ends_at'],
            'is_active' => (bool) ($data['is_active'] ?? false),
        ];
    }

    /** @return array<string, mixed> */
    private function itemRules(): array
    {
        return [
            'promo_price'      => 'required|integer|min:1|max:2000000000',
            'compare_at_price' => 'required|integer|min:1|max:2000000000|gt:promo_price',
            'quota'            => 'required|integer|min:1|max:1000000',
            'sold_offset'      => 'nullable|integer|min:0|max:1000000',
            'sort_order'       => 'nullable|integer|min:1|max:9999',
            'is_active'        => 'nullable|boolean',
        ];
    }

    /**
     * @param  array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function itemAttributes(array $data): array
    {
        return [
            'promo_price'      => (int) $data['promo_price'],
            'compare_at_price' => (int) $data['compare_at_price'],
            'quota'            => (int) $data['quota'],
            'sold_offset'      => (int) ($data['sold_offset'] ?? 0),
            'sort_order'       => (int) ($data['sort_order'] ?? 1),
            'is_active'        => (bool) ($data['is_active'] ?? false),
        ];
    }

    /**
     * Aturan yang membuat harga promo bermakna. Promo yang lebih mahal
     * dari harga jual saat ini tidak akan pernah dipakai FlashSalePricing,
     * jadi ditolak di sini supaya admin tidak mengira promonya aktif.
     *
     * @param array<string, mixed> $data
     */
    private function assertServiceAllowed(VipService $service, array $data): void
    {
        $pricing = app(FlashSalePricing::class);

        if (!$pricing->isEligibleService($service)) {
            throw ValidationException::withMessages([
                'vip_service_id' => 'Hanya produk game dan prepaid (bukan joki) yang bisa masuk Flash Sale.',
            ]);
        }

        if ((int) $data['promo_price'] > $service->sell_price) {
            throw ValidationException::withMessages([
                'promo_price' => 'Harga promo tidak boleh lebih mahal dari harga jual normal saat ini (Rp ' . number_format($service->sell_price, 0, ',', '.') . ').',
            ]);
        }

        if ((int) ($data['sold_offset'] ?? 0) > (int) $data['quota']) {
            throw ValidationException::withMessages(['sold_offset' => 'Terjual awal tidak boleh melebihi kuota.']);
        }
    }

    private function assertBelongs(FlashSale $flashSale, FlashSaleItem $item): void
    {
        abort_unless($item->flash_sale_id === $flashSale->id, 404);
    }

    private function belowCostNote(VipService $service, int $promo): string
    {
        return $promo < $service->base_price
            ? ' PERHATIAN: harga promo di bawah harga modal (Rp ' . number_format($service->base_price, 0, ',', '.') . ') — setiap penjualan akan rugi.'
            : '';
    }
}
