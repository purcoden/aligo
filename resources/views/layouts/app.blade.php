<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    @include('layouts.head')
</head>

<body class="font-sans antialiased">
    <div class="app-wrapper d-block">

        @include('layouts.sidebar')

        @isset($header)
            <header class="bg-white shadow">
                <div class="max-w-7xl mx-auto py-6 px-4 sm:px-6 lg:px-8">
                    {{ $header }}
                </div>
            </header>
        @endisset

        <main class="p-4">
            {{ $slot }}
        </main>

        @include('layouts.footer')

    </div>

    <script src="{{ asset('assets/js/jquery-3.6.3.min.js') }}"></script>
    <script src="{{ asset('assets/vendor/bootstrap/bootstrap.bundle.min.js') }}"></script>

    <script src="https://code.jquery.com/ui/1.13.2/jquery-ui.min.js"></script>
    <link rel="stylesheet" href="https://code.jquery.com/ui/1.13.2/themes/base/jquery-ui.css">
    <script src="https://code.jquery.com/ui/1.13.2/jquery-ui.js"></script>
    <script src="{{ asset('assets/vendor/datatable/jquery.dataTables.min.js') }}"></script>
    <link rel="stylesheet" href="https://cdn.datatables.net/responsive/2.4.1/css/responsive.dataTables.min.css">
    <script src="https://cdn.datatables.net/responsive/2.4.1/js/dataTables.responsive.min.js"></script>
    <script src="{{ asset('assets/vendor/simplebar/simplebar.js') }}"></script>
    <script src="{{ asset('assets/vendor/apexcharts/apexcharts.min.js') }}"></script>
    <script src="{{ asset('assets/vendor/glightbox/glightbox.min.js') }}"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="{{ asset('assets/js/swal-helper.js') }}"></script>
    <script src="{{ asset('assets/js/script.js') }}"></script>
    <script src="{{ asset('assets/js/customizer.js') }}"></script>

    @if (Route::is('dashboard'))
        <script src="{{ asset('assets/js/ecommerce_dashboard.js') }}"></script>
    @endif

    <script>
        $(function() {
            // Notifikasi Sukses
            @if (session('success'))
                if (typeof toastSuccess === "function") {
                    toastSuccess("{{ session('success') }}");
                }
            @endif

            // Notifikasi Error / Validation
            @if (session('error') || $errors->any())
                Swal.fire({
                    ...iosConfig,
                    icon: 'error',
                    iconColor: '#ff3b30',
                    title: 'Kesalahan',
                    text: "{{ session('error') ?? $errors->first() }}",
                    confirmButtonText: 'Tutup'
                });
            @endif
        });
    </script>

    @stack('js')
</body>

</html>
