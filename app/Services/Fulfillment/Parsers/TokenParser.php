<?php

namespace App\Services\Fulfillment\Parsers;

use App\Services\Fulfillment\ResultText;

/**
 * Token PLN prabayar.
 *
 * Bentuk yang dikenali (sampel produksi):
 *   1234-5678-9012-3456-7890/BUDI CONTOH/R1/900VA/161,5kwh
 * dan token 20 digit polos (dengan/tanpa strip).
 *
 * Yang bukan token 20 digit di awal note DITOLAK (null). Metadata setelah
 * token (nama/tarif/daya/kWh) bersifat opsional dan divalidasi per bagian;
 * bagian yang tidak cocok dibuang, bukan ditampilkan.
 */
final class TokenParser
{
    /** @return array{token: string, digits: string, name?: string, tariff?: string, power?: string, kwh?: string}|null */
    public function parse(?string $note): ?array
    {
        $note = trim((string) $note);

        if ($note === '' || strlen($note) > 300) {
            return null;
        }

        if (!preg_match('/^(?:token\s*[:=]\s*)?(\d{4})-?(\d{4})-?(\d{4})-?(\d{4})-?(\d{4})(?:\s*\/\s*(.*))?$/isu', $note, $m)) {
            return null;
        }

        $groups = array_slice($m, 1, 5);
        $out    = ['token' => implode('-', $groups), 'digits' => implode('', $groups)];

        $rest = trim((string) ($m[6] ?? ''));

        if ($rest === '') {
            return $out;
        }

        $parts = array_map('trim', explode('/', $rest));

        if (count($parts) === 4) {
            [$name, $tariff, $power, $kwh] = $parts;

            if (preg_match('/^[\p{L}\p{N} .,\'\-]{1,60}$/u', $name)) {
                $out['name'] = ResultText::clean($name, 60);
            }

            if (preg_match('/^[A-Za-z0-9\-]{1,8}$/', $tariff)) {
                $out['tariff'] = strtoupper($tariff);
            }

            if (preg_match('/^(\d{2,6})\s?VA$/i', $power, $pm)) {
                $out['power'] = $pm[1] . ' VA';
            }

            if (preg_match('/^(\d+(?:[.,]\d+)?)\s?kwh$/i', $kwh, $km)) {
                $out['kwh'] = $km[1];
            }
        }

        return $out;
    }
}
