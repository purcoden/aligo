<?php

namespace App\Console\Commands;

use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\Digiflazz\DigiflazzFulfillmentService;
use App\Services\Payment\OrderAttention;
use App\Support\Heartbeat;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Rekonsiliasi fulfillment Digiflazz.
 *  - paid : pesanan LUNAS yang belum pernah/berhasil dikirim -> fulfill() (aman: ref_id sama, kunci, klaim DB)
 *  - status: pesanan yang sudah diterima tapi belum final, atau pengiriman ambigu -> cek status
 *            dengan ref_id YANG SAMA (tidak pernah membuat ref_id baru).
 * Tidak berjalan bila fulfillment dinonaktifkan. Tidak pernah menyentuh provider lain.
 */
class DigiflazzReconcileCommand extends Command
{
    protected $signature = 'digiflazz:reconcile {--only=paid,status : paid, status, atau keduanya} {--limit=50}';

    protected $description = 'Rekonsiliasi pesanan Digiflazz (kirim pesanan lunas yang tertahan & cek status dengan ref_id yang sama)';

    public function handle(DigiflazzFulfillmentService $svc): int
    {
        if (!config('digiflazz.fulfillment_enabled')) {
            $this->warn('Fulfillment Digiflazz dinonaktifkan (DIGIFLAZZ_FULFILLMENT_ENABLED=false). Tidak ada yang diproses.');

            return self::SUCCESS;
        }

        $only = array_map('trim', explode(',', (string) $this->option('only')));
        $limit = max(1, (int) $this->option('limit'));
        $sent = $checked = $failed = 0;

        if (in_array('paid', $only, true)) {
            $cutoff = Carbon::now()->subMinutes(2);

            VipTransaction::query()
                ->where('provider', VipService::PROVIDER_DIGIFLAZZ)
                ->whereIn('payment_status', [VipTransaction::PAY_PAID, VipTransaction::PAY_MANUAL])
                ->whereNull('trx_id')
                ->whereIn('status', [VipTransaction::STATUS_PENDING, VipTransaction::STATUS_UNPAID, VipTransaction::STATUS_CANCELED])
                ->where('created_at', '<=', $cutoff)
                ->orderBy('id')->limit($limit)->get()
                ->each(function (VipTransaction $t) use ($svc, &$sent, &$failed) {
                    $state = $t->dispatch_state;

                    // Pembayaran terlambat setelah voucher dilepas: tahan auto-fulfillment
                    // sampai admin meninjau (mencegah pemakaian ganda kuota voucher).
                    if ($t->attention_reason === OrderAttention::LATE_PAYMENT_VOUCHER_RELEASED
                        || data_get($t->meta, 'late_payment_voucher_released') !== null) {
                        return;
                    }

                    // rejected = ditolak permanen: hanya operator yang boleh mencoba ulang.
                    // price_hold = ditahan karena kenaikan harga seller (< Rp50): menunggu keputusan admin.
                    if ($state === VipTransaction::DISPATCH_REJECTED
                        || $state === VipTransaction::DISPATCH_PRICE_HOLD
                        || $t->isAwaitingPriceDecision()) {
                        return;
                    }

                    // Saldo kurang ditangani secara khusus oleh `digiflazz:recover-balance`
                    // (dilengkapi cek saldo live, batas retry, re-validasi harga/margin & locking).
                    if ($state === VipTransaction::DISPATCH_BALANCE
                        || $t->recovery_status === VipTransaction::RECOVERY_WAITING_BALANCE) {
                        return;
                    }

                    try {
                        $svc->fulfill($t);
                        $sent++;
                    } catch (Throwable $e) {
                        $failed++;
                        $this->warn("{$t->reference}: " . $e->getMessage());
                    }
                });
        }

        if (in_array('status', $only, true)) {
            VipTransaction::query()
                ->where('provider', VipService::PROVIDER_DIGIFLAZZ)
                ->whereNotNull('trx_id')
                ->whereIn('status', VipTransaction::OPEN_STATUSES)
                ->where('created_at', '>=', Carbon::now()->subDays(DigiflazzFulfillmentService::STATUS_CHECK_MAX_AGE_DAYS))
                ->where(fn ($q) => $q->whereNull('last_status_at')->orWhere('last_status_at', '<=', Carbon::now()->subMinutes(5)))
                ->orderBy('id')->limit($limit)->get()
                ->each(function (VipTransaction $t) use ($svc, &$checked, &$failed) {
                    try {
                        $svc->checkStatus($t);
                        $checked++;
                    } catch (Throwable $e) {
                        $failed++;
                        $this->warn("{$t->reference}: " . $e->getMessage());
                    }
                });
        }

        Heartbeat::beat(Heartbeat::DIGIFLAZZ_RECONCILE);
        $this->info("Selesai: dikirim={$sent}, dicek={$checked}, gagal={$failed}");

        return self::SUCCESS;
    }
}
