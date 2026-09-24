<?php

namespace Tests\Feature;

use App\Models\VipService;
use App\Services\Vipayment\ServiceCatalogSync;
use App\Services\Vipayment\VipaymentClient;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Produk berstatus empty otomatis is_active = 0; produk yang kembali
 * available tidak pernah dinyalakan otomatis oleh sinkronisasi.
 */
class SyncDeactivatesEmptyProductsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('vip_services');
        Schema::create('vip_services', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 16);
            $table->string('code', 64);
            $table->string('status', 16)->default('available');
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('sell_price')->default(0);
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
        });
    }

    private function row(string $kind, string $code, string $status, bool $active): void
    {
        VipService::query()->insert([
            'kind' => $kind, 'code' => $code, 'status' => $status,
            'is_active' => $active, 'sell_price' => 12345, 'last_synced_at' => now(),
        ]);
    }

    private function sync(): ServiceCatalogSync
    {
        return new ServiceCatalogSync($this->createMock(VipaymentClient::class));
    }

    public function test_empty_active_products_are_deactivated_for_all_kinds(): void
    {
        foreach (['game', 'prepaid', 'social'] as $kind) {
            $this->row($kind, "{$kind}-empty", 'empty', true);
            $this->row($kind, "{$kind}-ok", 'available', true);

            $this->assertSame(1, $this->sync()->deactivateEmpty($kind));
        }

        $this->assertSame(3, VipService::where('is_active', false)->count());
        $this->assertSame(0, VipService::where('status', 'available')->where('is_active', false)->count());
    }

    public function test_available_again_or_admin_disabled_products_are_never_activated(): void
    {
        $this->row('game', 'back', 'available', false);   // habis lalu kembali, masih mati
        $this->row('game', 'manual', 'available', false); // dimatikan admin
        $this->row('game', 'empty-off', 'empty', false);

        $this->assertSame(0, $this->sync()->deactivateEmpty('game'));
        $this->assertSame(0, VipService::where('is_active', true)->count());
    }

    public function test_only_is_active_changes(): void
    {
        $this->row('game', 'x', 'empty', true);

        $this->sync()->deactivateEmpty('game');

        $x = VipService::where('code', 'x')->first();
        $this->assertFalse((bool) $x->is_active);
        $this->assertSame(12345, (int) $x->sell_price);
        $this->assertSame('empty', $x->status);
    }

    public function test_filtered_sync_only_touches_rows_synced_in_that_run(): void
    {
        $this->row('game', 'stale', 'empty', true);
        VipService::where('code', 'stale')->update(['last_synced_at' => Carbon::now()->subDay()]);
        $this->row('game', 'fresh', 'empty', true);

        $this->assertSame(1, $this->sync()->deactivateEmpty('game', Carbon::now()->subMinute()));
        $this->assertTrue((bool) VipService::where('code', 'stale')->value('is_active'));
    }
}
