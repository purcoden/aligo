{{-- Unified ALIGO Storefront Footer — Verified Active Links & Legal Pages --}}
@php
    $brand = config('storefront.brand', 'ALIGO');
    $waLink = config('storefront.whatsapp.link');
@endphp

{{-- Organic Asymmetric Footer Wave (seamless #13161C -> #1A222C transition via currentColor) --}}
<div class="tgz-footer-wave" aria-hidden="true">
    <svg viewBox="0 0 1440 120" preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg">
        <path fill="currentColor" d="M0,78 C55,98 115,106 185,70 C255,34 315,24 390,48 C465,72 525,62 605,44 C685,26 765,48 845,84 C925,118 985,96 1055,44 C1125,-6 1195,8 1275,38 C1345,64 1395,56 1440,36 L1440,120 L0,120 Z"></path>
    </svg>
</div>

<footer class="tgz-footer" aria-label="Footer {{ $brand }}">
    <div class="tgz-footer__container">

        {{-- Brand Block Mobile/Tablet (< 1280px) --}}
        <div class="tgz-footer__brand-mobile">
            <div class="tgz-footer__brand-inner">
                <a href="{{ route('storefront.home') }}" class="tgz-footer__logo" aria-label="{{ $brand }} Top Up">
                    <img src="{{ \App\Support\Media::publicUrl('assets/images/logo/logo-aligo.webp') }}" alt="{{ $brand }}" loading="lazy" draggable="false">
                </a>
                <p class="tgz-footer__desc">
                    {{ $brand }} adalah layanan top up game, pulsa, dan paket data dengan harga bersaing. Pembayaran lewat transfer bank manual; pesanan diproses setelah pembayaran diverifikasi admin.
                </p>
                <div class="tgz-footer__pay-wrap">
                    <p class="tgz-footer__subhead">Metode Pembayaran</p>
                    <p class="tgz-footer__pay-manual">Transfer Bank Manual</p>
                </div>
            </div>
        </div>

        {{-- Main 12-Column Grid + Copyright --}}
        <div class="tgz-footer__body">
            <div class="tgz-footer__main">

                {{-- Col 1: Desktop Brand Block (>= 1280px) --}}
                <div class="tgz-footer__brand-desktop">
                    <div class="tgz-footer__brand-inner">
                        <a href="{{ route('storefront.home') }}" class="tgz-footer__logo" aria-label="{{ $brand }} Top Up">
                            <img src="{{ \App\Support\Media::publicUrl('assets/images/logo/logo-aligo.webp') }}" alt="{{ $brand }}" loading="lazy" draggable="false">
                        </a>
                        <p class="tgz-footer__desc">
                            {{ $brand }} adalah layanan top up game, pulsa, dan paket data dengan harga bersaing. Pembayaran lewat transfer bank manual; pesanan diproses setelah pembayaran diverifikasi admin.
                        </p>
                        <div class="tgz-footer__pay-wrap">
                            <p class="tgz-footer__subhead">Metode Pembayaran</p>
                            <p class="tgz-footer__pay-manual">Transfer Bank Manual</p>
                        </div>
                    </div>
                </div>

                {{-- Col 2: 3 Balanced Navigation Columns (Zero duplicates, zero placeholders) --}}
                <div class="tgz-footer__nav-wrap">
                    <div class="tgz-footer__nav-grid">
                        {{-- Sub-col 1: Peta Situs --}}
                        <div class="tgz-footer__col">
                            <span class="tgz-footer__heading">Peta Situs</span>
                            <a href="{{ route('storefront.home') }}">Beranda Top Up</a>
                            <a href="{{ route('storefront.articles.index') }}">Berita &amp; Informasi</a>
                            <a href="{{ route('storefront.faq') }}">Pertanyaan Umum (FAQ)</a>
                            <a href="{{ route('storefront.contact') }}">Hubungi Kami</a>
                        </div>

                        {{-- Sub-col 2: Akses Cepat --}}
                        <div class="tgz-footer__col tgz-footer__col--pad">
                            <span class="tgz-footer__heading">Akses Cepat</span>
                            <a href="{{ route('storefront.invoices') }}">Cek Transaksi</a>
                            <a href="{{ route('storefront.payment-confirmation') }}">Konfirmasi Pembayaran</a>
                            <a href="{{ route('storefront.leaderboard') }}">Papan Peringkat</a>
                            <a href="{{ route('storefront.calculator.winrate') }}">Kalkulator Win Rate</a>
                            <a href="{{ route('storefront.calculator.magic-wheel') }}">Kalkulator Magic Wheel</a>
                            <a href="{{ route('storefront.calculator.zodiac') }}">Kalkulator Zodiac</a>
                        </div>

                        {{-- Sub-col 3: Legal & Dukungan --}}
                        <div class="tgz-footer__col tgz-footer__col--full tgz-footer__col--pad">
                            <span class="tgz-footer__heading">Legal</span>
                            <a href="{{ route('storefront.privacy') }}">Kebijakan Privasi</a>
                            <a href="{{ route('storefront.terms') }}">Syarat &amp; Ketentuan</a>
                            <a href="{{ route('storefront.refund') }}">Kebijakan Refund</a>

                            <div class="tgz-footer__support">
                                <p class="tgz-footer__subhead">Dukungan Pelanggan {{ $brand }}</p>
                                <div class="tgz-footer__socials">
                                    @if (filled($waLink))
                                        <a href="{{ $waLink }}" target="_blank" rel="noopener noreferrer" class="tgz-footer__social-btn" aria-label="WhatsApp {{ $brand }}">
                                            <svg xmlns="http://www.w3.org/2000/svg" width="1em" height="1em" fill="currentColor" viewBox="0 0 256 256" aria-hidden="true"><path d="M187.58,144.84l-32-16a8,8,0,0,0-8,.5l-14.69,9.8a40.55,40.55,0,0,1-16-16l9.8-14.69a8,8,0,0,0,.5-8l-16-32A8,8,0,0,0,104,64a40,40,0,0,0-40,40,88.1,88.1,0,0,0,88,88,40,40,0,0,0,40-40A8,8,0,0,0,187.58,144.84ZM152,176a72.08,72.08,0,0,1-72-72A24,24,0,0,1,99.29,80.46l11.48,23L101,118a8,8,0,0,0-.73,7.51,56.47,56.47,0,0,0,30.15,30.15A8,8,0,0,0,138,155l14.61-9.74,23,11.48A24,24,0,0,1,152,176ZM128,24A104,104,0,0,0,36.18,176.88L24.83,210.93a16,16,0,0,0,20.24,20.24l34.05-11.35A104,104,0,1,0,128,24Zm0,192a87.87,87.87,0,0,1-44.06-11.81,8,8,0,0,0-6.54-.67L40,216,52.47,178.6a8,8,0,0,0-.66-6.54A88,88,0,1,1,128,216Z"></path></svg>
                                        </a>
                                    @endif
                                    <a href="{{ route('storefront.contact') }}" class="tgz-footer__social-btn" aria-label="Hubungi Kami {{ $brand }}">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="1em" height="1em" fill="currentColor" viewBox="0 0 256 256" aria-hidden="true"><path d="M224,48H32a8,8,0,0,0-8,8V192a16,16,0,0,0,16,16H216a16,16,0,0,0,16-16V56A8,8,0,0,0,224,48Zm-96,85.15L52.57,64H203.43ZM98.71,128,40,181.81V74.19Zm11.84,10.85,12,11.05a8,8,0,0,0,10.82,0l12-11.05,58,53.15H52.57ZM157.29,128,216,74.18V181.82Z"></path></svg>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

            </div>

            {{-- Copyright Bar --}}
            <div class="tgz-footer__bottom">
                <p>Copyright © {{ date('Y') }} {{ $brand }}. All Rights Reserved.</p>
            </div>
        </div>

    </div>
</footer>
