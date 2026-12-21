{{-- Unified ALIGO Global Mobile Bottom Navigation + Top Up Center Menu Overlay --}}
@php
    $isHome = request()->routeIs('storefront.home', 'home');
    $isInvoices = request()->routeIs('storefront.invoices*');
    $isOrders = request()->routeIs('storefront.dashboard.history', 'storefront.payment-confirmation*');
    $isAccount = request()->routeIs('storefront.login', 'storefront.register', 'storefront.dashboard.index', 'storefront.dashboard.profile*');
    $isCustomer = auth('customer')->check();
    $ordersUrl = $isCustomer ? route('storefront.dashboard.history') : route('storefront.payment-confirmation');
    $accountUrl = $isCustomer ? route('storefront.dashboard.index') : route('storefront.login');
@endphp

<div class="tgz-msheet-backdrop" id="tgz-msheet-backdrop" aria-hidden="true"></div>

<div class="tgz-msheet" id="tgz-msheet" role="dialog" aria-modal="true" aria-labelledby="tgz-msheet-title" aria-hidden="true" inert>
    <h2 class="tgz-msheet__sr-title" id="tgz-msheet-title">Menu Top Up ALIGO</h2>

    <button type="button" class="tgz-msheet__close" id="tgz-msheet-close" aria-label="Tutup menu">
        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <line x1="18" y1="6" x2="6" y2="18"></line>
            <line x1="6" y1="6" x2="18" y2="18"></line>
        </svg>
    </button>

    <div class="tgz-msheet__body">
        @include('store.partials.tgz-menu-items', ['includeTopupShortcuts' => true])
    </div>
</div>

<nav class="tgz-mnav" aria-label="Navigasi mobile">
    {{-- Center Floating Magenta Grid Button (exact h-12 w-12 -top-3 bg-custom-primary rounded-full) --}}
    <button type="button"
            class="tgz-mnav__fab"
            id="tgz-mnav-toggle"
            aria-label="Buka menu navigasi"
            aria-controls="tgz-msheet"
            aria-expanded="false">
        <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <circle cx="12" cy="5" r="1"></circle>
            <circle cx="19" cy="5" r="1"></circle>
            <circle cx="5" cy="5" r="1"></circle>
            <circle cx="12" cy="12" r="1"></circle>
            <circle cx="19" cy="12" r="1"></circle>
            <circle cx="5" cy="12" r="1"></circle>
            <circle cx="12" cy="19" r="1"></circle>
            <circle cx="19" cy="19" r="1"></circle>
            <circle cx="5" cy="19" r="1"></circle>
        </svg>
    </button>

    <div class="tgz-mnav__row">
        {{-- 1. Beranda --}}
        <a href="{{ route('storefront.home') }}" class="tgz-mnav__item{{ $isHome ? ' is-active' : '' }}" @if ($isHome) aria-current="page" @endif>
            <span class="tgz-mnav__icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
            </span>
            <span class="tgz-mnav__label">Topup</span>
        </a>

        {{-- 2. Cek Transaksi --}}
        <a href="{{ route('storefront.invoices') }}" class="tgz-mnav__item{{ $isInvoices ? ' is-active' : '' }}" @if ($isInvoices) aria-current="page" @endif>
            <span class="tgz-mnav__icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z"/><path d="M16 8h-6a2 2 0 1 0 0 4h4a2 2 0 1 1 0 4H8"/><path d="M12 17.5v-11"/></svg>
            </span>
            <span class="tgz-mnav__label">Cek Transaksi</span>
        </a>

        {{-- 3. Center Spacer Slot --}}
        <span class="tgz-mnav__center-slot" aria-hidden="true"></span>

        {{-- 4. Pesanan --}}
        <a href="{{ $ordersUrl }}" class="tgz-mnav__item{{ $isOrders ? ' is-active' : '' }}" @if ($isOrders) aria-current="page" @endif>
            <span class="tgz-mnav__icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="8" cy="21" r="1"/><circle cx="19" cy="21" r="1"/><path d="M2.05 2.05h2l2.66 12.42a2 2 0 0 0 2 1.58h9.78a2 2 0 0 0 1.95-1.57l1.65-7.43H5.12"/></svg>
            </span>
            <span class="tgz-mnav__label">Pesanan</span>
        </a>

        {{-- 5. Akun --}}
        <a href="{{ $accountUrl }}" class="tgz-mnav__item{{ $isAccount ? ' is-active' : '' }}" @if ($isAccount) aria-current="page" @endif>
            <span class="tgz-mnav__icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
            </span>
            <span class="tgz-mnav__label">Akun</span>
        </a>
    </div>
</nav>

<script nonce="{{ request()->attributes->get('csp_nonce') }}">
(function () {
    var toggle = document.getElementById('tgz-mnav-toggle');
    var sheet = document.getElementById('tgz-msheet');
    var backdrop = document.getElementById('tgz-msheet-backdrop');
    var closeBtn = document.getElementById('tgz-msheet-close');
    if (!toggle || !sheet || !backdrop) return;

    function setOpen(open) {
        if (!open && sheet.contains(document.activeElement)) {
            toggle.focus();
        }
        sheet.classList.toggle('is-open', open);
        backdrop.classList.toggle('is-open', open);
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        sheet.setAttribute('aria-hidden', open ? 'false' : 'true');
        sheet.inert = !open;
        backdrop.setAttribute('aria-hidden', open ? 'false' : 'true');
        document.body.style.overflow = open ? 'hidden' : '';
    }

    toggle.addEventListener('click', function () {
        setOpen(!sheet.classList.contains('is-open'));
    });
    backdrop.addEventListener('click', function () { setOpen(false); });
    if (closeBtn) closeBtn.addEventListener('click', function () { setOpen(false); });
    sheet.querySelectorAll('[data-msheet-close-on-click]').forEach(function (el) {
        el.addEventListener('click', function () { setOpen(false); });
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && sheet.classList.contains('is-open')) setOpen(false);
    });
})();
</script>
