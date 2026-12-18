<?php

namespace App\Services\Fulfillment\Parsers;

use App\Services\Fulfillment\ResultText;

/**
 * Akses/akun langganan.
 *
 * Bentuk yang dikenali (sampel produksi): segmen KEY=VALUE atau KEY: VALUE
 * dipisah baris baru atau " | ", mis.
 *   AKUN=nama@mail.com | PASSWORD=xxxx | KETENTUAN=https://...
 *   AKUN=nama@mail.com:xxxx | KETENTUAN=...
 *
 * Kunci di luar daftar putih dibuang (tidak pernah tampil). Identitas akun
 * wajib ada dan berupa satu token tanpa spasi; bila tidak, note ditolak.
 * Nilai password/PIN ditandai rahasia oleh presenter, tidak dicatat di log.
 */
final class AccessParser
{
    private const KEYS = [
        'account'     => ['akun', 'account', 'username', 'user', 'email', 'id akun', 'login'],
        'password'    => ['password', 'pass', 'kata sandi', 'sandi', 'pw'],
        'pin'         => ['pin'],
        'profile'     => ['profil', 'profile', 'nama profil'],
        'login_url'   => ['link login', 'login url', 'url login'],
        'instruction' => ['cara login', 'ketentuan', 'syarat', 'garansi', 'catatan', 'instruksi', 'keterangan'],
    ];

    private const LABELS = [
        'cara login' => 'Cara login', 'ketentuan' => 'Ketentuan', 'syarat' => 'Syarat',
        'garansi' => 'Garansi', 'catatan' => 'Catatan', 'instruksi' => 'Instruksi', 'keterangan' => 'Keterangan',
    ];

    /**
     * @return array{account: string, password: ?string, pin: ?string, profile: ?string, login_url: ?string,
     *               notes: array<int, array{label: string, text: ?string, url: ?string}>}|null
     */
    public function parse(?string $note, array $hostAllow = []): ?array
    {
        $note = trim((string) $note);

        if ($note === '' || strlen($note) > 3000) {
            return null;
        }

        $segments = array_values(array_filter(
            array_map('trim', preg_split('/\R| \| /u', $note) ?: []),
            fn ($s) => $s !== ''
        ));

        $found = ['account' => null, 'password' => null, 'pin' => null, 'profile' => null, 'login_url' => null];
        $notes = [];

        foreach (array_slice($segments, 0, 30) as $segment) {
            if (!preg_match('/^([\p{L} ]{2,20}?)\s*[:=]\s*(.+)$/u', $segment, $m)) {
                continue;
            }

            $key = $this->canonical(mb_strtolower(trim($m[1])), $labelKey);

            if ($key === null) {
                continue;
            }

            $value = trim($m[2]);

            switch ($key) {
                case 'account':
                    $found['account'] ??= $value;
                    break;

                case 'password':
                case 'pin':
                case 'profile':
                    $found[$key] ??= ResultText::clean($value, 120);
                    break;

                case 'login_url':
                    $found['login_url'] ??= $hostAllow === [] ? null : ResultText::safeUrl($value, $hostAllow);
                    break;

                case 'instruction':
                    $notes[] = $this->note($labelKey, $value, $hostAllow);
                    break;
            }
        }

        $account = $found['account'];

        // "email:password" dalam satu nilai AKUN.
        if ($account !== null && $found['password'] === null
            && !preg_match('#^https?://#i', $account)
            && preg_match('/^([^\s:|]{3,100})\s*[:|]\s*(\S{3,100})$/', $account, $am)) {
            $account           = $am[1];
            $found['password'] = ResultText::clean($am[2], 120);
        }

        if ($account === null || !preg_match('/^\S{3,120}$/u', $account)) {
            return null;
        }

        return [
            'account'   => ResultText::clean($account, 120),
            'password'  => $found['password'],
            'pin'       => $found['pin'],
            'profile'   => $found['profile'],
            'login_url' => $found['login_url'],
            'notes'     => array_values(array_filter($notes)),
        ];
    }

    private function canonical(string $key, ?string &$labelKey): ?string
    {
        foreach (self::KEYS as $canonical => $aliases) {
            if (in_array($key, $aliases, true)) {
                $labelKey = $key;

                return $canonical;
            }
        }

        return null;
    }

    /** @return array{label: string, text: ?string, url: ?string}|null */
    private function note(?string $labelKey, string $value, array $hostAllow = []): ?array
    {
        $label = self::LABELS[$labelKey] ?? 'Catatan';
        $url   = null;

        // Default-deny: tanpa allowlist host, teks bebas provider tidak menjadi tautan.
        foreach ($hostAllow === [] ? [] : ResultText::urlCandidates($value) as $candidate) {
            $url = ResultText::safeUrl($candidate, $hostAllow);

            if ($url !== null) {
                break;
            }
        }

        if ($url !== null) {
            return ['label' => $label, 'text' => null, 'url' => $url];
        }

        $text = ResultText::clean($value, 300);

        return $text === '' ? null : ['label' => $label, 'text' => $text, 'url' => null];
    }
}
