<?php

return [

    // Batas pemakaian per IP. Memakai aturan proxy yang sama dengan config/client_ip.php: IP proxy/privat
    // tidak dipercaya (batas IP dilewati, batas email tetap berlaku) kecuali allow_private (hanya dev).
    'ip_limit' => [
        'enabled' => (bool) env('VOUCHER_IP_LIMIT', true),
        'allow_private' => (bool) env('VOUCHER_IP_ALLOW_PRIVATE', env('CLIENT_IP_ALLOW_PRIVATE', env('FLASH_SALE_IP_LIMIT_ALLOW_PRIVATE', false))),
    ],

    // Potongan tidak pernah membuat harga di bawah harga modal.
    'floor_at_cost' => (bool) env('VOUCHER_FLOOR_AT_COST', true),
];
