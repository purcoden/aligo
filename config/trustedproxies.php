<?php

/*
| Proxy yang boleh dipercaya untuk header X-Forwarded-*.
|
| TRUSTED_PROXIES di .env (dipisah koma) menerima IP/CIDR dan kata kunci:
|   cloudflare  -> seluruh rentang IP Cloudflare di bawah
|   private     -> loopback + rentang privat (nginx/PHP-FPM di mesin/jaringan sama)
|
| Bila kosong, yang dipercaya HANYA loopback + rentang privat: header
| X-Forwarded-For dari klien internet tidak pernah dipercaya, jadi $request->ip()
| tidak bisa dipalsukan (rate limit per-IP tetap bermakna). Konsekuensinya di
| belakang Cloudflare tanpa TRUSTED_PROXIES=cloudflare, ip() berisi IP edge
| Cloudflare (aman, tapi kurang presisi) — set TRUSTED_PROXIES=cloudflare,private.
|
| Sumber daftar Cloudflare: https://www.cloudflare.com/ips-v4 dan /ips-v6
| (diambil 2026-09-24). Perbarui berkala; daftar resminya jarang berubah.
*/

$groups = [
    'private' => [
        '127.0.0.0/8',
        '::1/128',
        '10.0.0.0/8',
        '172.16.0.0/12',
        '192.168.0.0/16',
        'fc00::/7',
    ],

    'cloudflare' => [
        '173.245.48.0/20',
        '103.21.244.0/22',
        '103.22.200.0/22',
        '103.31.4.0/22',
        '141.101.64.0/18',
        '108.162.192.0/18',
        '190.93.240.0/20',
        '188.114.96.0/20',
        '197.234.240.0/22',
        '198.41.128.0/17',
        '162.158.0.0/15',
        '104.16.0.0/13',
        '104.24.0.0/14',
        '172.64.0.0/13',
        '131.0.72.0/22',
        '2400:cb00::/32',
        '2606:4700::/32',
        '2803:f800::/32',
        '2405:b500::/32',
        '2405:8100::/32',
        '2a06:98c0::/29',
        '2c0f:f248::/32',
    ],
];

$raw = array_filter(array_map('trim', explode(',', (string) env('TRUSTED_PROXIES', ''))));
$resolved = [];

foreach ($raw as $entry) {
    $key = strtolower($entry);

    // '*' sengaja tidak didukung: itu membuka pemalsuan IP.
    if ($entry === '*' || $entry === '**') {
        continue;
    }

    array_push($resolved, ...($groups[$key] ?? [$entry]));
}

$groups['resolved'] = $resolved !== []
    ? array_values(array_unique($resolved))
    : $groups['private'];

return $groups;
