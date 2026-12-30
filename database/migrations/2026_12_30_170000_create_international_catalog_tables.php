<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('service_categories', 'country_code')) {
            Schema::table('service_categories', function (Blueprint $table) {
                $table->string('country_code', 8)->nullable()->after('kind')->index();
            });
        }

        if (! Schema::hasColumn('vip_services', 'country_scope')) {
            Schema::table('vip_services', function (Blueprint $table) {
                $table->string('country_scope', 16)->default('ID')->after('provider_type')->index();
            });
        }

        if (! Schema::hasTable('service_country_mappings')) {
            Schema::create('service_country_mappings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('service_category_id')->constrained('service_categories')->cascadeOnDelete();
                $table->foreignId('vip_service_id')->constrained('vip_services')->cascadeOnDelete();
                $table->string('country_code', 8)->index();
                $table->string('region_badge', 48)->nullable();
                $table->string('region_note', 255)->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();

                $table->unique(['vip_service_id', 'country_code'], 'scm_service_country_unique');
                $table->unique(['service_category_id', 'vip_service_id'], 'scm_category_service_unique');
                $table->index(['country_code', 'is_active'], 'scm_country_active_idx');
            });
        } elseif (! Schema::hasColumn('service_country_mappings', 'service_category_id')) {
            Schema::table('service_country_mappings', function (Blueprint $table) {
                $table->foreignId('service_category_id')->nullable()->after('id')->constrained('service_categories')->cascadeOnDelete();
                $table->unique(['service_category_id', 'vip_service_id'], 'scm_category_service_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('service_country_mappings');

        if (Schema::hasColumn('vip_services', 'country_scope')) {
            Schema::table('vip_services', function (Blueprint $table) {
                $table->dropIndex(['country_scope']);
                $table->dropColumn('country_scope');
            });
        }

        if (Schema::hasColumn('service_categories', 'country_code')) {
            Schema::table('service_categories', function (Blueprint $table) {
                $table->dropIndex(['country_code']);
                $table->dropColumn('country_code');
            });
        }
    }
};
