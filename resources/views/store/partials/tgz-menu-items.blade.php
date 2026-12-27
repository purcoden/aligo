{{-- Shared Top Up Ecosystem Menu Items (Desktop: 6 additional pages; Mobile: 10 pages incl. FITUR TOP UP) --}}
@if (!empty($includeTopupShortcuts))
<div class="tgz-menu-group">
    <p class="tgz-menu-group__title">FITUR TOP UP</p>
    <div class="tgz-menu-grid">
        <a href="{{ route('storefront.leaderboard') }}" class="tgz-menu-card{{ request()->routeIs('storefront.leaderboard') ? ' is-active' : '' }}">
            <span class="tgz-menu-card__icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9H4.5a2.5 2.5 0 0 1 0-5H6"/><path d="M18 9h1.5a2.5 2.5 0 0 0 0-5H18"/><path d="M4 22h16"/><path d="M10 14.66V17c0 .55-.47.98-.97 1.21C7.85 18.75 7 20.24 7 22"/><path d="M14 14.66V17c0 .55.47.98.97 1.21C16.15 18.75 17 20.24 17 22"/><path d="M18 2H6v7a6 6 0 0 0 12 0V2Z"/></svg>
            </span>
            <span class="tgz-menu-card__label">Papan Peringkat</span>
        </a>

        <a href="{{ route('storefront.calculator.winrate') }}" class="tgz-menu-card{{ request()->routeIs('storefront.calculator.winrate') ? ' is-active' : '' }}">
            <span class="tgz-menu-card__icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="16" height="20" x="4" y="2" rx="2"/><line x1="8" x2="16" y1="6" y2="6"/><line x1="16" x2="16" y1="14" y2="18"/><path d="M16 10h.01"/><path d="M12 10h.01"/><path d="M8 10h.01"/><path d="M12 14h.01"/><path d="M8 14h.01"/><path d="M12 18h.01"/><path d="M8 18h.01"/></svg>
            </span>
            <span class="tgz-menu-card__label">Kalkulator Win Rate</span>
        </a>

        <a href="{{ route('storefront.calculator.magic-wheel') }}" class="tgz-menu-card{{ request()->routeIs('storefront.calculator.magic-wheel') ? ' is-active' : '' }}">
            <span class="tgz-menu-card__icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="3"/><path d="M12 2v7"/><path d="M12 15v7"/><path d="m4.93 4.93 4.95 4.95"/><path d="m14.12 14.12 4.95 4.95"/></svg>
            </span>
            <span class="tgz-menu-card__label">Kalkulator Magic Wheel</span>
        </a>

        <a href="{{ route('storefront.calculator.zodiac') }}" class="tgz-menu-card{{ request()->routeIs('storefront.calculator.zodiac') ? ' is-active' : '' }}">
            <span class="tgz-menu-card__icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m12 3-1.912 5.813a2 2 0 0 1-1.275 1.275L3 12l5.813 1.912a2 2 0 0 1 1.275 1.275L12 21l1.912-5.813a2 2 0 0 1 1.275-1.275L21 12l-5.813-1.912a2 2 0 0 1-1.275-1.275L12 3Z"/></svg>
            </span>
            <span class="tgz-menu-card__label">Kalkulator Zodiac</span>
        </a>
    </div>
</div>
@endif

<div class="tgz-menu-group">
    <p class="tgz-menu-group__title">PEMBAYARAN &amp; BANTUAN</p>
    <div class="tgz-menu-grid">
        <a href="{{ route('storefront.payment-confirmation') }}" class="tgz-menu-card{{ request()->routeIs('storefront.payment-confirmation*') ? ' is-active' : '' }}">
            <span class="tgz-menu-card__icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="20" height="14" x="2" y="5" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
            </span>
            <span class="tgz-menu-card__label">Konfirmasi Pembayaran</span>
        </a>

        <a href="{{ route('storefront.faq') }}" class="tgz-menu-card{{ request()->routeIs('storefront.faq') ? ' is-active' : '' }}">
            <span class="tgz-menu-card__icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg>
            </span>
            <span class="tgz-menu-card__label">FAQ</span>
        </a>

        <a href="{{ route('storefront.contact') }}" class="tgz-menu-card{{ request()->routeIs('storefront.contact') ? ' is-active' : '' }}">
            <span class="tgz-menu-card__icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 14h3a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-7a9 9 0 0 1 18 0v7a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h3"/></svg>
            </span>
            <span class="tgz-menu-card__label">Bantuan &amp; Kontak</span>
        </a>

        <a href="{{ route('storefront.h2h') }}" class="tgz-menu-card{{ request()->routeIs('storefront.h2h') ? ' is-active' : '' }}" @if (request()->routeIs('storefront.h2h')) aria-current="page" @endif>
            <span class="tgz-menu-card__icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="3" width="8" height="7" rx="1.5"/><rect x="14" y="14" width="8" height="7" rx="1.5"/><path d="M10 6.5h4a2 2 0 0 1 2 2V14"/><path d="M14 17.5h-4a2 2 0 0 1-2-2V10"/></svg>
            </span>
            <span class="tgz-menu-card__label">Mitra H2H &amp; API</span>
        </a>
    </div>
</div>

<div class="tgz-menu-group">
    <p class="tgz-menu-group__title">INFORMASI &amp; LEGAL</p>
    <div class="tgz-menu-grid">
        <a href="{{ route('storefront.articles.index') }}" class="tgz-menu-card{{ request()->routeIs('storefront.articles.*') ? ' is-active' : '' }}" @if (request()->routeIs('storefront.articles.*')) aria-current="page" @endif>
            <span class="tgz-menu-card__icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 22h16a2 2 0 0 0 2-2V4a2 2 0 0 0-2-2H8a2 2 0 0 0-2 2v16a2 2 0 0 1-2 2Zm0 0a2 2 0 0 1-2-2v-9c0-1.1.9-2 2-2h2"/><path d="M18 14h-8"/><path d="M15 18h-5"/><path d="M10 6h8v4h-8V6Z"/></svg>
            </span>
            <span class="tgz-menu-card__label">Artikel</span>
        </a>

        <a href="{{ route('storefront.privacy') }}" class="tgz-menu-card{{ request()->routeIs('storefront.privacy') ? ' is-active' : '' }}">
            <span class="tgz-menu-card__icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><path d="m9 12 2 2 4-4"/></svg>
            </span>
            <span class="tgz-menu-card__label">Kebijakan Privasi</span>
        </a>

        <a href="{{ route('storefront.terms') }}" class="tgz-menu-card{{ request()->routeIs('storefront.terms') ? ' is-active' : '' }}">
            <span class="tgz-menu-card__icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
            </span>
            <span class="tgz-menu-card__label">Syarat &amp; Ketentuan</span>
        </a>

        <a href="{{ route('storefront.refund') }}" class="tgz-menu-card{{ request()->routeIs('storefront.refund') ? ' is-active' : '' }}">
            <span class="tgz-menu-card__icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/></svg>
            </span>
            <span class="tgz-menu-card__label">Kebijakan Refund</span>
        </a>
    </div>
</div>
