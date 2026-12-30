<?php

namespace App\Http\Controllers;

use App\Helpers\LogHelper;
use App\Models\CatalogFilter;
use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Services\ImageUploadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ServiceCategoryController extends Controller
{
    /**
     * Kolom yang boleh dipakai ORDER BY. Dicocokkan lewat nama field yang
     * dikirim DataTables (columns[i][data]), bukan indeks kolom — supaya
     * menambah atau membuang kolom di tabel tidak menggeser urutan sortir.
     */
    private const SORTABLE = ['name', 'label', 'sort_order', 'is_active', 'created_at'];

    public function __construct(private readonly ImageUploadService $images) {}

    public function index(Request $request, string $kind)
    {
        abort_unless(VipService::isValidKind($kind), 404);

        if ($request->wantsJson()) {
            return $this->datatable($request, $kind);
        }

        // Dua hal berbeda yang mudah tertukar: layanan yang seharusnya bisa
        // ditautkan tapi belum (perlu tindakan), dan layanan yang memang tidak
        // punya nama kategori dari provider (tidak bisa ditautkan sama sekali).
        $uncategorized = ServiceCategory::uncategorizedQuery($kind)->count();

        $unlinked = VipService::kind($kind)->whereNull('service_category_id')->count() - $uncategorized;

        return view('service-categories.index', [
            'kind'           => $kind,
            'meta'           => VipService::kinds()[$kind],
            'spec'           => config('media.service_category'),
            'mimes'          => config('media.mimes'),
            'unlinked'       => max(0, $unlinked),
            'uncategorized'  => $uncategorized,
            'catalogFilters' => CatalogFilter::query()->ordered()->get(['id', 'label', 'is_active']),
            'countryOptions' => \App\Support\H2hPricelistResolver::countryRegistry(),
        ]);
    }

    private function datatable(Request $request, string $kind): JsonResponse
    {
        $params = $request->validate([
            'draw'    => 'nullable|integer',
            'start'   => 'nullable|integer|min:0',
            'length'  => 'nullable|integer|min:1|max:500',
            'q'       => 'nullable|string|max:100',
            'active'  => 'nullable|boolean',
            'image'   => ['nullable', Rule::in(['with', 'without'])],
            'country' => 'nullable|string|max:10',
        ]);

        $total = ServiceCategory::kind($kind)->count();

        $query    = ServiceCategory::kind($kind)->filter($params);
        $filtered = (clone $query)->count();

        $this->applySort($query, $request);

        $counts = ['services'];
        if (\App\Models\ServiceCountryMapping::tableExists()) {
            $counts[] = 'mappedServices';
        }

        $rows = $query->withCount($counts)
            ->skip((int) ($params['start'] ?? 0))
            ->take((int) ($params['length'] ?? 25))
            ->get()
            ->map(fn(ServiceCategory $category) => $this->row($category));

        return response()->json([
            'draw'            => (int) ($params['draw'] ?? 0),
            'recordsTotal'    => $total,
            'recordsFiltered' => $filtered,
            'data'            => $rows,
        ]);
    }

    private function applySort($query, Request $request): void
    {
        $index  = $request->input('order.0.column');
        $column = $index === null ? null : $request->input("columns.{$index}.data");
        $dir    = $request->input('order.0.dir') === 'desc' ? 'desc' : 'asc';

        if (!in_array($column, self::SORTABLE, true)) {
            $query->ordered();

            return;
        }

        $query->orderBy($column, $dir)->orderBy('id');
    }

    public function show(ServiceCategory $serviceCategory): JsonResponse
    {
        $counts = ['services'];
        if (\App\Models\ServiceCountryMapping::tableExists()) {
            $counts[] = 'mappedServices';
        }

        return response()->json(['data' => $this->row($serviceCategory->loadCount($counts))]);
    }

    public function store(Request $request, string $kind): JsonResponse
    {
        abort_unless(VipService::isValidKind($kind), 404);

        $data = $request->validate(
            $this->rules() + [
                'name' => [
                    'required', 'string', 'max:120',
                    Rule::unique('service_categories', 'name')->where(fn($q) => $q->where('kind', $kind)),
                ],
            ],
            $this->messages()
        );

        $category = new ServiceCategory([
            'kind'              => $kind,
            'name'              => trim($data['name']),
            'label'             => $data['label'] ?? $data['name'],
            'sort_order'        => $data['sort_order'] ?? ((int) ServiceCategory::kind($kind)->max('sort_order') + 1),
            'is_active'         => (bool) $data['is_active'],
            'catalog_filter_id' => $data['catalog_filter_id'] ?? null,
        ]);

        if ($request->hasFile('image')) {
            $stored = $this->storeImage($request);
            $category->fill($stored);
        }

        $category->save();

        ServiceCategory::relink($kind);

        LogHelper::storeLog('Create Kategori Layanan', "Menambah kategori layanan \"{$category->label}\".");

        return response()->json(['message' => 'Kategori layanan berhasil ditambahkan.'], 201);
    }

    public function update(Request $request, ServiceCategory $serviceCategory): JsonResponse
    {
        $data = $request->validate(
            $this->rules() + ['remove_image' => 'nullable|boolean'],
            $this->messages()
        );

        if ($request->hasFile('image')) {
            $previous = [$serviceCategory->image_path, $serviceCategory->image_thumb];
            $serviceCategory->fill($this->storeImage($request));
            $this->images->delete(...$previous);
        } elseif (!empty($data['remove_image'])) {
            $this->images->delete($serviceCategory->image_path, $serviceCategory->image_thumb);
            $serviceCategory->fill(['image_path' => null, 'image_thumb' => null]);
        }

        $serviceCategory->fill([
            'label'             => $data['label'] ?? $serviceCategory->name,
            'sort_order'        => $data['sort_order'] ?? $serviceCategory->sort_order,
            'is_active'         => (bool) $data['is_active'],
            'catalog_filter_id' => $data['catalog_filter_id'] ?? null,
        ])->save();

        LogHelper::storeLog('Update Kategori Layanan', "Mengubah kategori layanan \"{$serviceCategory->label}\".");

        return response()->json(['message' => 'Kategori layanan berhasil diperbarui.']);
    }

    /**
     * Kategori bawaan provider akan muncul lagi pada sinkronisasi berikutnya —
     * penghapusan di sini hanya membuang gambar dan penataan yang sudah dibuat.
     */
    public function destroy(ServiceCategory $serviceCategory): JsonResponse
    {
        $label = $serviceCategory->label;
        $files = [$serviceCategory->image_path, $serviceCategory->image_thumb];

        $serviceCategory->delete();
        $this->images->delete(...$files);

        LogHelper::storeLog('Delete Kategori Layanan', "Menghapus kategori layanan \"{$label}\".");

        return response()->json(['message' => "Kategori \"{$label}\" dihapus. Layanan terkait tidak ikut terhapus."]);
    }

    public function toggle(ServiceCategory $serviceCategory): JsonResponse
    {
        $serviceCategory->update(['is_active' => !$serviceCategory->is_active]);

        return response()->json([
            'message'   => $serviceCategory->is_active
                ? "Kategori \"{$serviceCategory->label}\" diaktifkan."
                : "Kategori \"{$serviceCategory->label}\" dinonaktifkan.",
            'is_active' => $serviceCategory->is_active,
        ]);
    }

    /** Tarik kategori dari katalog layanan yang sudah tersinkron. */
    public function generate(string $kind): JsonResponse
    {
        abort_unless(VipService::isValidKind($kind), 404);

        if (VipService::kind($kind)->doesntExist()) {
            return response()->json([
                'message' => 'Katalog layanan masih kosong. Jalankan sinkronisasi layanan terlebih dahulu.',
            ], 422);
        }

        $result = ServiceCategory::syncFromServices($kind);

        LogHelper::storeLog(
            'Generate Kategori Layanan',
            "Menarik kategori dari katalog {$kind}: {$result['created']} kategori baru."
        );

        $message = "{$result['created']} kategori baru ditambahkan, {$result['linked']} layanan ditautkan ulang. Total {$result['total']} kategori.";

        if ($result['uncategorized'] > 0) {
            $message .= " {$result['uncategorized']} layanan dilewati karena provider tidak mengirim nama kategori.";
        }

        return response()->json([
            'message' => $message,
            'summary' => $result,
        ]);
    }

    /** @return array<string, mixed> */
    private function rules(): array
    {
        $spec = config('media.service_category');

        return [
            'label'             => 'nullable|string|max:120',
            'sort_order'        => 'nullable|integer|min:0|max:9999',
            'is_active'         => 'required|boolean',
            'catalog_filter_id' => 'nullable|integer|exists:catalog_filters,id',
            'image'             => [
                'nullable',
                'image',
                'mimes:' . implode(',', config('media.mimes')),
                'max:' . $spec['max_kb'],
                function (string $attribute, $value, \Closure $fail) use ($spec) {
                    $size = @getimagesize($value->getRealPath());

                    if (!$size) {
                        $fail('Berkas tidak dapat dibaca sebagai gambar.');

                        return;
                    }

                    if ($size[0] > 4096 || $size[1] > 4096) {
                        $fail('Dimensi gambar maksimal 4096×4096 px.');

                        return;
                    }

                    if (!$this->matchesAllowedRatio($size[0], $size[1], $spec['ratios'])) {
                        $fail("Rasio gambar kategori harus 1:1 (disarankan {$spec['recommended_width']}×{$spec['recommended_height']}px) atau 2:3.");
                    }
                },
            ],
        ];
    }

    /** @return array<string, string> */
    private function messages(): array
    {
        $spec = config('media.service_category');

        return [
            'image.max'   => 'Ukuran berkas maksimal ' . round($spec['max_kb'] / 1024, 1) . ' MB.',
            'name.unique' => 'Kategori dengan nama tersebut sudah ada pada katalog ini.',
        ];
    }

    /**
     * True bila rasio width:height cocok salah satu dari daftar rasio yang
     * diizinkan (mis. [[1,1],[2,3]]), dengan toleransi kecil untuk
     * pembulatan pixel (foto 1080x1081 tetap dianggap 1:1).
     *
     * @param array<int, array{0: int, 1: int}> $ratios
     */
    private function matchesAllowedRatio(int $width, int $height, array $ratios, float $tolerance = 0.02): bool
    {
        if ($width <= 0 || $height <= 0) {
            return false;
        }

        $actual = $width / $height;

        foreach ($ratios as [$rw, $rh]) {
            if (abs($actual - ($rw / $rh)) < $tolerance) {
                return true;
            }
        }

        return false;
    }

    /** @return array{image_path: string, image_thumb: string|null} */
    private function storeImage(Request $request): array
    {
        $stored = $this->images->store(
            $request->file('image'),
            config('media.service_category.folder'),
            config('media.service_category.thumb_width'),
            config('media.service_category.thumb_folder')
        );

        return ['image_path' => $stored['path'], 'image_thumb' => $stored['thumb']];
    }

    /** @return array<string, mixed> */
    private function row(ServiceCategory $category): array
    {
        $rawCountry = strtoupper(trim((string) ($category->country_code ?? '')));
        $isIntl = $rawCountry !== '' && $rawCountry !== VipService::SCOPE_ID;
        $countryCode = $isIntl ? $rawCountry : VipService::SCOPE_ID;

        $directCount = (int) ($category->services_count ?? $category->services()->count());
        $mappedCount = $isIntl && \App\Models\ServiceCountryMapping::tableExists()
            ? (int) ($category->mapped_services_count ?? $category->mappedServices()->count())
            : 0;

        // Untuk kategori internasional yang memakai service_country_mappings (termasuk
        // shared Global SKU seperti PUBG Mobile SG/TH), tampilkan jumlah SKU aktual.
        $effectiveCount = ($isIntl && $mappedCount > 0) ? $mappedCount : $directCount;

        return [
            'id'                => $category->id,
            'kind'              => $category->kind,
            'name'              => $category->name,
            'label'             => $category->label,
            'slug'              => $category->slug,
            'country_code'      => $countryCode,
            'is_international'  => $isIntl,
            'image'             => $category->image_url,
            'thumb'             => $category->thumb_url,
            'sort_order'        => $category->sort_order,
            'is_active'         => $category->is_active,
            'catalog_filter_id' => $category->catalog_filter_id,
            'services_count'    => $effectiveCount,
        ];
    }
}
