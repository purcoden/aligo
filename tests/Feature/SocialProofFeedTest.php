<?php

namespace Tests\Feature;

use App\Models\VipTransaction;
use App\Support\SocialProofFeed;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\BuildsDashboardFixtures;
use Tests\TestCase;

/**
 * Notifikasi pembelian beranda: hanya transaksi sukses nyata, produk aktif, nama depan unik, tanpa data pribadi,
 * dan kosong (disembunyikan) bila tidak ada yang valid.
 */
class SocialProofFeedTest extends TestCase
{
    use BuildsDashboardFixtures;

    private int $serviceId;

    protected function setUp(): void
    {
        parent::setUp();
        config(['digiflazz.fulfillment_enabled' => true]);
        $this->buildDashboardSchema();
        Cache::flush();
        $this->dashCategory(1, $this->dashFilter('game', 'GAME', 1), ['label' => 'Mobile Legends', 'name' => 'Mobile Legends']);
        // buildPaymentSchema() sudah menanam satu layanan bawaan tanpa kategori; hapus agar hanya layanan uji yang ada.
        \App\Models\VipService::query()->delete();
        $this->serviceId = $this->dashService(1, ['name' => '86 Diamonds'])->id;
    }

    private function trx(string $ref, ?string $name, array $attrs = []): VipTransaction
    {
        return $this->dashTrx($this->dashCustomer('u' . $ref), $ref, array_merge([
            'customer_name' => $name, 'status' => VipTransaction::STATUS_SUCCESS, 'vip_service_id' => $this->serviceId,
            'paid_at' => now()->subMinutes(5),
        ], $attrs));
    }

    private function feed(): array
    {
        Cache::flush();

        return (new SocialProofFeed())->items();
    }

    public function test_empty_when_there_are_no_valid_transactions(): void
    {
        $this->assertSame([], $this->feed());
        $this->trx('A1', 'Rizky', ['status' => VipTransaction::STATUS_PENDING]);
        $this->trx('A2', 'Budi', ['status' => VipTransaction::STATUS_ERROR]);
        $this->assertSame([], $this->feed());
    }

    public function test_uses_real_transaction_with_catalog_names_and_real_time(): void
    {
        $this->trx('B1', 'Rizky Pratama');
        $items = $this->feed();

        $this->assertCount(1, $items);
        $this->assertSame('Rizky', $items[0]['name']);
        $this->assertSame('Mobile Legends', $items[0]['product']);
        $this->assertSame('86 Diamonds', $items[0]['item']);
        $this->assertEqualsWithDelta(now()->subMinutes(5)->timestamp, strtotime($items[0]['at']), 5);
    }

    public function test_inactive_service_or_category_and_old_transactions_are_excluded(): void
    {
        $this->trx('C1', 'Andi');
        $this->assertCount(1, $this->feed());

        \App\Models\VipService::query()->update(['is_active' => false]);
        $this->assertSame([], $this->feed());
        \App\Models\VipService::query()->update(['is_active' => true]);

        \App\Models\ServiceCategory::query()->update(['is_active' => false]);
        $this->assertSame([], $this->feed());
        \App\Models\ServiceCategory::query()->update(['is_active' => true]);

        \App\Models\VipService::query()->update(['status' => 'empty']);
        $this->assertSame([], $this->feed());
        \App\Models\VipService::query()->update(['status' => 'available']);

        VipTransaction::query()->update(['paid_at' => now()->subDays(10), 'created_at' => now()->subDays(10)]);
        $this->assertSame([], $this->feed());
    }

    public function test_names_are_first_name_only_unique_and_private(): void
    {
        $this->trx('D1', 'Siti Aminah Rahma');
        $this->trx('D2', 'SITI nurhaliza');            // nama depan sama -> hanya satu
        $this->trx('D3', 'budi.santoso@mail.test');    // email -> ditolak
        $this->trx('D4', '081234567890');              // nomor -> ditolak
        $this->trx('D5', 'Pelanggan');                 // placeholder -> ditolak
        $this->trx('D6', null);
        $this->trx('D7', 'Rio');

        $names = array_column($this->feed(), 'name');
        sort($names);

        $this->assertSame(['Rio', 'Siti'], $names);
        $json = json_encode($this->feed());
        foreach (['Aminah', 'Rahma', 'nurhaliza', '@', '0812', 'reference', 'D1'] as $leak) {
            $this->assertStringNotContainsString($leak, $json, $leak);
        }
    }

    public function test_homepage_embeds_only_real_entries_and_hides_widget_when_empty(): void
    {
        $this->get('/')->assertOk()->assertDontSee('data-role="social-proof"', false);

        $this->trx('E1', 'Dewi Lestari');
        $items = $this->feed();
        $this->assertCount(1, $items);
        $this->assertSame('Dewi', $items[0]['name']);

        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringNotContainsString('Lestari', $html);
    }

    public function test_frontend_has_no_dummy_pools_or_fake_wording(): void
    {
        $js = (string) file_get_contents(public_path('assets/js/social-proof.js'));
        foreach (['NAMES', 'TIMES', 'lagi lihat', "'Rizky'", "'Putri'", 'beberapa menit lalu'] as $dummy) {
            $this->assertStringNotContainsString($dummy, $js, $dummy);
        }
        $this->assertStringContainsString('baru order ', $js);
        $this->assertStringNotContainsString('baru membeli', $js);
        $this->assertStringContainsString('toLowerCase', $js);
        $this->assertStringContainsString('toUpperCase', $js);
    }

    public function test_notification_is_hidden_on_desktop_in_source_and_production_bundle(): void
    {
        $source = (string) file_get_contents(public_path('assets/css/storefront.css'));
        $this->assertMatchesRegularExpression('/@media \(min-width:\s*768px\)\s*\{\s*\.ag-scope \.ag-proof\s*\{\s*display:\s*none\s*!important;/', $source);

        $bundle = (string) file_get_contents(public_path('assets/dist/storefront.min.css'));
        $this->assertMatchesRegularExpression('/@media ?\((?:min-width: ?768px|width>=768px)\)\{\.ag-scope \.ag-proof\{display:none!important\}\}/', $bundle);

        $js = (string) file_get_contents(public_path('assets/js/social-proof.js'));
        $this->assertStringContainsString('(max-width: 767px)', $js);
        $this->assertStringContainsString("addEventListener('change'", $js);
    }

    public function test_homepage_does_not_fail_when_the_feed_query_breaks(): void
    {
        \Illuminate\Support\Facades\Schema::drop('vip_transactions');
        Cache::flush();
        $this->assertSame([], (new SocialProofFeed())->items());
    }
}
