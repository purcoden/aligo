<?php

namespace Tests\Feature;

use App\Http\Controllers\Store\StorefrontController;
use App\Models\ServiceCategory;
use App\Models\VipService;
use Illuminate\Database\Eloquent\Collection;
use Tests\TestCase;

/**
 * purchasePayload() harus mengirim label/placeholder/helper/zone yang sesuai
 * JENIS TARGET produk (input_type) — end to end, tanpa database.
 */
class PurchasePayloadDataTujuanTest extends TestCase
{
    private function payload(ServiceCategory $category, VipService ...$services): array
    {
        $coll   = new Collection($services);
        $lookup = $coll->first()?->nicknameLookup();
        $method = new \ReflectionMethod(StorefrontController::class, 'accountFieldsPayload');
        $method->setAccessible(true);

        return $method->invoke(app(StorefrontController::class), $category, $coll, $lookup);
    }

    private function category(array $attrs): ServiceCategory
    {
        $c = new ServiceCategory(array_merge(['kind' => 'game', 'label' => 'Test', 'slug' => 'test-cat'], $attrs));
        $c->id = $attrs['id'] ?? 900001;

        return $c;
    }

    private function service(int $categoryId, array $attrs = []): VipService
    {
        $s = new VipService(array_merge([
            'kind' => 'game', 'code' => 'X1', 'category' => 'Test', 'name' => '100 Diamonds',
            'price_basic' => 1000, 'sell_price' => 1100, 'status' => 'available', 'is_active' => true,
            'margin_type' => 'flat', 'margin_value' => 0,
        ], $attrs));
        $s->service_category_id = $categoryId;

        return $s;
    }

    public function test_game_id_server_with_server_options_emits_a_readable_dropdown(): void
    {
        $cat = $this->category([
            'id' => 900010, 'kind' => 'game', 'label' => 'Genshin Impact',
            'input_type' => 'game_id_server',
            'server_options' => "America\nAsia\nEurope\nTW,HK,MO|TW_HK_MO",
        ]);

        $p = $this->payload($cat, $this->service(900010));

        $this->assertSame('User ID', $p['idLabel']);
        $this->assertSame('Server / Region', $p['zoneLabel']);
        $this->assertFalse($p['zoneNumeric']);
        $this->assertNull($p['zoneMinLength'], 'Server berupa dropdown/teks tidak boleh punya gate panjang digit.');
        $this->assertCount(4, $p['zoneOptions']);
        $this->assertSame(['label' => 'America', 'value' => 'America'], $p['zoneOptions'][0]);
        $this->assertSame(['label' => 'TW,HK,MO', 'value' => 'TW_HK_MO'], $p['zoneOptions'][3]);
    }

    public function test_game_id_zone_uses_a_free_numeric_field_not_a_dropdown(): void
    {
        $cat = $this->category(['id' => 900011, 'label' => 'Mobile Legends', 'input_type' => 'game_id_zone']);

        $p = $this->payload($cat, $this->service(900011));

        $this->assertSame('Zone ID', $p['zoneLabel']);
        $this->assertTrue($p['zoneNumeric']);
        // Ambang auto-check Zone khusus preset ini (lihat config/vipayment.php
        // 'game_id_zone') — bukti bug "19257" ter-cek sebagai "192" tertutup.
        $this->assertSame(4, $p['zoneMinLength']);
        $this->assertSame([], $p['zoneOptions']);
    }

    public function test_prepaid_pln_shows_customer_id_guidance_not_game_wording(): void
    {
        $cat = $this->category(['id' => 900012, 'kind' => 'prepaid', 'label' => 'PLN', 'input_type' => 'pln']);

        $p = $this->payload($cat, $this->service(900012, ['kind' => 'prepaid']));

        $this->assertSame('Nomor Meter / ID Pelanggan', $p['idLabel']);
        $this->assertStringContainsString('meteran', strtolower($p['idTooltip']));
        $this->assertSame([], $p['zoneOptions']);
        $this->assertNull($p['zoneLabel']);
        $this->assertFalse($p['noTarget']);
    }

    public function test_voucher_hides_the_target_field(): void
    {
        $cat = $this->category(['id' => 900013, 'kind' => 'game', 'label' => 'Steam Wallet', 'input_type' => 'voucher_no_target']);

        $p = $this->payload($cat, $this->service(900013));

        $this->assertTrue($p['noTarget']);
        $this->assertNull($p['zoneLabel']);
    }

    public function test_social_content_asks_for_a_post_link(): void
    {
        $cat = $this->category(['id' => 900014, 'kind' => 'social', 'label' => 'TikTok Likes', 'input_type' => 'social_content']);

        $p = $this->payload($cat, $this->service(900014, ['kind' => 'social']));

        $this->assertStringContainsString('Link', $p['idLabel']);
        $this->assertStringContainsString('bukan username', strtolower($p['idTooltip']));
    }

    public function test_game_id_server_text_is_a_free_text_server_never_a_dropdown(): void
    {
        // Server list VIP terlalu besar/tumbuh (Age of Empires, Dynasty Heroes) ->
        // teks bebas, dikirim verbatim. Tetap wajib diisi.
        $cat = $this->category([
            'id' => 900016, 'kind' => 'game', 'label' => 'Age of Empires Mobile',
            'input_type' => 'game_id_server_text', 'server_options' => "Ignored\nList",
        ]);

        $p = $this->payload($cat, $this->service(900016));

        $this->assertSame('Server', $p['zoneLabel']);
        $this->assertSame([], $p['zoneOptions']);
        $this->assertFalse($p['zoneNumeric']);
        $this->assertNull($p['zoneMinLength']);
    }

    public function test_customer_id_asks_for_a_card_number_not_a_phone_or_game_id(): void
    {
        $cat = $this->category(['id' => 900017, 'kind' => 'prepaid', 'label' => 'K-Vision', 'input_type' => 'customer_id']);

        $p = $this->payload($cat, $this->service(900017, ['kind' => 'prepaid']));

        $this->assertSame('Nomor Pelanggan / Nomor Kartu', $p['idLabel']);
        $this->assertNull($p['zoneLabel']);
        $blob = strtolower($p['idLabel'] . ' ' . $p['idPlaceholder'] . ' ' . $p['idTooltip']);
        $this->assertStringNotContainsString('08xx', $blob);
        $this->assertStringNotContainsString('user id', $blob);
    }

    public function test_review_category_gets_neutral_generic_never_game_wording(): void
    {
        $cat = $this->category(['id' => 900015, 'kind' => 'game', 'label' => 'Layanan Belum Terverifikasi', 'input_type' => null]);

        $p = $this->payload($cat, $this->service(900015, ['note' => 'Akun dikirim via Riwayat Pesanan']));

        $this->assertSame('Data Tujuan', $p['accountHeading']);
        $this->assertSame('Data Tujuan', $p['idLabel']);
        $blob = strtolower($p['accountHeading'] . ' ' . $p['idLabel'] . ' ' . $p['idPlaceholder'] . ' ' . $p['idTooltip']);
        $this->assertStringNotContainsString('akun game', $blob);
        $this->assertStringNotContainsString('user id', $blob);
    }

    /**
     * Netflix Premium (id 106 di database/data/data_tujuan_category_mappings.php):
     * Data Tujuan = Nama Device, field kedua = dropdown Tipe Device dari
     * service_categories.server_options — end-to-end lewat purchasePayload(),
     * sama seperti game_id_server, TANPA menyentuh kode khusus Netflix.
     */
    public function test_device_type_asks_for_device_name_and_a_device_type_dropdown(): void
    {
        $cat = $this->category([
            'id' => 900018, 'kind' => 'game', 'label' => 'Netflix Premium',
            'input_type' => 'device_type',
            'server_options' => "Android\niPhone\niPad\nTV\nLaptop/PC",
        ]);

        $p = $this->payload($cat, $this->service(900018));

        $this->assertSame('Nama Device', $p['idLabel']);
        $this->assertSame('Tipe Device', $p['zoneLabel']);
        $this->assertFalse($p['zoneNumeric']);
        $this->assertNull($p['zoneMinLength']);
        $this->assertCount(5, $p['zoneOptions']);
        $this->assertSame(
            ['Android', 'iPhone', 'iPad', 'TV', 'Laptop/PC'],
            array_column($p['zoneOptions'], 'value'),
        );
        $blob = strtolower($p['accountHeading'] . ' ' . $p['idLabel'] . ' ' . $p['idPlaceholder'] . ' ' . $p['idTooltip']);
        $this->assertStringNotContainsString('user id', $blob);
        $this->assertStringNotContainsString('akun game', $blob);
    }
}
