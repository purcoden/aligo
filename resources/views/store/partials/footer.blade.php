@php
    $page = $page ?? '';

    $wa = config('storefront.whatsapp.link');
    $legalItems = collect(config('storefront.legal'))->where('enabled', true);
    $bizLegal = config('storefront.business_legal');
    $bottomNav = collect(config('storefront.bottom_nav'))->where('enabled', true);

    $socials = collect([
        ['icon' => 'instagram', 'label' => 'Instagram', 'href' => config('storefront.instagram')],
        ['icon' => 'facebook', 'label' => 'Facebook', 'href' => config('storefront.facebook')],
        ['icon' => 'tiktok', 'label' => 'TikTok', 'href' => config('storefront.tiktok')],
        ['icon' => 'whatsapp', 'label' => 'WhatsApp', 'href' => $wa],
        ['icon' => 'youtube', 'label' => 'YouTube', 'href' => config('storefront.youtube')],
    ])->filter(fn($s) => filled($s['href']));
@endphp

<footer class="ag-footer">
    {{-- Wave melengkung di tepi atas footer (teknik XINNSTORE: satu <path> SVG inline, warna = warna footer). --}}
    <svg class="ag-footer__wave" viewBox="0 130 1440 270" preserveAspectRatio="none" aria-hidden="true" focusable="false"><path d="M 0,400 C 0,400 0,200 0,200 C 40.35,243 80.7,286 135,268 C 189.3,250 257.56,170.97 311,159 C 364.44,147.03 403.08,202.11 452,207 C 500.92,211.89 560.14,166.59 626,169 C 691.86,171.41 764.37,221.54 826,248 C 887.63,274.46 938.37,277.24 985,246 C 1031.63,214.76 1074.13,149.51 1122,137 C 1169.87,124.49 1223.11,164.71 1277,184 C 1330.89,203.29 1385.45,201.64 1440,200 C 1440,200 1440,400 1440,400 Z"/></svg>
    <div class="ag-shell">
        <div class="ag-footer__top" style="display: flex; justify-content: center; text-align: center;">
            <div class="ag-footer__brand"
                style="display: flex; flex-direction: column; align-items: center; text-align: center; max-width: 600px; margin: 0 auto;">

                {{-- 1. Logo --}}
                <img src="{{ asset('assets/images/general/logo.webp') }}" alt="{{ config('storefront.brand') }}"
                    width="360" height="324" loading="lazy" decoding="async"
                    style="max-width: 120px; width: 100%; height: auto; margin-bottom: 16px;">

                {{-- 2. Short Description --}}
                <p style="font-size: 1.15rem; line-height: 1.6; margin-bottom: 20px;">
                    {{ config('storefront.tagline') }}
                </p>

                {{-- 3. Sosial Media --}}
                <div class="ag-social" style="display: flex; justify-content: center; gap: 12px; margin-bottom: 20px;">
                    @foreach ($socials as $social)
                        <a href="{{ $social['href'] }}" target="_blank" rel="noopener"
                            aria-label="{{ $social['label'] }}">
                            <x-ag-icon :name="$social['icon']" />
                        </a>
                    @endforeach
                </div>

                {{-- 4. Syarat & Ketentuan dan Kebijakan Privasi (Disamakan opacity-nya dengan short desc) --}}
                <div class="ag-footer__legal-links"
                    style="display: flex; justify-content: center; gap: 20px; flex-wrap: wrap;">
                    @if ($legalItems->isNotEmpty())
                        @foreach ($legalItems as $legal)
                            <a href="{{ $legal['href'] }}"
                                style="text-decoration: underline; color: inherit; opacity: 0.75;">{{ $legal['label'] }}</a>
                        @endforeach
                    @else
                        <a href="#" style="text-decoration: underline; color: inherit; opacity: 0.75;">Syarat &
                            Ketentuan</a>
                        <a href="#" style="text-decoration: underline; color: inherit; opacity: 0.75;">Kebijakan
                            Privasi</a>
                    @endif
                </div>

            </div>
        </div>

        {{-- Legalitas & Informasi Usaha: data dari dokumen OSS (lihat config/storefront.php). --}}
        @if (!empty($bizLegal['enabled']) && filled($bizLegal['items'] ?? null))
            <section class="ag-bizlegal" aria-labelledby="bizlegal-title">
                <h2 id="bizlegal-title" class="ag-bizlegal__title">Legalitas &amp; Informasi Usaha</h2>
                <dl class="ag-bizlegal__list">
                    @if (filled($bizLegal['penyelenggara'] ?? null))
                        <div class="ag-bizlegal__item">
                            <dt>Penyelenggara</dt>
                            <dd>{{ $bizLegal['penyelenggara'] }}</dd>
                        </div>
                    @endif
                    @foreach ($bizLegal['items'] as $row)
                        <div class="ag-bizlegal__item">
                            <dt>{{ $row['label'] }}</dt>
                            <dd>{{ $row['value'] }}@if (!empty($row['note']))<small>{{ $row['note'] }}</small>@endif</dd>
                        </div>
                    @endforeach
                </dl>
                @if (filled($bizLegal['issuers'] ?? null))
                    <ul class="ag-bizlegal__issuers" aria-label="Instansi penerbit dokumen">
                        @foreach ($bizLegal['issuers'] as $issuer)
                            <li class="ag-bizlegal__issuer">
                                <span class="ag-bizlegal__logo ag-bizlegal__logo--{{ $issuer['tile'] }}">
                                    <img src="{{ asset($issuer['logo']) }}" alt="Logo {{ $issuer['name'] }}"
                                        width="{{ $issuer['width'] }}" height="{{ $issuer['height'] }}"
                                        loading="lazy" decoding="async">
                                </span>
                                <span class="ag-bizlegal__issuer-text">
                                    <strong>{{ $issuer['name'] }}</strong>
                                    <small>{{ $issuer['doc'] }}</small>
                                </span>
                            </li>
                        @endforeach
                    </ul>
                    @if (filled($bizLegal['issuers_note'] ?? null))
                        <p class="ag-bizlegal__note">{{ $bizLegal['issuers_note'] }}</p>
                    @endif
                @endif
                @if (filled($bizLegal['note'] ?? null))
                    <p class="ag-bizlegal__note">{{ $bizLegal['note'] }}</p>
                @endif
            </section>
        @endif

        {{-- Copyright --}}
        <div class="ag-footer__bottom text-center"
            style="display: flex; justify-content: center; align-items: center; text-align: center; margin-top: 28px; font-size: 16px; width: 100%;">
            <span>&copy; {{ date('Y') }} {{ config('storefront.brand') }}. All rights Reserved.</span>
        </div>
    </div>
</footer>

@if ($bottomNav->isNotEmpty())
    <nav class="ag-bottombar ag-bottombar--{{ $bottomNav->count() }}" aria-label="Navigasi cepat">
        @foreach ($bottomNav as $tab)
            <a href="{{ $tab['href'] }}"
                class="ag-tab{{ !empty($tab['main']) ? ' ag-tab--main' : '' }}{{ $page === $tab['key'] && empty($tab['main']) ? ' is-active' : '' }}">
                @if (!empty($tab['main']))
                    <span class="ag-tab__fab"><x-ag-icon :name="$tab['icon']" /></span>
                @else
                    <x-ag-icon :name="$tab['icon']" />
                @endif
                <span>{{ $tab['label'] }}</span>
            </a>
        @endforeach
    </nav>
@endif
