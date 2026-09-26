<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Migration checkout_key: kolom nullable + unique (idempotency checkout).
 */
class CheckoutKeyMigrationTest extends TestCase
{
    private function migration(): object
    {
        return require base_path('database/migrations/2026_09_26_000200_add_checkout_key_to_vip_transactions_table.php');
    }

    public function test_up_adds_a_nullable_unique_column_and_down_removes_it(): void
    {
        Schema::create('vip_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 32)->unique();
        });

        $this->migration()->up();
        $this->assertTrue(Schema::hasColumn('vip_transactions', 'checkout_key'));

        // NULL boleh berulang (transaksi lama / klien tanpa kunci); nilai yang sama tidak boleh.
        DB::table('vip_transactions')->insert([['reference' => 'A'], ['reference' => 'B']]);
        DB::table('vip_transactions')->where('reference', 'A')->update(['checkout_key' => str_repeat('a', 64)]);

        $this->expectException(\Illuminate\Database\UniqueConstraintViolationException::class);
        DB::table('vip_transactions')->where('reference', 'B')->update(['checkout_key' => str_repeat('a', 64)]);
    }

    public function test_down_removes_the_column(): void
    {
        Schema::create('vip_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 32)->unique();
        });

        $this->migration()->up();
        $this->migration()->down();

        $this->assertFalse(Schema::hasColumn('vip_transactions', 'checkout_key'));
    }
}
