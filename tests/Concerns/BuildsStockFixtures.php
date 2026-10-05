<?php

namespace Tests\Concerns;

use App\Models\VipService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

/**
 * Fixture untuk fitur stok VIP Reseller (StockSync + OrderService::assertStock).
 *
 * Dipakai bersama BuildsPaymentFixtures: kolom stok ditambahkan ke tabel
 * vip_services milik fixture itu, dan tabel service_categories dibuat minimal
 * karena antrean StockSync menyaring lewat whereHas('serviceCategory').
 */
trait BuildsStockFixtures
{
    /** @var array<int, string> Kode layanan yang ditanyakan ke endpoint service-stock, berurutan. */
    protected array $stockRequests = [];

    protected function addStockSchema(): void
    {
        Schema::table('vip_services', function (Blueprint $table) {
            $table->integer('stock')->nullable();
            $table->boolean('stock_supported')->nullable();
            $table->timestamp('stock_checked_at')->nullable();
        });

        Schema::create('service_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    /** @param array<string, mixed> $attributes */
    protected function stockService(string $code, array $attributes = []): VipService
    {
        return VipService::forceCreate(array_merge([
            'kind'        => VipService::KIND_GAME,
            'code'        => $code,
            'name'        => "Layanan {$code}",
            'price_basic' => 10000,
            'status'      => 'available',
            'is_active'   => true,
        ], $attributes));
    }

    /**
     * Palsukan endpoint service-stock. $answers: kode => ['stock' => int] |
     * 'reject' | 'unsupported' | 'down'. Kode yang tidak terdaftar memakai $default.
     *
     * @param array<string, array<string, mixed>|string> $answers
     * @param array<string, mixed>|string                $default
     */
    protected function fakeStock(array $answers = [], string|array $default = ['stock' => 5]): void
    {
        $this->stockRequests = [];

        Http::fake(function (Request $request) use ($answers, $default) {
            if (($request['type'] ?? null) !== 'service-stock') {
                return Http::response(['result' => false, 'message' => 'tidak dipalsukan'], 200);
            }

            $code = (string) $request['service'];
            $this->stockRequests[] = $code;
            $answer = $answers[$code] ?? $default;

            if ($answer === 'down') {
                throw new ConnectionException('cURL error 28: Operation timed out');
            }

            if ($answer === 'unsupported') {
                // Kalimat nyata dari provider untuk layanan yang tidak punya cek stok.
                return Http::response(['result' => false, 'message' => 'Layanan tidak support untuk cek stock.'], 200);
            }

            if ($answer === 'reject') {
                return Http::response(['result' => false, 'message' => 'Layanan tidak memiliki stok'], 200);
            }

            return Http::response(['result' => true, 'data' => $answer], 200);
        });
    }
}
