<?php

namespace App\Services\Fulfillment\Parsers;

use App\Services\Fulfillment\ResultText;

/**
 * Bagian customer-safe dari note produk ASSISTED (mis. Netflix profile sharing:
 * "username | Link Login Chat Admin | CARA LOGIN= https://...").
 *
 * Hanya field yang diminta profil (`extract`) yang diambil, dan hanya bila
 * valid: `username` (token tanpa spasi) dan `login_url` (https). Teks
 * instruksi/chat admin dari provider TIDAK diteruskan; langkah berikutnya
 * berasal dari guide milik ALIGO.
 */
final class AssistedParser
{
    /**
     * @param  array<int, string> $extract
     * @param  array<int, string> $hostAllow login_url hanya dari host ini (kosong = ditolak)
     * @return array<string, string>
     */
    public function parse(?string $note, array $extract, array $hostAllow = []): array
    {
        $note = trim((string) $note);

        if ($note === '' || $extract === [] || strlen($note) > 3000) {
            return [];
        }

        $out = [];

        if (in_array('login_url', $extract, true)) {
            foreach (ResultText::urlCandidates($note) as $candidate) {
                $url = $hostAllow === [] ? null : ResultText::safeUrl($candidate, $hostAllow);

                if ($url !== null) {
                    $out['login_url'] = $url;
                    break;
                }
            }
        }

        if (in_array('username', $extract, true)) {
            $segments = array_values(array_filter(
                array_map('trim', preg_split('/\R| \| /u', $note) ?: []),
                fn ($s) => $s !== ''
            ));

            $first = $segments[0] ?? '';

            if (preg_match('/^(?:username|akun|user|email)\s*[:=]\s*(\S{3,80})$/iu', $first, $m)) {
                $out['username'] = ResultText::clean($m[1], 80);
            } elseif (preg_match('/^[A-Za-z0-9._@+\-]{3,80}$/', $first)) {
                $out['username'] = $first;
            }
        }

        return $out;
    }
}
