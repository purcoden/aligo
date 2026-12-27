@php
    // Pesan default konteks halaman produk; halaman lain yang meng-include
    // partial ini (mis. FAQ) mengoper $waMessage sendiri lewat @include(...,
    // ['waMessage' => '...']) supaya teks WhatsApp-nya tidak sama persis.
    $waMessage ??= 'Halo ALIGO, saya butuh bantuan terkait produk yang ingin saya beli.';
    $waHref = config('storefront.whatsapp.link') . '?text=' . rawurlencode($waMessage);
@endphp
<a class="product-help-card" href="{{ $waHref }}" target="_blank" rel="noopener noreferrer">
    <x-ag-icon name="headset" />
    <div>
        <p class="product-help-card__title">Butuh bantuan?</p>
        <p class="product-help-card__body">Hubungi Tim ALIGO lewat WhatsApp, setiap hari 08:00–23:00 WIB.</p>
    </div>
</a>
