@php
    $page = $page ?? '';

    $wa = config('storefront.whatsapp.link');
    $legalItems = collect(config('storefront.legal'))->where('enabled', true);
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
    <div class="ag-shell">
        <div class="ag-footer__top" style="display: flex; justify-content: center; text-align: center;">
            <div class="ag-footer__brand"
                style="display: flex; flex-direction: column; align-items: center; text-align: center; max-width: 600px; margin: 0 auto;">

                {{-- 1. Logo --}}
                <img src="{{ asset('assets/images/general/logo.webp') }}" alt="{{ config('storefront.brand') }}"
                    width="180" height="120" loading="lazy" decoding="async"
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

        {{-- Copyright --}}
        <div class="ag-footer__bottom text-center"
            style="display: flex; justify-content: center; align-items: center; text-align: center; margin-top: 28px; font-size: 16px; width: 100%;">
            <span>&copy; {{ date('Y') }} {{ config('storefront.brand') }}. Allrights Reserved.</span>
        </div>
    </div>
</footer>

<a href="{{ $wa }}" target="_blank" rel="noopener" class="ag-wa" aria-label="Chat admin lewat WhatsApp">
    <x-ag-icon name="whatsapp" />
</a>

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
