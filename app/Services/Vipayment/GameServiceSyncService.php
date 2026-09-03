<?php

namespace App\Services\Vipayment;

use App\Models\GameService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class GameServiceSyncService
{
    public function __construct(private readonly VipaymentClient $client) {}

    /**
     * Tarik katalog Game & Streaming lalu simpan ke tabel lokal.
     *
     * Kolom margin dan is_active sengaja tidak ikut ditimpa supaya pengaturan
     * harga jual tidak hilang setiap sinkronisasi.
     *
     * @return array{fetched: int, created: int, updated: int, retired: int, synced_at: Carbon}
     */
    public function sync(?string $game = null, ?string $status = null): array
    {
        $startedAt = Carbon::now();
        $rows      = $this->client->gameServices($game, $status);

        if ($rows === []) {
            throw new RuntimeException('VIP Reseller tidak mengembalikan satu pun layanan. Sinkronisasi dibatalkan.');
        }

        $payload = $this->normalize($rows, $startedAt);

        if ($payload === []) {
            throw new RuntimeException('Semua baris dari VIP Reseller tidak memiliki kode layanan yang valid.');
        }

        $before = GameService::count();

        DB::transaction(function () use ($payload) {
            foreach (array_chunk($payload, 500) as $chunk) {
                GameService::upsert($chunk, ['code'], GameService::SYNCABLE);
            }
        });

        $created = max(0, GameService::count() - $before);

        // Layanan yang hilang dari katalog dianggap habis. Hanya berlaku pada
        // sinkronisasi penuh — sinkronisasi terfilter tidak melihat katalog utuh.
        $retired = 0;
        if ($game === null && $status === null) {
            $retired = GameService::where('last_synced_at', '<', $startedAt)
                ->where('status', '!=', 'empty')
                ->update(['status' => 'empty', 'updated_at' => Carbon::now()]);
        }

        // upsert() melewati event model, jadi hook saving() di GameService tidak
        // jalan. Harga jual dihitung ulang massal di sini.
        $this->recalculateSellPrices();

        return [
            'fetched'   => count($payload),
            'created'   => $created,
            'updated'   => count($payload) - $created,
            'retired'   => $retired,
            'synced_at' => $startedAt,
        ];
    }

    /**
     * Versi SQL dari GameService::calculateSellPrice(), untuk menghitung ulang
     * seluruh baris dalam satu statement setelah harga modal berubah.
     *
     * Kedua rumus ini harus tetap sinkron bila salah satunya diubah.
     */
    public function recalculateSellPrices(): int
    {
        $base = GameService::baseColumn();          // sudah divalidasi ke whitelist
        $step = (int) config('vipayment.price_rounding', 0);

        $raw = "CASE WHEN margin_type = 'flat'
                     THEN {$base} + margin_value
                     ELSE {$base} * (1 + margin_value / 100)
                END";

        $expr = $step > 1
            ? "CEIL(CEIL({$raw}) / {$step}) * {$step}"
            : "CEIL({$raw})";

        return DB::table('game_services')->update([
            'sell_price' => DB::raw("GREATEST(0, {$expr})"),
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    private function normalize(array $rows, Carbon $syncedAt): array
    {
        $defaultMargin = config('vipayment.default_margin');
        $seen          = [];
        $payload       = [];

        foreach ($rows as $row) {
            $code = trim((string) data_get($row, 'code'));

            if ($code === '' || isset($seen[$code])) {
                continue;
            }

            $seen[$code] = true;

            $payload[] = [
                'code'           => $code,
                'game'           => (string) data_get($row, 'game', '-'),
                'name'           => (string) data_get($row, 'name', $code),
                'description'    => data_get($row, 'description'),
                'server'         => data_get($row, 'server') !== null ? (string) data_get($row, 'server') : null,
                'price_basic'    => (int) data_get($row, 'price.basic', 0),
                'price_premium'  => (int) data_get($row, 'price.premium', 0),
                'price_special'  => (int) data_get($row, 'price.special', 0),
                'status'         => data_get($row, 'status') === 'available' ? 'available' : 'empty',
                'last_synced_at' => $syncedAt,

                // Hanya terpakai saat baris pertama kali dibuat.
                'sell_price'     => 0,
                'is_active'      => true,
                'margin_type'    => $defaultMargin['type'],
                'margin_value'   => $defaultMargin['value'],
            ];
        }

        return $payload;
    }
}
