<?php

namespace Tests\Feature\Fulfillment;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\BuildsFulfillmentFixtures;
use Tests\Concerns\BuildsPaymentFixtures;
use Tests\TestCase;

class FulfillmentCheckMappingCommandTest extends TestCase
{
    use BuildsPaymentFixtures;
    use BuildsFulfillmentFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildPaymentSchema();

        Schema::create('service_categories', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 16)->default('game');
            $table->string('name');
            $table->string('input_type')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    private function category(int $id, string $name, ?string $inputType = null, bool $active = true): void
    {
        DB::table('service_categories')->insert([
            'id' => $id, 'name' => $name, 'input_type' => $inputType, 'is_active' => $active,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_it_reports_missing_renamed_and_unmapped_delivery_categories(): void
    {
        config(['fulfillment_results.categories' => [
            182 => ['name' => 'PLN',   'type' => 'TOKEN'],
            99  => ['name' => 'Steam Wallet Code', 'type' => 'CODE'],
            31  => ['name' => 'Canva Pro', 'type' => 'LINK'],
        ]]);

        $this->category(182, 'PLN');
        $this->category(99, 'Steam Wallet Code (Baru)');       // berganti nama
        // 31 tidak ada -> HILANG
        $this->category(500, 'Voucher Baru', 'voucher_no_target'); // aktif, belum dipetakan
        $this->category(501, 'Voucher Lama', 'voucher_no_target', false); // nonaktif: diabaikan

        $this->artisan('fulfillment:check-mapping')
            ->expectsOutputToContain('HILANG      #31')
            ->expectsOutputToContain('BEDA NAMA   #99')
            ->expectsOutputToContain('BELUM DIPETAKAN #500')
            ->doesntExpectOutputToContain('#501')
            ->assertExitCode(1);
    }

    public function test_it_passes_when_everything_matches(): void
    {
        config(['fulfillment_results.categories' => ['182' => ['name' => 'PLN', 'type' => 'TOKEN']]]);
        $this->category(182, 'pln ');

        $this->artisan('fulfillment:check-mapping')->expectsOutputToContain('Mapping cocok')->assertExitCode(0);
    }

    public function test_it_flags_active_via_login_skus(): void
    {
        config(['fulfillment_results.categories' => []]);
        $this->makeService(90, 1, 'MLVILOG102000-S24');

        $this->artisan('fulfillment:check-mapping')->expectsOutputToContain('VIA LOGIN')->assertExitCode(1);
    }
}
