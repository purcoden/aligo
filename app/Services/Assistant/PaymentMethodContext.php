<?php

namespace App\Services\Assistant;

use App\Support\PaymentChannelCatalog;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Tool list_payment_methods: metode pembayaran yang AKTIF saat ini, dibaca dari sumber yang sama dengan
 * halaman checkout (PaymentChannelCatalog::forStorefront: pengaturan admin + channel aktif di gateway +
 * rekening manual aktif). Yang dikirim ke model hanya nama tampil dan aturan yang memang dilihat pelanggan
 * di checkout (biaya, minimal, batas tagihan); tidak ada nomor rekening, kode gateway, atau kredensial.
 */
class PaymentMethodContext
{
    public function listing(): string
    {
        try {
            $groups = PaymentChannelCatalog::forStorefront();
        } catch (Throwable $e) {
            Log::warning('Asisten ALIGO: gagal membaca metode pembayaran (' . $e::class . ').');

            return 'Daftar metode pembayaran aktif tidak tersedia saat ini. Jangan menyebut metode apa pun dari ingatan; sarankan melihat halaman checkout.';
        }

        if ($groups === []) {
            return 'Tidak ada metode pembayaran yang aktif saat ini.';
        }

        $lines = ['METODE PEMBAYARAN AKTIF SAAT INI (selain ini tidak tersedia):'];
        foreach ($groups as $group) {
            $names = isset($group['accounts'])
                ? array_map(fn($a) => (string) ($a['bank_name'] ?? ''), $group['accounts'])
                : array_map(fn($m) => $this->methodText($m), $group['methods'] ?? []);

            $extra = [];
            if ((int) ($group['min_amount'] ?? 0) > 0) {
                $extra[] = 'minimal transaksi ' . $this->rp((int) $group['min_amount']);
            }
            if ($fee = $this->fee((array) ($group['fee'] ?? []))) {
                $extra[] = 'biaya layanan ' . $fee;
            }

            $lines[] = '- ' . $group['label'] . ': ' . implode(', ', array_filter($names))
                . ($extra === [] ? '' : ' (' . implode('; ', $extra) . ')');
        }
        $lines[] = 'Ketersediaan akhir bergantung nominal tagihan: batas minimal/maksimal berlaku pada total tagihan.';

        return implode("\n", $lines);
    }

    /** @param array<string, mixed> $method */
    private function methodText(array $method): string
    {
        $limits = [];
        if (isset($method['min'])) {
            $limits[] = 'min ' . $this->rp((int) $method['min']);
        }
        if (isset($method['max'])) {
            $limits[] = 'maks ' . $this->rp((int) $method['max']);
        }
        if (isset($method['fee']) && ($fee = $this->fee((array) $method['fee']))) {
            $limits[] = 'biaya ' . $fee;
        }

        return (string) $method['label'] . ($limits === [] ? '' : ' [' . implode('; ', $limits) . ']');
    }

    /** @param array<string, mixed> $rule */
    private function fee(array $rule): string
    {
        $parts = [];
        if ((int) ($rule['flat'] ?? 0) > 0) {
            $parts[] = $this->rp((int) $rule['flat']);
        }
        if ((float) ($rule['percent'] ?? 0) > 0) {
            $parts[] = rtrim(rtrim(number_format((float) $rule['percent'], 2, ',', ''), '0'), ',') . '%';
        }

        return implode(' + ', $parts);
    }

    private function rp(int $amount): string
    {
        return 'Rp' . number_format($amount, 0, ',', '.');
    }
}
