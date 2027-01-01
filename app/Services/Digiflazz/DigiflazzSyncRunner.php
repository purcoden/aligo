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
    public const RETRY_CACHE_KEY = 'digiflazz:catalog_sync:retry_pending';
    public const MAX_RETRY_ATTEMPTS = 3;

    public function __construct(
        private readonly DigiflazzCatalogSync $sync,
        private readonly DigiflazzClient $client,
    ) {}

    /** @return array{attempts: int, retry_after: int, reason: string, scheduled_at: int}|null */
    public function pendingRetry(): ?array
    {
        $state = Cache::store('file')->get(self::RETRY_CACHE_KEY);

        return is_array($state) ? $state : null;
    }

    public function clearPendingRetry(): void
    {
        Cache::store('file')->forget(self::RETRY_CACHE_KEY);
    }

    /**
     * Jalankan retry otomatis HANYA jika ada sinkronisasi apply sebelumnya yang gagal/skipped
     * (mis. RC 83, cooldown, mutex overlap, atau gangguan jaringan) dan waktu cooldown sudah lewat.
     * Saat normal tanpa kegagalan: return null dalam <5ms tanpa memanggil API/DB.
     */
    public function runIfRetryDue(): ?CatalogSyncRun
    {
        $pending = $this->pendingRetry();
        if ($pending === null) {
            return null;
        }

        if ((int) ($pending['retry_after'] ?? 0) > time()) {
            return null;
        }

        if ((int) ($pending['attempts'] ?? 0) >= self::MAX_RETRY_ATTEMPTS) {
            Log::warning('digiflazz.sync.retry_exhausted', $pending);
            $this->clearPendingRetry();

            return null;
        }

        return $this->run(false, null, 'cli_retry', false);
    }

    private function scheduleRetry(string $reason, int $delaySeconds): void
    {
        $cache = Cache::store('file');
        $existing = $this->pendingRetry();
        $attempts = (int) ($existing['attempts'] ?? 0) + 1;

        if ($attempts > self::MAX_RETRY_ATTEMPTS) {
            Log::warning('digiflazz.sync.retry_exhausted', [
                'attempts' => $attempts - 1,
                'reason' => $reason,
            ]);
            $this->clearPendingRetry();

            return;
        }

        $now = time();
        $state = [
            'attempts' => $attempts,
            'retry_after' => $now + max(60, $delaySeconds),
            'reason' => mb_substr($reason, 0, 200),
            'scheduled_at' => $now,
        ];

        $cache->put(self::RETRY_CACHE_KEY, $state, 3600);

        Log::info('digiflazz.sync.retry_scheduled', $state);
    }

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
            $run = CatalogSyncRun::create($base + ['status' => 'skipped', 'error' => 'Sinkronisasi lain sedang berjalan. Coba lagi sebentar lagi.', 'finished_at' => Carbon::now()]);
            if (!$dryRun) {
                $this->scheduleRetry('mutex_overlap', 120);
            }

            return $run;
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

            if (!$dryRun) {
                $this->clearPendingRetry();
            }

            Log::info('digiflazz.sync.completed', [
                'run_id' => $run->id,
                'mode' => $run->mode,
                'trigger' => $trigger,
                'source' => $run->source,
                'fetched' => $run->fetched,
                'created' => $run->created,
                'updated' => $run->updated,
                'price_up' => $summary['price_up'] ?? 0,
                'price_down' => $summary['price_down'] ?? 0,
                'sell_changed' => $summary['sell_changed'] ?? 0,
                'sell_unchanged_rounding' => $summary['sell_unchanged_rounding'] ?? 0,
                'retired' => $summary['retired_missing'] ?? 0,
                'failed_rows' => $run->failed_rows,
                'categories_created' => $summary['categories_created'] ?? 0,
                'categories_activated' => $summary['categories_activated'] ?? 0,
            ]);
        } catch (DigiflazzException $e) {
            // Pesan DigiflazzException sudah bersih dari kredensial/signature.
            $run = CatalogSyncRun::create($base + ['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 300), 'finished_at' => Carbon::now()]);

            if (!$dryRun) {
                $ttl = max(300, (int) config('digiflazz.pricelist_cache_seconds', 300));
                $isRateLimit = $e->rc === '83' || str_contains(mb_strtolower($e->getMessage()), 'cooldown') || str_contains(mb_strtolower($e->getMessage()), 'rc 83');
                $this->scheduleRetry($e->rc ? "rc_{$e->rc}" : 'digiflazz_exception', $isRateLimit ? $ttl + 10 : 120);
            }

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
            if (!$dryRun) {
                $this->scheduleRetry('internal_error', 120);
            }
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
            'price_up' => $stats['price_up'] ?? null,
            'price_down' => $stats['price_down'] ?? null,
            'sell_changed' => $stats['sell_changed'] ?? null,
            'sell_unchanged_rounding' => $stats['sell_unchanged_rounding'] ?? null,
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
