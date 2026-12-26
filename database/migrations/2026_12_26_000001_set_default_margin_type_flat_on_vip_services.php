<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('vip_services') || !Schema::hasColumn('vip_services', 'margin_type')) {
            return;
        }

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE `vip_services` MODIFY COLUMN `margin_type` VARCHAR(16) NOT NULL DEFAULT 'flat'");

            return;
        }

        Schema::table('vip_services', function (Blueprint $table) {
            $table->string('margin_type', 16)->default('flat')->change();
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('vip_services') || !Schema::hasColumn('vip_services', 'margin_type')) {
            return;
        }

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE `vip_services` MODIFY COLUMN `margin_type` VARCHAR(16) NOT NULL DEFAULT 'percent'");

            return;
        }

        Schema::table('vip_services', function (Blueprint $table) {
            $table->string('margin_type', 16)->default('percent')->change();
        });
    }
};
