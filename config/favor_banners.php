<?php

/*
| Banner promosi beranda FAVOR (carousel). Lima konsep berbeda; berkas gambar ada di
| public/assets/favor-topup/banners/ dan sumber desainnya di resources/banner-src/.
| `goto`: id section (terlaris, baru-dirilis) atau key filter katalog (game, e-wallet, pulsa, paket-data, layanan) yang
| dituju saat banner diklik (lihat store/home.blade.php); jika tidak ada, menggulir ke katalog.
*/

return [
    ['key' => 'topup-game',      'title' => 'Top Up Game', 'alt' => 'Promo ALIGO: top up game selesai dalam hitungan detik', 'goto' => 'terlaris'],
    ['key' => 'mobile-legends',  'title' => 'Mobile Legends', 'alt' => 'Promo ALIGO: Diamond Mobile Legends langsung masuk akun', 'goto' => 'terlaris'],
    ['key' => 'game-populer',    'title' => 'Game Populer', 'alt' => 'Promo ALIGO: semua game favorit dalam satu tempat', 'goto' => 'terlaris'],
    ['key' => 'pulsa-data',      'title' => 'Pulsa dan Paket Data', 'alt' => 'Promo ALIGO: pulsa dan paket data tanpa ribet', 'goto' => 'pulsa'],
    ['key' => 'promo-favor',     'title' => 'Promo Spesial ALIGO', 'alt' => 'Promo Spesial ALIGO: top up lebih hemat, aman, dan cepat', 'goto' => 'baru-dirilis'],
];
