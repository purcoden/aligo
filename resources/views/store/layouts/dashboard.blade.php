@php
    $customer = auth('customer')->user();
    $initial  = strtoupper(mb_substr((string) ($customer->name ?? 'A'), 0, 1));
@endphp
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex,nofollow">

    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" href="{{ \App\Support\Media::publicUrl('assets/images/logo/favicon.png') }}" type="image/png">
    <link rel="shortcut icon" href="{{ asset('favicon.ico') }}" type="image/x-icon">

    <title>@yield('title', 'Dashboard — ALIGO')</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Rubik:ital,wght@0,300..900;1,300..900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/vendor/animation/animate.min.css') }}">
    <link rel="stylesheet" type="text/css" href="{{ asset('assets/vendor/tabler-icons/tabler-icons.css') }}">
    <link rel="stylesheet" type="text/css" href="{{ asset('assets/vendor/bootstrap/bootstrap.min.css') }}">
    <link rel="stylesheet" type="text/css" href="{{ asset('assets/vendor/simplebar/simplebar.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/vendor/phosphor/regular/style.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/vendor/phosphor/bold/style.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/vendor/phosphor/duotone/style.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/admin-ios-ui.css') }}?v={{ @filemtime(public_path('assets/css/admin-ios-ui.css')) }}" />
    <link rel="stylesheet" href="{{ asset('assets/css/aligo-theme-override.css') }}?v={{ @filemtime(public_path('assets/css/aligo-theme-override.css')) }}">
    <link rel="stylesheet" href="{{ asset('assets/css/admin-theme.css') }}?v={{ @filemtime(public_path('assets/css/admin-theme.css')) }}" />

    <style>
        .aligo-cust-avatar {
            width: 38px;
            height: 38px;
            border-radius: 50%;
            background: linear-gradient(135deg, #C6C62A 0%, #A9A920 100%);
            color: #10242C;
            font-weight: 700;
            font-size: 15px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .aligo-cust-avatar--lg {
            width: 42px;
            height: 42px;
            font-size: 16px;
        }
        .aligo-btn-primary {
            background-color: #C6C62A !important;
            border-color: #C6C62A !important;
            color: #10242C !important;
            font-weight: 600 !important;
        }
        .aligo-btn-primary:hover {
            background-color: #D7D73C !important;
            border-color: #D7D73C !important;
            color: #10242C !important;
        }
        @media (min-width: 1024px) {
            body.aligo-customer-dash footer .container-fluid {
                padding-left: 24px !important;
            }
        }
        /* Pengelompokan Sidebar Customer Dashboard (ter-scope khusus customer) */
        body.aligo-customer-dash #aligoAdminSidebar .aligo-cust-nav-heading {
            font-size: 10.5px;
            font-weight: 600;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: rgba(255, 255, 255, 0.42);
            padding: 6px 14px 6px;
            margin: 0;
            list-style: none;
            user-select: none;
        }
        body.aligo-customer-dash #aligoAdminSidebar .aligo-cust-nav-heading--spaced {
            margin-top: 14px;
            padding-top: 14px;
            border-top: 1px solid rgba(255, 255, 255, 0.08);
        }
        body.aligo-customer-dash #aligoAdminSidebar .aligo-nav-item > a {
            min-height: 42px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        body.aligo-customer-dash #aligoAdminSidebar .aligo-nav-item > a .aligo-nav-icon {
            width: 20px;
            height: 20px;
            flex-shrink: 0;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        /* Responsivitas HP khusus Dashboard Pelanggan (360px, 390px, 430px) — Desktop utuh */
        @media (max-width: 1023.98px) {
            body.aligo-customer-dash footer {
                position: static !important;
                margin-top: 12px !important;
                padding: 14px 16px !important;
                background: transparent !important;
                box-shadow: none !important;
            }
        }
        @media (max-width: 767.98px) {
            html,
            body.aligo-customer-dash,
            body.aligo-customer-dash .app-wrapper,
            body.aligo-customer-dash .app-wrapper .app-content {
                overflow-x: hidden !important;
                max-width: 100vw !important;
            }
            body.aligo-customer-dash .app-wrapper .app-content main {
                padding: 14px 10px 24px !important;
            }
            body.aligo-customer-dash .container-fluid {
                padding-left: 6px !important;
                padding-right: 6px !important;
            }
            body.aligo-customer-dash .form-control,
            body.aligo-customer-dash .form-select,
            body.aligo-customer-dash .btn {
                min-height: 38px;
            }
            body.aligo-customer-dash .btn-sm {
                min-height: 34px;
            }
            body.aligo-customer-dash .table-responsive {
                -webkit-overflow-scrolling: touch;
            }
            body.aligo-customer-dash .pagination {
                flex-wrap: wrap;
                justify-content: center;
                gap: 4px;
            }
        }
    </style>

    @stack('head')
</head>

<body class="ltr light font-sans antialiased aligo-customer-dash">
    <script nonce="{{ request()->attributes->get('csp_nonce') }}">
        (function () {
            try {
                if (window.innerWidth >= 1024 && localStorage.getItem('aligo_customer_sidebar') === 'collapsed') {
                    document.documentElement.classList.add('aligo-sidebar-collapsed');
                }
            } catch (e) {}
        })();
    </script>

    <div class="app-wrapper d-block">
        {{-- SIDEBAR ASLI TEMPLATE ADMIN (5 MENU PELANGGAN) --}}
        <nav id="aligoAdminSidebar" aria-label="Navigasi Pelanggan">
            <div class="app-logo aligo-sidebar-head">
                <div class="aligo-sidebar-identity d-flex align-items-center">
                    <div class="aligo-sidebar-avatar position-relative flex-shrink-0" title="{{ $customer->name }}">
                        <span class="aligo-cust-avatar">{{ $initial }}</span>
                        <span class="aligo-status-dot" title="Online"></span>
                    </div>
                    <div class="aligo-sidebar-identity__meta flex-grow-1 ps-2 min-w-0">
                        <a href="{{ route('storefront.dashboard.profile') }}" class="d-block text-truncate aligo-sidebar-identity__name" title="Profil Saya">
                            {{ $customer->name }}
                        </a>
                        <p class="aligo-sidebar-identity__role text-truncate mb-0">
                            {{ '@' . $customer->username }}
                        </p>
                    </div>
                    <button type="button" class="aligo-mobile-close-btn" id="aligoMobileCloseBtn" aria-label="Tutup navigasi" title="Tutup">
                        <x-admin-icon name="close" :size="18" />
                    </button>
                </div>
            </div>

            <div class="app-nav" id="app-simple-bar">
                <ul class="main-nav aligo-hybrid-nav p-0 mt-2">
                    <li class="aligo-nav-heading aligo-cust-nav-heading">MENU UTAMA</li>

                    <li class="aligo-nav-item no-sub {{ request()->routeIs('storefront.dashboard.index') ? 'active' : '' }}">
                        <a href="{{ route('storefront.dashboard.index') }}" data-tooltip="Dashboard" aria-label="Dashboard">
                            <x-admin-icon name="dashboard" class="aligo-nav-icon" />
                            <span>Dashboard</span>
                        </a>
                    </li>

                    <li class="aligo-nav-heading aligo-cust-nav-heading aligo-cust-nav-heading--spaced">TRANSAKSI</li>

                    <li class="aligo-nav-item no-sub {{ request()->routeIs('storefront.dashboard.history*') ? 'active' : '' }}">
                        <a href="{{ route('storefront.dashboard.history') }}" data-tooltip="Riwayat Transaksi" aria-label="Riwayat Transaksi">
                            <x-admin-icon name="transaksi" class="aligo-nav-icon" />
                            <span>Riwayat Transaksi</span>
                        </a>
                    </li>

                    <li class="aligo-nav-item no-sub {{ request()->routeIs('storefront.dashboard.mutations*') ? 'active' : '' }}">
                        <a href="{{ route('storefront.dashboard.mutations') }}" data-tooltip="Mutasi Pembayaran" aria-label="Mutasi Pembayaran">
                            <i class="ph-duotone ph-arrows-left-right aligo-nav-icon" style="font-size: 20px; line-height: 1;"></i>
                            <span>Mutasi Pembayaran</span>
                        </a>
                    </li>

                    <li class="aligo-nav-item no-sub {{ request()->routeIs('storefront.dashboard.report*') ? 'active' : '' }}">
                        <a href="{{ route('storefront.dashboard.report') }}" data-tooltip="Laporan" aria-label="Laporan">
                            <i class="ph-duotone ph-chart-bar aligo-nav-icon" style="font-size: 20px; line-height: 1;"></i>
                            <span>Laporan</span>
                        </a>
                    </li>

                    <li class="aligo-nav-heading aligo-cust-nav-heading aligo-cust-nav-heading--spaced">LAINNYA</li>

                    <li class="aligo-nav-item no-sub {{ request()->routeIs('storefront.dashboard.affiliate*') ? 'active' : '' }}">
                        <a href="{{ route('storefront.dashboard.affiliate') }}" data-tooltip="Program Affiliate" aria-label="Program Affiliate">
                            <x-admin-icon name="affiliate" class="aligo-nav-icon" />
                            <span>Program Affiliate</span>
                        </a>
                    </li>
                </ul>
            </div>
        </nav>

        <div class="aligo-sidebar-backdrop" id="aligoSidebarBackdrop" aria-hidden="true"></div>
        <div class="aligo-nav-tooltip" id="aligoNavTooltip" role="tooltip" aria-hidden="true"></div>

        {{-- CONTENT WRAPPER ASLI TEMPLATE ADMIN --}}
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
                                        id="customerProfileDropdown"
                                        class="aligo-topbar-avatar-btn"
                                        data-bs-toggle="dropdown"
                                        data-bs-auto-close="true"
                                        aria-expanded="false"
                                        aria-label="Menu Profil Pelanggan"
                                        title="{{ $customer->name }}">
                                    <span class="aligo-cust-avatar">{{ $initial }}</span>
                                </button>

                                <div class="dropdown-menu dropdown-menu-end aligo-profile-dropdown" aria-labelledby="customerProfileDropdown">
                                    <div class="aligo-profile-dropdown__header">
                                        <span class="aligo-cust-avatar aligo-cust-avatar--lg">{{ $initial }}</span>
                                        <div class="min-w-0">
                                            <div class="aligo-profile-dropdown__name text-truncate">{{ $customer->name }}</div>
                                            <div class="aligo-profile-dropdown__role text-truncate">{{ '@' . $customer->username }}</div>
                                            <div class="aligo-profile-dropdown__email text-truncate">{{ $customer->email }}</div>
                                        </div>
                                    </div>

                                    <div class="dropdown-divider my-1"></div>

                                    <a href="{{ route('storefront.dashboard.profile') }}" class="dropdown-item aligo-profile-dropdown__item">
                                        <x-admin-icon name="profile" :size="17" class="aligo-dropdown-icon" />
                                        <span>Profil Saya</span>
                                    </a>

                                    <a href="{{ route('storefront.home') }}" class="dropdown-item aligo-profile-dropdown__item">
                                        <x-admin-icon name="dashboard" :size="17" class="aligo-dropdown-icon" />
                                        <span>Lihat Situs</span>
                                    </a>

                                    <div class="dropdown-divider my-1"></div>

                                    <button type="submit" form="customer-logout-form" class="dropdown-item aligo-profile-dropdown__item aligo-profile-dropdown__item--danger">
                                        <x-admin-icon name="logout" :size="17" class="aligo-dropdown-icon" />
                                        <span>Keluar</span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </header>

            <form id="customer-logout-form" action="{{ route('storefront.logout') }}" method="POST" class="d-none">
                @csrf
            </form>

            <main class="p-4">
                @if (session('status'))
                    <div class="container-fluid mb-3">
                        <div class="alert alert-success alert-dismissible fade show mb-0" role="alert">
                            {{ session('status') }}
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
                        </div>
                    </div>
                @endif

                @yield('content')
            </main>

            <footer class="no-print">
                <div class="container-fluid">
                    <div class="row">
                        <div class="col-md-9 col-12">
                            <p class="footer-text f-w-600 mb-0">
                                Copyright &copy; {{ date('Y') }} ALIGO
                            </p>
                        </div>
                    </div>
                </div>
            </footer>
        </div>
    </div>

    <script src="{{ asset('assets/js/jquery-3.6.3.min.js') }}"></script>
    <script src="{{ asset('assets/vendor/bootstrap/bootstrap.bundle.min.js') }}"></script>
    <script src="{{ asset('assets/vendor/simplebar/simplebar.js') }}"></script>
    <script nonce="{{ request()->attributes->get('csp_nonce') }}">
        (function () {
            const DESKTOP_BP = 1024;
            const STORAGE_KEY = 'aligo_customer_sidebar';
            const sidebar = document.getElementById('aligoAdminSidebar');
            const toggleBtn = document.getElementById('aligoSidebarToggle');
            const backdrop = document.getElementById('aligoSidebarBackdrop');
            const mobileCloseBtn = document.getElementById('aligoMobileCloseBtn');
            const tooltipEl = document.getElementById('aligoNavTooltip');
            const rootEl = document.documentElement;

            function isDesktop() { return window.innerWidth >= DESKTOP_BP; }
            function hideTooltip() {
                if (!tooltipEl) return;
                tooltipEl.classList.remove('is-visible');
                tooltipEl.setAttribute('aria-hidden', 'true');
            }
            function closeMobileDrawer() {
                rootEl.classList.remove('aligo-mobile-nav-open');
                if (toggleBtn && !isDesktop()) toggleBtn.setAttribute('aria-expanded', 'false');
            }
            function syncSidebarViewport() {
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
                    if (toggleBtn) toggleBtn.setAttribute('aria-expanded', rootEl.classList.contains('aligo-mobile-nav-open') ? 'true' : 'false');
                }
            }

            if (toggleBtn) {
                toggleBtn.addEventListener('click', function () {
                    if (isDesktop()) {
                        const nextCollapsed = !rootEl.classList.contains('aligo-sidebar-collapsed');
                        rootEl.classList.toggle('aligo-sidebar-collapsed', nextCollapsed);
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
            if (backdrop) backdrop.addEventListener('click', closeMobileDrawer);
            if (mobileCloseBtn) mobileCloseBtn.addEventListener('click', closeMobileDrawer);
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape' && rootEl.classList.contains('aligo-mobile-nav-open')) closeMobileDrawer();
            });
            if (sidebar) {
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
            syncSidebarViewport();
        })();
    </script>
    @stack('scripts')
</body>

</html>
