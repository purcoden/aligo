<?php

namespace App\Services\Digiflazz;

use App\Helpers\LogHelper;
use App\Models\CatalogSyncRun;
use App\Models\VipService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Orkestrasi sinkronisasi katalog Digiflazz dari dashboard admin (atau CLI).
 *
 * - Hanya memanggil price-list (baca-saja) lewat DigiflazzClient; tidak pernah /transaction.
 * - Batas Digiflazz (1x / 5 menit untuk katalog penuh) dihormati lewat cache lokal klien: klik kedua
 *   dalam jendela itu memakai data yang sama dan menyebut umur datanya.
 * - Satu sinkronisasi pada satu waktu (kunci); setiap proses dicatat di catalog_sync_runs (audit).
 * - Dry-run tidak menulis katalog; apply menulis dan mempertahankan kurasi admin (lihat DigiflazzCatalogSync).
 */
class DigiflazzSyncRunner
{
    public function __construct(
        private readonly DigiflazzCatalogSync $sync,
        private readonly DigiflazzClient $client,
    ) {}

    /** @return array{fetched_at: ?int, age_seconds: ?int, fresh_at: ?int, can_fetch_now: bool} */
    public function cooldown(): array
    {
        $at = $this->client->cachedPriceListAt();
        $ttl = max(0, (int) config('digiflazz.pricelist_cache_seconds', 300));
        $freshAt = $at !== null ? $at + $ttl : null;

        return [
            'fetched_at' => $at,
            'age_seconds' => $at !== null ? max(0, time() - $at) : null,
            'fresh_at' => $freshAt,
            'can_fetch_now' => $freshAt === null || $freshAt <= time(),
        ];
    }

    public function run(bool $dryRun, ?int $userId = null, string $trigger = 'admin', bool $fresh = false): CatalogSyncRun
    {
        $started = Carbon::now();
        $base = ['provider' => 'digiflazz', 'mode' => $dryRun ? 'dry_run' : 'apply', 'triggered_by' => $userId, 'trigger' => $trigger, 'started_at' => $started];

        $lock = Cache::lock('digiflazz-catalog-sync', 300);

        if (!$lock->get()) {
            return CatalogSyncRun::create($base + ['status' => 'skipped', 'error' => 'Sinkronisasi lain sedang berjalan. Coba lagi sebentar lagi.', 'finished_at' => Carbon::now()]);
        }

        try {
            $fetched = $this->sync->fetch($fresh);
            $plan = $this->sync->plan($fetched['items']);
            $stats = $dryRun ? null : $this->sync->apply($plan, allowPartial: true);

            $summary = $this->summary($plan, $stats, $fetched, $dryRun);

            $run = CatalogSyncRun::create($base + [
                'status' => 'success',
                'source' => $fetched['cached'] ? 'cache' : 'api',
                'fetched' => $plan['fetched'],
                'created' => $dryRun ? $plan['create'] : $stats['created'],
                'updated' => $dryRun ? $plan['update'] : $stats['updated'],
                'failed_rows' => $plan['failed_rows'],
                'summary' => $summary,
                'finished_at' => Carbon::now(),
            ]);

            Log::info('digiflazz.sync.completed', [
                'run_id' => $run->id,
                'mode' => $run->mode,
                'trigger' => $trigger,
                'source' => $run->source,
                'fetched' => $run->fetched,
                'created' => $run->created,
                'updated' => $run->updated,
                'retired' => $summary['retired_missing'] ?? 0,
                'failed_rows' => $run->failed_rows,
                'categories_created' => $summary['categories_created'] ?? 0,
                'categories_activated' => $summary['categories_activated'] ?? 0,
            ]);
        } catch (DigiflazzException $e) {
            // Pesan DigiflazzException sudah bersih dari kredensial/signature.
            $run = CatalogSyncRun::create($base + ['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 300), 'finished_at' => Carbon::now()]);

            Log::warning('digiflazz.sync.failed', [
                'run_id' => $run->id,
                'mode' => $run->mode,
                'trigger' => $trigger,
                'rc' => $e->rc,
                'error' => $run->error,
            ]);
        } catch (Throwable $e) {
            report($e);
            $run = CatalogSyncRun::create($base + ['status' => 'failed', 'error' => 'Sinkronisasi gagal karena kesalahan internal. Lihat log aplikasi.', 'finished_at' => Carbon::now()]);
        } finally {
            $lock->release();
        }

        if ($trigger === 'admin' && $userId !== null) {
            LogHelper::storeLog(
                $dryRun ? 'Pratinjau Sync Digiflazz' : 'Sync Digiflazz',
                "Sinkronisasi katalog Digiflazz ({$run->mode}): {$run->status}"
                . ($run->status === 'success' ? " — {$run->fetched} produk, {$run->created} baru, {$run->updated} diperbarui, {$run->failed_rows} gagal." : '.')
            );
        }

        return $run;
    }

    /**
     * @param  array<string, mixed>  $plan
     * @param  array<string, int>|null  $stats
     * @param  array{items: array, cached: bool, fetched_at: ?int}  $fetched
     * @return array<string, mixed>
     */
    private function summary(array $plan, ?array $stats, array $fetched, bool $dryRun): array
    {
        $ttl = max(0, (int) config('digiflazz.pricelist_cache_seconds', 300));
        $at = $fetched['fetched_at'] ?? null;
        $retire = $dryRun
            ? VipService::where('provider', 'digiflazz')->whereIn('code', $plan['retire'])->where('status', '!=', 'empty')->count()
            : (int) $stats['retired'];

        $db = VipService::where('provider', 'digiflazz');

        return [
            'fetched' => $plan['fetched'],
            'valid' => $plan['valid_count'],
            'failed_rows' => $plan['failed_rows'],
            'failed_examples' => array_slice(array_merge(
                array_map(fn ($r) => ['sku' => $r['sku'], 'reason' => implode(', ', $r['errors'])], $plan['invalid']),
                array_map(fn ($sku) => ['sku' => $sku, 'reason' => 'SKU duplikat di respons'], $plan['duplicates']),
            ), 0, 10),
            'created' => $dryRun ? $plan['create'] : $stats['created'],
            'updated' => $dryRun ? $plan['update'] : $stats['updated'],
            'unchanged' => $plan['unchanged'],
            'price_changes' => count($plan['price_changes']),
            'price_change_examples' => array_slice($plan['price_changes'], 0, 10),
            'became_available' => $plan['became_available'],
            'became_unavailable' => $plan['became_unavailable'],
            'retired_missing' => $retire,
            'reactivated' => $dryRun ? $plan['reactivate'] : $stats['reactivated'],
            'provider_available' => $plan['by_status']['available'],
            'provider_unavailable' => $plan['by_status']['empty'] + $retire,
            'db_active_sellable_status' => (clone $db)->where('is_active', true)->where('status', 'available')->count(),
            'db_inactive_or_unavailable' => (clone $db)->where(fn ($q) => $q->where('is_active', false)->orWhere('status', '!=', 'available'))->count(),
            'new_categories' => array_map(fn ($k) => explode('|', $k, 2)[1], $plan['new_categories']),
            'categories_created' => $stats['categories'] ?? null,
            'categories_activated' => $stats['categories_activated'] ?? null,
            'source' => $fetched['cached'] ? 'cache' : 'api',
            'data_fetched_at' => $at ? Carbon::createFromTimestamp($at)->toIso8601String() : null,
            'data_age_seconds' => $at ? max(0, time() - $at) : null,
            'next_fresh_at' => $at ? Carbon::createFromTimestamp($at + $ttl)->toIso8601String() : null,
        ];
    }
}
