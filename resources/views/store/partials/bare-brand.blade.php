{{--
    Branding minimal untuk layout bare: logo ALIGO (menuju beranda). Bukan header
    storefront — tanpa navigasi, ticker, pencarian, atau drawer.
--}}
<div class="ag-bare-brand">
    <a href="{{ route('storefront.home') }}" class="ag-bare-brand__link" aria-label="{{ config('storefront.brand') }} — ke beranda">
        <img src="{{ asset('assets/images/general/logo.webp') }}" alt="{{ config('storefront.brand') }}" width="360" height="324">
    </a>
</div>
