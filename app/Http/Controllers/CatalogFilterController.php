<?php

namespace App\Http\Controllers;

use App\Helpers\LogHelper;
use App\Models\CatalogFilter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * CRUD Filter Katalog (tab beranda storefront) — lihat App\Models\CatalogFilter
 * dan StorefrontController::catalogTabs(). Pola CRUD/reorder mengikuti
 * ManualTransferAccountController persis (placeAt/move/resequence).
 *
 * 3 filter default (GAME/STREAMING/VOUCHER) + fallback sistem (Lainnya)
 * dijamin ada lewat migration 2026_09_18_000100 + CatalogFilter::ensureDefaults()
 * (idempotent, dipanggil di index() sebagai pengaman tambahan).
 */
class CatalogFilterController extends Controller
{
    public function index(Request $request)
    {
        CatalogFilter::ensureDefaults();

        if ($request->wantsJson()) {
            return $this->datatable($request);
        }

        return view('catalog-filters.index');
    }

    private function datatable(Request $request): JsonResponse
    {
        $params = $request->validate([
            'draw'   => 'nullable|integer',
            'start'  => 'nullable|integer|min:0',
            'length' => 'nullable|integer|min:1|max:200',
        ]);

        $total = CatalogFilter::count();

        $rows = CatalogFilter::query()
            ->withCount('categories')
            ->ordered()
            ->skip((int) ($params['start'] ?? 0))
            ->take((int) ($params['length'] ?? 50))
            ->get()
            ->map(fn(CatalogFilter $filter) => $this->row($filter));

        return response()->json([
            'draw'            => (int) ($params['draw'] ?? 0),
            'recordsTotal'    => $total,
            'recordsFiltered' => $total,
            'data'            => $rows,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'label'      => ['required', 'string', 'max:120', Rule::unique('catalog_filters', 'label')],
            'is_active'  => 'required|boolean',
            'sort_order' => 'nullable|integer|min:1|max:9999',
        ]);

        $filter = new CatalogFilter([
            'label'     => trim($data['label']),
            'is_active' => (bool) $data['is_active'],
        ]);

        $filter->sort_order = 1;
        $filter->save();

        $filter->placeAt((int) ($data['sort_order'] ?? CatalogFilter::max('sort_order') + 1));

        LogHelper::storeLog('Create Filter Katalog', "Menambah filter katalog \"{$filter->label}\".");

        return response()->json([
            'message' => "Filter \"{$filter->label}\" berhasil ditambahkan.",
            'data' => [
                'id' => $filter->id,
                'label' => $filter->label,
                'sort_order' => $filter->sort_order,
                'is_active' => $filter->is_active,
            ],
        ], 201);
    }

    public function show(CatalogFilter $catalogFilter): JsonResponse
    {
        return response()->json(['data' => $this->row($catalogFilter->loadCount('categories'))]);
    }

    public function update(Request $request, CatalogFilter $catalogFilter): JsonResponse
    {
        $data = $request->validate([
            'label'      => [
                'required', 'string', 'max:120',
                Rule::unique('catalog_filters', 'label')->ignore($catalogFilter->id),
            ],
            'is_active'  => 'required|boolean',
            'sort_order' => 'nullable|integer|min:1|max:9999',
        ]);

        if ($catalogFilter->is_fallback && !$data['is_active']) {
            throw ValidationException::withMessages([
                'is_active' => 'Filter fallback sistem "Lainnya" tidak bisa dinonaktifkan — kategori yang belum di-assign butuh tab ini agar tetap tampil.',
            ]);
        }

        $catalogFilter->fill([
            'label'     => trim($data['label']),
            'is_active' => (bool) $data['is_active'],
        ])->save();

        $target = (int) ($data['sort_order'] ?? $catalogFilter->sort_order);

        if ($target !== $catalogFilter->sort_order) {
            $catalogFilter->placeAt($target);
        }

        LogHelper::storeLog('Update Filter Katalog', "Mengubah filter katalog \"{$catalogFilter->label}\".");

        return response()->json(['message' => "Filter \"{$catalogFilter->label}\" berhasil diperbarui."]);
    }

    public function toggle(CatalogFilter $catalogFilter): JsonResponse
    {
        if ($catalogFilter->is_fallback && $catalogFilter->is_active) {
            return response()->json([
                'message' => 'Filter fallback sistem "Lainnya" tidak bisa dinonaktifkan — kategori yang belum di-assign butuh tab ini agar tetap tampil.',
            ], 422);
        }

        $catalogFilter->update(['is_active' => !$catalogFilter->is_active]);

        return response()->json([
            'message'   => $catalogFilter->is_active
                ? "Filter \"{$catalogFilter->label}\" diaktifkan."
                : "Filter \"{$catalogFilter->label}\" dinonaktifkan.",
            'is_active' => $catalogFilter->is_active,
        ]);
    }

    public function move(Request $request, CatalogFilter $catalogFilter): JsonResponse
    {
        $direction = $request->validate([
            'direction' => ['required', Rule::in(['up', 'down'])],
        ])['direction'];

        if (!$catalogFilter->move($direction)) {
            return response()->json([
                'message' => $direction === 'up'
                    ? 'Filter sudah berada di urutan teratas.'
                    : 'Filter sudah berada di urutan terbawah.',
            ], 422);
        }

        $sortOrder = $catalogFilter->fresh()->sort_order;

        return response()->json([
            'message'    => "Filter dipindah ke urutan {$sortOrder}.",
            'sort_order' => $sortOrder,
        ]);
    }

    /**
     * Filter default (GAME/STREAMING/VOUCHER) dan fallback sistem (Lainnya)
     * tidak boleh dihapus — hanya filter custom buatan Admin. Kategori yang
     * memakai filter custom yang dihapus otomatis kembali ke NULL
     * (nullOnDelete di migration) -> jatuh ke tab fallback Lainnya, tidak
     * pernah hilang dari storefront.
     */
    public function destroy(CatalogFilter $catalogFilter): JsonResponse
    {
        if ($catalogFilter->is_system) {
            return response()->json([
                'message' => "Filter \"{$catalogFilter->label}\" adalah filter bawaan sistem dan tidak bisa dihapus.",
            ], 422);
        }

        $label = $catalogFilter->label;
        $affected = $catalogFilter->categories()->count();

        $catalogFilter->delete();
        CatalogFilter::resequence();

        LogHelper::storeLog('Delete Filter Katalog', "Menghapus filter katalog \"{$label}\".");

        return response()->json([
            'message' => $affected > 0
                ? "Filter \"{$label}\" dihapus. {$affected} kategori yang memakainya dipindah ke \"Lainnya\"."
                : "Filter \"{$label}\" dihapus.",
        ]);
    }

    /** @return array<string, mixed> */
    private function row(CatalogFilter $filter): array
    {
        return [
            'id'              => $filter->id,
            'key'             => $filter->key,
            'label'           => $filter->label,
            'sort_order'      => $filter->sort_order,
            'is_active'       => $filter->is_active,
            'is_system'       => $filter->is_system,
            'is_fallback'     => $filter->is_fallback,
            'categories_count' => $filter->categories_count ?? $filter->categories()->count(),
        ];
    }
}
