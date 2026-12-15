{{--
    Menu dashboard. Dirender dua kali dari satu sumber (App\Support\DashboardNav):
    di sidebar desktop/tablet ($variant = 'side') dan di drawer mobile
    ($variant = 'drawer', tautan diberi data-role="mobile-drawer-link" supaya
    ALIGO-ui.js menutup drawer saat tautan diketuk).
--}}
@php
    $variant = $variant ?? 'side';
    $groups  = \App\Support\DashboardNav::groups();
@endphp

<nav class="ag-dash-nav" aria-label="{{ $variant === 'drawer' ? 'Menu dashboard (mobile)' : 'Menu dashboard' }}">
    @foreach ($groups as $group)
        <div class="ag-dash-nav__group">
            <p class="ag-dash-nav__label">{{ $group['label'] }}</p>

            @foreach ($group['items'] as $item)
                <a href="{{ $item['href'] }}"
                   class="ag-dash-nav__link{{ $item['active'] ? ' is-active' : '' }}"
                   title="{{ $item['label'] }}"
                   @if ($item['active']) aria-current="page" @endif
                   @if ($item['external']) target="_blank" rel="noopener" @endif
                   @if ($variant === 'drawer') data-role="mobile-drawer-link" @endif>
                    <x-ag-icon :name="$item['icon']" />
                    <span class="ag-dash-nav__text">{{ $item['label'] }}</span>
                </a>
            @endforeach
        </div>
    @endforeach
</nav>
