<?php

namespace Tests\Concerns;

use App\Models\VipTransaction;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Fixture untuk tes Customer Fulfillment Result. Dipakai BERSAMA
 * BuildsPaymentFixtures (skema tabel + paidTransaction()).
 *
 * Kategori mengikuti config/fulfillment_results.php: 182 = PLN (TOKEN),
 * 99 = Steam (CODE), 32 = CapCut (ACCESS), 31 = Canva (LINK), 40 = Disney
 * (ASSISTED), 1 = Mobile Legends (STATUS_ONLY).
 */
trait BuildsFulfillmentFixtures
{
    /** @var array{0: string, 1: ?string, 2: string, 3: ?string}|null */
    protected ?array $notesMode = null;

    public const PLN_NOTE = '1234-5678-9012-3456-7890/BUDI CONTOH/R1/900VA/161,5kwh';
    public const PLN_TOKEN = '1234-5678-9012-3456-7890';

    protected function makeService(int $id, int $category, string $code, string $kind = 'game', array $meta = [], string $name = 'Produk Uji'): void
    {
        DB::table('vip_services')->insert([
            'id' => $id, 'kind' => $kind, 'service_category_id' => $category, 'code' => $code,
            'category' => 'Uji', 'name' => $name, 'meta' => json_encode($meta),
            'price_basic' => 10000, 'sell_price' => 11000, 'status' => 'available', 'is_active' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Transaksi web, LUNAS, belum diteruskan ke provider. */
    protected function orderFor(int $serviceId, string $code, string $name = 'Produk Uji', array $overrides = []): VipTransaction
    {
        return $this->paidTransaction(array_merge([
            'vip_service_id'  => $serviceId,
            'service_code'    => $code,
            'service_name'    => $name,
            'kind'            => 'game',
            'target'          => '12345678',
            'customer_name'   => 'Budi Santoso',
            'customer_email'  => 'budi@example.test',
            'customer_phone'  => '6281234567890',
        ], $overrides));
    }

    /** Transaksi yang sudah punya trx_id dan sedang berjalan di provider. */
    protected function openOrderFor(int $serviceId, string $code, array $overrides = []): VipTransaction
    {
        return $this->orderFor($serviceId, $code, 'Produk Uji', array_merge([
            'trx_id' => 'TRX-' . strtoupper(bin2hex(random_bytes(3))),
            'status' => VipTransaction::STATUS_WAITING,
        ], $overrides));
    }

    /**
     * Provider palsu yang membawa note. Endpoint order membalas $orderStatus
     * (+ $orderNote); endpoint status membalas $statusStatus (+ $statusNote).
     */
    protected function fakeProviderWithNotes(string $orderStatus = 'waiting', ?string $orderNote = null, string $statusStatus = 'success', ?string $statusNote = null): void
    {
        $this->orderCalls  = 0;
        $this->statusCalls = 0;

        $registered         = $this->notesMode !== null;
        $this->notesMode    = [$orderStatus, $orderNote, $statusStatus, $statusNote];

        // Http::fake menumpuk stub (yang pertama menang): closure didaftarkan
        // SEKALI dan membaca mode terbaru dari properti.
        if ($registered) {
            return;
        }

        Http::fake(function (Request $request) {
            [$orderStatus, $orderNote, $statusStatus, $statusNote] = $this->notesMode;
            $type = $request['type'] ?? null;

            if ($type === 'status') {
                $this->statusCalls++;

                return Http::response(['result' => true, 'data' => [array_filter([
                    'trxid'  => $request['trxid'],
                    'status' => $statusStatus,
                    'note'   => $statusNote,
                ], fn ($v) => $v !== null)]], 200);
            }

            if ($type === 'order') {
                $this->orderCalls++;

                return Http::response(['result' => true, 'data' => array_filter([
                    'trxid'   => 'TRX-ORDER-' . $this->orderCalls,
                    'status'  => $orderStatus,
                    'note'    => $orderNote,
                    'price'   => 10000,
                    'balance' => 987654,
                    'service' => 'INTERNAL-SERVICE-CODE',
                ], fn ($v) => $v !== null)], 200);
            }

            return Http::response(['result' => true, 'data' => []], 200);
        });
    }

    protected function signature(): string
    {
        return md5('test-id' . 'test-key');
    }
}
