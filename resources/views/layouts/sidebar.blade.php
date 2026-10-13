<div class="loader-wrapper">
    <div class="loader_24"></div>
</div>
@php
    $currentUser = Auth::user();
    // Array, bukan string JSON: dirender lewat Js::from() di atribut onclick
    // (hex-escape ' " < > &), bukan {!! json_encode() !!} yang membiarkan
    // tanda kutip tunggal keluar dari atribut.
    $userData = [
        'id' => $currentUser->id,
        'name' => $currentUser->name,
        'email' => $currentUser->email,
        'phone' => $currentUser->phone ?? '',
        'role' => $currentUser->role ?? '',
    ];
    $userPerms = DB::table('role_permissions')
        ->join('modules', 'role_permissions.module_id', '=', 'modules.id')
        ->where('role_id', auth()->user()->role_id)
        ->where('modules.slug', 'users')
        ->first();
@endphp
<nav>
    <div class="app-logo">
        <a class="logo d-inline-block" href="{{ route('dashboard') }}">
            <img alt="Logo" src="{{ asset('assets/images/logo/logo-aligo.webp') }}">
        </a>
        <span class="bg-light-primary toggle-semi-nav d-flex-center">
            <i class="ti ti-chevron-right"></i>
        </span>
        <div class="d-flex align-items-center nav-profile p-3">
            <span class="h-45 w-45 d-flex-center b-r-10 position-relative m-auto">
                <span class="bg-pink h-45 w-45 d-flex-center b-r-50">
                    <i class="fa-solid fa-user"></i>
                </span>
                <span class="position-absolute top-0 end-0 p-1 bg-blue border border-light rounded-circle"></span>
            </span>
            <div class="flex-grow-1 ps-2">
                <a href="javascript:void(0)" onclick="editUser({{ \Illuminate\Support\Js::from($userData) }})">
                    <h6 class="text-primary mb-0">{{ Auth::user()->name ?? 'Guest' }}</h6>
                </a>
                <p class="text-muted f-s-12 mb-0">
                    {{ Auth::user()->role->name ?? 'No Role' }}
                </p>
            </div>
            <div class="dropdown profile-menu-dropdown">
                <a aria-expanded="false" data-bs-auto-close="true" data-bs-placement="top" data-bs-toggle="dropdown"
                    role="button">
                    <i class="ti ti-settings fs-5"></i>
                </a>
                <ul class="dropdown-menu">
                    <li class="dropdown-item">

                        <a class="f-w-500" href="javascript:void(0)" onclick="editUser({{ \Illuminate\Support\Js::from($userData) }})">
                            <i class="ph-duotone ph-user-circle pe-1 f-s-20"></i> Profile
                        </a>
                    </li>
                    <li class="app-divider-v dotted py-1"></li>
                    <li class="dropdown-item">
                        <a class="mb-0 text-danger" href="javascript:void(0)"
                            onclick="event.preventDefault(); document.getElementById('logout-form').submit();">
                            <i class="ph-duotone ph-sign-out pe-1 f-s-20"></i> Log Out
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    </div>
    <div class="app-nav" id="app-simple-bar">
        <ul class="main-nav p-0 mt-2">
            {{-- MENU DASHBOARD --}}
            <li class="no-sub {{ request()->routeIs('dashboard') ? 'active' : '' }}">
                <a href="{{ route('dashboard') }}">
                    <svg stroke="currentColor" stroke-width="1.5">
                        <use xlink:href="{{ asset('assets/svg/_sprite.svg#home') }}"></use>
                    </svg>
                    Dashboard
                </a>
            </li>

            {{-- MENU PRODUK (PARENT) --}}
            @if (
                $currentUser->hasAccess('products', 'view') ||
                    $currentUser->hasAccess('product-categories', 'view') ||
                    $currentUser->hasAccess('product-attributes', 'view'))
                <li>
                    <a aria-expanded="false" data-bs-toggle="collapse" href="#product-management">
                        <i class="ph-bold ph-package" style="width:24px; font-size: 20px;"></i>
                        <span> Produk</span>
                    </a>
                    <ul class="collapse {{ request()->is('products*') || request()->is('product-categories*') || request()->is('product-attributes*') ? 'show' : '' }}"
                        id="product-management">

                        @if ($currentUser->hasAccess('products', 'view'))
                            <li class="{{ request()->is('products*') ? 'active' : '' }}">
                                <a href="{{ route('products.index') }}">List Produk</a>
                            </li>
                        @endif

                        @if ($currentUser->hasAccess('product-categories', 'view'))
                            <li class="{{ request()->is('product-categories*') ? 'active' : '' }}">
                                <a href="{{ route('product-categories.index') }}">Kategori Produk</a>
                            </li>
                        @endif

                        @if ($currentUser->hasAccess('product-attributes', 'view'))
                            <li class="{{ request()->is('product-attributes*') ? 'active' : '' }}">
                                <a href="{{ route('product-attributes.index') }}">Atribut Produk</a>
                            </li>
                        @endif
                    </ul>
                </li>
            @endif

            {{-- MENU LAYANAN (PARENT) --}}
            @if ($currentUser->hasAccess('services', 'view'))
                <li>
                    <a aria-expanded="false" data-bs-toggle="collapse" href="#nav-services">
                        <i class="ph-bold ph-storefront" style="width:24px; font-size: 20px;"></i>
                        <span> Layanan</span>
                    </a>
                    <ul class="collapse {{ request()->routeIs('services.*') ? 'show' : '' }}" id="nav-services">
                        @foreach (config('vipayment.kinds') as $kindKey => $kindMeta)
                            <li class="{{ request()->routeIs('services.index') && request()->route('kind') === $kindKey ? 'active' : '' }}">
                                <a href="{{ route('services.index', $kindKey) }}">{{ $kindMeta['label'] }}</a>
                            </li>
                        @endforeach
                    </ul>
                </li>
            @endif

            {{-- MENU KATEGORI LAYANAN (PARENT) --}}
            @if ($currentUser->hasAccess('service-categories', 'view'))
                <li>
                    <a aria-expanded="false" data-bs-toggle="collapse" href="#nav-service-categories">
                        <i class="ph-bold ph-squares-four" style="width:24px; font-size: 20px;"></i>
                        <span> Kategori Layanan</span>
                    </a>
                    <ul class="collapse {{ request()->routeIs('service-categories.*') ? 'show' : '' }}"
                        id="nav-service-categories">
                        @foreach (config('vipayment.kinds') as $kindKey => $kindMeta)
                            <li
                                class="{{ request()->routeIs('service-categories.index') && request()->route('kind') === $kindKey ? 'active' : '' }}">
                                <a href="{{ route('service-categories.index', $kindKey) }}">{{ $kindMeta['label'] }}</a>
                            </li>
                        @endforeach
                    </ul>
                </li>
            @endif

            {{-- MENU FILTER KATALOG --}}
            @if ($currentUser->hasAccess('catalog-filters', 'view'))
                <li class="no-sub {{ request()->routeIs('catalog-filters.*') ? 'active' : '' }}">
                    <a href="{{ route('catalog-filters.index') }}">
                        <i class="ph-bold ph-funnel" style="width:24px; font-size: 20px;"></i>
                        <span> Filter Katalog</span>
                    </a>
                </li>
            @endif

            {{-- MENU FLASH SALE --}}
            @if ($currentUser->hasAccess('flash-sales', 'view'))
                <li class="no-sub {{ request()->routeIs('flash-sales.*') ? 'active' : '' }}">
                    <a href="{{ route('flash-sales.index') }}">
                        <i class="ph-bold ph-lightning" style="width:24px; font-size: 20px;"></i>
                        <span> Flash Sale</span>
                    </a>
                </li>
            @endif

            {{-- MENU BANNER PROMOTION --}}
            @if ($currentUser->hasAccess('banners', 'view'))
                <li class="no-sub {{ request()->routeIs('banners.*') ? 'active' : '' }}">
                    <a href="{{ route('banners.index') }}">
                        <i class="ph-bold ph-image-square" style="width:24px; font-size: 20px;"></i>
                        <span> Banner Promotion</span>
                    </a>
                </li>
            @endif

            {{-- MENU INFORMASI & BERITA --}}
            @if ($currentUser->hasAccess('articles', 'view'))
                <li class="no-sub {{ request()->routeIs('articles.*') ? 'active' : '' }}">
                    <a href="{{ route('articles.index') }}">
                        <i class="ph-bold ph-newspaper" style="width:24px; font-size: 20px;"></i>
                        <span> Informasi & Berita</span>
                    </a>
                </li>
            @endif

            {{-- MENU TRANSAKSI --}}
            @if ($currentUser->hasAccess('transactions', 'view'))
                <li class="no-sub {{ request()->is('transactions*') ? 'active' : '' }}">
                    <a href="{{ route('transactions.index') }}">
                        <i class="ph-bold ph-receipt" style="width:24px; font-size: 20px;"></i>
                        <span> Transaksi</span>
                    </a>
                </li>
            @endif

            {{-- MENU CUSTOMER --}}
            @if ($currentUser->hasAccess('customers', 'view'))
                <li class="no-sub {{ request()->routeIs('customers.*') ? 'active' : '' }}">
                    <a href="{{ route('customers.index') }}">
                        <i class="ph-bold ph-users" style="width:24px; font-size: 20px;"></i>
                        <span> Customer</span>
                    </a>
                </li>
            @endif

            {{-- MENU CONFIG (PARENT) --}}
            @if ($currentUser->hasAccess('users', 'view') || $currentUser->hasAccess('roles', 'view') || $currentUser->hasAccess('manual-transfer', 'view') || $currentUser->hasAccess('payment-settings', 'view') || $currentUser->hasAccess('seo', 'view')) {{-- Tambahkan companies di sini --}}
                <li>
                    <a aria-expanded="false" data-bs-toggle="collapse" href="#config-management">
                        <i class="ph-bold ph-gear" style="width:24px; font-size: 20px;"></i>
                        <span> Config</span>
                    </a>
                    <ul class="collapse {{ request()->is('users*') || request()->is('roles*') || request()->is('units*') || request()->is('companies*') || request()->is('manual-transfer*') || request()->is('pengaturan-pembayaran*') || request()->is('admin/seo*') ? 'show' : '' }}"
                        id="config-management">

                        {{-- Sub-menu List User --}}
                        @if ($currentUser->hasAccess('users', 'view'))
                            <li class="{{ request()->is('users*') ? 'active' : '' }}">
                                <a href="{{ route('users.index') }}">List User</a>
                            </li>
                        @endif

                        {{-- Sub-menu Role Permission --}}
                        @if ($currentUser->hasAccess('roles', 'view'))
                            <li class="{{ request()->is('roles*') ? 'active' : '' }}">
                                <a href="{{ route('roles.index') }}">Role Permission</a>
                            </li>
                        @endif

                        {{-- Sub-menu Transfer Manual (rekening tujuan) --}}
                        @if ($currentUser->hasAccess('manual-transfer', 'view'))
                            <li class="{{ request()->is('manual-transfer*') ? 'active' : '' }}">
                                <a href="{{ route('manual-transfer.index') }}">Transfer Manual</a>
                            </li>
                        @endif

                        {{-- Sub-menu Biaya Layanan Pembayaran --}}
                        @if ($currentUser->hasAccess('payment-settings', 'view'))
                            <li class="{{ request()->is('pengaturan-pembayaran*') ? 'active' : '' }}">
                                <a href="{{ route('payment-settings.edit') }}">Biaya Layanan</a>
                            </li>
                        @endif

                        {{-- Sub-menu SEO (sitemap.xml & robots.txt) --}}
                        @if ($currentUser->hasAccess('seo', 'view'))
                            <li class="{{ request()->is('admin/seo*') ? 'active' : '' }}">
                                <a href="{{ route('seo.index') }}">SEO</a>
                            </li>
                        @endif
                    </ul>
                </li>
            @endif
        </ul>
    </div>
    <div class="menu-navs">
        <span class="menu-previous"><i class="ti ti-chevron-left"></i></span>
        <span class="menu-next"><i class="ti ti-chevron-right"></i></span>
    </div>
</nav>

<div class="app-content">
    <header class="header-main">
        <div class="container-fluid">
            <div class="row">
                <div class="col-8 col-sm-6 d-flex align-items-center header-left p-0">
                    <span class="header-toggle">
                        <i class="ph ph-squares-four"></i>
                    </span>
                </div>
                <div class="col-4 col-sm-6 d-flex align-items-center justify-content-end header-right p-0">
                    <ul class="d-flex align-items-center">
                        <li>
                            <a href="javascript:void(0)" onclick="editUser({{ \Illuminate\Support\Js::from($userData) }})">
                                <div class="sun-logo head-icon bg-light-dark rounded-circle f-s-22 p-2">
                                    <i class="ph ph-user"></i>
                                </div>
                            </a>
                        </li>
                        <li>
                            <a href="javascript:void(0)" onclick="document.getElementById('logout-form').submit();">
                                <div class="sun-logo head-icon bg-light-dark rounded-circle f-s-22 p-2 text-danger">
                                    <i class="fa-solid fa-sign-out fa-fw"></i>
                                </div>
                            </a>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </header>
    @include('users.modals')
    <form id="logout-form" action="{{ route('logout') }}" method="POST" class="d-none">
        @csrf
    </form>
    @push('js')
        <script>
            // assets/js/script.js menandai menu aktif dengan mencocokkan potongan
            // URL, sehingga /services/prepaid dan /service-categories/prepaid
            // sama-sama dianggap cocok dan dua submenu ikut terbuka. Blok ini
            // berjalan setelahnya dan menetapkan ulang state berdasarkan path
            // penuh, sehingga hanya satu cabang yang aktif.
            function syncActiveNav() {
                const nav = document.querySelector('nav .main-nav');
                if (!nav) return;

                nav.querySelectorAll('.active').forEach(el => el.classList.remove('active'));
                nav.querySelectorAll('ul.collapse').forEach(el => el.classList.remove('show'));
                nav.querySelectorAll('[data-bs-toggle="collapse"]').forEach(el => el.setAttribute(
                    'aria-expanded', 'false'));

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

                const parent = submenu.closest('li');
                parent?.classList.add('active');
                parent?.querySelector('[data-bs-toggle="collapse"]')?.setAttribute('aria-expanded', 'true');
            }

            $(function() {
                syncActiveNav();
            });
            window.addEventListener('load', syncActiveNav);

            function editUser(user) {
                @if (!$userPerms || !$userPerms->can_edit)
                    Swal.fire({
                        ...iosConfig,
                        icon: 'error',
                        title: 'Akses Ditolak',
                        text: 'Anda tidak memiliki izin mengedit user.'
                    });
                    return;
                @endif

                $('#modalTitle').text('Edit User');
                $('#userForm').attr('action', `{{ url('/admin/users') }}/${user.id}`);
                $('#methodPlaceholder').html('@method('PUT')');
                $('#in_name').val(user.name || '');
                $('#in_email').val(user.email || '');
                $('#in_phone').val(user.phone || '');
                $('#in_role').val(user.role_id || '');
                $('#in_password').val('').prop('required', false);
                $('#passwordHelp').show();
                $('#userModal').modal('show');
            }
        </script>
    @endpush
