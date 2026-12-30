<?php

namespace App\Console\Commands;

use App\Support\InternationalCurrency;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Pembaruan kurs acuan harian untuk tampilan mata uang internasional ALIGO
 * (MYR, THB, SGD, JPY, KRW).
 *
 * Prinsip keamanan:
 * - Hanya memperbarui kurs tampilan estimasi; harga jual IDR & tagihan Duitku tetap 100% IDR.
 * - Order yang sudah dibuat tetap mengunci kurs di `VipTransaction.meta.currency_snapshot`.
 * - Setiap kurs diverifikasi terhadap `sanity_bounds` sebelum ditulis secara atomik.
 * - Jika primary & fallback gagal atau korup, kurs valid sebelumnya tetap dipertahankan.
 */
class RefreshFxRatesCommand extends Command
{
    protected $signature = 'fx:refresh-rates {--dry-run : Hanya validasi sumber tanpa menulis berkas kurs}';

    protected $description = 'Perbarui kurs acuan mata uang internasional (MYR/THB/SGD/JPY/KRW) dengan validasi sanity bounds dan fallback aman.';

    /** @var array<string, string> */
    private const COUNTRY_TO_ISO = [
        'MY' => 'MYR',
        'TH' => 'THB',
        'SG' => 'SGD',
        'JP' => 'JPY',
        'KR' => 'KRW',
    ];

    public function handle(): int
    {
        $timeout = max(3, (int) config('international_payment.fx_refresh.timeout_seconds', 10));
        $primaryUrl = (string) config('international_payment.fx_refresh.primary_url', '');
        $fallbackUrl = (string) config('international_payment.fx_refresh.fallback_url', '');

        $sources = [
            ['name' => 'Frankfurter (ECB Reference Rates)', 'url' => $primaryUrl, 'parser' => 'frankfurter'],
            ['name' => 'ExchangeRate-API (Open Reference)', 'url' => $fallbackUrl, 'parser' => 'er_api'],
        ];

        $errors = [];

        foreach ($sources as $source) {
            if (trim($source['url']) === '') {
                continue;
            }

            try {
                $response = Http::timeout($timeout)
                    ->acceptJson()
                    ->withUserAgent('ALIGO-FX-Scheduler/1.0')
                    ->get($source['url']);

                if (! $response->successful()) {
                    $errors[] = "{$source['name']}: HTTP {$response->status()}";
                    Log::warning('FX refresh source returned non-2xx.', [
                        'source' => $source['name'],
                        'status' => $response->status(),
                    ]);
                    continue;
                }

                $json = $response->json();
                if (! is_array($json)) {
                    $errors[] = "{$source['name']}: JSON tidak valid";
                    continue;
                }

                $parsed = $this->parseAndValidate($json, $source['parser'], $source['name']);
                if ($parsed === null) {
                    $errors[] = "{$source['name']}: gagal validasi kelengkapan/sanity bounds";
                    continue;
                }

                if ($this->option('dry-run')) {
                    $this->info("[DRY-RUN] Sumber valid: {$parsed['rate_source']} (effective: {$parsed['rate_effective_at']})");
                    foreach ($parsed['rates'] as $cc => $val) {
                        $this->line(sprintf('  %s (%s): 1 unit = Rp %.2f', $cc, self::COUNTRY_TO_ISO[$cc], $val));
                    }

                    return self::SUCCESS;
                }

                $this->persistAtomically($parsed);
                InternationalCurrency::forgetLiveRatesCache();

                Log::info('Kurs acuan internasional berhasil diperbarui.', [
                    'rate_source'       => $parsed['rate_source'],
                    'rate_effective_at' => $parsed['rate_effective_at'],
                    'rates'             => $parsed['rates'],
                ]);

                $this->info("OK: Kurs diperbarui dari {$parsed['rate_source']} ({$parsed['rate_effective_at']}).");
                foreach ($parsed['rates'] as $cc => $val) {
                    $this->line(sprintf('  %s (%s): 1 unit = Rp %.2f', $cc, self::COUNTRY_TO_ISO[$cc], $val));
                }

                return self::SUCCESS;
            } catch (Throwable $e) {
                $errors[] = "{$source['name']}: {$e->getMessage()}";
                Log::warning('FX refresh source exception.', [
                    'source' => $source['name'],
                    'error'  => $e->getMessage(),
                ]);
            }
        }

        Log::error('Pembaruan kurs acuan internasional gagal dari seluruh sumber; mempertahankan kurs fallback sebelumnya.', [
            'errors' => $errors,
        ]);

        $this->error('GAGAL memperbarui kurs dari seluruh sumber. Kurs fallback sebelumnya tetap dipertahankan.');
        foreach ($errors as $err) {
            $this->line("  - {$err}");
        }

        return self::FAILURE;
    }

    /**
     * @param array<string, mixed> $json
     * @return array<string, mixed>|null
     */
    private function parseAndValidate(array $json, string $parser, string $sourceName): ?array
    {
        $rawRates = $json['rates'] ?? null;
        if (! is_array($rawRates)) {
            Log::warning('FX payload missing rates object.', ['source' => $sourceName]);

            return null;
        }

        $base = strtoupper((string) ($json['base'] ?? $json['base_code'] ?? ''));
        if ($base !== 'IDR') {
            Log::warning('FX payload base currency mismatch.', ['source' => $sourceName, 'base' => $base]);

            return null;
        }

        $computed = [];
        $bounds = (array) config('international_payment.fx_refresh.sanity_bounds', []);

        foreach (self::COUNTRY_TO_ISO as $countryCode => $iso) {
            if (! isset($rawRates[$iso]) || ! is_numeric($rawRates[$iso])) {
                Log::warning('FX payload missing required currency.', [
                    'source'   => $sourceName,
                    'currency' => $iso,
                ]);

                return null;
            }

            $idrToForeign = (float) $rawRates[$iso];
            if (! is_finite($idrToForeign) || $idrToForeign <= 0.0) {
                Log::warning('FX payload non-positive rate.', [
                    'source'   => $sourceName,
                    'currency' => $iso,
                    'value'    => $idrToForeign,
                ]);

                return null;
            }

            $idrPerUnit = round(1.0 / $idrToForeign, 4);
            $min = isset($bounds[$countryCode]['min']) ? (float) $bounds[$countryCode]['min'] : 0.0;
            $max = isset($bounds[$countryCode]['max']) ? (float) $bounds[$countryCode]['max'] : PHP_FLOAT_MAX;

            if ($idrPerUnit < $min || $idrPerUnit > $max) {
                Log::warning('FX rate out of sanity bounds; rejecting feed.', [
                    'source'       => $sourceName,
                    'country_code' => $countryCode,
                    'currency'     => $iso,
                    'idr_per_unit' => $idrPerUnit,
                    'min'          => $min,
                    'max'          => $max,
                ]);

                return null;
            }

            $computed[$countryCode] = $idrPerUnit;
        }

        $nowJakarta = Carbon::now('Asia/Jakarta');
        $effectiveAt = $nowJakarta->toIso8601String();

        if ($parser === 'frankfurter' && ! empty($json['date'])) {
            // Frankfurter publishes daily date (YYYY-MM-DD); attach current WIB time so 24h TTL works cleanly.
            $effectiveAt = $nowJakarta->toIso8601String();
        } elseif ($parser === 'er_api' && isset($json['time_last_update_unix']) && is_numeric($json['time_last_update_unix'])) {
            $effectiveAt = Carbon::createFromTimestamp((int) $json['time_last_update_unix'], 'Asia/Jakarta')->toIso8601String();
        }

        return [
            'rate_source'       => $sourceName,
            'source_date'       => (string) ($json['date'] ?? $nowJakarta->toDateString()),
            'rate_effective_at' => $effectiveAt,
            'fetched_at'        => $nowJakarta->toIso8601String(),
            'rates'             => $computed,
        ];
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function persistAtomically(array $payload): void
    {
        $target = (string) config('international_payment.fx_refresh.storage_path', storage_path('app/fx_rates_live.json'));
        $dir = dirname($target);
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $encoded = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $tmp = $target . '.tmp.' . getmypid();
        file_put_contents($tmp, $encoded, LOCK_EX);
        @rename($tmp, $target);
    }
}
