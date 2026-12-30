<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vip_transactions', function (Blueprint $table) {
            if (! Schema::hasColumn('vip_transactions', 'deleted_at')) {
                $table->softDeletes()->index();
            }
        });
    }

    public function down(): void
    {
        Schema::table('vip_transactions', function (Blueprint $table) {
            if (Schema::hasColumn('vip_transactions', 'deleted_at')) {
                $table->dropSoftDeletes();
            }
        });
    }
};
