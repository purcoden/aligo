<?php

namespace App\Support;

use App\Models\VipTransaction;
use Carbon\CarbonInterface;

/**
 * Isi jendela "Detail Pesanan" di Riwayat Transaksi dashboard (meniru modal
 * "Order Details" pada referensi), HANYA dari kolom transaksi milik pelanggan
 * itu sendiri. Sengaja tidak memuat: nomor/ID transaksi provider, kode layanan,
 * harga modal, catatan provider, IP, atau hasil pesanan (token/kode/akun) — hasil
 * pesanan hanya tampil di halaman pesanan (/pembayaran/{ref}) yang dijaga OrderAccess.
 */
class CustomerTransactionDetail
{
    /**
     * @return array<int, array{0: string, 1: string}>  pasangan [label, nilai]
     */
    public static function rows(VipTransaction $trx): array
    {
        $status = CustomerOrderStatus::resolve($trx);
        $target = trim((string) $trx->target) . ($trx->zone ? ' (' . $trx->zone . ')' : '');

        $rows = [
            ['Nomor Invoice', (string) $trx->reference],
            ['Layanan', ServiceLabel::parse((string) $trx->service_name)['clean'] ?: (string) $trx->service_name],
            ['Tujuan', $target !== '' ? $target : '-'],
            ['Jumlah Pemesanan', (string) max(1, (int) $trx->quantity)],
            ['Harga', 'Rp ' . number_format((int) $trx->sell_price, 0, ',', '.')],
            ['Status', $status['label']],
        ];

        if (filled($trx->payment_method)) {
            $rows[] = ['Metode Pembayaran', (string) $trx->payment_method];
        }

        $rows[] = ['Tanggal Transaksi', self::date($trx->created_at)];
        $rows[] = ['Terakhir Diperbarui', self::date($trx->updated_at)];

        if ($trx->paid_at) {
            $rows[] = ['Dibayar Pada', self::date($trx->paid_at)];
        }

        return $rows;
    }

    public static function date(?CarbonInterface $date): string
    {
        return $date ? $date->copy()->locale('id')->translatedFormat('d F Y (H:i') . ' WIB)' : '-';
    }

    /** Tanggal panjang untuk kolom tabel: [ "13 Oktober 2026", "19:29 WIB" ]. */
    public static function dateParts(CarbonInterface $date): array
    {
        $d = $date->copy()->locale('id');

        return [$d->translatedFormat('d F Y'), $d->format('H:i') . ' WIB'];
    }
}
