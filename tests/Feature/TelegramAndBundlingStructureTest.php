<?php

namespace Tests\Feature;

use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\Digiflazz\CatalogClassifier;
use App\Services\Digiflazz\CustomerNoFormatter;
use App\Services\Digiflazz\DigiflazzCatalogSync;
use App\Support\CatalogGroups;
use App\Support\DataTujuanField;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class TelegramAndBundlingStructureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['vipayment.enabled' => false, 'vipayment.not_sellable' => []]);
    }

    public function test_storefront_has_exact_six_filters_with_pln_dan_hiburan_label(): void
    {
        $filters = CatalogGroups::filters();

        $this->assertSame([
            'semua'          => 'Semua',
            'game'           => 'Game',
            'e-wallet'       => 'E-Wallet',
            'internet-pulsa' => 'Internet & Pulsa',
            'telpon-sms'     => 'Telpon & SMS',
            'pln-streaming'  => 'PLN & Hiburan',
        ], $filters);
    }

    public function test_telegram_maps_to_pln_hiburan_and_splits_stars_and_premium_groups(): void
    {
        $telegram = ServiceCategory::create([
            'kind'       => VipService::KIND_PREPAID,
            'name'       => 'Telegram',
            'label'      => 'Telegram',
            'slug'       => 'telegram',
            'input_type' => 'telegram_username',
            'is_active'  => true,
            'sort_order' => 1,
        ]);

        VipService::create([
            'kind'                => VipService::KIND_PREPAID,
            'provider'            => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $telegram->id,
            'code'                => 'tg_stars_50',
            'category'            => 'Telegram',
            'provider_category'   => 'Media Sosial',
            'name'                => 'Telegram 50 Telegram Stars',
            'price_basic'         => 14410,
            'margin_type'         => 'flat',
            'margin_value'        => 390,
            'sell_price'          => 14800,
            'status'              => 'available',
            'is_active'           => true,
        ]);

        VipService::create([
            'kind'                => VipService::KIND_PREPAID,
            'provider'            => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $telegram->id,
            'code'                => 'tg_prem_3m',
            'category'            => 'Telegram',
            'provider_category'   => 'Media Sosial',
            'name'                => 'Telegram 3 Bulan Premium',
            'price_basic'         => 227800,
            'margin_type'         => 'flat',
            'margin_value'        => 4200,
            'sell_price'          => 232000,
            'status'              => 'available',
            'is_active'           => true,
        ]);

        // Filter mapping
        $assigned = app(CatalogGroups::class)->assign(collect([$telegram]));
        $this->assertSame(['pln-streaming'], $assigned[$telegram->id]);

        // Admin classifier consistency
        $classifier = new CatalogClassifier();
        $this->assertSame(CatalogClassifier::PLN_HIBURAN, $classifier->filterKeyFor(VipService::KIND_PREPAID, 'Telegram', ['Media Sosial']));

        // Storefront product page at /produk/telegram renders both groups & @username field
        $resp = $this->get('/produk/telegram')->assertOk();
        $resp->assertSee('Telegram Stars');
        $resp->assertSee('Telegram Premium');
        $resp->assertSee('Username Telegram');
        $resp->assertSee('@username');
    }

    public function test_telegram_username_validation_and_formatter(): void
    {
        $rules = DataTujuanField::rules('telegram_username');

        $this->assertTrue(Validator::make(['target' => '@aligo_user1'], $rules)->passes());
        $this->assertFalse(Validator::make(['target' => 'aligo_user1'], $rules)->fails() === false); // wajib awalan @
        $this->assertFalse(Validator::make(['target' => '@ab'], $rules)->passes()); // terlalu pendek (<5)
        $this->assertFalse(Validator::make(['target' => '@user name'], $rules)->passes()); // spasi ditolak

        $cat = ServiceCategory::create([
            'kind' => VipService::KIND_PREPAID, 'name' => 'Telegram', 'label' => 'Telegram',
            'slug' => 'telegram', 'input_type' => 'telegram_username', 'is_active' => true, 'sort_order' => 1,
        ]);
        $svc = VipService::create([
            'kind' => VipService::KIND_PREPAID, 'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $cat->id, 'code' => 'tg_50', 'category' => 'Telegram',
            'provider_category' => 'Media Sosial', 'name' => 'Telegram 50 Telegram Stars',
            'price_basic' => 14410, 'margin_type' => 'flat', 'margin_value' => 390, 'sell_price' => 14800,
            'status' => 'available', 'is_active' => true,
        ]);
        $tx = new VipTransaction(['kind' => VipService::KIND_PREPAID, 'target' => '  @aligo_user1  ']);
        $tx->setRelation('service', $svc);
        $svc->setRelation('serviceCategory', $cat);

        $this->assertSame('@aligo_user1', CustomerNoFormatter::format($tx));
    }

    public function test_bundling_free_fire_routes_to_tri_and_axis_with_operator_phone_validation(): void
    {
        $tri = ServiceCategory::create([
            'kind' => VipService::KIND_PREPAID, 'name' => 'TRI', 'label' => 'TRI',
            'slug' => 'tri', 'input_type' => 'phone', 'is_active' => true, 'sort_order' => 1,
        ]);
        $axis = ServiceCategory::create([
            'kind' => VipService::KIND_PREPAID, 'name' => 'AXIS', 'label' => 'AXIS',
            'slug' => 'axis', 'input_type' => 'phone', 'is_active' => true, 'sort_order' => 2,
        ]);

        $triBundling = VipService::create([
            'kind' => VipService::KIND_PREPAID, 'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $tri->id, 'code' => 'ff_tri_1', 'category' => 'TRI',
            'provider_category' => 'Bundling', 'name' => 'Free Fire 5 Diamonds dan Tri Data 100MB 30 Hari',
            'price_basic' => 1705, 'margin_type' => 'flat', 'margin_value' => 105, 'sell_price' => 1810,
            'status' => 'available', 'is_active' => true,
        ]);
        $axisBundling = VipService::create([
            'kind' => VipService::KIND_PREPAID, 'provider' => VipService::PROVIDER_DIGIFLAZZ,
            'service_category_id' => $axis->id, 'code' => 'ff_axis_1', 'category' => 'AXIS',
            'provider_category' => 'Bundling', 'name' => 'Free Fire 5 Diamonds dan Axis Data 500 MB 30 Hari',
            'price_basic' => 4495, 'margin_type' => 'flat', 'margin_value' => 105, 'sell_price' => 4600,
            'status' => 'available', 'is_active' => true,
        ]);

        // Filter mapping -> Internet & Pulsa (bukan Game)
        $assigned = app(CatalogGroups::class)->assign(collect([$tri, $axis]));
        $this->assertSame(['internet-pulsa'], $assigned[$tri->id]);
        $this->assertSame(['internet-pulsa'], $assigned[$axis->id]);

        // Admin classifier consistency
        $classifier = new CatalogClassifier();
        $this->assertSame(CatalogClassifier::INTERNET_PULSA, $classifier->filterKeyFor(VipService::KIND_PREPAID, 'TRI', ['Bundling']));

        // Storefront pages render "Bundling Free Fire" group
        $this->get('/produk/tri')->assertOk()->assertSee('Bundling Free Fire');
        $this->get('/produk/axis')->assertOk()->assertSee('Bundling Free Fire');

        // Operator prefix validation: Tri accepts 0896..., rejects 0812... & 0838...
        $triRule = DataTujuanField::operatorPhoneRule($triBundling);
        $this->assertNotNull($triRule);
        $this->assertTrue(Validator::make(['target' => '089612345678'], ['target' => ['required', $triRule]])->passes());
        $this->assertFalse(Validator::make(['target' => '081212345678'], ['target' => ['required', $triRule]])->passes());
        $this->assertFalse(Validator::make(['target' => '083812345678'], ['target' => ['required', $triRule]])->passes());

        // Operator prefix validation: Axis accepts 0838..., rejects 0896... & 0812...
        $axisRule = DataTujuanField::operatorPhoneRule($axisBundling);
        $this->assertNotNull($axisRule);
        $this->assertTrue(Validator::make(['target' => '083812345678'], ['target' => ['required', $axisRule]])->passes());
        $this->assertFalse(Validator::make(['target' => '089612345678'], ['target' => ['required', $axisRule]])->passes());
        $this->assertFalse(Validator::make(['target' => '081212345678'], ['target' => ['required', $axisRule]])->passes());
    }

    public function test_digiflazz_sync_maps_bundling_tri_and_axis_to_existing_operator_categories(): void
    {
        $sync = app(DigiflazzCatalogSync::class);
        $ref = new \ReflectionMethod($sync, 'map');
        $ref->setAccessible(true);

        $triMapped = $ref->invoke($sync, [
            'buyer_sku_code' => 'FFTRD8',
            'product_name' => 'Free Fire 5 Diamonds dan Tri Data 100MB 30 Hari',
            'category' => 'Bundling',
            'brand' => 'Bundling',
            'type' => 'Tri dan Free Fire',
            'seller_name' => 'Di***',
            'desc' => 'Masukkan nomor HP Tri',
            'price' => 1705,
            'stock' => 0,
            'unlimited_stock' => true,
            'multi' => true,
            'buyer_product_status' => true,
            'seller_product_status' => true,
            'start_cut_off' => '23:30',
            'end_cut_off' => '00:15',
        ]);

        $axisMapped = $ref->invoke($sync, [
            'buyer_sku_code' => 'FFXDF500',
            'product_name' => 'Free Fire 5 Diamonds dan Axis Data 500 MB 30 Hari',
            'category' => 'Bundling',
            'brand' => 'Bundling',
            'type' => 'Axis dan Free Fire',
            'seller_name' => 'Di***',
            'desc' => 'Masukkan nomor HP Axis',
            'price' => 4495,
            'stock' => 0,
            'unlimited_stock' => true,
            'multi' => true,
            'buyer_product_status' => true,
            'seller_product_status' => true,
            'start_cut_off' => '23:30',
            'end_cut_off' => '00:15',
        ]);

        $this->assertSame('TRI', $triMapped['category']);
        $this->assertSame('AXIS', $axisMapped['category']);
        $this->assertSame('Bundling', $triMapped['provider_category']);
        $this->assertSame('Bundling', $axisMapped['provider_category']);
    }
}
