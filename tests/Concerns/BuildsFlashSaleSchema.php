<?php

namespace Tests\Concerns;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabel Flash Sale untuk test yang membangun skema :memory: sendiri (nama
 * kolom sama dengan migration 2026_10_01_000100). Dibutuhkan setiap test yang
 * melewati halaman produk / checkout, karena keduanya membaca harga Flash Sale.
 */
trait BuildsFlashSaleSchema
{
    protected function buildFlashSaleSchema(): void
    {
        Schema::create('flash_sales', function (Blueprint $table) {
            $table->id();
            $table->string('title', 120);
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('flash_sale_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('flash_sale_id');
            $table->unsignedBigInteger('vip_service_id');
            $table->unsignedInteger('promo_price');
            $table->unsignedInteger('compare_at_price');
            $table->unsignedInteger('quota');
            $table->unsignedInteger('sold_offset')->default(0);
            $table->unsignedInteger('sort_order')->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['flash_sale_id', 'vip_service_id']);
        });

        Schema::create('flash_sale_ip_claims', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('flash_sale_id');
            $table->char('ip_hash', 64);
            $table->unsignedBigInteger('vip_transaction_id')->nullable();
            $table->timestamps();
            $table->unique(['flash_sale_id', 'ip_hash']);
        });
    }
}
