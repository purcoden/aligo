<?php

namespace App\Http\Controllers;

use App\Helpers\LogHelper;
use App\Models\VipService;
use App\Services\Digiflazz\DigiflazzSyncRunner;
use App\Services\Digiflazz\DigiflazzClient;
use App\Services\Digiflazz\DigiflazzException;
use App\Support\SafeMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Throwable;

class VipServiceController extends Controller
{
    /**
     * Kolom yang boleh dipakai ORDER BY, dipetakan dari indeks kolom DataTable.
     * Indeks yang tidak terdaftar (margin, aksi) tidak sortable.
     */
    private const SORT_MAP = [
        1 => 'code',
        2 => 'category',
        3 => 'name',
        5 => 'base',
        7 => 'sell_price',
        8 => 'status',
        9 => 'is_active',
    ];

    public function index(Request $request, string $kind)
    {
        abort_unless(VipService::isValidKind($kind), 404);

        if ($request->wantsJson()) {
            return $this->datatable($request, $kind);
        }

        $serviceCategories = \App\Models\ServiceCategory::kind($kind)
            ->orderBy('name')
            ->get(['id', 'name', 'label', 'country_code'])
            ->sortBy(fn ($c) => mb_strtolower((string) ($c->label ?: $c->name)))
            ->values();

        return view('services.index', [
            'kind'              => $kind,
            'canOrder'          => auth()->user()->hasAccess('transactions', 'create') && auth()->user()->hasAccess('admin-manual-orders', 'create'),
            'meta'              => VipService::kinds()[$kind],
            'categories'        => VipService::kind($kind)->distinct()->orderBy('category')->pluck('category'),
            'serviceCategories' => $serviceCategories,
            'countryOptions'    => \App\Support\H2hPricelistResolver::countryRegistry(),
            'nominalGroups'     => VipService::kind($kind)
                ->whereNotNull('nominal_group')
                ->distinct()
                ->orderBy('nominal_group')
                ->pluck('nominal_group'),
            'lastSynced'        => VipService::kind($kind)->max('last_synced_at'),
        ]);
    }

    /** Payload server-side processing DataTables. */
    private function datatable(Request $request, string $kind): JsonResponse
    {
        $params = $request->validate([
            'draw'        => 'nullable|integer',
            'start'       => 'nullable|integer|min:0',
            'length'      => 'nullable|integer|min:1|max:500',
            'q'           => 'nullable|string|max:100',
            'category'    => 'nullable|string|max:120',
            'category_id' => 'nullable|integer|min:1',
            'country'     => 'nullable|string|max:10',
            'status'      => ['nullable', Rule::in(['available', 'empty'])],
            'active'      => 'nullable|boolean',
            'provider'    => ['nullable', Rule::in([VipService::PROVIDER_DIGIFLAZZ, VipService::PROVIDER_VIPAYMENT])],
        ]);

        $total = VipService::kind($kind)->count();

        $query    = VipService::kind($kind)->filter($params);
        $filtered = (clone $query)->count();

        $this->applySort($query, $request);

        $hasMappingsTable = \App\Models\ServiceCountryMapping::tableExists();
        $selectedCategory = !empty($params['category_id'])
            ? \App\Models\ServiceCategory::find((int) $params['category_id'])
            : null;

        $relations = ['serviceCategory'];
        if ($hasMappingsTable) {
            $relations[] = 'countryMappings:id,vip_service_id,service_category_id,country_code';
        }

        $rows = $query
            ->with($relations)
            ->skip((int) ($params['start'] ?? 0))
            ->take((int) ($params['length'] ?? 25))
            ->get()
            ->map(function (VipService $s) use ($hasMappingsTable, $selectedCategory): array {
                $countries = [];
                if ($hasMappingsTable && $s->relationLoaded('countryMappings') && $s->countryMappings->isNotEmpty()) {
                    $countries = $s->countryMappings
                        ->pluck('country_code')
                        ->map(fn ($c) => strtoupper(trim((string) $c)))
                        ->filter()
                        ->unique()
                        ->sort()
                        ->values()
                        ->all();
                } else {
                    $catCc = strtoupper(trim((string) ($s->serviceCategory?->country_code ?? '')));
                    $countries = [$catCc !== '' ? $catCc : VipService::SCOPE_ID];
                }

                $displayCategory = $selectedCategory
                    ? ($selectedCategory->label ?: $selectedCategory->name)
                    : ($s->serviceCategory?->label ?: $s->category);
                $displayImage = $selectedCategory?->thumb_url ?: $s->serviceCategory?->thumb_url;

                return [
                    'id'                => $s->id,
                    'code'              => $s->code,
                    'provider'          => $s->provider,
                    'provider_label'    => $s->provider_label,
                    'provider_category' => $s->provider_category,
                    'seller_name'       => $s->seller_name,
                    'image'             => $displayImage,
                    'stock_label'       => $s->stock_label,
                    'category'          => $displayCategory,
                    'raw_category'      => $s->category,
                    'country_scope'     => $s->country_scope ?: VipService::SCOPE_ID,
                    'countries'         => $countries,
                    'name'              => $s->display_name,
                    'info'              => $s->info_summary,
                    'status'            => $s->status,
                    'is_active'         => $s->is_active,
                    'base_price'        => $s->base_price,
                    'sell_price'        => $s->sell_price,
                    'profit'            => $s->profit,
                    'margin_type'       => $s->margin_type,
                    'margin_value'      => (float) $s->margin_value,
                ];
            });

        return response()->json([
            'draw'            => (int) ($params['draw'] ?? 0),
            'recordsTotal'    => $total,
            'recordsFiltered' => $filtered,
            'data'            => $rows,
        ]);
    }

    private function applySort($query, Request $request): void
    {
        $index = (int) $request->input('order.0.column', -1);
        $dir   = $request->input('order.0.dir') === 'desc' ? 'desc' : 'asc';

        $column = self::SORT_MAP[$index] ?? null;

        if ($column === null) {
            $query->orderBy('category')->orderBy('name');

            return;
        }

        if ($column === 'base') {
            $column = VipService::baseColumn();
        }

        $query->orderBy($column, $dir)->orderBy('id');
    }

    public function show(VipService $vipService): JsonResponse
    {
        $nickname = $vipService->nicknameLookup();

        return response()->json([
            'data' => [
                'id'             => $vipService->id,
                'kind'           => $vipService->kind,
                'provider'       => $vipService->provider,
                'rounding_step'  => $vipService->roundingStep(),
                'code'           => $vipService->code,
                'category'       => $vipService->category,
                'image'          => $vipService->serviceCategory?->thumb_url,
                'category_label' => $vipService->serviceCategory?->label,
                'name'           => $vipService->display_name,
                'nominal_group'  => $vipService->nominal_group,
                'status'         => $vipService->status,
                'is_active'      => $vipService->is_active,
                'price_basic'    => $vipService->price_basic,
                'price_premium'  => $vipService->price_premium,
                'price_special'  => $vipService->price_special,
                'base_price'     => $vipService->base_price,
                'sell_price'     => $vipService->sell_price,
                'profit'         => $vipService->profit,
                'margin_type'    => $vipService->margin_type,
                'margin_value'   => (float) $vipService->margin_value,
                'joki'           => (bool) data_get($vipService->meta, 'joki', false),
                'nickname'       => $nickname === null ? null : ['zone_required' => $nickname['zone']],
                // Tombol "Cek Stok" disembunyikan untuk layanan yang provider
                // sudah nyatakan tidak melacak stok (stock_supported = false) —
                // sebelumnya tombol itu muncul di SEMUA layanan game dan hampir
                // selalu berujung pesan "tidak ada stok". null = belum pernah
                // dicek rotasi, tombolnya tetap ditampilkan.
                'stock_check'    => $vipService->kind === VipService::KIND_GAME
                    && $vipService->stock_supported !== false,
                'stock'          => $vipService->stock_supported ? $vipService->stock : null,
                'stock_checked_at' => optional($vipService->stock_checked_at)->diffForHumans(),
                'min'            => data_get($vipService->meta, 'min'),
                'max'            => data_get($vipService->meta, 'max'),
                'meta_rows'      => $vipService->meta_rows,
                'note_lines'     => $vipService->display_note_lines,
                'last_synced_at' => optional($vipService->last_synced_at)->format('d/m/Y H:i'),
            ],
        ]);
    }

    public function update(Request $request, VipService $vipService): JsonResponse
    {
        $data = $request->validate([
            'margin_type'   => ['required', Rule::in(['percent', 'flat'])],
            'margin_value'  => 'required|numeric|min:0|max:10000000',
            'is_active'     => 'required|boolean',
            'nominal_group' => 'nullable|string|max:60',
        ]);

        $nominalGroup = $data['nominal_group'] ?? null;
        $data['nominal_group'] = ($nominalGroup !== null && $nominalGroup !== '') ? $nominalGroup : null;

        $oldSell = (int) $vipService->sell_price;
        $vipService->update($data);

        if ($oldSell !== (int) $vipService->sell_price) {
            \App\Models\ServicePriceHistory::create([
                'vip_service_id' => $vipService->id,
                'provider'       => $vipService->provider,
                'old_cost'       => (int) $vipService->price_basic,
                'new_cost'       => (int) $vipService->price_basic,
                'old_sell'       => $oldSell,
                'new_sell'       => (int) $vipService->sell_price,
                'synced_at'      => now(),
            ]);
        }

        LogHelper::storeLog(
            'Update Layanan',
            "Mengubah harga jual layanan {$vipService->code} menjadi Rp" . number_format($vipService->sell_price, 0, ',', '.')
        );

        return response()->json([
            'message'    => 'Pengaturan harga berhasil disimpan.',
            'sell_price' => $vipService->sell_price,
        ]);
    }

    public function toggle(VipService $vipService): JsonResponse
    {
        $vipService->update(['is_active' => !$vipService->is_active]);

        return response()->json([
            'message'   => $vipService->is_active
                ? "Layanan {$vipService->code} diaktifkan."
                : "Layanan {$vipService->code} dinonaktifkan.",
            'is_active' => $vipService->is_active,
        ]);
    }

    /**
     * Atur margin massal per kategori untuk layanan Digiflazz.
     * Hanya menyentuh provider = 'digiflazz'; data historis VIPayment tidak pernah diubah.
     */
    public function bulkMargin(Request $request, string $kind): JsonResponse
    {
        abort_unless(VipService::isValidKind($kind), 404);

        $data = $request->validate([
            'category'     => 'required|string|max:120',
            'margin_type'  => ['required', Rule::in(['percent', 'flat'])],
            'margin_value' => 'required|numeric|min:0|max:10000000',
        ]);

        $services = VipService::kind($kind)
            ->where('provider', VipService::PROVIDER_DIGIFLAZZ)
            ->where('category', $data['category'])
            ->get();

        if ($services->isEmpty()) {
            return response()->json([
                'message' => 'Tidak ada layanan Digiflazz pada kategori tersebut.',
            ], 422);
        }

        $now = now();
        $updated = 0;

        \Illuminate\Support\Facades\DB::transaction(function () use ($services, $data, $now, &$updated) {
            foreach ($services as $svc) {
                $oldSell = (int) $svc->sell_price;
                $svc->margin_type = $data['margin_type'];
                $svc->margin_value = $data['margin_value'];
                $svc->save();
                $updated++;

                if ($oldSell !== (int) $svc->sell_price) {
                    \App\Models\ServicePriceHistory::create([
                        'vip_service_id' => $svc->id,
                        'provider'       => VipService::PROVIDER_DIGIFLAZZ,
                        'old_cost'       => (int) $svc->price_basic,
                        'new_cost'       => (int) $svc->price_basic,
                        'old_sell'       => $oldSell,
                        'new_sell'       => (int) $svc->sell_price,
                        'synced_at'      => $now,
                    ]);
                }
            }
        });

        $label = $data['margin_type'] === 'flat'
            ? 'Rp' . number_format((float) $data['margin_value'], 0, ',', '.')
            : rtrim(rtrim(number_format((float) $data['margin_value'], 2, '.', ''), '0'), '.') . '%';

        LogHelper::storeLog(
            'Update Margin Massal',
            "Mengubah margin {$updated} layanan Digiflazz kategori {$data['category']} menjadi {$label}"
        );

        return response()->json([
            'message' => "Margin {$updated} layanan Digiflazz pada kategori {$data['category']} berhasil diperbarui menjadi {$label}.",
            'updated' => $updated,
        ]);
    }

    /**
     * Sinkronisasi katalog dari Digiflazz (satu-satunya provider operasional). Parameter
     * $kind hanya memvalidasi rute; katalog Digiflazz ditarik utuh (batas 1x/5 menit).
     * Data historis VIPayment tidak disentuh.
     */
    public function sync(Request $request, string $kind, DigiflazzSyncRunner $runner): JsonResponse
    {
        abort_unless(VipService::isValidKind($kind), 404);

        @set_time_limit(0);

        $run = $runner->run(dryRun: false, userId: auth()->id(), fresh: $request->boolean('fresh'));

        if ($run->status !== 'success') {
            return response()->json(['message' => (string) $run->error], 422);
        }

        return response()->json([
            'message' => "{$run->fetched} layanan Digiflazz tersinkron — {$run->created} baru, {$run->updated} diperbarui, {$run->failed_rows} gagal.",
            'summary' => $run->summary,
        ]);
    }

    /** Tes koneksi Digiflazz (cek saldo, kredensial mode aktif). */
    public function ping(DigiflazzClient $client): JsonResponse
    {
        try {
            $balance = $client->balance();
        } catch (DigiflazzException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'Tidak dapat terhubung ke Digiflazz. Coba lagi beberapa saat lagi.'], 422);
        }

        return response()->json([
            'message' => 'Terhubung ke Digiflazz (mode ' . $client->mode() . ') — saldo Rp' . number_format((float) $balance['deposit'], 0, ',', '.'),
        ]);
    }
}
