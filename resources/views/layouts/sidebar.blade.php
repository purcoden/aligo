<div class="loader-wrapper">
    <div class="loader_24"></div>
</div>
@php
    $currentUser = Auth::user();
    $adminAvatarUrl = asset('assets/images/avatar/admin-3d-avatar.webp');
    $userData = [
        'id' => $currentUser->id,
        'name' => $currentUser->name,
        'email' => $currentUser->email,
        'phone' => $currentUser->phone ?? '',
        'role_id' => $currentUser->role_id ?? '',
        'role' => $currentUser->role?->name ?? '',
    ];
    $userPerms = DB::table('role_permissions')
        ->join('modules', 'role_permissions.module_id', '=', 'modules.id')
        ->where('role_id', auth()->user()->role_id)
        ->where('modules.slug', 'users')
        ->first();

    $canKatalog = $currentUser->hasAccess('services', 'view')
        || $currentUser->hasAccess('service-categories', 'view')
        || $currentUser->hasAccess('catalog-filters', 'view');

    $canOperasional = $currentUser->hasAccess('transactions', 'view')
        || $currentUser->hasAccess('customers', 'view')
        || $currentUser->hasAccess('affiliates', 'view')
        || $currentUser->hasAccess('vouchers', 'view')
        || $currentUser->hasAccess('banners', 'view')
        || $currentUser->hasAccess('articles', 'view');

    $canPengaturan = $currentUser->hasAccess('manual-transfer', 'view')
        || $currentUser->hasAccess('payment-settings', 'view')
        || $currentUser->hasAccess('users', 'view')
        || $currentUser->hasAccess('roles', 'view')
        || $currentUser->hasAccess('seo', 'view')
        || $currentUser->hasAccess('maintenance', 'view');
@endphp
<script nonce="{{ request()->attributes->get('csp_nonce') }}">
    // Terapkan preferensi sidebar desktop di <html> sebelum first paint (kebal reset body.className dari customizer.js)
    (function () {
        try {
            if (window.innerWidth >= 1024 && localStorage.getItem('aligo_admin_sidebar') === 'collapsed') {
                document.documentElement.classList.add('aligo-sidebar-collapsed');
            }
        } catch (e) {}
    })();
</script>
<nav id="aligoAdminSidebar" aria-label="Navigasi Admin">
    {{-- Identitas admin ringkas tanpa area logo/branding ALIGO --}}
    <div class="app-logo aligo-sidebar-head">
        <div class="aligo-sidebar-identity d-flex align-items-center">
            <div class="aligo-sidebar-avatar position-relative flex-shrink-0" title="{{ $currentUser->name ?? 'Admin' }} ({{ $currentUser->role->name ?? 'Administrator' }})">
                <img src="{{ $adminAvatarUrl }}" alt="{{ $currentUser->name ?? 'Admin' }}" width="40" height="40">
                <span class="aligo-status-dot" title="Online"></span>
            </div>
            <div class="aligo-sidebar-identity__meta flex-grow-1 ps-2 min-w-0">
                <a href="#" class="d-block text-truncate aligo-sidebar-identity__name"
                   data-sidebar-action="profile" title="Profil Saya">
                    {{ $currentUser->name ?? 'Admin' }}
                </a>
                <p class="aligo-sidebar-identity__role text-truncate mb-0">
                    {{ $currentUser->role->name ?? 'Administrator' }}
                </p>
            </div>
            <button type="button" class="aligo-mobile-close-btn" id="aligoMobileCloseBtn" aria-label="Tutup navigasi" title="Tutup">
                <x-admin-icon name="close" :size="18" />
            </button>
        </div>
    </div>

    <div class="app-nav" id="app-simple-bar">
        <ul class="main-nav aligo-hybrid-nav p-0 mt-2">
            {{-- 1. RINGKASAN --}}
            <li class="aligo-nav-heading">RINGKASAN</li>
            <li class="aligo-nav-item no-sub {{ request()->routeIs('dashboard') ? 'active' : '' }}">
                <a href="{{ route('dashboard') }}" data-tooltip="Dashboard" aria-label="Dashboard">
                    <x-admin-icon name="dashboard" class="aligo-nav-icon" />
                    <span>Dashboard</span>
                </a>
            </li>

            {{-- 2. KATALOG --}}
            @if ($canKatalog)
                <li class="aligo-nav-heading">KATALOG</li>

                @if ($currentUser->hasAccess('services', 'view'))
                    <li class="aligo-nav-item aligo-nav-item--has-sub {{ request()->routeIs('services.*') ? 'active' : '' }}">
                        <a href="#nav-services" data-bs-toggle="collapse"
                           aria-expanded="{{ request()->routeIs('services.*') ? 'true' : 'false' }}"
                           class="aligo-sub-toggle" data-tooltip="Layanan" aria-label="Layanan">
                            <x-admin-icon name="layanan" class="aligo-nav-icon" />
                            <span>Layanan</span>
                            <x-admin-icon name="chevron" :size="14" class="aligo-sub-chevron ms-auto" />
                        </a>
                        <ul class="collapse aligo-sub-list {{ request()->routeIs('services.*') ? 'show' : '' }}" id="nav-services">
                            @foreach (config('vipayment.kinds') as $kindKey => $kindMeta)
                                <li class="{{ request()->routeIs('services.index') && request()->route('kind') === $kindKey ? 'active' : '' }}">
                                    <a href="{{ route('services.index', $kindKey) }}">{{ $kindMeta['label'] }}</a>
                                </li>
                            @endforeach
                        </ul>
                    </li>
                @endif

                @if ($currentUser->hasAccess('service-categories', 'view'))
                    <li class="aligo-nav-item aligo-nav-item--has-sub {{ request()->routeIs('service-categories.*') ? 'active' : '' }}">
                        <a href="#nav-service-categories" data-bs-toggle="collapse"
                           aria-expanded="{{ request()->routeIs('service-categories.*') ? 'true' : 'false' }}"
                           class="aligo-sub-toggle" data-tooltip="Kategori Layanan" aria-label="Kategori Layanan">
                            <x-admin-icon name="kategori-layanan" class="aligo-nav-icon" />
                            <span>Kategori Layanan</span>
                            <x-admin-icon name="chevron" :size="14" class="aligo-sub-chevron ms-auto" />
                        </a>
                        <ul class="collapse aligo-sub-list {{ request()->routeIs('service-categories.*') ? 'show' : '' }}" id="nav-service-categories">
                            @foreach (config('vipayment.kinds') as $kindKey => $kindMeta)
                                <li class="{{ request()->routeIs('service-categories.index') && request()->route('kind') === $kindKey ? 'active' : '' }}">
                                    <a href="{{ route('service-categories.index', $kindKey) }}">{{ $kindMeta['label'] }}</a>
                                </li>
                            @endforeach
                        </ul>
                    </li>
                @endif

                @if ($currentUser->hasAccess('catalog-filters', 'view'))
                    <li class="aligo-nav-item no-sub {{ request()->routeIs('catalog-filters.*') ? 'active' : '' }}">
                        <a href="{{ route('catalog-filters.index') }}" data-tooltip="Filter Katalog" aria-label="Filter Katalog">
                            <x-admin-icon name="filter-katalog" class="aligo-nav-icon" />
                            <span>Filter Katalog</span>
                        </a>
                    </li>
                @endif
            @endif

            {{-- 3. OPERASIONAL & PROMOSI --}}
            @if ($canOperasional)
                <li class="aligo-nav-heading">OPERASIONAL &amp; PROMOSI</li>

                @if ($currentUser->hasAccess('transactions', 'view'))
                    <li class="aligo-nav-item no-sub {{ request()->routeIs('transactions.*') ? 'active' : '' }}">
                        <a href="{{ route('transactions.index') }}" data-tooltip="Transaksi" aria-label="Transaksi">
                            <x-admin-icon name="transaksi" class="aligo-nav-icon" />
                            <span>Transaksi</span>
                        </a>
                    </li>
                @endif

                @if ($currentUser->hasAccess('customers', 'view'))
                    <li class="aligo-nav-item no-sub {{ request()->routeIs('customers.*') ? 'active' : '' }}">
                        <a href="{{ route('customers.index') }}" data-tooltip="Pelanggan" aria-label="Pelanggan">
                            <x-admin-icon name="pelanggan" class="aligo-nav-icon" />
                            <span>Pelanggan</span>
                        </a>
                    </li>
                @endif

                @if ($currentUser->hasAccess('affiliates', 'view'))
                    <li class="aligo-nav-item no-sub {{ request()->routeIs('affiliates.*') ? 'active' : '' }}">
                        <a href="{{ route('affiliates.index') }}" data-tooltip="Affiliate" aria-label="Affiliate">
                            <x-admin-icon name="affiliate" class="aligo-nav-icon" />
                            <span>Affiliate</span>
                        </a>
                    </li>
                @endif

                @if ($currentUser->hasAccess('vouchers', 'view'))
                    <li class="aligo-nav-item no-sub {{ request()->routeIs('vouchers.*') ? 'active' : '' }}">
                        <a href="{{ route('vouchers.index') }}" data-tooltip="Voucher" aria-label="Voucher">
                            <x-admin-icon name="voucher" class="aligo-nav-icon" />
                            <span>Voucher</span>
                        </a>
                    </li>
                @endif

                @if ($currentUser->hasAccess('banners', 'view'))
                    <li class="aligo-nav-item no-sub {{ request()->routeIs('banners.*') ? 'active' : '' }}">
                        <a href="{{ route('banners.index') }}" data-tooltip="Banner Promosi" aria-label="Banner Promosi">
                            <x-admin-icon name="banner-promosi" class="aligo-nav-icon" />
                            <span>Banner Promosi</span>
                        </a>
                    </li>
                @endif

                @if ($currentUser->hasAccess('articles', 'view'))
                    <li class="aligo-nav-item no-sub {{ request()->routeIs('articles.*') ? 'active' : '' }}">
                        <a href="{{ route('articles.index') }}" data-tooltip="Informasi & Berita" aria-label="Informasi & Berita">
                            <x-admin-icon name="informasi-berita" class="aligo-nav-icon" />
                            <span>Informasi &amp; Berita</span>
                        </a>
                    </li>
                @endif
            @endif

            {{-- 4. KEUANGAN & SISTEM --}}
            @if ($canPengaturan)
                <li class="aligo-nav-heading">KEUANGAN &amp; SISTEM</li>

                @if ($currentUser->hasAccess('manual-transfer', 'view'))
                    <li class="aligo-nav-item no-sub {{ request()->routeIs('manual-transfer.*') ? 'active' : '' }}">
                        <a href="{{ route('manual-transfer.index') }}" data-tooltip="Transfer Manual" aria-label="Transfer Manual">
                            <x-admin-icon name="transfer-manual" class="aligo-nav-icon" />
                            <span>Transfer Manual</span>
                        </a>
                    </li>
                @endif

                @if ($currentUser->hasAccess('payment-settings', 'view'))
                    <li class="aligo-nav-item no-sub {{ request()->routeIs('payment-settings.*') ? 'active' : '' }}">
                        <a href="{{ route('payment-settings.edit') }}" data-tooltip="Pengaturan Pembayaran" aria-label="Pengaturan Pembayaran">
                            <x-admin-icon name="pengaturan-pembayaran" class="aligo-nav-icon" />
                            <span>Pengaturan Pembayaran</span>
                        </a>
                    </li>
                @endif

                @if ($currentUser->hasAccess('users', 'view'))
                    <li class="aligo-nav-item no-sub {{ request()->routeIs('users.*') ? 'active' : '' }}">
                        <a href="{{ route('users.index') }}" data-tooltip="Pengguna Admin" aria-label="Pengguna Admin">
                            <x-admin-icon name="pengguna-admin" class="aligo-nav-icon" />
                            <span>Pengguna Admin</span>
                        </a>
                    </li>
                @endif

                @if ($currentUser->hasAccess('roles', 'view'))
                    <li class="aligo-nav-item no-sub {{ request()->routeIs('roles.*') ? 'active' : '' }}">
                        <a href="{{ route('roles.index') }}" data-tooltip="Hak Akses" aria-label="Hak Akses">
                            <x-admin-icon name="hak-akses" class="aligo-nav-icon" />
                            <span>Hak Akses</span>
                        </a>
                    </li>
                    <li class="aligo-nav-item no-sub {{ request()->routeIs('security.checkout-guard.*') ? 'active' : '' }}">
                        <a href="{{ route('security.checkout-guard.index') }}" data-tooltip="Checkout Guard" aria-label="Checkout Guard">
                            <x-admin-icon name="hak-akses" class="aligo-nav-icon" />
                            <span>Checkout Guard</span>
                        </a>
                    </li>
                @endif

                @if ($currentUser->hasAccess('seo', 'view'))
                    <li class="aligo-nav-item no-sub {{ request()->routeIs('seo.*') ? 'active' : '' }}">
                        <a href="{{ route('seo.index') }}" data-tooltip="SEO" aria-label="SEO">
                            <x-admin-icon name="seo" class="aligo-nav-icon" />
                            <span>SEO</span>
                        </a>
                    </li>
                @endif

                @if ($currentUser->hasAccess('maintenance', 'view'))
                    <li class="aligo-nav-item no-sub {{ request()->routeIs('maintenance-settings.*') ? 'active' : '' }}">
                        <a href="{{ route('maintenance-settings.edit') }}" data-tooltip="Maintenance" aria-label="Maintenance">
                            <x-admin-icon name="maintenance" class="aligo-nav-icon" />
                            <span>Maintenance</span>
                        </a>
                    </li>
                @endif

                @if ($currentUser->hasAccess('seo', 'view'))
                    <li class="aligo-nav-item no-sub {{ request()->routeIs('seasonal-themes.*') ? 'active' : '' }}">
                        <a href="{{ route('seasonal-themes.edit') }}" data-tooltip="Dekorasi Website" aria-label="Dekorasi Website">
                            <x-admin-icon name="banner" class="aligo-nav-icon" />
                            <span>Dekorasi Website</span>
                        </a>
                    </li>
                @endif
            @endif
        </ul>
    </div>
</nav>

<div class="aligo-sidebar-backdrop" id="aligoSidebarBackdrop" aria-hidden="true"></div>
<div class="aligo-nav-tooltip" id="aligoNavTooltip" role="tooltip" aria-hidden="true"></div>

<div class="app-content">
    <header class="header-main">
        <div class="container-fluid">
            <div class="row align-items-center">
                <div class="col-6 d-flex align-items-center header-left p-0">
                    <button type="button"
                            id="aligoSidebarToggle"
                            class="aligo-menu-toggle"
                            aria-label="Buka atau tutup navigasi"
                            aria-controls="aligoAdminSidebar"
                            aria-expanded="false"
                            title="Menu Navigasi">
                        <x-admin-icon name="menu" :size="20" />
                    </button>
                </div>
                <div class="col-6 d-flex align-items-center justify-content-end header-right p-0">
                    <div class="dropdown">
                        <button type="button"
                                id="adminProfileDropdown"
                                class="aligo-topbar-avatar-btn"
                                data-bs-toggle="dropdown"
                                data-bs-auto-close="true"
                                aria-expanded="false"
                                aria-label="Menu Profil Admin"
                                title="{{ $currentUser->name ?? 'Admin' }} ({{ $currentUser->role->name ?? 'Administrator' }})">
                            <img src="{{ $adminAvatarUrl }}" alt="{{ $currentUser->name ?? 'Admin' }}" width="38" height="38">
                        </button>

                        <div class="dropdown-menu dropdown-menu-end aligo-profile-dropdown" aria-labelledby="adminProfileDropdown">
                            <div class="aligo-profile-dropdown__header">
                                <img src="{{ $adminAvatarUrl }}" alt="{{ $currentUser->name ?? 'Admin' }}" class="aligo-profile-dropdown__avatar" width="44" height="44">
                                <div class="min-w-0">
                                    <div class="aligo-profile-dropdown__name text-truncate">{{ $currentUser->name ?? 'Admin' }}</div>
                                    <div class="aligo-profile-dropdown__role text-truncate">{{ $currentUser->role->name ?? 'Administrator' }}</div>
                                    <div class="aligo-profile-dropdown__email text-truncate">{{ $currentUser->email ?? '' }}</div>
                                </div>
                            </div>

                            <div class="dropdown-divider my-1"></div>

                            <button type="button" class="dropdown-item aligo-profile-dropdown__item"
                                    data-sidebar-action="profile">
                                <x-admin-icon name="profile" :size="17" class="aligo-dropdown-icon" />
                                <span>Profil Saya</span>
                            </button>

                            <button type="button" class="dropdown-item aligo-profile-dropdown__item"
                                    data-sidebar-action="account-settings">
                                <x-admin-icon name="account-settings" :size="17" class="aligo-dropdown-icon" />
                                <span>Pengaturan Akun</span>
                            </button>

                            <div class="dropdown-divider my-1"></div>

                            <button type="button" class="dropdown-item aligo-profile-dropdown__item aligo-profile-dropdown__item--danger"
                                    data-sidebar-action="logout">
                                <x-admin-icon name="logout" :size="17" class="aligo-dropdown-icon" />
                                <span>Keluar</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </header>
    @include('users.modals')
    <form id="logout-form" action="{{ route('logout') }}" method="POST" class="d-none">
        @csrf
    </form>
    @push('js')
        <script nonce="{{ request()->attributes->get('csp_nonce') }}">
            (function () {
                const DESKTOP_BP = 1024;
                const STORAGE_KEY = 'aligo_admin_sidebar';
                const sidebar = document.getElementById('aligoAdminSidebar');
                const toggleBtn = document.getElementById('aligoSidebarToggle');
                const backdrop = document.getElementById('aligoSidebarBackdrop');
                const mobileCloseBtn = document.getElementById('aligoMobileCloseBtn');
                const tooltipEl = document.getElementById('aligoNavTooltip');

                const rootEl = document.documentElement;
                const currentUserData = {{ \Illuminate\Support\Js::from($userData) }};

                document.addEventListener('click', function (e) {
                    const trigger = e.target.closest('[data-sidebar-action]');
                    if (!trigger) return;
                    const action = trigger.dataset.sidebarAction;
                    if (action === 'profile') {
                        e.preventDefault();
                        if (typeof window.editUser === 'function') window.editUser(currentUserData);
                    } else if (action === 'account-settings') {
                        e.preventDefault();
                        if (typeof window.editUser === 'function') window.editUser(currentUserData, true);
                    } else if (action === 'logout') {
                        e.preventDefault();
                        document.getElementById('logout-form')?.submit();
                    }
                });

                function isDesktop() {
                    return window.innerWidth >= DESKTOP_BP;
                }

                function hideTooltip() {
                    if (!tooltipEl) return;
                    tooltipEl.classList.remove('is-visible');
                    tooltipEl.setAttribute('aria-hidden', 'true');
                }

                function closeMobileDrawer() {
                    rootEl.classList.remove('aligo-mobile-nav-open');
                    if (toggleBtn && !isDesktop()) {
                        toggleBtn.setAttribute('aria-expanded', 'false');
                    }
                }

                function syncSidebarViewport() {
                    // Netralkan kelas legacy .semi-nav dari script.js agar tidak bentrok
                    if (sidebar) sidebar.classList.remove('semi-nav');

                    if (isDesktop()) {
                        closeMobileDrawer();
                        let saved = null;
                        try { saved = localStorage.getItem(STORAGE_KEY); } catch (e) {}
                        const collapsed = saved === 'collapsed';
                        rootEl.classList.toggle('aligo-sidebar-collapsed', collapsed);
                        if (toggleBtn) toggleBtn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
                    } else {
                        rootEl.classList.remove('aligo-sidebar-collapsed');
                        hideTooltip();
                        if (toggleBtn) {
                            toggleBtn.setAttribute('aria-expanded', rootEl.classList.contains('aligo-mobile-nav-open') ? 'true' : 'false');
                        }
                    }
                }

                if (toggleBtn) {
                    toggleBtn.addEventListener('click', function () {
                        if (isDesktop()) {
                            const nextCollapsed = !rootEl.classList.contains('aligo-sidebar-collapsed');
                            rootEl.classList.toggle('aligo-sidebar-collapsed', nextCollapsed);
                            if (sidebar) sidebar.classList.remove('semi-nav');
                            try { localStorage.setItem(STORAGE_KEY, nextCollapsed ? 'collapsed' : 'expanded'); } catch (e) {}
                            toggleBtn.setAttribute('aria-expanded', nextCollapsed ? 'false' : 'true');
                            hideTooltip();
                        } else {
                            const nextOpen = !rootEl.classList.contains('aligo-mobile-nav-open');
                            rootEl.classList.toggle('aligo-mobile-nav-open', nextOpen);
                            toggleBtn.setAttribute('aria-expanded', nextOpen ? 'true' : 'false');
                        }
                    });
                }

                if (backdrop) {
                    backdrop.addEventListener('click', closeMobileDrawer);
                }

                if (mobileCloseBtn) {
                    mobileCloseBtn.addEventListener('click', closeMobileDrawer);
                }

                document.addEventListener('keydown', function (e) {
                    if (e.key === 'Escape' && rootEl.classList.contains('aligo-mobile-nav-open')) {
                        closeMobileDrawer();
                    }
                });

                // Bila submenu diklik saat desktop collapsed, otomatis expand sidebar dulu
                if (sidebar) {
                    sidebar.querySelectorAll('.aligo-sub-toggle').forEach(function (link) {
                        link.addEventListener('click', function () {
                            if (isDesktop() && rootEl.classList.contains('aligo-sidebar-collapsed')) {
                                rootEl.classList.remove('aligo-sidebar-collapsed');
                                try { localStorage.setItem(STORAGE_KEY, 'expanded'); } catch (e) {}
                                if (toggleBtn) toggleBtn.setAttribute('aria-expanded', 'true');
                                hideTooltip();
                            }
                        });
                    });

                    // Floating tooltip saat desktop collapsed
                    sidebar.querySelectorAll('.aligo-nav-item > a[data-tooltip]').forEach(function (link) {
                        link.addEventListener('mouseenter', function () {
                            if (!isDesktop() || !rootEl.classList.contains('aligo-sidebar-collapsed') || !tooltipEl) return;
                            const label = link.getAttribute('data-tooltip');
                            if (!label) return;
                            const rect = link.getBoundingClientRect();
                            tooltipEl.textContent = label;
                            tooltipEl.style.top = (rect.top + rect.height / 2) + 'px';
                            tooltipEl.style.left = (rect.right + 12) + 'px';
                            tooltipEl.classList.add('is-visible');
                            tooltipEl.setAttribute('aria-hidden', 'false');
                        });
                        link.addEventListener('mouseleave', hideTooltip);
                        link.addEventListener('click', hideTooltip);
                    });
                }

                window.addEventListener('resize', syncSidebarViewport);
                $(function () {
                    syncSidebarViewport();
                });
                window.addEventListener('load', syncSidebarViewport);
            })();

            function syncActiveNav() {
                const nav = document.querySelector('nav .main-nav');
                if (!nav) return;

                nav.querySelectorAll('.active').forEach(el => el.classList.remove('active'));
                nav.querySelectorAll('ul.collapse').forEach(el => el.classList.remove('show'));
                nav.querySelectorAll('[data-bs-toggle="collapse"]').forEach(el => el.setAttribute('aria-expanded', 'false'));

                const path = window.location.pathname.replace(/\/+$/, '') || '/';
                const link = Array.from(nav.querySelectorAll('a[href]')).find(a => {
                    const href = a.getAttribute('href');
                    if (!href || href.startsWith('#') || href.startsWith('javascript:')) return false;
                    return new URL(href, window.location.origin).pathname.replace(/\/+$/, '') === path;
                });

                if (!link) return;

                link.classList.add('active');
                link.closest('li')?.classList.add('active');

                const submenu = link.closest('ul.collapse');
                if (!submenu) return;

                submenu.classList.add('show');
                const parentLi = submenu.closest('li.aligo-nav-item--has-sub');
                parentLi?.classList.add('active');
                parentLi?.querySelector('[data-bs-toggle="collapse"]')?.setAttribute('aria-expanded', 'true');
            }

            $(function() {
                syncActiveNav();
            });
            window.addEventListener('load', syncActiveNav);

            function editUser(user, focusPassword = false) {
                @if (!$userPerms || !$userPerms->can_edit)
                    Swal.fire({
                        ...iosConfig,
                        icon: 'error',
                        title: 'Akses Ditolak',
                        text: 'Anda tidak memiliki izin mengedit profil pengguna.'
                    });
                    return;
                @endif

                $('#modalTitle').text(focusPassword ? 'Pengaturan Akun' : 'Profil Saya');
                $('#userForm').attr('action', `{{ url('/admin/users') }}/${user.id}`);
                $('#methodPlaceholder').html('@method('PUT')');
                $('#in_name').val(user.name || '');
                $('#in_email').val(user.email || '');
                $('#in_phone').val(user.phone || '');
                $('#in_role').val(user.role_id || '');
                $('#in_password').val('').prop('required', false);
                $('#passwordHelp').show();
                $('#userModal').modal('show');

                if (focusPassword) {
                    setTimeout(() => $('#in_password').trigger('focus'), 280);
                }
            }
        </script>
    @endpush
