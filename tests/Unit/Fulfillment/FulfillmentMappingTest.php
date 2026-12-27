<?php

namespace Tests\Unit\Fulfillment;

use App\Enums\FulfillmentResultType as T;
use App\Models\VipService;
use App\Services\Fulfillment\CustomerFulfillmentExtractor;
use App\Services\Fulfillment\FulfillmentMapping;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Mapping SKU/kategori -> jenis hasil (config/fulfillment_results.php).
 * Bukti produksi: PLN=TOKEN, Canva=LINK, CapCut=ACCESS, Netflix Sharing=ASSISTED,
 * Mobile Legends/Telkomsel=STATUS_ONLY.
 */
class FulfillmentMappingTest extends TestCase
{
    private function service(int $category, string $code, string $name = 'Produk', string $kind = 'game', array $meta = []): VipService
    {
        return new VipService([
            'kind'                => $kind,
            'service_category_id' => $category,
            'code'                => $code,
            'name'                => $name,
            'meta'                => $meta,
        ]);
    }

    private function type(VipService $service): T
    {
        return (new FulfillmentMapping())->resolve($service)->type;
    }

    #[DataProvider('cases')]
    public function test_resolves_expected_type(int $category, string $code, string $name, string $kind, T $expected, array $meta = []): void
    {
        $this->assertSame($expected, $this->type($this->service($category, $code, $name, $kind, $meta)), "{$code} ({$name})");
    }

    public static function cases(): array
    {
        return [
            // Katalog ALIGO aktual (config/fulfillment_results.php & fulfillment-rules.md)
            'PLN prabayar (cat 27)'  => [27, 'PLN100', 'PLN 100.000', 'prepaid', T::TOKEN],
            'TAPCASH BNI (cat 65)'   => [65, 'TAPCASH100', 'TAPCASH BNI 100.000', 'prepaid', T::ASSISTED],
            'Vidio S01 (ACCESS)'     => [67, 'pre37481333', 'Vidio Platinum 30 Hari', 'prepaid', T::ACCESS],
            'WeTV 3B S02 (CODE)'     => [68, 'pre37481359', 'WeTV VIP 3 Bulan', 'prepaid', T::CODE],
            'WeTV 12B S02 (CODE)'    => [68, 'pre37481360', 'WeTV VIP 12 Bulan', 'prepaid', T::CODE],
            'PLN Pascabayar (cat 54)' => [54, 'PLNPOST', 'PLN Pascabayar', 'prepaid', T::STATUS_ONLY],
            'Mobile Legends'         => [1, 'ML5_0-S1A', '5 Diamonds', 'game', T::STATUS_ONLY],
            'Telkomsel'              => [164, 'TDU13', 'Telkomsel Data 1 GB 3 Hari', 'prepaid', T::STATUS_ONLY],

            // Kata "Voucher" pada voucher operator TIDAK berarti CODE
            'voucher telkomsel'      => [164, 'VOCSULAWESI05', 'Voucher Telkomsel 0.5 GB 3 Hari (Sulawesi)', 'prepaid', T::STATUS_ONLY],
            'voucher smart'          => [162, 'SMV10', 'Voucher Smartfren Data 10.000', 'prepaid', T::STATUS_ONLY],
            'voucher xl'             => [205, 'XLV13', 'Voucher XL Combo LITE 13 GB', 'prepaid', T::STATUS_ONLY],
            'kategori tak dikenal'   => [9999, 'XYZ1', 'Voucher Apa Saja', 'game', T::STATUS_ONLY],
            '"Vouchers" mata uang'   => [24, 'AOV40-S888', '40 Vouchers', 'game', T::STATUS_ONLY],
            'DANA'                   => [159, 'DANA10', 'DANA 10.000', 'prepaid', T::STATUS_ONLY],
        ];
    }

    public function test_prepaid_meta_type_token_pln_maps_to_token_even_for_an_unknown_category(): void
    {
        $service = $this->service(9999, 'PLNX', 'PLN Baru', 'prepaid', ['type' => 'token-pln']);

        $this->assertSame(T::TOKEN, $this->type($service));
        $this->assertSame('META-token-pln', (new FulfillmentMapping())->resolve($service)->rule);
    }

    public function test_meta_type_fallback_only_applies_to_prepaid(): void
    {
        $this->assertSame(T::STATUS_ONLY, $this->type($this->service(9999, 'PLNX', 'PLN Baru', 'game', ['type' => 'token-pln'])));
    }

    public function test_via_login_and_joki_are_never_delivery(): void
    {
        $this->assertSame(T::STATUS_ONLY, $this->type($this->service(1, 'MLVILOG102000-S24', 'Weekly Diamonds Pass')));
        $this->assertSame(T::STATUS_ONLY, $this->type($this->service(32, 'CAPCUTPRIVATE7D-S1', 'Private Akun', 'game', ['joki' => true])));
    }

    public function test_unknown_service_falls_back_to_status_only(): void
    {
        $decision = (new FulfillmentMapping())->resolve(null);

        $this->assertSame(T::STATUS_ONLY, $decision->type);
        $this->assertSame('FALLBACK', $decision->rule);
    }

    public function test_link_rule_carries_the_host_allow_list_and_netflix_sharing_the_extract_list(): void
    {
        $vidio = (new FulfillmentMapping())->resolve($this->service(67, 'pre37481333', 'Vidio Platinum 30 Hari', 'prepaid'));
        $this->assertSame(T::ACCESS, $vidio->type);
        $this->assertSame(['vidio.com'], $vidio->hostAllow);

        $tapcash = (new FulfillmentMapping())->resolve($this->service(65, 'TAPCASH100', 'TAPCASH BNI 100.000', 'prepaid'));
        $this->assertSame(T::ASSISTED, $tapcash->type);
        $this->assertNotEmpty($tapcash->steps());

        // Default-deny LINK: URL tanpa host_allow ditolak extractor.
        $linkDecision = new \App\Services\Fulfillment\MappingDecision(T::LINK, 'TEST-LINK', null, []);
        $linkResult   = (new CustomerFulfillmentExtractor())->extract($linkDecision, 'https://evil.example.com/invite');
        $this->assertSame('unparsed', $linkResult['state']);
        $this->assertNull($linkResult['payload']);
    }

    public function test_config_is_well_formed(): void
    {
        foreach (config('fulfillment_results.categories') as $id => $entry) {
            $this->assertNotNull(T::tryFromName($entry['type'] ?? null), "kategori {$id}");
            $this->assertArrayHasKey('name', $entry, "kategori {$id}");
            $this->assertArrayHasKey($entry['guide'] ?? config('fulfillment_results.default_guides.' . $entry['type'], 'assisted_admin'), config('fulfillment_results.guides'), "guide kategori {$id}");
        }

        foreach (config('fulfillment_results.sku_rules') as $rule) {
            $this->assertNotNull(T::tryFromName($rule['type']), $rule['id']);
            $this->assertTrue(isset($rule['category']) || isset($rule['code']), $rule['id']);

            foreach (['code', 'name'] as $key) {
                if (isset($rule[$key])) {
                    $this->assertNotFalse(@preg_match($rule[$key], ''), "regex {$rule['id']}.{$key}");
                }
            }

            if (isset($rule['guide'])) {
                $this->assertArrayHasKey($rule['guide'], config('fulfillment_results.guides'), $rule['id']);
            }
        }

        foreach (config('fulfillment_results.default_guides') as $guide) {
            $this->assertArrayHasKey($guide, config('fulfillment_results.guides'));
        }
    }

    // ---- Extractor: default-deny -----------------------------------------------

    public function test_extractor_never_returns_a_payload_for_status_only(): void
    {
        $decision = (new FulfillmentMapping())->resolve($this->service(1, 'ML5_0-S1A'));
        $r        = (new CustomerFulfillmentExtractor())->extract($decision, 'Sukses Terkirim - 2026-09-25 21:00:26 WIB');

        $this->assertSame(['state' => 'none', 'payload' => null], $r);
    }

    public function test_extractor_marks_unrecognised_delivery_notes_as_unparsed_without_payload(): void
    {
        foreach ([[27, 'PLN100'], [67, 'pre37481333'], [68, 'pre37481359']] as [$cat, $code]) {
            $decision = (new FulfillmentMapping())->resolve($this->service($cat, $code, 'Produk', 'prepaid'));
            $r        = (new CustomerFulfillmentExtractor())->extract($decision, 'Sukses Terkirim - catatan bebas dari provider');

            $this->assertSame('unparsed', $r['state'], $code);
            $this->assertNull($r['payload'], $code);
        }
    }

    public function test_extractor_returns_ready_for_recognised_notes(): void
    {
        $x = new CustomerFulfillmentExtractor();
        $m = new FulfillmentMapping();

        $token = $x->extract($m->resolve($this->service(27, 'PLN100', 'PLN 100.000', 'prepaid')), '1234-5678-9012-3456-7890/BUDI CONTOH/R1/900VA/161,5kwh');
        $this->assertSame('ready', $token['state']);
        $this->assertSame('1234-5678-9012-3456-7890', $token['payload']['token']);

        $assisted = $x->extract($m->resolve($this->service(65, 'TAPCASH100', 'TAPCASH BNI 100.000', 'prepaid')), 'apa pun dari provider');
        $this->assertSame('ready', $assisted['state']);
        $this->assertSame([], $assisted['payload'], 'ASSISTED tanpa extract tidak membawa isi note');
    }
}
