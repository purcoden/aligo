<?php

namespace Tests\Feature;

use App\Models\ServiceCategory;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Tests\TestCase;

/**
 * Tabel service_categories berasal dari seed database/aligo.sql (tanpa migration
 * create), jadi skema minimalnya dibangun manual di :memory: untuk test ini.
 */
class PopulateDataTujuanMappingsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('service_categories');
        Schema::create('service_categories', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 16)->default('game');
            $table->string('name', 120);
            $table->string('label', 120)->nullable();
            $table->string('publisher', 120)->nullable();
            $table->text('server_options')->nullable();
            $table->string('input_type', 64)->nullable();
            $table->string('slug', 190)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('service_categories');
        parent::tearDown();
    }

    private function makeCategory(int $id, string $name, array $attrs = []): void
    {
        ServiceCategory::query()->forceCreate(array_merge([
            'id'        => $id,
            'kind'      => 'game',
            'name'      => $name,
            'label'     => $name,
            'slug'      => 'cat-' . $id,
            'is_active' => true,
        ], $attrs));
    }

    public function test_mapping_file_is_valid_and_only_allowed_input_types(): void
    {
        $mapping = require database_path('data/data_tujuan_category_mappings.php');
        $allowed = [
            'game_id', 'game_id_zone', 'game_id_server', 'game_id_server_text', 'device_type',
            'email', 'email_profile', 'phone', 'pln', 'customer_id',
            'social_profile', 'social_content', 'social_live',
            'voucher_no_target', 'payment_link',
        ];
        // server_options hanya sah untuk preset yang punya dropdown (lihat
        // config('vipayment.account_fields.presets.*.zone_options') === true).
        $dropdownTypes = ['game_id_server', 'device_type'];

        $this->assertNotEmpty($mapping);
        foreach ($mapping as $id => $row) {
            $this->assertIsInt($id);
            $this->assertArrayHasKey('name', $row);
            $this->assertContains($row['input_type'], $allowed, "id {$id} punya input_type tidak diizinkan");
            if (isset($row['server_options'])) {
                $this->assertContains($row['input_type'], $dropdownTypes, "server_options hanya untuk preset dropdown (id {$id})");
                $this->assertIsArray($row['server_options']);
            }
        }
    }

    public function test_dry_run_writes_nothing(): void
    {
        // id 65 = Genshin Impact -> game_id_server + server_options di mapping.
        $this->makeCategory(65, 'Genshin Impact');

        $this->artisan('data-tujuan:populate --dry-run')
            ->assertExitCode(0)
            ->expectsOutputToContain('DRY-RUN');

        $this->assertNull(ServiceCategory::find(65)->input_type);
        $this->assertNull(ServiceCategory::find(65)->server_options);
    }

    public function test_apply_fills_input_type_and_server_options_from_mapping(): void
    {
        $this->makeCategory(65, 'Genshin Impact');   // game_id_server + server_options
        $this->makeCategory(19, 'AFK Journey');      // game_id, tanpa server_options
        $this->makeCategory(34, 'ChatGPT');          // REVIEW -> tidak ada di mapping
        $this->makeCategory(106, 'Netflix Premium'); // device_type + server_options (audit ronde 3)

        $this->artisan('data-tujuan:populate')->assertExitCode(0);

        $genshin = ServiceCategory::find(65);
        $this->assertSame('game_id_server', $genshin->input_type);
        $this->assertStringContainsString('America', (string) $genshin->server_options);
        $this->assertStringContainsString('TW_HK_MO', (string) $genshin->server_options);

        $this->assertSame('game_id', ServiceCategory::find(19)->input_type);
        $this->assertNull(ServiceCategory::find(19)->server_options);

        // Kategori REVIEW / di luar mapping tidak disentuh.
        $this->assertNull(ServiceCategory::find(34)->input_type);

        $netflix = ServiceCategory::find(106);
        $this->assertSame('device_type', $netflix->input_type);
        $this->assertStringContainsString('Android', (string) $netflix->server_options);
        $this->assertStringContainsString('Laptop/PC', (string) $netflix->server_options);
    }

    public function test_apply_is_idempotent(): void
    {
        $this->makeCategory(19, 'AFK Journey');

        $this->artisan('data-tujuan:populate')->assertExitCode(0);
        $this->artisan('data-tujuan:populate')
            ->expectsOutputToContain('Tidak ada yang perlu diisi')
            ->assertExitCode(0);

        $this->assertSame('game_id', ServiceCategory::find(19)->input_type);
    }

    public function test_apply_does_not_overwrite_a_differing_manual_value(): void
    {
        $this->makeCategory(19, 'AFK Journey', ['input_type' => 'phone']);       // manual != mapping (game_id)
        $this->makeCategory(65, 'Genshin Impact', ['server_options' => "X\nY"]); // manual server_options

        $this->artisan('data-tujuan:populate')->assertExitCode(0);

        $this->assertSame('phone', ServiceCategory::find(19)->input_type);
        $this->assertSame("X\nY", ServiceCategory::find(65)->server_options);
        // input_type Genshin tetap terisi (kolom itu masih null).
        $this->assertSame('game_id_server', ServiceCategory::find(65)->input_type);
    }

    public function test_name_mismatch_is_skipped_as_ambiguous(): void
    {
        $this->makeCategory(19, 'Nama Salah Total');

        $this->artisan('data-tujuan:populate')->assertExitCode(0);

        $this->assertNull(ServiceCategory::find(19)->input_type);
    }

    public function test_overwrite_flag_resyncs_a_differing_mapping_value(): void
    {
        // id 65 Genshin: server_options lama (audit awal) berbeda dgn mapping sekarang.
        $this->makeCategory(65, 'Genshin Impact', [
            'input_type'     => 'game_id_server',
            'server_options' => "Asia\nAmerica", // nilai lama, tak lengkap
        ]);
        // id 19 AFK Journey: input_type lama salah.
        $this->makeCategory(19, 'AFK Journey', ['input_type' => 'phone']);

        // Tanpa --overwrite: keduanya dilewati.
        $this->artisan('data-tujuan:populate')->assertExitCode(0);
        $this->assertSame("Asia\nAmerica", ServiceCategory::find(65)->server_options);
        $this->assertSame('phone', ServiceCategory::find(19)->input_type);

        // Dengan --overwrite: nilai mapping menang.
        $this->artisan('data-tujuan:populate --overwrite')->assertExitCode(0);

        $genshin = ServiceCategory::find(65);
        $this->assertStringContainsString('Europe', (string) $genshin->server_options);
        $this->assertStringContainsString('TW_HK_MO', (string) $genshin->server_options);
        $this->assertSame('game_id', ServiceCategory::find(19)->input_type);
    }

    public function test_overwrite_never_touches_categories_outside_the_mapping(): void
    {
        $this->makeCategory(34, 'ChatGPT', ['input_type' => 'email']); // di luar mapping (REVIEW)

        $this->artisan('data-tujuan:populate --overwrite')->assertExitCode(0);

        $this->assertSame('email', ServiceCategory::find(34)->input_type);
    }

    public function test_server_option_value_mappings_match_vipayment_option_values(): void
    {
        $mapping = require database_path('data/data_tujuan_category_mappings.php');

        // VIP <option> label != value -> harus disimpan "Label|value".
        $this->assertContains('Asia|Asia Server', $mapping[135]['server_options']); // Tom and Jerry Chase
        $this->assertSame(['Asia|81', 'America|82', 'Europe|83'], $mapping[80]['server_options']); // Love and Deepspace
        $this->assertContains('ASIA|asia', $mapping[18]['server_options']); // Ace Racer

        // Server list besar & tumbuh -> teks bebas, bukan dropdown yg cepat basi.
        foreach ([3, 20, 23, 29, 43, 121] as $id) {
            $this->assertSame('game_id_server_text', $mapping[$id]['input_type'], "id {$id} harus game_id_server_text");
            $this->assertArrayNotHasKey('server_options', $mapping[$id]);
        }
    }
}
