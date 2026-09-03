<?php

/*
| Alamat penerima notifikasi order baru. Terpisah dari MAIL_FROM_ADDRESS
| karena satu bisnis bisa mengirim dari alamat no-reply tapi menerima
| notifikasi ke mailbox operasional yang berbeda.
*/

return [
    'admin_email' => env('MAIL_ADMIN_ADDRESS', 'purcode.net@gmail.com'),
    'admin_name'  => env('MAIL_ADMIN_NAME', 'Admin ALIGO'),
];
