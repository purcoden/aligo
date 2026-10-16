<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Metrik asisten ALIGO, minim data: satu baris per pesan. TIDAK memuat isi pesan/jawaban, IP, email,
| kode transaksi, maupun identitas pelanggan. Tujuannya evaluasi: berapa sering gagal, tool apa yang dipakai,
| seberapa lambat, kapan pertanyaan tidak terjawab (suffix ":miss"), dan maksud terdeteksi (daftar tertutup
| IntentClassifier) untuk melihat jenis pertanyaan apa yang paling sering/paling sering gagal. Dibersihkan `assistant:prune-events`.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assistant_events', function (Blueprint $table) {
            $table->id();
            $table->string('outcome', 32)->index();
            $table->string('intent', 24)->nullable()->index();
            $table->string('tools', 255)->nullable();
            $table->unsignedInteger('latency_ms')->default(0);
            $table->unsignedSmallInteger('provider_status')->nullable();
            $table->unsignedSmallInteger('redactions')->default(0);
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assistant_events');
    }
};
