<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('site_maintenance_settings', 'full_maintenance_image_path')) {
            Schema::table('site_maintenance_settings', function (Blueprint $table) {
                $table->string('full_maintenance_image_path', 255)
                    ->nullable()
                    ->after('full_maintenance_message');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('site_maintenance_settings', 'full_maintenance_image_path')) {
            Schema::table('site_maintenance_settings', function (Blueprint $table) {
                $table->dropColumn('full_maintenance_image_path');
            });
        }
    }
};
