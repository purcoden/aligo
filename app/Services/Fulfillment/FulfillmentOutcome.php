<?php

namespace App\Services\Fulfillment;

use App\Models\CustomerFulfillmentResult;
use App\Models\VipTransaction;
use App\Services\Payment\OrderAttention;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Menulis hasil pesanan untuk pelanggan pada saat status menjadi `success`.
 *
 * Dipanggil dari KEDUA jalur yang menetapkan status final — respons order
 * (OrderService::applyOrderResponse) dan callback/polling
 * (TransactionUpdater::apply) — di dalam kunci baris transaksi yang sama.
 *
 *  - Ditulis SEKALI: baris yang sudah ada tidak pernah ditimpa.
 *  - Sumber note = note dari payload provider yang sedang diproses, BUKAN
 *    vip_transactions.note yang tersimpan (bisa membawa sisa pesan internal).
 *  - Kegagalan di sini tidak boleh membatalkan pembaruan status; dicatat
 *    tanpa nilai apa pun dari note.
 */
class FulfillmentOutcome
{
    public function __construct(
        private readonly FulfillmentMapping $mapping,
        private readonly CustomerFulfillmentExtractor $extractor,
    ) {}

    public function recordSuccess(VipTransaction $transaction, ?string $providerNote): ?CustomerFulfillmentResult
    {
        try {
            return DB::transaction(function () use ($transaction, $providerNote) {
                $existing = CustomerFulfillmentResult::where('vip_transaction_id', $transaction->getKey())->first();

                if ($existing !== null) {
                    return $existing;
                }

                $service   = $transaction->service;
                $decision  = $this->mapping->resolve($service);
                $extracted = $this->extractor->extract($decision, $providerNote);

                $row = CustomerFulfillmentResult::create([
                    'vip_transaction_id' => $transaction->getKey(),
                    'result_type'        => $decision->type->value,
                    'state'              => $extracted['state'],
                    'result_payload'     => $extracted['payload'],
                    'rule'               => $decision->rule,
                ]);

                if ($extracted['state'] === CustomerFulfillmentExtractor::STATE_UNPARSED) {
                    // Hanya id aturan dan kode layanan — tidak pernah isi note.
                    Log::warning("Hasil pesanan {$transaction->reference} tidak dikenali parser (aturan {$decision->rule}, tipe {$decision->type->value}).");

                    DB::afterCommit(fn () => $this->flagUnparsed($transaction, $decision));
                }

                // Proses komisi affiliate (idempoten, hanya bila paid & success).
                DB::afterCommit(function () use ($transaction): void {
                    try {
                        app(\App\Services\Affiliate\AffiliateService::class)->processCommissionForTransaction($transaction);
                    } catch (Throwable $e) {
                        Log::error("Gagal memproses komisi affiliate untuk {$transaction->reference}: " . class_basename($e));
                    }
                });

                return $row;
            });
        } catch (Throwable $e) {
            // Sengaja tanpa $e->getMessage(): pesan query bisa memuat nilai hasil.
            Log::error("Gagal menyimpan hasil pesanan {$transaction->reference}: " . class_basename($e));

            return null;
        }
    }

    /**
     * Klaim hak mengirim email hasil (sekali per transaksi). Transaksi tanpa
     * baris hasil (jalur error/lama) selalu boleh mengirim — pemanggilnya
     * sendiri hanya berjalan sekali pada transisi ke status final.
     */
    public function claimNotification(VipTransaction $transaction): bool
    {
        try {
            $row = CustomerFulfillmentResult::where('vip_transaction_id', $transaction->getKey())->first();

            if ($row === null) {
                return true;
            }

            return CustomerFulfillmentResult::whereKey($row->getKey())
                ->whereNull('notified_at')
                ->update(['notified_at' => now()]) === 1;
        } catch (Throwable $e) {
            // Email hasil adalah pelengkap status: gagal membaca catatan
            // idempotensi tidak boleh menggagalkan pembaruan status.
            Log::error("Gagal memeriksa status email hasil {$transaction->reference}: " . class_basename($e));

            return true;
        }
    }

    /**
     * Lepas klaim notifikasi bila transport email gagal melempar exception,
     * agar retry/reconcile berikutnya masih dapat mengirim email hasil.
     */
    public function releaseNotification(VipTransaction $transaction): void
    {
        try {
            CustomerFulfillmentResult::where('vip_transaction_id', $transaction->getKey())
                ->update(['notified_at' => null]);
        } catch (Throwable) {
            // Jangan menutupi exception transport asli.
        }
    }

    private function flagUnparsed(VipTransaction $transaction, MappingDecision $decision): void
    {
        try {
            app(OrderAttention::class)->flag(
                $transaction,
                OrderAttention::RESULT_UNRECOGNIZED,
                "Aturan {$decision->rule} ({$decision->type->value}), kode layanan {$transaction->service_code}."
            );
        } catch (Throwable $e) {
            Log::error("Gagal menandai hasil tak dikenali {$transaction->reference}: " . class_basename($e));
        }
    }
}
