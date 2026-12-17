<?php

/**
 * Mapping gambar katalog berbasis brand/slug untuk melengkapi kategori
 * yang belum memiliki image_path di database (mis. K-Vision & GOL, Pertamina Gas)
 * tanpa mengubah database produk, SKU, harga, atau integrasi provider.
 */
return [
    'by_slug_or_brand' => [
        'smartfren'        => 'assets/catalog/cards/smartfren.webp',
        'tri'              => 'assets/catalog/cards/tri.webp',
        'three'            => 'assets/catalog/cards/tri.webp',
        'by.u'             => 'assets/catalog/cards/byu.webp',
        'byu'              => 'assets/catalog/cards/byu.webp',
        'k-vision-dan-gol' => 'assets/catalog/cards/k-vision-dan-gol.webp',
        'k-vision'         => 'assets/catalog/cards/k-vision-dan-gol.webp',
        'pertamina-gas'    => 'assets/catalog/cards/pertamina-gas.webp',
        'pertamina gas'    => 'assets/catalog/cards/pertamina-gas.webp',
    ],

    'templates' => [],
    'keywords'  => [],
];
