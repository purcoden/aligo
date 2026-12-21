<?php

/*
| Banner promosi beranda ALIGO (carousel). Berkas gambar berada di
| public/assets/aligo/banners/ (varian desktop 1916x709 dan mobile 958x355).
| `goto`: id section (terlaris, baru-dirilis) atau key filter katalog (game, e-wallet, pulsa, paket-data, layanan) yang
| dituju saat banner diklik (lihat store/home.blade.php); jika tidak ada, menggulir ke katalog.
*/

return [
    ['key' => 'topup-game',      'title' => 'Top Up Game', 'alt' => 'Promo ALIGO: top up game selesai dalam hitungan detik', 'goto' => 'terlaris'],
    ['key' => 'mobile-legends',  'title' => 'Mobile Legends', 'alt' => 'Promo ALIGO: Diamond Mobile Legends langsung masuk akun', 'goto' => 'terlaris'],
    ['key' => 'game-populer',    'title' => 'Game Populer', 'alt' => 'Promo ALIGO: semua game favorit dalam satu tempat', 'goto' => 'terlaris'],
    ['key' => 'keaslian-aligo',  'title' => 'Cek Keaslian Akun ALIGO', 'alt' => 'Cek Keaslian Akun ALIGO: top up lebih hemat, aman, dan cepat', 'goto' => 'baru-dirilis'],
];
