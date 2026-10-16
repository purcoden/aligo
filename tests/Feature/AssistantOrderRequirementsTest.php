<?php

namespace Tests\Feature;

use App\Http\Controllers\Store\StorefrontController;
use App\Models\ServiceCategory;
use App\Services\Assistant\CatalogContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\BuildsDashboardFixtures;
use Tests\TestCase;

/**
 * Tool order_requirements: data yang wajib diisi pelanggan per produk. Sumbernya HARUS sama dengan halaman produk
 * dan checkout (ProductInputResolver + DataTujuanField + preset resmi di config/vipayment.php), tanpa karangan.
 */
class AssistantOrderRequirementsTest extends TestCase
{
    use BuildsDashboardFixtures;

    private const KEY = 'AIzaSyTESTKEY0123456789abcdefghijk';

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildDashboardSchema();
        Cache::flush();

        config([
            'assistant.enabled'      => true,
            'assistant.provider'     => 'gemini',
            'assistant.gemini.keys'  => [self::KEY],
            'assistant.gemini.model' => 'test-model-x',
        ]);

        $game    = $this->dashFilter('game', 'GAME', 1);
        $voucher = $this->dashFilter('voucher', 'VOUCHER', 2);

        // Game dengan Zone ID numerik (MLBB), tanpa server, dengan dropdown region, server teks, dan perangkat.
        $this->product(1, $game, ['label' => 'Mobile Legends', 'name' => 'Mobile Legends', 'slug' => 'mobile-legends', 'input_type' => 'game_id_zone'], ['category' => 'Mobile Legends']);
        $this->product(2, $game, ['label' => 'Free Fire', 'name' => 'Free Fire', 'slug' => 'free-fire', 'input_type' => 'game_id'], ['category' => 'Free Fire']);
        $this->product(3, $game, ['label' => 'Genshin Impact', 'name' => 'Genshin Impact', 'slug' => 'genshin-impact', 'input_type' => 'game_id_server',
            'server_options' => "America\nAsia\nEurope\nTW,HK,MO|TW_HK_MO"], ['category' => 'Genshin Impact']);
        $this->product(4, $game, ['label' => 'Ragnarok Origin', 'name' => 'Ragnarok Origin', 'slug' => 'ragnarok', 'input_type' => 'game_id_server_text'], ['category' => 'Ragnarok Origin']);
        $this->product(5, $voucher, ['label' => 'Voucher Roblox', 'name' => 'Voucher Roblox', 'slug' => 'voucher-roblox', 'kind' => 'prepaid', 'input_type' => 'voucher_no_target'], ['kind' => 'prepaid', 'category' => 'Roblox']);
        $this->product(6, $game, ['label' => 'Netflix Premium', 'name' => 'Netflix Premium', 'slug' => 'netflix', 'input_type' => 'device_type',
            'server_options' => "Android\niOS\nTV"], ['category' => 'Netflix']);
        $this->product(7, $game, ['label' => 'Disney Plus', 'name' => 'Disney Plus', 'slug' => 'disney', 'input_type' => 'email_profile'], ['category' => 'Disney']);

        // Tanpa input_type: ditentukan dari data provider (meta.type / nama layanan), persis seperti storefront.
        $this->product(8, $voucher, ['label' => 'Telkomsel', 'name' => 'Telkomsel', 'slug' => 'telkomsel', 'kind' => 'prepaid', 'input_type' => null], ['kind' => 'prepaid', 'category' => 'Telkomsel', 'meta' => ['joki' => false, 'type' => 'pulsa-reguler']]);
        $this->product(9, $voucher, ['label' => 'Token PLN', 'name' => 'Token PLN', 'slug' => 'token-pln', 'kind' => 'prepaid', 'input_type' => null], ['kind' => 'prepaid', 'category' => 'PLN', 'meta' => ['joki' => false, 'type' => 'token-pln']]);
        $this->product(10, $voucher, ['label' => 'Instagram Followers', 'name' => 'Instagram Followers', 'slug' => 'ig-followers', 'kind' => 'social', 'input_type' => null], ['kind' => 'social', 'category' => 'Instagram Followers']);
        $this->product(11, $game, ['label' => 'Game Baru Misterius', 'name' => 'Game Baru Misterius', 'slug' => 'misterius', 'input_type' => null], ['category' => 'Game Baru Misterius']);

        // Tidak boleh terekspos: nonaktif, "vilog", dan joki.
        $this->product(12, $game, ['label' => 'Game Nonaktif', 'name' => 'Game Nonaktif', 'slug' => 'nonaktif', 'is_active' => false, 'input_type' => 'game_id'], ['category' => 'Nonaktif']);
        $this->product(13, $game, ['label' => 'Roblox Via Login', 'name' => 'Roblox Vilog', 'slug' => 'vilog', 'input_type' => 'game_id'], ['category' => 'Roblox']);
        $this->product(14, $game, ['label' => 'Joki Rahasia', 'name' => 'Joki Rahasia', 'slug' => 'joki', 'input_type' => 'game_id'], ['category' => 'Joki', 'meta' => ['joki' => true]]);
    }

    private function product(int $id, $filter, array $category, array $service = []): void
    {
        $this->dashCategory($id, $filter, $category);
        $this->dashService($id, array_merge(['name' => '86 Diamonds'], $service));
    }

    private function requirements(string $name): string
    {
        return app(CatalogContext::class)->requirements($name);
    }

    // ------------------------------------------------------------------ tiap jenis isian

    public function test_numeric_zone_game_lists_user_id_and_a_required_numeric_zone_with_official_hint(): void
    {
        $text = $this->requirements('Mobile Legends');

        $this->assertStringContainsString('PERSYARATAN PEMESANAN Mobile Legends', $text);
        $this->assertStringContainsString('- User ID (wajib). Petunjuk resmi: User ID & Server ada di halaman profil akun di dalam game', $text);
        $this->assertStringContainsString('- Server (wajib): isi dengan angka.', $text);
        $this->assertStringContainsString('Cek ID otomatis tersedia: daftar nominal baru muncul setelah ID dan Server terverifikasi.', $text);
        $this->assertStringContainsString('Email dan nomor WhatsApp aktif: wajib bagi pelanggan tanpa akun', $text);
        $this->assertStringContainsString('pesanan yang sudah diproses tidak bisa dibatalkan', $text);
    }

    public function test_single_id_game_has_no_zone_and_says_so(): void
    {
        $text = $this->requirements('Free Fire');

        $this->assertStringContainsString('- User ID (wajib).', $text);
        $this->assertStringNotContainsString('Server', str_replace('Cek ID otomatis tersedia: daftar nominal baru muncul setelah ID terverifikasi.', '', $text));
        $this->assertStringContainsString('Cek ID otomatis tersedia: daftar nominal baru muncul setelah ID terverifikasi.', $text);
    }

    public function test_region_dropdown_lists_the_real_server_options(): void
    {
        $text = $this->requirements('Genshin Impact');

        $this->assertStringContainsString('- Server / Region (wajib): pilih dari daftar: America, Asia, Europe, TW,HK,MO.', $text);
    }

    public function test_free_text_server_must_be_typed_exactly_as_in_the_game(): void
    {
        $text = $this->requirements('Ragnarok Origin');

        $this->assertStringContainsString('- Server (wajib): ketik persis seperti tertera di dalam game/aplikasi.', $text);
        $this->assertStringContainsString('salah ketik server membuat pesanan gagal', $text);
    }

    public function test_device_and_profile_products_use_their_own_official_labels(): void
    {
        $device = $this->requirements('Netflix Premium');
        $this->assertStringContainsString('- Nama Device (wajib). Petunjuk resmi:', $device);
        $this->assertStringContainsString('- Tipe Device (wajib): pilih dari daftar: Android, iOS, TV.', $device);

        $profile = $this->requirements('Disney Plus');
        $this->assertStringContainsString('- Email (wajib).', $profile);
        $this->assertStringContainsString('- Nama Profil (kolom tambahan di halaman produk): ketik persis', $profile);
        $this->assertStringNotContainsString('Nama Profil (wajib)', $profile);
    }

    public function test_voucher_needs_no_target_and_does_not_ask_for_user_id(): void
    {
        $text = $this->requirements('Voucher Roblox');

        $this->assertStringContainsString('- Data tujuan: TIDAK perlu diisi. Kode/voucher dikirim otomatis ke Riwayat Pesanan dan email', $text);
        $this->assertStringNotContainsString('User ID', $text);
        $this->assertStringNotContainsString('Isi user id', $text);
        $this->assertStringContainsString('Email dan nomor WhatsApp aktif', $text);
    }

    public function test_prepaid_and_pln_follow_provider_types_like_the_product_page(): void
    {
        $phone = $this->requirements('Telkomsel');
        $this->assertStringContainsString('- Nomor HP / Nomor Tujuan (wajib).', $phone);
        $this->assertStringNotContainsString('Server', $phone);

        $pln = $this->requirements('Token PLN');
        $this->assertStringContainsString('- Nomor Meter / ID Pelanggan (wajib). Petunjuk resmi: 11–12 digit', $pln);
    }

    public function test_social_media_asks_for_profile_and_explains_quantity_per_thousand(): void
    {
        $text = $this->requirements('Instagram Followers');

        $this->assertStringContainsString('- Username / Link Profil (wajib). Petunjuk resmi: Isi username akun (tanpa tanda @)', $text);
        $this->assertStringContainsString('Jumlah bisa diatur pelanggan; harga berlaku per 1.000 unit.', $text);
    }

    public function test_unmapped_products_are_honest_instead_of_guessing_fields(): void
    {
        $text = $this->requirements('Game Baru Misterius');

        $this->assertStringContainsString('- Data Tujuan (wajib).', $text);
        $this->assertStringContainsString('belum dipetakan secara spesifik. Jangan menebak', $text);
        $this->assertStringNotContainsString('Zone', $text);
        $this->assertStringNotContainsString('Server', $text);
        $this->assertStringNotContainsString('User ID', $text);
    }

    public function test_products_that_are_not_sold_are_never_described(): void
    {
        foreach (['Game Nonaktif', 'Joki Rahasia', 'Produk Fiktif', 'xyzzy'] as $name) {
            $this->assertSame('Produk tidak ditemukan di katalog aktif ALIGO.', $this->requirements($name), $name);
        }

        // Produk "Via Login" tidak dijual dan tidak pernah dijelaskan; pencarian hanya bisa mendekati produk lain yang dijual,
        // dan hasilnya menyebut jelas produk mana yang ditemukan.
        $text = $this->requirements('Roblox Via Login');
        $this->assertStringContainsString('PERSYARATAN PEMESANAN Voucher Roblox', $text);
        $this->assertStringNotContainsStringIgnoringCase('via login', $text);
        $this->assertStringNotContainsStringIgnoringCase('vilog', $text);
    }

    // ------------------------------------------------------------------ parity dengan halaman produk

    public function test_description_matches_what_the_product_page_shows_for_every_catalog_product(): void
    {
        $method = new \ReflectionMethod(StorefrontController::class, 'accountFieldsPayload');
        $method->setAccessible(true);
        $service   = app(\App\Services\Assistant\AssistantService::class);
        $internals = new \ReflectionMethod($service, 'mentionsInternals');
        $artifacts = new \ReflectionMethod($service, 'leaksInternalArtifacts');
        $checked = 0;

        foreach (ServiceCategory::query()->storefront()->get() as $category) {
            $services = new Collection($category->services()->listable()->get()->all());
            $payload  = $method->invoke(app(StorefrontController::class), $category, $services, $services->first()->nicknameLookup());
            $text     = $this->requirements($category->label);

            if ($payload['noTarget']) {
                $this->assertStringContainsString('TIDAK perlu diisi', $text, $category->label);
            } else {
                $this->assertStringContainsString('- ' . $payload['idLabel'] . ' (wajib).', $text, $category->label);
                $this->assertStringContainsString(rtrim($payload['idTooltip'], '.'), $text, $category->label);
            }
            if ($payload['zoneLabel'] !== null) {
                $this->assertStringContainsString('- ' . $payload['zoneLabel'] . ' (', $text, $category->label);
                foreach ($payload['zoneOptions'] as $option) {
                    $this->assertStringContainsString($option['label'], $text, $category->label . ' opsi ' . $option['label']);
                }
            } else {
                $this->assertStringNotContainsString('Server', preg_replace('/Cek ID.*?\n/u', '', $text), $category->label . ' tidak punya kolom kedua');
            }
            $this->assertStringContainsString('Langkah memesan: 1) ', $text, $category->label);
            foreach ($payload['description']['steps'] as $step) {
                $this->assertStringContainsString($step, $text, $category->label . ' langkah');
            }
            // Teks tool tidak boleh memicu filter output (istilah internal/artefak teknis) yang akan mengganti jawaban AI.
            $this->assertFalse($internals->invoke($service, $text), $category->label . ' memicu filter istilah internal');
            $this->assertFalse($artifacts->invoke($service, $text), $category->label . ' memicu filter artefak');
            $checked++;
        }

        $this->assertSame(11, $checked, 'semua 11 produk yang dijual harus ikut diperiksa (3 produk tersembunyi tidak)');
    }

    // ------------------------------------------------------------------ lewat chat

    private function geminiText(string $text): array
    {
        return ['candidates' => [['content' => ['role' => 'model', 'parts' => [['text' => $text]]], 'finishReason' => 'STOP']]];
    }

    private function fakeSeq(array $steps): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        $seq = Http::sequence();
        foreach ($steps as $i => $step) {
            if (is_string($step)) {
                $seq->push($this->geminiText($step), 200);
                continue;
            }
            $parts = [];
            foreach ($step as $j => [$name, $args]) {
                $parts[] = ['functionCall' => ['name' => $name, 'args' => $args], 'thoughtSignature' => "sig_{$i}_{$j}"];
            }
            $seq->push(['candidates' => [['content' => ['role' => 'model', 'parts' => $parts], 'finishReason' => 'STOP']]], 200);
        }
        Http::fake(['generativelanguage.googleapis.com/*' => $seq]);
    }

    private function toolResult(): string
    {
        $sent = Http::recorded()->values();

        return collect($sent[1][0]['contents'])->pluck('parts')->flatten(1)
            ->filter(fn($p) => isset($p['functionResponse']))
            ->map(fn($p) => $p['functionResponse']['response']['result'])
            ->implode("\n");
    }

    private function chat(string $message)
    {
        static $n = 0;

        return $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.' . (++$n)])
            ->postJson(route('storefront.assistant.chat'), ['message' => $message, 'history' => []]);
    }

    public function test_the_model_gets_the_tool_and_the_prompt_tells_it_to_use_only_the_returned_fields(): void
    {
        $this->fakeSeq([[['order_requirements', ['nama' => 'Mobile Legends']]], 'Isi User ID dan Server (angka) lalu pilih nominal.']);
        $this->chat('cara beli diamond ML gimana? data apa yang diisi?')->assertOk()->assertJsonPath('fallback', false);

        $this->assertStringContainsString('- Server (wajib): isi dengan angka.', $this->toolResult());

        $first  = Http::recorded()->first()[0];
        $names  = collect($first['tools'][0]['functionDeclarations'])->pluck('name')->all();
        $prompt = $first['systemInstruction']['parts'][0]['text'];
        $this->assertContains('order_requirements', $names);
        foreach (['DATA PEMESANAN PER PRODUK', 'order_requirements', 'jangan menyamakan satu produk dengan produk lain',
                  'Jangan meminta pelanggan menuliskan User ID, Server, atau nomor tujuannya di chat', 'sebutkan produk yang ditemukan'] as $needle) {
            $this->assertStringContainsString($needle, $prompt, $needle);
        }
    }

    public function test_tool_arguments_are_validated_and_hostile_input_changes_nothing(): void
    {
        foreach ([[], ['nama' => ''], ['nama' => ['Mobile Legends']], ['nama' => str_repeat('x', 5000)], ['nama' => "'; DROP TABLE service_categories; --"]] as $args) {
            $this->fakeSeq([[['order_requirements', $args]], 'ok']);
            $this->chat('data apa yang diisi?')->assertOk()->assertJsonPath('fallback', false);
            $result = $this->toolResult();
            $this->assertMatchesRegularExpression('/Nama produk tidak valid|Produk tidak ditemukan/', $result, json_encode($args));
            $this->assertStringNotContainsString('PERSYARATAN PEMESANAN', $result);
        }
        $this->assertSame(14, ServiceCategory::count());
    }

    public function test_replies_that_use_the_tool_may_be_long_enough_to_walk_through_the_steps(): void
    {
        $long = implode(' ', array_fill(0, 70, 'langkah')) . '.';
        $this->fakeSeq([[['order_requirements', ['nama' => 'Free Fire']]], $long]);

        $reply = $this->chat('cara beli free fire?')->assertOk()->json('reply');

        $this->assertSame(70, preg_match_all('/\S+/u', $reply));
    }
}
