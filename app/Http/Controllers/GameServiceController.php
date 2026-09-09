<?php

namespace App\Http\Controllers;

use App\Helpers\LogHelper;
use App\Models\GameService;
use App\Services\Vipayment\GameServiceSyncService;
use App\Services\Vipayment\VipaymentClient;
use App\Support\SafeMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Throwable;

class GameServiceController extends Controller
{
    /**
     * Kolom yang boleh dipakai ORDER BY, dipetakan dari indeks kolom DataTable.
     * Indeks yang tidak terdaftar (margin, aksi) tidak sortable.
     */
    private const SORT_MAP = [
        1 => 'code',
        2 => 'game',
        3 => 'name',
        4 => 'server',
        5 => 'base',
        7 => 'sell_price',
        8 => 'status',
        9 => 'is_active',
    ];

    public function index(Request $request)
    {
        if ($request->wantsJson()) {
            return $this->datatable($request);
        }

        return view('services.index', [
            'games'      => GameService::query()->distinct()->orderBy('game')->pluck('game'),
            'lastSynced' => GameService::max('last_synced_at'),
        ]);
    }

    /** Payload server-side processing DataTables. */
    private function datatable(Request $request): JsonResponse
    {
        $params = $request->validate([
            'draw'     => 'nullable|integer',
            'start'    => 'nullable|integer|min:0',
            'length'   => 'nullable|integer|min:1|max:500',
            'q'        => 'nullable|string|max:100',
            'game'     => 'nullable|string|max:120',
            'status'   => ['nullable', Rule::in(['available', 'empty'])],
            'active'   => 'nullable|boolean',
        ]);

        $total = GameService::count();

        $query = GameService::query()->filter($params);
        $filtered = (clone $query)->count();

        $this->applySort($query, $request);

        $rows = $query
            ->skip((int) ($params['start'] ?? 0))
            ->take((int) ($params['length'] ?? 25))
            ->get()
            ->map(fn(GameService $s) => [
                'id'           => $s->id,
                'code'         => $s->code,
                'game'         => $s->game,
                'name'         => $s->name,
                'server'       => $s->server,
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
            $query->orderBy('game')->orderBy('name');

            return;
        }

        if ($column === 'base') {
            $column = GameService::baseColumn();
        }

        $query->orderBy($column, $dir)->orderBy('id');
    }

    public function show(GameService $gameService): JsonResponse
    {
        return response()->json([
            'data' => [
                'id'                => $gameService->id,
                'code'              => $gameService->code,
                'game'              => $gameService->game,
                'name'              => $gameService->name,
                'server'            => $gameService->server,
                'status'            => $gameService->status,
                'is_active'         => $gameService->is_active,
                'price_basic'       => $gameService->price_basic,
                'price_premium'     => $gameService->price_premium,
                'price_special'     => $gameService->price_special,
                'base_price'        => $gameService->base_price,
                'sell_price'        => $gameService->sell_price,
                'profit'            => $gameService->profit,
                'margin_type'       => $gameService->margin_type,
                'margin_value'      => (float) $gameService->margin_value,
                'description_lines' => $gameService->description_lines,
                'last_synced_at'    => optional($gameService->last_synced_at)->format('d/m/Y H:i'),
            ],
        ]);
    }

    public function update(Request $request, GameService $gameService): JsonResponse
    {
        $data = $request->validate([
            'margin_type'  => ['required', Rule::in(['percent', 'flat'])],
            'margin_value' => 'required|numeric|min:0|max:10000000',
            'is_active'    => 'required|boolean',
        ]);

        $gameService->update($data);

        LogHelper::storeLog(
            'Update Layanan',
            "Mengubah harga jual layanan {$gameService->code} menjadi Rp" . number_format($gameService->sell_price, 0, ',', '.')
        );

        return response()->json([
            'message'    => 'Pengaturan harga berhasil disimpan.',
            'sell_price' => $gameService->sell_price,
        ]);
    }

    public function toggle(GameService $gameService): JsonResponse
    {
        $gameService->update(['is_active' => !$gameService->is_active]);

        return response()->json([
            'message'   => $gameService->is_active
                ? "Layanan {$gameService->code} diaktifkan."
                : "Layanan {$gameService->code} dinonaktifkan.",
            'is_active' => $gameService->is_active,
        ]);
    }

    public function sync(Request $request, GameServiceSyncService $sync): JsonResponse
    {
        $data = $request->validate([
            'filter_game'   => 'nullable|string|max:120',
            'filter_status' => ['nullable', Rule::in(['available', 'empty'])],
        ]);

        @set_time_limit(0);

        try {
            $result = $sync->sync($data['filter_game'] ?? null, $data['filter_status'] ?? null);
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'message' => SafeMessage::forUser(
                    $e,
                    'Sinkronisasi katalog gagal. Layanan provider sedang tidak dapat dihubungi — coba lagi beberapa saat lagi.'
                ),
            ], 422);
        }

        LogHelper::storeLog(
            'Sync Layanan',
            "Sinkronisasi katalog VIP Reseller: {$result['fetched']} layanan ({$result['created']} baru, {$result['retired']} ditandai habis)."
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
