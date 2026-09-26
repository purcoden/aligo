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
            // Bukti produksi
            'PLN100'                => [182, 'PLN100', 'PLN 100.000', 'prepaid', T::TOKEN],
            'Canva desainer'        => [31, 'CANVADESAINER1BLN-S1', 'Canvaa Pro Desainer', 'game', T::LINK],
            'CapCut private'        => [32, 'CAPCUTPRIVATE7D-S1', 'Private Akun 7 Hari', 'game', T::ACCESS],
            'Netflix sharing'       => [106, 'NTFLXSHARE30DGAR28D-S2', 'Profile Sharing 30 Hari', 'game', T::ASSISTED],
            'Netflix private'       => [106, 'NTFX30D-S1', 'Profile Private 30 Hari', 'game', T::ACCESS],
            'Mobile Legends'        => [1, 'ML5_0-S1A', '5 Diamonds', 'game', T::STATUS_ONLY],
            'Telkomsel'             => [164, 'TDU13', 'Telkomsel Data 1 GB 3 Hari', 'prepaid', T::STATUS_ONLY],

            // Kata "Voucher" TIDAK berarti CODE
            'voucher telkomsel'     => [164, 'VOCSULAWESI05', 'Voucher Telkomsel 0.5 GB 3 Hari (Sulawesi)', 'prepaid', T::STATUS_ONLY],
            'voucher smart'         => [162, 'SMV10', 'Voucher Smartfren Data 10.000', 'prepaid', T::STATUS_ONLY],
            'voucher xl'            => [205, 'XLV13', 'Voucher XL Combo LITE 13 GB', 'prepaid', T::STATUS_ONLY],
            'kategori tak dikenal'  => [9999, 'XYZ1', 'Voucher Apa Saja', 'game', T::STATUS_ONLY],
            '"Vouchers" mata uang'  => [24, 'AOV40-S888', '40 Vouchers', 'game', T::STATUS_ONLY],

            // Pembeda di dalam keluarga produk
            'PUBG UC instant'       => [5, 'PUBM60-S13', '60 UC', 'game', T::STATUS_ONLY],
            'PUBG voucher'          => [5, 'VPUBM60-S13', 'Voucher PUBG Mobile 60 UC', 'game', T::CODE],
            'PB Cash langsung'      => [109, 'PBID1200-S13', '1200 PB Cash', 'game', T::STATUS_ONLY],
            'PB voucher'            => [109, 'VPB12000-S13', 'Voucher 12000 PB Cash', 'game', T::CODE],
            'Valorant gift card'    => [146, 'VVALEUR2-S1', 'Valorant Gift Card EUR 2.5', 'game', T::CODE],
            'Valorant Riot Cash'    => [146, 'VRC45000-S1', 'Riot Cash 45000', 'game', T::STATUS_ONLY],
            'Valorant VP'           => [138, 'VAL475-S1', '475 Points', 'game', T::STATUS_ONLY],
            'Roblox gift card'      => [4, 'ROB50IDR-S22', 'Roblox Gift Card IDR 50K', 'game', T::CODE],
            'ML gift skin'          => [1, 'MLGIFT188PN-S1', 'SKIN 188 Diamonds [SKIN PAINTED]', 'game', T::ASSISTED],
            'ML gift charisma'      => [1, 'MLGIFT499ARK-S1', 'Charisma 499 Diamonds', 'game', T::STATUS_ONLY],

            // Voucher digital, retail, streaming
            'Steam'                 => [99, 'STEAM60-S1', 'IDR 60.000 STEAM', 'game', T::CODE],
            'PSN'                   => [144, 'VPSNIDR100', 'PSN IDR 100K', 'game', T::CODE],
            'Alfamart'              => [196, 'VALFA100', 'Voucher Alfamart Rp 100.000', 'prepaid', T::CODE],
            'Gemini anggota'        => [63, 'GEMINIPROINVT1THNGAR1BLN-S2', 'AI Pro Anggota', 'game', T::LINK],
            'Gemini head'           => [63, 'GEMINIPROHEAD1THNGAR1BLN-S2', 'AI Pro Head Invite', 'game', T::ACCESS],
            'Spotify akun'          => [129, 'SPYINDVRNDM3BLN1XGAR-S2', 'IndividuPlan', 'game', T::ACCESS],
            'Spotify invite'        => [129, 'SPYINVTINDO1B-S2', 'Anggota', 'game', T::LINK],
            'Spotify perpanjang'    => [129, 'SPYINDVINDO2BLN-S2', 'Perpanjang', 'game', T::ASSISTED],
            'Youtube gsuite'        => [133, 'YTPREMGSUITE1BGAR7D-S1', 'IndividuPlan', 'game', T::ACCESS],
            'Youtube invite'        => [133, 'YTPREMINVT1B-S1', 'Anggota', 'game', T::LINK],
            'Youtube gmail cust.'   => [133, 'YTPREMINDV6B-S1', 'Gmail Customer', 'game', T::ASSISTED],
            'Disney'                => [40, 'DISNEY1BLN-S1', 'Disney+ Hotstar', 'game', T::ASSISTED],
            'Brizzi'                => [155, 'BRIZZI100-S1', 'BRIZZI 100.000', 'prepaid', T::ASSISTED],
            'DANA'                  => [159, 'DANA10', 'DANA 10.000', 'prepaid', T::STATUS_ONLY],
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
        $canva = (new FulfillmentMapping())->resolve($this->service(31, 'CANVAANGGOTA1BLN-S1'));
        $this->assertSame(['canva.com'], $canva->hostAllow);

        $netflix = (new FulfillmentMapping())->resolve($this->service(106, 'NTFLXSHARE30DGAR28D-S2'));
        $this->assertSame(['username', 'login_url'], $netflix->extract);
        $this->assertNotEmpty($netflix->steps());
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
        foreach ([[99, 'STEAM60-S1'], [182, 'PLN100'], [32, 'CAPCUTPRIVATE7D-S1'], [31, 'CANVAANGGOTA1BLN-S1']] as [$cat, $code]) {
            $decision = (new FulfillmentMapping())->resolve($this->service($cat, $code));
            $r        = (new CustomerFulfillmentExtractor())->extract($decision, 'Sukses Terkirim - catatan bebas dari provider');

            $this->assertSame('unparsed', $r['state'], $code);
            $this->assertNull($r['payload'], $code);
        }
    }

    public function test_extractor_returns_ready_for_recognised_notes(): void
    {
        $x = new CustomerFulfillmentExtractor();
        $m = new FulfillmentMapping();

        $token = $x->extract($m->resolve($this->service(182, 'PLN100')), '1234-5678-9012-3456-7890/BUDI CONTOH/R1/900VA/161,5kwh');
        $this->assertSame('ready', $token['state']);
        $this->assertSame('1234-5678-9012-3456-7890', $token['payload']['token']);

        $assisted = $x->extract($m->resolve($this->service(40, 'DISNEY1BLN-S1')), 'apa pun dari provider');
        $this->assertSame('ready', $assisted['state']);
        $this->assertSame([], $assisted['payload'], 'ASSISTED tanpa extract tidak membawa isi note');
    }
}
