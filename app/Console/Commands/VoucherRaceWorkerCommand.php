<?php

namespace App\Console\Commands;

use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\Voucher\VoucherException;
use App\Services\Voucher\VoucherService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/** Satu pekerja uji beban voucher (dipanggil vouchers:race-test). Bukan untuk dipakai manual. */
class VoucherRaceWorkerCommand extends Command
{
    protected $signature = 'vouchers:race-worker {voucher} {email} {ip} {--service=} {--start-at=} {--snapshot-first} {--hold-ms=0}';

    protected $description = 'Pekerja uji beban voucher (internal)';

    protected $hidden = true;

    public function handle(): int
    {
        if (app()->isProduction()) {
            $this->line(json_encode(['ok' => false, 'kind' => 'refused', 'message' => 'production']));

            return self::FAILURE;
        }

        $service = VipService::findOrFail((int) $this->option('service'));
        $hold = (int) $this->option('hold-ms');

        if ($hold > 0) {
            VoucherService::$testHook = fn () => usleep($hold * 1000);
        }

        // Barrier: semua pekerja menunggu waktu mulai yang sama (setelah Laravel selesai boot).
        $start = (float) $this->option('start-at');
        while ($start > 0 && microtime(true) < $start) {
            usleep(500);
        }

        try {
            DB::transaction(function () use ($service) {
                $t = VipTransaction::create([
                    'reference' => 'RACE-' . strtoupper(Str::random(12)), 'vip_service_id' => $service->id, 'provider' => 'digiflazz', 'kind' => 'game',
                    'service_code' => $service->code, 'service_name' => $service->name, 'target' => '1', 'quantity' => 1,
                    'cost_price' => (int) $service->price_basic, 'sell_price' => (int) $service->sell_price, 'status' => 'unpaid', 'payment_status' => 'unpaid',
                ]);

                // Pembacaan snapshot membaca tabel lain (konsisten, non-locking) SEBELUM voucher dikunci:
                // di REPEATABLE READ itu mengunci "snapshot" lebih awal. Ditiru di sini.
                if ($this->option('snapshot-first')) {
                    DB::table('vip_services')->where('id', $service->id)->value('id');
                    DB::table('voucher_redemptions')->count();
                }

                app(VoucherService::class)->redeem([
                    'code' => (string) $this->argument('voucher'), 'email' => (string) $this->argument('email'), 'ip' => (string) $this->argument('ip'),
                ], $t);
            });

            $this->line(json_encode(['ok' => true]));
        } catch (VoucherException $e) {
            $this->line(json_encode(['ok' => false, 'kind' => 'voucher', 'message' => $e->getMessage()]));
        } catch (Throwable $e) {
            $this->line(json_encode(['ok' => false, 'kind' => 'error', 'message' => mb_substr(class_basename($e) . ': ' . $e->getMessage(), 0, 160)]));
        }

        return self::SUCCESS;
    }
}
