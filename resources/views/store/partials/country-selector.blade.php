{{-- Country Selector Navbar — pojok kanan atas navbar (Desktop & Mobile).
     Format: ID / IDR, MY / MYR, TH / THB, SG / SGD, JP / JPY, KR / KRW. --}}
@php
    $activeCountry = \App\Support\UserCountryResolver::resolve(request());
    $countryOptions = \App\Support\UserCountryResolver::options();
@endphp
<div class="ag-country-sel"
     id="ag-country-selector"
     data-active-country="{{ $activeCountry['code'] }}"
     data-active-currency="{{ $activeCountry['currency'] }}"
     data-country-source="{{ $activeCountry['source'] }}"
     data-is-manual="{{ $activeCountry['is_manual'] ? 'true' : 'false' }}"
     data-endpoint="{{ route('storefront.country.set') }}">
    <button type="button"
            class="ag-country-sel__btn"
            id="ag-country-trigger"
            aria-haspopup="menu"
            aria-expanded="false"
            aria-controls="ag-country-menu"
            aria-label="Pilih negara dan mata uang ({{ $activeCountry['label'] }})">
        @include('store.partials.country-flag-icon', ['code' => $activeCountry['code']])
        <span class="ag-country-sel__code" data-role="ag-country-label">{{ $activeCountry['label'] }}</span>
        <svg class="ag-country-sel__caret" viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <polyline points="6 9 12 15 18 9"></polyline>
        </svg>
    </button>

    <div class="ag-country-sel__menu" id="ag-country-menu" role="menu" aria-label="Pilih Negara dan Mata Uang" hidden>
        <div class="ag-country-sel__header">Pilih Negara &amp; Mata Uang</div>
        @foreach ($countryOptions as $opt)
            @php $isCurrent = $opt['code'] === $activeCountry['code']; @endphp
            <button type="button"
                    class="ag-country-sel__item{{ $isCurrent ? ' is-active' : '' }}"
                    role="menuitemradio"
                    aria-checked="{{ $isCurrent ? 'true' : 'false' }}"
                    data-country-option="{{ $opt['code'] }}"
                    data-currency-option="{{ $opt['currency'] }}">
                @include('store.partials.country-flag-icon', ['code' => $opt['code']])
                <span class="ag-country-sel__item-info">
                    <strong>{{ $opt['name'] }}</strong>
                    <small>{{ $opt['label'] }}</small>
                </span>
                @if ($isCurrent)
                    <svg class="ag-country-sel__check" viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <polyline points="20 6 9 17 4 12"></polyline>
                    </svg>
                @endif
            </button>
        @endforeach
    </div>
</div>

<script nonce="{{ request()->attributes->get('csp_nonce') }}">
(function () {
    var root = document.getElementById('ag-country-selector');
    var trigger = document.getElementById('ag-country-trigger');
    var menu = document.getElementById('ag-country-menu');
    if (!root || !trigger || !menu) return;

    var endpoint = root.getAttribute('data-endpoint');
    var activeCode = root.getAttribute('data-active-country') || 'ID';
    var isManual = root.getAttribute('data-is-manual') === 'true';

    function csrfToken() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    function setOpen(open) {
        root.classList.toggle('is-open', open);
        trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
        menu.hidden = !open;
    }

    function saveCountry(code, reloadAfter) {
        if (!endpoint || !code) return;
        try { localStorage.setItem('aligo_country_manual', code); } catch (e) {}
        fetch(endpoint, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken()
            },
            body: JSON.stringify({ country: code })
        })
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(function (data) {
            if (data && data.persisted && reloadAfter) {
                window.location.reload();
            }
        })
        .catch(function () {});
    }

    trigger.addEventListener('click', function (e) {
        e.stopPropagation();
        setOpen(menu.hidden);
    });

    menu.addEventListener('click', function (e) {
        var item = e.target.closest('[data-country-option]');
        if (!item) return;
        var chosen = item.getAttribute('data-country-option');
        setOpen(false);
        if (!chosen) return;
        if (chosen === activeCode && isManual) return;
        saveCountry(chosen, true);
    });

    document.addEventListener('click', function (e) {
        if (!menu.hidden && !root.contains(e.target)) {
            setOpen(false);
        }
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !menu.hidden) {
            setOpen(false);
            trigger.focus();
        }
    });

    // Sinkronisasi awal non-intrusif: bila user belum punya cookie/session manual
    // tapi sebelumnya sudah memilih manual di localStorage, pulihkan pilihan manualnya.
    if (!isManual) {
        try {
            var stored = (localStorage.getItem('aligo_country_manual') || '').toUpperCase();
            if (stored && ['ID', 'MY', 'TH', 'SG', 'JP', 'KR'].indexOf(stored) !== -1 && stored !== activeCode) {
                saveCountry(stored, true);
            }
        } catch (e) {}
    }
})();
</script>
