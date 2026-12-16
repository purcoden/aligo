<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('duitku_callbacks', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 64)->nullable()->index();
            $table->string('merchant_order_id', 64)->nullable()->index();
            $table->string('event', 32)->nullable();
            $table->string('result_code', 16)->nullable();
            $table->string('payment_code', 32)->nullable();
            $table->unsignedBigInteger('amount')->nullable();
            $table->json('payload')->nullable();
            $table->string('ip', 45)->nullable();
            $table->boolean('signature_valid')->default(false);
            $table->boolean('applied')->default(false);
            $table->string('note', 500)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('duitku_callbacks');
    }
};
