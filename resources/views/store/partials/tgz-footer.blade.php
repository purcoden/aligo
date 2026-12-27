{{-- Unified ALIGO Storefront Footer --}}
@php
    $brand = config('storefront.brand', 'ALIGO');
    $waLink = config('storefront.whatsapp.link');
    $igLink = config('storefront.instagram', 'https://www.instagram.com/aligo.topup');
    $email = config('storefront.email', 'halo@aligo.id');
    $assetVer = static fn (string $path) => is_file($p = public_path($path)) ? '?v=' . filemtime($p) : '';
@endphp

<div class="aligo-footer-art" aria-hidden="true">
    <picture>
        <source media="(max-width: 768px)"
                srcset="{{ \App\Support\Media::publicUrl('assets/images/footer-aligo-flames-mobile.webp') . $assetVer('assets/images/footer-aligo-flames-mobile.webp') }}"
                width="768" height="232">
        <img src="{{ \App\Support\Media::publicUrl('assets/images/footer-aligo-flames.webp') . $assetVer('assets/images/footer-aligo-flames.webp') }}"
             alt=""
             width="1440"
             height="435"
             loading="lazy"
             decoding="async"
             draggable="false">
    </picture>
</div>

<footer class="tgz-footer aligo-footer" aria-label="Footer {{ $brand }}">
    <div class="aligo-footer__inner">
        <div class="aligo-footer__grid">

            {{-- Kolom 1: Logo & Deskripsi ALIGO --}}
            <div class="aligo-footer__brand">
                <a href="{{ route('storefront.home') }}" class="aligo-footer__logo" aria-label="{{ $brand }} Top Up">
                    <img src="{{ \App\Support\Media::publicUrl('assets/images/logo/logo-aligo-240.webp') }}"
                         srcset="{{ \App\Support\Media::publicUrl('assets/images/logo/logo-aligo-240.webp') }} 240w, {{ \App\Support\Media::publicUrl('assets/images/logo/logo-aligo-480.webp') }} 480w"
                         sizes="154px"
                         alt="{{ $brand }}"
                         width="154"
                         height="44"
                         loading="lazy"
                         decoding="async"
                         draggable="false">
                </a>
                <p class="aligo-footer__desc">
                    {{ $brand }} adalah Platform Top Up Game, Pulsa, Paket Data, dan Voucher Digital Terlengkap, Cepat, dan Terpercaya di Indonesia. Dapatkan pengisian produk favorit Anda dengan proses otomatis 24 jam serta metode pembayaran yang mudah dan aman.
                </p>
                <div class="aligo-footer__socials">
                    @if (filled($igLink))
                        <a href="{{ $igLink }}" target="_blank" rel="noopener noreferrer" class="aligo-footer__social" aria-label="Instagram {{ $brand }}">
                            <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect width="20" height="20" x="2" y="2" rx="5" ry="5"/><path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z"/><line x1="17.5" x2="17.51" y1="6.5" y2="6.5"/></svg>
                        </a>
                    @endif
                    <a href="https://www.tiktok.com/@alieee27_" target="_blank" rel="noopener noreferrer" class="aligo-footer__social" aria-label="TikTok {{ $brand }}">
                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M19.59 6.69a4.83 4.83 0 0 1-3.77-4.25V2h-3.45v13.67a2.89 2.89 0 0 1-2.88 2.5 2.89 2.89 0 0 1-2.89-2.89 2.89 2.89 0 0 1 2.89-2.89c.28 0 .54.04.79.1V9.01a6.33 6.33 0 0 0-.79-.05 6.34 6.34 0 0 0-6.34 6.34 6.34 6.34 0 0 0 6.34 6.34 6.34 6.34 0 0 0 6.33-6.34V8.69a8.18 8.18 0 0 0 4.78 1.52V6.76a4.85 4.85 0 0 1-1.01-.07z"/></svg>
                    </a>
                    <a href="mailto:{{ $email }}" class="aligo-footer__social" aria-label="Email {{ $brand }}">
                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect width="20" height="16" x="2" y="4" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>
                    </a>
                </div>
            </div>

            {{-- Kolom 2: Butuh Bantuan ? (Tombol Chat WhatsApp + Jam Operasional) --}}
            <div class="aligo-footer__col aligo-footer__col--help">
                <h3 class="aligo-footer__heading">Butuh Bantuan ?</h3>
                @if (filled($waLink))
                    <a href="{{ $waLink }}" target="_blank" rel="noopener noreferrer" class="aligo-footer__wa-card">
                        <span class="aligo-footer__wa-left">
                            <span class="aligo-footer__wa-icon" aria-hidden="true">
                                <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="currentColor" viewBox="0 0 256 256"><path d="M187.58,144.84l-32-16a8,8,0,0,0-8,.5l-14.69,9.8a40.55,40.55,0,0,1-16-16l9.8-14.69a8,8,0,0,0,.5-8l-16-32A8,8,0,0,0,104,64a40,40,0,0,0-40,40,88.1,88.1,0,0,0,88,88,40,40,0,0,0,40-40A8,8,0,0,0,187.58,144.84ZM152,176a72.08,72.08,0,0,1-72-72A24,24,0,0,1,99.29,80.46l11.48,23L101,118a8,8,0,0,0-.73,7.51,56.47,56.47,0,0,0,30.15,30.15A8,8,0,0,0,138,155l14.61-9.74,23,11.48A24,24,0,0,1,152,176ZM128,24A104,104,0,0,0,36.18,176.88L24.83,210.93a16,16,0,0,0,20.24,20.24l34.05-11.35A104,104,0,1,0,128,24Zm0,192a87.87,87.87,0,0,1-44.06-11.81,8,8,0,0,0-6.54-.67L40,216,52.47,178.6a8,8,0,0,0-.66-6.54A88,88,0,1,1,128,216Z"/></svg>
                            </span>
                            <span class="aligo-footer__wa-label">Chat WhatsApp</span>
                        </span>
                        <svg class="aligo-footer__wa-chevron" xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                    </a>
                @endif
                <p class="aligo-footer__hours">
                    <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                    <span>Jam Operasional: 08:00 - 23:00 WIB</span>
                </p>
                <div class="aligo-footer__links aligo-footer__links--compact">
                    <a href="{{ route('storefront.faq') }}">Pertanyaan Umum (FAQ)</a>
                    <a href="{{ route('storefront.contact') }}">Hubungi Kami</a>
                </div>
            </div>

            {{-- Kolom 3: Menu --}}
            <div class="aligo-footer__col">
                <h3 class="aligo-footer__heading">Menu</h3>
                <nav class="aligo-footer__links" aria-label="Menu Footer">
                    <a href="{{ route('storefront.home') }}">Beranda Top Up</a>
                    <a href="{{ route('storefront.invoices') }}">Cek Transaksi</a>
                    <a href="{{ route('storefront.leaderboard') }}">Papan Peringkat</a>
                    <a href="{{ route('storefront.articles.index') }}">Berita &amp; Informasi</a>
                    <a href="{{ route('storefront.calculator.winrate') }}">Kalkulator Win Rate</a>
                    <a href="{{ route('storefront.calculator.magic-wheel') }}">Kalkulator Magic Wheel</a>
                    <a href="{{ route('storefront.calculator.zodiac') }}">Kalkulator Zodiac</a>
                </nav>
            </div>

            {{-- Kolom 4: Kemitraan & Legal --}}
            <div class="aligo-footer__col">
                <h3 class="aligo-footer__heading">Kemitraan &amp; Legal</h3>
                <nav class="aligo-footer__links" aria-label="Kemitraan dan Legal">
                    <a href="{{ route('storefront.payment-confirmation') }}">Konfirmasi Pembayaran</a>
                    <a href="{{ route('storefront.h2h') }}">Mitra H2H &amp; API</a>
                    <a href="{{ route('storefront.referral') }}">Program Referral ALIGO</a>
                    <a href="{{ route('storefront.privacy') }}">Kebijakan Privasi</a>
                    <a href="{{ route('storefront.terms') }}">Syarat &amp; Ketentuan</a>
                    <a href="{{ route('storefront.refund') }}">Kebijakan Refund</a>
                </nav>
            </div>

        </div>

        <div class="aligo-footer__bottom">
            <p>Copyright &copy; {{ date('Y') }} {{ $brand }}. All Rights Reserved.</p>
        </div>
    </div>
</footer>
