<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_maintenance_settings', function (Blueprint $table) {
            $table->id();

            // A. Checkout Control
            $table->boolean('checkout_enabled')->default(true);
            $table->string('checkout_disabled_message', 255)
                ->default('Checkout sedang dinonaktifkan sementara karena maintenance. Silakan coba beberapa saat lagi.');

            // B. Maintenance Announcement Popup
            $table->boolean('popup_enabled')->default(false);
            $table->string('popup_title', 120)->nullable();
            $table->text('popup_message')->nullable();
            $table->string('popup_version', 64)->default('v1');
            $table->timestamp('popup_starts_at')->nullable();
            $table->timestamp('popup_ends_at')->nullable();

            // C. Full Maintenance Mode
            $table->boolean('full_maintenance_enabled')->default(false);
            $table->string('full_maintenance_title', 120)->default('ALIGO Sedang Dalam Pemeliharaan');
            $table->text('full_maintenance_message')->nullable();

            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_maintenance_settings');
    }
};
