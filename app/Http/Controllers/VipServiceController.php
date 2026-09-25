<?php

namespace App\Http\Controllers;

use App\Helpers\LogHelper;
use App\Models\VipService;
use App\Services\Vipayment\ServiceCatalogSync;
use App\Services\Vipayment\VipaymentClient;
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

        return view('services.index', [
            'kind'           => $kind,
            'canOrder'       => auth()->user()->hasAccess('transactions', 'create'),
            'meta'           => VipService::kinds()[$kind],
            'categories'     => VipService::kind($kind)->distinct()->orderBy('category')->pluck('category'),
            'nominalGroups'  => VipService::kind($kind)
                ->whereNotNull('nominal_group')
                ->distinct()
                ->orderBy('nominal_group')
                ->pluck('nominal_group'),
            'lastSynced'     => VipService::kind($kind)->max('last_synced_at'),
        ]);
    }

    /** Payload server-side processing DataTables. */
    private function datatable(Request $request, string $kind): JsonResponse
    {
        $params = $request->validate([
            'draw'     => 'nullable|integer',
            'start'    => 'nullable|integer|min:0',
            'length'   => 'nullable|integer|min:1|max:500',
            'q'        => 'nullable|string|max:100',
            'category' => 'nullable|string|max:120',
            'status'   => ['nullable', Rule::in(['available', 'empty'])],
            'active'   => 'nullable|boolean',
        ]);

        $total = VipService::kind($kind)->count();

        $query    = VipService::kind($kind)->filter($params);
        $filtered = (clone $query)->count();

        $this->applySort($query, $request);

        $rows = $query
            ->skip((int) ($params['start'] ?? 0))
            ->take((int) ($params['length'] ?? 25))
            ->get()
            ->map(fn(VipService $s) => [
                'id'           => $s->id,
                'code'         => $s->code,
                'category'     => $s->category,
                'name'         => $s->display_name,
                'info'         => $s->info_summary,
                'status'       => $s->status,
                'is_active'    => $s->is_active,
                'base_price'   => $s->base_price,
                'sell_price'   => $s->sell_price,
                'profit'       => $s->profit,
                'margin_type'  => $s->margin_type,
                'margin_value' => (float) $s->margin_value,
            ]);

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
                'code'           => $vipService->code,
                'category'       => $vipService->category,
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

        $data['nominal_group'] = $data['nominal_group'] !== '' ? ($data['nominal_group'] ?? null) : null;

        $vipService->update($data);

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

    public function sync(Request $request, string $kind, ServiceCatalogSync $sync): JsonResponse
    {
        abort_unless(VipService::isValidKind($kind), 404);

        $data = $request->validate(['filter' => 'nullable|string|max:120']);

        @set_time_limit(0);

        try {
            $result = $sync->sync($kind, $data['filter'] ?? null);
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'message' => SafeMessage::forUser(
                    $e,
                    'Sinkronisasi katalog gagal. Layanan provider sedang tidak dapat dihubungi — coba lagi beberapa saat lagi.'
                ),
            ], 422);
        }

        $label = VipService::kinds()[$kind]['label'];

        LogHelper::storeLog(
            'Sync Layanan',
            "Sinkronisasi katalog {$label}: {$result['fetched']} layanan ({$result['created']} baru, {$result['retired']} ditandai habis)."
        );

        return response()->json([
            'message' => "{$result['fetched']} layanan tersinkron — {$result['created']} baru, {$result['updated']} diperbarui, {$result['retired']} ditandai habis.",
            'summary' => $result,
        ]);
    }

    public function ping(VipaymentClient $client): JsonResponse
    {
        try {
            $info = $client->ping();
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'message' => SafeMessage::forUser(
                    $e,
                    'Tidak dapat terhubung ke VIP Reseller. Periksa kembali kredensial API dan whitelist IP di dashboard provider.'
                ),
            ], 422);
        }

        return response()->json([
            'message' => "Terhubung sebagai {$info['username']} — saldo Rp" . number_format($info['balance'], 0, ',', '.'),
        ]);
    }
}
