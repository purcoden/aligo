<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Integritas referensi pembayaran dan ID transaksi provider pada vip_transactions.
 *
 *  1. payment_reference  -> UNIQUE.
 *     Nilainya `{reference}-{attempt}` (Tripay) atau `{reference}` (transfer/QRIS
 *     manual); `reference` sudah unik dan attempt hanya naik, jadi nilainya
 *     unik per transaksi. Callback Tripay mencari transaksi lewat kolom ini
 *     tanpa index sebelumnya (full scan) dan tanpa jaminan satu-baris.
 *
 *  2. (provider, trx_id) -> UNIQUE.
 *     trx_id Digiflazz = provider_ref_id (sudah unik); trx_id VIPayment adalah
 *     ID dari provider. Dipasangkan dengan `provider` supaya dua provider
 *     berbeda tidak pernah saling bentrok. NULL (belum diteruskan) boleh banyak.
 *
 * TIDAK ada unique pada tripay_callbacks: tabel itu log mentah. Tripay memang
 * mengirim ulang payload yang sama (jeda 2 menit, maks. 3x) dan tripay:reconcile
 * menulis baris baru untuk tagihan lunas yang belum diteruskan. Unique di sana
 * akan menggagalkan pencatatan callback ulang dan memutus jalur pemulihan.
 * Idempotensi callback dijamin di PaymentService::apply() (lockForUpdate).
 *
 * Aman untuk data lama: bila sudah ada duplikat, index UNIQUE tidak dipaksakan
 * (migration tidak gagal dan tidak mengubah baris apa pun); sebagai gantinya
 * dibuat index biasa dan peringatan ditulis ke log agar duplikat diperiksa manual.
 * down() menghapus index mana pun yang dibuat di sini; data tidak disentuh.
 *
 * Kompatibel MariaDB 10.11+/MySQL 8 (index ~256 byte dan ~384 byte, jauh di
 * bawah batas 3072 byte InnoDB DYNAMIC) dan SQLite.
 */
return new class extends Migration
{
    private const TABLE = 'vip_transactions';

    private const PAYMENT_REF_UNIQUE = 'uq_vip_trx_payment_reference';
    private const PAYMENT_REF_INDEX  = 'idx_vip_trx_payment_reference';
    private const TRX_ID_UNIQUE      = 'uq_vip_trx_provider_trx_id';
    private const TRX_ID_INDEX       = 'idx_vip_trx_provider_trx_id';

    public function up(): void
    {
        $this->apply(
            ['payment_reference'],
            self::PAYMENT_REF_UNIQUE,
            self::PAYMENT_REF_INDEX,
        );

        $this->apply(
            ['provider', 'trx_id'],
            self::TRX_ID_UNIQUE,
            self::TRX_ID_INDEX,
        );
    }

    public function down(): void
    {
        foreach ([
            self::PAYMENT_REF_UNIQUE, self::PAYMENT_REF_INDEX,
            self::TRX_ID_UNIQUE, self::TRX_ID_INDEX,
        ] as $name) {
            if (Schema::hasIndex(self::TABLE, $name)) {
                Schema::table(self::TABLE, fn (Blueprint $table) => $table->dropIndex($name));
            }
        }
    }

    /**
     * @param array<int, string> $columns
     */
    private function apply(array $columns, string $uniqueName, string $plainName): void
    {
        if (Schema::hasIndex(self::TABLE, $uniqueName) || Schema::hasIndex(self::TABLE, $plainName)) {
            return;   // sudah terpasang (migration diulang)
        }

        if (!$this->hasDuplicates($columns)) {
            Schema::table(self::TABLE, fn (Blueprint $table) => $table->unique($columns, $uniqueName));

            return;
        }

        Log::warning(sprintf(
            'Migration %s: ditemukan nilai duplikat pada %s.%s. Index UNIQUE TIDAK dipasang; dipasang index biasa. Periksa duplikatnya secara manual lalu pasang UNIQUE.',
            basename(__FILE__),
            self::TABLE,
            implode('+', $columns)
        ));

        Schema::table(self::TABLE, fn (Blueprint $table) => $table->index($columns, $plainName));
    }

    /**
     * Duplikat menurut collation yang sama dengan index (GROUP BY memakai
     * collation kolom), jadi hasilnya konsisten dengan yang akan ditolak UNIQUE.
     * NULL tidak dianggap duplikat; string kosong dianggap nilai biasa.
     *
     * @param array<int, string> $columns
     */
    private function hasDuplicates(array $columns): bool
    {
        $query = DB::table(self::TABLE)->select($columns);

        foreach ($columns as $column) {
            $query->whereNotNull($column);
        }

        return $query->groupBy($columns)->havingRaw('COUNT(*) > 1')->exists();
    }
};
