<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_settings', function (Blueprint $table) {
            $table->unsignedInteger('maybank_fee')->default(3000)->after('cimb_fee');
            $table->unsignedInteger('artha_graha_fee')->default(1500)->after('otherbank_fee');
            $table->unsignedInteger('sampoerna_fee')->default(1500)->after('artha_graha_fee');
            $table->unsignedInteger('bnc_fee')->default(3000)->after('sampoerna_fee');
            $table->unsignedInteger('atm_bersama_fee')->default(3000)->after('bnc_fee');

            $table->boolean('maybank_enabled')->default(true)->after('cimb_enabled');
            $table->boolean('artha_graha_enabled')->default(true)->after('otherbank_enabled');
            $table->boolean('sampoerna_enabled')->default(true)->after('artha_graha_enabled');
            $table->boolean('bnc_enabled')->default(true)->after('sampoerna_enabled');
            $table->boolean('atm_bersama_enabled')->default(true)->after('bnc_enabled');

            $table->string('linkaja_fee_type', 16)->default('percent')->after('shopeepay_enabled');
            $table->decimal('linkaja_fee_value', 8, 2)->default(1.67)->after('linkaja_fee_type');
            $table->unsignedInteger('linkaja_fee_flat')->default(1)->after('linkaja_fee_value');
            $table->boolean('linkaja_enabled')->default(true)->after('linkaja_fee_flat');
        });
    }

    public function down(): void
    {
        Schema::table('payment_settings', function (Blueprint $table) {
            $table->dropColumn([
                'maybank_fee',
                'artha_graha_fee',
                'sampoerna_fee',
                'bnc_fee',
                'atm_bersama_fee',
                'maybank_enabled',
                'artha_graha_enabled',
                'sampoerna_enabled',
                'bnc_enabled',
                'atm_bersama_enabled',
                'linkaja_fee_type',
                'linkaja_fee_value',
                'linkaja_fee_flat',
                'linkaja_enabled',
            ]);
        });
    }
};
