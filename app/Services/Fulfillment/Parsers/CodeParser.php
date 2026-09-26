<?php

namespace App\Services\Fulfillment\Parsers;

use App\Services\Fulfillment\ResultText;

/**
 * Kode voucher / gift card.
 *
 * Belum semua keluarga CODE punya sampel produksi, jadi parser ini hanya
 * mengenali bentuk yang PASTI kode dan menolak sisanya (default-deny):
 *
 *   - HANYA baris berlabel dari daftar putih:  "Kode: ABCD-1234-EFGH", "PIN=12345678"
 *   - baris tanpa label (token polos) selalu ditolak
 *
 * Note yang mengandung baris lain apa pun (kalimat, tanggal, status) ditolak
 * seluruhnya — "Sukses Terkirim - 2026-09-25 ..." tidak akan pernah lolos.
 */
final class CodeParser
{
    private const LABELS = [
        'kode', 'code', 'kode voucher', 'voucher code', 'voucher', 'kode redeem', 'redeem code',
        'kode gift card', 'gift card code', 'serial', 'serial number', 'sn', 'pin', 'kode pin',
    ];

    /** Kata status/umum yang kebetulan lolos bentuk token. */
    private const DENY = [
        'success', 'sukses', 'berhasil', 'pending', 'error', 'failed', 'gagal', 'done', 'processing', 'waiting', 'canceled', 'cancelled',
    ];

    private const MAX_ITEMS = 20;

    /** @return array{items: array<int, array{code: string, label: ?string}>}|null */
    public function parse(?string $note): ?array
    {
        $note = trim((string) $note);

        if ($note === '' || strlen($note) > 1000) {
            return null;
        }

        $segments = array_values(array_filter(
            array_map('trim', preg_split('/\R| \| |;/u', $note) ?: []),
            fn ($s) => $s !== ''
        ));

        if ($segments === [] || count($segments) > self::MAX_ITEMS) {
            return null;
        }

        $items = [];

        foreach ($segments as $segment) {
            $item = $this->segment($segment);

            if ($item === null) {
                return null;
            }

            $items[$item['code']] = $item;
        }

        return ['items' => array_values($items)];
    }

    /** @return array{code: string, label: ?string}|null */
    private function segment(string $segment): ?array
    {
        if (preg_match('/^([\p{L} ]{2,24}?)\s*[:=]\s*(\S+)$/u', $segment, $m)) {
            $label = mb_strtolower(trim($m[1]));

            if (!in_array($label, self::LABELS, true)) {
                return null;
            }

            $value = $m[2];

            if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9\-_]{3,63}$/', $value) || $this->denied($value)) {
                return null;
            }

            // Kode nyata memuat angka, atau berupa huruf kapital bergrup strip.
            // Kata biasa berlabel ("Kode: Sukses-Terkirim") ditolak.
            if (!preg_match('/\d/', $value) && !preg_match('/^[A-Z]{3,}(-[A-Z]{3,})+$/', $value)) {
                return null;
            }

            return ['code' => $value, 'label' => ResultText::clean($m[1], 24)];
        }

        // Default-deny: baris tanpa label BUKAN kode. Belum ada sampel produksi
        // yang membuktikan bentuk polos aman, dan token polos bisa berupa
        // referensi/stempel waktu/status ("Sukses-Terkirim").
        return null;
    }

    private function denied(string $value): bool
    {
        $lower = strtolower($value);

        return in_array($lower, self::DENY, true)
            // Referensi transaksi provider (mis. API4464720260917183132AOH) bukan kode barang.
            || preg_match('/^api\d/i', $value) === 1;
    }
}
