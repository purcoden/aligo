<?php

namespace Tests\Concerns;

use App\Models\VipTransaction;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

/**
 * Skema & fixture minimal untuk menguji jalur uang (Tripay -> VIPayment).
 *
 * Tabel dibuat manual (bukan migrate): base schema 'vip_transactions' dst tidak
 * ada di migration repo — lihat catatan di PaymentUniqueCodeTest. Kolom yang
 * relevan saja, sama nama dengan skema nyata.
 *
 * Provider dipalsukan lewat Http::fake dengan penghitung, supaya test bisa
 * menegaskan BERAPA KALI order benar-benar dikirim ke VIP Reseller.
 */
trait BuildsPaymentFixtures
{
    /** Berapa kali endpoint ORDER provider dipanggil. */
    protected int $orderCalls = 0;

    /** Berapa kali endpoint STATUS provider dipanggil. */
    protected int $statusCalls = 0;

    /** @var array{0: string, 1: string, 2: ?array}|null Mode provider aktif (dibaca closure Http::fake). */
    protected ?array $providerMode = null;

    protected function buildPaymentSchema(): void
    {
        Mail::fake();

        config([
            'vipayment.api_id'   => 'test-id',
            'vipayment.api_key'  => 'test-key',
            'vipayment.base_url' => 'https://vip.test/api',
            'tripay.api_key'       => '',
            'tripay.private_key'   => '',
            'tripay.merchant_code' => '',
            'tripay.is_production' => false,
            'tripay.callback_ips'  => [],
        ]);

        Schema::create('vip_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 32)->unique();
            $table->string('trx_id', 64)->nullable();
            $table->string('checkout_key', 64)->nullable()->unique();
            $table->string('kind', 16)->default('game');
            $table->unsignedBigInteger('vip_service_id')->nullable();
            $table->unsignedBigInteger('flash_sale_item_id')->nullable();
            $table->string('service_code', 64)->nullable();
            $table->string('service_name')->nullable();
            $table->string('target')->nullable();
            $table->string('zone')->nullable();
            $table->text('additional_data')->nullable();
            $table->unsignedInteger('quantity')->default(1);
            $table->unsignedInteger('cost_price')->default(0);
            $table->unsignedInteger('sell_price')->default(0);
            $table->string('status', 20)->default('unpaid');
            $table->text('note')->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('last_status_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('channel', 10)->nullable();
            $table->string('customer_name')->nullable();
            $table->string('customer_email')->nullable();
            $table->string('customer_phone')->nullable();
            $table->string('payment_status', 30)->nullable();
            $table->string('refund_status', 24)->default('none');
            $table->string('refund_mode', 16)->nullable();
            $table->unsignedBigInteger('refund_amount')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->string('refund_method', 64)->nullable();
            $table->string('refund_reference', 120)->nullable();
            $table->unsignedBigInteger('refunded_by')->nullable();
            $table->string('refund_actor_name', 120)->nullable();
            $table->string('refund_reason', 500)->nullable();
            $table->softDeletes();
            $table->string('payment_gateway', 30)->nullable();
            $table->string('payment_reference', 64)->nullable();
            $table->unsignedInteger('payment_attempt')->default(0);
            $table->string('payment_method')->nullable();
            $table->unsignedInteger('payment_amount')->default(0);
            $table->unsignedSmallInteger('payment_unique_code')->nullable();
            $table->unsignedBigInteger('payment_unique_scope')->nullable();
            $table->string('payment_group', 20)->nullable();
            $table->string('payment_channel_code', 20)->nullable();
            $table->unsignedInteger('payment_fee')->default(0);
            $table->unsignedBigInteger('manual_transfer_account_id')->nullable();
            $table->string('payment_proof_path')->nullable();
            $table->timestamp('payment_proof_uploaded_at')->nullable();
            $table->string('transfer_sender_name')->nullable();
            $table->string('transfer_sender_bank')->nullable();
            $table->unsignedInteger('transfer_amount')->nullable();
            $table->date('transferred_at')->nullable();
            $table->text('transfer_note')->nullable();
            $table->unsignedBigInteger('payment_verified_by')->nullable();
            $table->timestamp('payment_verified_at')->nullable();
            $table->text('payment_reject_reason')->nullable();
            $table->timestamp('payment_expired_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        // Kolom/indeks pencocokan identitas berasal dari migration sungguhan.
        (include base_path('database/migrations/2026_10_16_000100_add_identity_matching_to_vip_transactions_table.php'))->up();

        Schema::create('vip_services', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 24)->default('digiflazz');
            $table->string('kind', 16)->default('game');
            $table->unsignedBigInteger('service_category_id')->nullable();
            $table->string('code', 64);
            $table->string('category')->nullable();
            $table->string('name')->nullable();
            $table->text('note')->nullable();
            $table->string('server')->nullable();
            $table->json('meta')->nullable();
            $table->string('input_type')->nullable();
            $table->string('nominal_group')->nullable();
            $table->unsignedInteger('price_basic')->default(0);
            $table->unsignedInteger('price_premium')->default(0);
            $table->unsignedInteger('price_special')->default(0);
            $table->unsignedInteger('sell_price')->default(0);
            $table->string('status', 16)->default('available');
            $table->boolean('is_active')->default(true);
            $table->string('margin_type', 10)->nullable();
            $table->decimal('margin_value', 8, 2)->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
        });

        Schema::create('customer_fulfillment_results', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('vip_transaction_id')->unique();
            $table->string('result_type', 16);
            $table->string('state', 16);
            $table->longText('result_payload')->nullable();
            $table->string('rule', 32)->nullable();
            $table->timestamp('notified_at')->nullable();
            $table->timestamps();
        });

        Schema::create('tripay_callbacks', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->nullable();
            $table->string('merchant_ref')->nullable();
            $table->string('event')->nullable();
            $table->string('status')->nullable();
            $table->string('method_code')->nullable();
            $table->unsignedBigInteger('total_amount')->nullable();
            $table->json('payload')->nullable();
            $table->string('ip')->nullable();
            $table->boolean('signature_valid')->default(false);
            $table->boolean('applied')->default(false);
            $table->text('note')->nullable();
            $table->timestamps();
        });

        Schema::create('vip_webhook_logs', function (Blueprint $table) {
            $table->id();
            $table->string('trx_id')->nullable();
            $table->string('status')->nullable();
            $table->json('payload')->nullable();
            $table->string('ip')->nullable();
            $table->boolean('signature_valid')->default(false);
            $table->boolean('matched')->default(false);
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamps();
        });

        DB::table('vip_services')->insert([
            'id' => 1, 'kind' => 'game', 'code' => 'ML1', 'category' => 'Mobile Legends', 'name' => '86 Diamonds',
            'price_basic' => 10000, 'sell_price' => 11000, 'status' => 'available', 'is_active' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Transaksi Tripay yang sudah LUNAS tetapi belum diteruskan ke provider. */
    protected function paidTransaction(array $overrides = []): VipTransaction
    {
        return VipTransaction::create(array_merge([
            'reference'         => 'ALG' . strtoupper(bin2hex(random_bytes(6))),
            'kind'              => 'game',
            'vip_service_id'    => 1,
            'service_code'      => 'ML1',
            'service_name'      => '86 Diamonds',
            'target'            => '12345678',
            'zone'              => '1234',
            'quantity'          => 1,
            'cost_price'        => 10000,
            'sell_price'        => 11000,
            'status'            => VipTransaction::STATUS_PENDING,
            'channel'           => VipTransaction::CHANNEL_WEB,
            'payment_status'    => VipTransaction::PAY_PAID,
            'payment_gateway'   => VipTransaction::GATEWAY_TRIPAY,
            'payment_reference' => 'PAYREF-' . strtoupper(bin2hex(random_bytes(4))),
            'payment_amount'    => 11000,
            'paid_at'           => now()->subMinutes(10),
            'meta'              => ['tripay_reference' => 'T-' . strtoupper(bin2hex(random_bytes(4)))],
        ], $overrides));
    }

    /**
     * Palsukan VIP Reseller (dan Tripay detail bila $tripayDetail diberikan).
     *
     * @param  string|callable $order  'accept' | 'timeout_after_accept' | 'reject' | 'balance' | 'http500' | 'no_trxid' | callable(Request): Response
     * @param  string          $status  status yang dilaporkan endpoint status provider
     */
    protected function fakeProvider(string $order = 'accept', string $status = 'success', ?array $tripayDetail = null): void
    {
        $this->orderCalls   = 0;
        $this->statusCalls  = 0;
        $registered         = $this->providerMode !== null;
        $this->providerMode = [$order, $status, $tripayDetail];

        // Http::fake menumpuk stub (yang pertama menang), jadi closure hanya
        // didaftarkan SEKALI dan membaca mode terbaru dari properti.
        if ($registered) {
            return;
        }

        Http::fake(function (Request $request) {
            [$order, $status, $tripayDetail] = $this->providerMode;
            $url = $request->url();

            if (str_contains($url, 'tripay.co.id')) {
                return Http::response(['success' => true, 'data' => $tripayDetail ?? []], 200);
            }

            $type = $request['type'] ?? null;

            if ($type === 'status') {
                $this->statusCalls++;

                if ($order === 'status_down') {
                    throw new ConnectionException('cURL error 7: Failed to connect');
                }

                return Http::response(['result' => true, 'data' => [[
                    'trxid' => $request['trxid'], 'status' => $status, 'note' => 'dari status API',
                ]]], 200);
            }

            if ($type === 'order') {
                $this->orderCalls++;

                return match ($order) {
                    'timeout_after_accept' => throw new ConnectionException('cURL error 28: Operation timed out'),
                    'http500'              => Http::response('boom', 500),
                    'reject'               => Http::response(['result' => false, 'message' => 'Data tujuan tidak valid'], 200),
                    'balance'              => Http::response(['result' => false, 'message' => 'Saldo anda tidak cukup'], 200),
                    'no_trxid'             => Http::response(['result' => true, 'data' => ['status' => 'waiting']], 200),
                    default                => Http::response(['result' => true, 'data' => [
                        'trxid' => 'TRX' . str_pad((string) $this->orderCalls, 5, '0', STR_PAD_LEFT), 'status' => 'waiting', 'price' => 10000,
                    ]], 200),
                };
            }

            return Http::response(['result' => true, 'data' => []], 200);
        });
    }
}
