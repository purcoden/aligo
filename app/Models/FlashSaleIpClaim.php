<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Jatah 1 IP = 1 pembelian per Flash Sale. Lihat migration
 * 2026_10_02_000100_create_flash_sale_ip_claims_table.php.
 */
class FlashSaleIpClaim extends Model
{
    protected $table = 'flash_sale_ip_claims';

    protected $fillable = ['flash_sale_id', 'ip_hash', 'vip_transaction_id'];

    /**
     * Jatah masih terpakai bila pesanan yang ditunjuk masih MENAHAN kuota Flash Sale
     * (hidup, lunas, atau masih dalam masa tahan expired — VipTransaction::
     * scopeHoldingFlashQuota). Pesanan yang benar-benar selesai/dihapus melepasnya.
     */
    public function holdsQuota(bool $latest = false): bool
    {
        if ($this->vip_transaction_id === null) {
            return false;
        }

        $query = VipTransaction::query()->whereKey($this->vip_transaction_id)->holdingFlashQuota();

        // $latest = true (di dalam transaksi checkout): WAJIB pembacaan terkunci. Di
        // REPEATABLE READ pembacaan biasa memakai snapshot yang sudah dibuat SEBELUM
        // checkout lain commit, sehingga pesanannya tidak terlihat dan jatah IP lolos dua kali.
        // Pembacaan terkunci selalu membaca versi terbaru yang sudah commit.
        return $latest
            ? $query->sharedLock()->value('id') !== null
            : $query->exists();
    }
}
