<?php

namespace App\Services\Fulfillment\Parsers;

use App\Services\Fulfillment\ResultText;

/**
 * Link undangan/aktivasi. Hanya https, tanpa userinfo, bukan IP/localhost,
 * dan (bila profil menentukan) hanya host yang diizinkan. Teks di sekitar URL
 * tidak pernah diteruskan; yang diambil hanya nama tim bila berpola
 * "Tim <nama> - ..." (sampel Canva).
 */
final class LinkParser
{
    /**
     * @param  array<int, string> $hostAllow
     * @return array{url: string, host: string, label: ?string}|null
     */
    public function parse(?string $note, array $hostAllow = []): ?array
    {
        $note = trim((string) $note);

        // Default-deny: tanpa allow-list host, link apa pun ditolak.
        if ($note === '' || $hostAllow === [] || strlen($note) > 4000) {
            return null;
        }

        foreach (ResultText::urlCandidates($note) as $candidate) {
            $url = ResultText::safeUrl($candidate, $hostAllow);

            if ($url === null) {
                continue;
            }

            $label = null;

            if (preg_match('/^\s*Tim\s+([\p{L}\p{N} .\'\-]{1,60}?)\s+[-–—]\s/u', $note, $m)) {
                $label = ResultText::clean($m[1], 60);
            }

            return ['url' => $url, 'host' => strtolower((string) parse_url($url, PHP_URL_HOST)), 'label' => $label];
        }

        return null;
    }
}
