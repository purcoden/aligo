<?php

$rawActive = trim((string) env('VIP_RESELLER_ACTIVE_GAMES', 'mobile-legends,genshin-impact,honkai-star-rail,free-fire,pubgm,valorant,pointblank'));
$activeGames = $rawActive === ''
    ? []
    : array_values(array_filter(array_map('trim', explode(',', strtolower($rawActive)))));

return [
    /*
    |--------------------------------------------------------------------------
    | VIP Reseller — Khusus Validasi User ID & Nickname Game (Pre-Checkout)
    |--------------------------------------------------------------------------
    |
    | Terpisah sepenuhnya dari Digiflazz (fulfillment) dan legacy VIPayment.
    | Digunakan HANYA untuk endpoint `POST /api/game-feature` (`type=get-nickname`).
    |
    | `active_games`: daftar kode game yang sudah lolos uji live dan wajib
    | divalidasi sebelum checkout (kosong secara default sampai IP di-whitelist).
    */
    'enabled'      => filter_var(env('VIP_RESELLER_ENABLED', false), FILTER_VALIDATE_BOOL),
    'base_url'     => rtrim((string) env('VIP_RESELLER_BASE_URL', 'https://vip-reseller.co.id/api'), '/'),
    'api_id'       => (string) env('VIP_RESELLER_API_ID', ''),
    'api_key'      => (string) env('VIP_RESELLER_API_KEY', ''),
    'timeout'      => max(2, min(15, (int) env('VIP_RESELLER_TIMEOUT', 8))),
    'verify_ttl'   => max(60, min(300, (int) env('VIP_RESELLER_VERIFY_TTL', 300))),
    'active_games' => $activeGames,
];
