<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Log audit sinkronisasi katalog provider (dry-run maupun apply). Aditif, tanpa data rahasia. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog_sync_runs', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 32)->default('digiflazz');
            $table->string('mode', 10);                          // dry_run | apply
            $table->string('status', 10);                        // success | failed | skipped
            $table->string('source', 10)->nullable();            // api | cache
            $table->unsignedBigInteger('triggered_by')->nullable();
            $table->string('trigger', 10)->default('admin');     // admin | cli
            $table->unsignedInteger('fetched')->default(0);
            $table->unsignedInteger('created')->default(0);
            $table->unsignedInteger('updated')->default(0);
            $table->unsignedInteger('failed_rows')->default(0);
            $table->json('summary')->nullable();
            $table->string('error', 300)->nullable();            // pesan aman (tanpa kredensial)
            $table->dateTime('started_at');
            $table->dateTime('finished_at')->nullable();
            $table->timestamps();

            $table->index(['provider', 'mode', 'status', 'finished_at'], 'idx_catalog_sync_last');
            $table->foreign('triggered_by', 'fk_catalog_sync_user')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_sync_runs');
    }
};
