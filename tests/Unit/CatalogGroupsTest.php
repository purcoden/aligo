<?php

namespace Tests\Unit;

use App\Models\ServiceCategory;
use Tests\TestCase;

/**
 * config/catalog_groups.php memetakan SETIAP kategori aktif ke satu grup tab
 * storefront. Test ini menjaga konsistensi struktur + logika resolver, tanpa
 * menyentuh database.
 */
class CatalogGroupsTest extends TestCase
{
    private function config(): array
    {
        return require config_path('catalog_groups.php');
    }

    public function test_every_reference_points_to_a_defined_group(): void
    {
        $c = $this->config();
        $groups = array_keys($c['groups']);

        foreach ($c['by_id'] as $id => $group) {
            $this->assertContains($group, $groups, "by_id[{$id}] -> grup tidak dikenal: {$group}");
        }
        foreach ($c['by_name'] as $name => $group) {
            $this->assertContains($group, $groups, "by_name[{$name}] -> grup tidak dikenal: {$group}");
        }
        foreach ($c['prepaid_meta_type'] as $type => $group) {
            $this->assertContains($group, $groups, "prepaid_meta_type[{$type}] -> grup tidak dikenal: {$group}");
        }
        foreach ($c['input_type'] as $type => $group) {
            $this->assertContains($group, $groups, "input_type[{$type}] -> grup tidak dikenal: {$group}");
        }
        $this->assertContains($c['social_group'], $groups);
        $this->assertContains($c['fallback'], $groups);
    }

    public function test_by_id_has_no_duplicate_keys_in_source(): void
    {
        $raw = file_get_contents(config_path('catalog_groups.php'));
        $this->assertSame(1, preg_match("/'by_id'\s*=>\s*\[(.*?)\n\s*\],/s", $raw, $m));

        preg_match_all('/(\d+)\s*=>/', $m[1], $keys);
        $dupes = array_filter(array_count_values($keys[1]), fn($n) => $n > 1);

        $this->assertSame([], $dupes, 'id duplikat di by_id: ' . implode(', ', array_keys($dupes)));
        $this->assertCount(227, $keys[1], 'by_id harus memetakan 227 kategori aktif');
    }

    public function test_resolver_prefers_by_id_then_by_name_then_kind_then_input_type_then_meta_then_fallback(): void
    {
        $c = $this->config();

        // 1. by_id menang
        $byId = new ServiceCategory(['kind' => 'game', 'name' => 'apa saja']);
        $byId->id = (int) array_key_first($c['by_id']);
        $this->assertSame(
            $c['by_id'][$byId->id],
            ServiceCategory::resolveGroupKey($byId),
        );

        // 2. id tak dikenal -> by_name (pakai entri yang pasti ada)
        $byName = new ServiceCategory(['kind' => 'game', 'name' => 'Netflix Premium']);
        $byName->id = 999999;
        $this->assertSame('streaming', ServiceCategory::resolveGroupKey($byName));

        // 3. id & nama tak dikenal, kind=social -> sosmed
        $social = new ServiceCategory(['kind' => 'social', 'name' => 'Kategori Baru XYZ']);
        $social->id = 999998;
        $this->assertSame($c['social_group'], ServiceCategory::resolveGroupKey($social));

        // 4. kind=prepaid + meta.type dominan -> prepaid_meta_type
        $prepaid = new ServiceCategory(['kind' => 'prepaid', 'name' => 'Operator Baru']);
        $prepaid->id = 999997;
        $this->assertSame('pln', ServiceCategory::resolveGroupKey($prepaid, 'token-pln'));
        $this->assertSame('ewallet', ServiceCategory::resolveGroupKey($prepaid, 'saldo-emoney'));

        // 5. tidak cocok apa pun -> fallback
        $unknown = new ServiceCategory(['kind' => 'game', 'name' => 'Game Yang Sangat Baru 123']);
        $unknown->id = 999996;
        $this->assertSame($c['fallback'], ServiceCategory::resolveGroupKey($unknown));
    }

    /**
     * Kategori kode-redeem/voucher baru dari sync (id/nama belum pernah
     * ditambahkan ke by_id/by_name — mis. karena rebuild DB atau provider
     * rename) harus tetap otomatis masuk grup "voucher" lewat input_type,
     * bukan jatuh diam-diam ke "lainnya". Ini akar masalah kategori voucher
     * aktif yang sempat tidak muncul di tab Voucher & Gift Card storefront.
     */
    public function test_resolver_uses_input_type_when_id_and_name_are_unmapped(): void
    {
        $unmapped = new ServiceCategory([
            'kind'       => 'game',
            'name'       => 'Voucher Baru Yang Belum Terdaftar 123',
            'input_type' => 'voucher_no_target',
        ]);
        $unmapped->id = 999995;

        $this->assertSame('voucher', ServiceCategory::resolveGroupKey($unmapped));

        // input_type lain (mis. game_id) tidak boleh ikut ke voucher —
        // resolver tetap jatuh ke fallback seperti sebelumnya.
        $notVoucher = new ServiceCategory([
            'kind'       => 'game',
            'name'       => 'Game Baru Yang Belum Terdaftar 456',
            'input_type' => 'game_id',
        ]);
        $notVoucher->id = 999994;

        $this->assertSame($this->config()['fallback'], ServiceCategory::resolveGroupKey($notVoucher));
    }

    public function test_taxonomy_matches_the_data_tujuan_classification(): void
    {
        // Grup filter (fungsi produk) harus konsisten dengan input_type
        // (jenis target). Kategori game-topup harus di grup game; kategori
        // sosmed harus di grup sosmed; voucher/pln/phone di grupnya sendiri.
        $groups   = require config_path('catalog_groups.php');
        $mappings = require database_path('data/data_tujuan_category_mappings.php');

        $gameGroups   = ['topup-game', 'game-login'];
        $socialGroups = ['sosmed'];
        // input_type sosmed BOLEH ada di kategori game yang produknya sosial
        // (Likee/Lita/Zepeto) -> tetap grup sosmed, jadi tidak dianggap salah.
        $sosmedGameIds = [77, 78, 151, 172];

        foreach ($mappings as $id => $row) {
            if (!isset($groups['by_id'][$id])) {
                continue; // dipetakan lewat by_name/resolver
            }
            $group = $groups['by_id'][$id];
            $it    = $row['input_type'];

            if (in_array($it, ['game_id', 'game_id_zone', 'game_id_server', 'game_id_server_text'], true)) {
                if (in_array($id, $sosmedGameIds, true)) {
                    $this->assertContains($group, $socialGroups, "id {$id} (sosmed via game_id) salah grup");
                } else {
                    $this->assertContains($group, $gameGroups, "id {$id} ({$it}) harus di grup game, bukan {$group}");
                }
            }

            if (in_array($it, ['social_profile', 'social_content', 'social_live'], true)) {
                $this->assertContains($group, $socialGroups, "id {$id} ({$it}) harus di grup sosmed, bukan {$group}");
            }

            if ($it === 'pln') {
                $this->assertSame('pln', $group, "id {$id} (pln) harus di grup pln");
            }
        }
    }

    public function test_key_categories_land_in_the_correct_filter(): void
    {
        $c = $this->config();
        $expect = [
            1   => 'topup-game',   // Mobile Legends
            65  => 'topup-game',   // Genshin Impact
            99  => 'voucher',      // Steam Wallet Code
            62  => 'voucher',      // Apple Gift Card
            118 => 'game-login',   // Roblox Via Login
            106 => 'streaming',    // Netflix Premium
            31  => 'apps',         // Canva Pro
            182 => 'pln',          // PLN
            159 => 'ewallet',      // DANA
            153 => 'pulsa',        // AXIS
            190 => 'pulsa-intl',   // SUN TELECOM
            171 => 'tv',           // K-VISION DAN GOL
            196 => 'retail',       // ALFAMART VOUCHER
            220 => 'sosmed',       // Facebook Group Members
            151 => 'sosmed',       // Zepeto (kind=game, produk sosmed)
        ];

        foreach ($expect as $id => $group) {
            $this->assertArrayHasKey($id, $c['by_id'], "kategori {$id} tidak ada di by_id");
            $this->assertSame($group, $c['by_id'][$id], "kategori {$id} salah grup");
        }
    }
}
