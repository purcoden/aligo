<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <meta content="IE=edge" http-equiv="X-UA-Compatible">
    <meta content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no" name="viewport">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>Login Admin - ALIGO</title>

    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" href="{{ \App\Support\Media::publicUrl('assets/seo/favicon-48x48.png') }}" type="image/png" sizes="48x48">
    <link rel="icon" href="{{ \App\Support\Media::publicUrl('assets/seo/favicon-32x32.png') }}" type="image/png" sizes="32x32">
    <link rel="icon" href="{{ \App\Support\Media::publicUrl('assets/seo/favicon-16x16.png') }}" type="image/png" sizes="16x16">
    <link rel="apple-touch-icon" href="{{ \App\Support\Media::publicUrl('assets/seo/apple-touch-icon.png') }}">

    <link rel="stylesheet" href="{{ asset('assets/vendor/animation/animate.min.css') }}">
    <link href="https://fonts.googleapis.com" rel="preconnect">
    <link crossorigin href="https://fonts.gstatic.com" rel="preconnect">
    <link href="https://fonts.googleapis.com/css2?family=Rubik:ital,wght@0,300..900;1,300..900&display=swap"
        rel="stylesheet">
    <link rel="stylesheet" type="text/css" href="{{ asset('assets/vendor/flag-icons-master/flag-icon.css') }}">
    <link rel="stylesheet" type="text/css" href="{{ asset('assets/vendor/tabler-icons/tabler-icons.css') }}">
    <link rel="stylesheet" type="text/css" href="{{ asset('assets/vendor/bootstrap/bootstrap.min.css') }}">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="stylesheet" href="{{ asset('assets/css/admin-theme.css') }}" />

    <style>
        /* KUNCI SUPAYA TIDAK ADA SCROLL (VERTICAL & HORIZONTAL) */
        html,
        body {
            width: 100%;
            height: 100%;
            height: 100vh;
            margin: 0;
            padding: 0;
            overflow: hidden !important;
            box-sizing: border-box;
            background-color: #090C11;
            color: #F5F5F5;
        }

        *,
        ::after,
        ::before {
            box-sizing: border-box;
        }

        /* WRAPPER UTAMA MEMENUHI KESELURUHAN LAYAR */
        .app-wrapper {
            width: 100vw;
            height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
        }

        main {
            width: 100%;
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        /* LOGIN CONTAINER MEMENUHI WRAPPER AGAR BACKGROUND LEBAR LAYAR */
        .login-form-container {
            width: 100%;
            height: 100vh;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            padding: 1.5rem;
            background: #090C11;
            color: #F5F5F5;
        }

        /* CARD FORM DIBATASI LEBARNYA AGAR RAPI DI DESKTOP DAN BISA MEMBUNGKUS CONTENT
           Specificity disamakan dengan admin-theme.css (.login-form-container .form_container)
           agar background kartu tidak tertimpa menjadi putih. */
        .login-form-container .form_container {
            width: 100%;
            max-width: 420px;
            background: #181F27;
            background-color: #181F27;
            border: 1px solid rgba(255, 255, 255, 0.12);
            border-radius: 14px;
            padding: 1.75rem;
            box-shadow: 0 20px 50px rgba(0, 0, 0, 0.55);
        }

        .login-form-container .form_container .app-form {
            padding: 0;
        }

        .login-form-container .form_container h3 {
            color: #F8FAFC;
            font-weight: 700;
        }

        .login-form-container .form_container p,
        .login-form-container .form_container .text-secondary {
            color: #CBD5E1 !important;
        }

        .login-form-container .form_container .form-label {
            color: #F1F5F9;
            font-weight: 500;
        }

        .login-form-container .form_container .form-control {
            background: #232C3B;
            background-color: #232C3B;
            border: 1px solid rgba(255, 255, 255, 0.16);
            color: #F8FAFC;
        }

        .login-form-container .form_container .form-control::placeholder {
            color: #94A3B8 !important;
            opacity: 1 !important;
        }

        .login-form-container .form_container .form-control:focus {
            background: #232C3B;
            background-color: #232C3B;
            border-color: #38BDF8;
            color: #F8FAFC;
            box-shadow: 0 0 0 3px rgba(56, 189, 248, 0.25);
        }

        .login-form-container .form_container #togglePassword {
            color: #CBD5E1 !important;
        }

        /* UKURAN LOGO */
        .logo-img {
            max-width: 170px;
            height: auto;
            display: inline-block;
            padding-bottom: 40px;
        }

        /* PENYESUAIAN MOBILE (HP) */
        @media (max-width: 576px) {
            .logo-img {
                max-width: 190px;
            }

            .login-form-container {
                padding-left: 1.25rem !important;
                padding-right: 1.25rem !important;
            }

            .mb-4 {
                margin-bottom: 0.75rem !important;
            }

            .mb-3 {
                margin-bottom: 0.5rem !important;
            }
        }

        /* ANIMASI POPUP iOS */
        @keyframes ios-zoom {
            0% {
                opacity: 0;
                transform: scale(1.1);
            }

            100% {
                opacity: 1;
                transform: scale(1);
            }
        }

        .animate__ios-zoom {
            animation-name: ios-zoom;
            animation-timing-function: cubic-bezier(0.1, 0.7, 0.1, 1);
        }

        /* CUSTOM SWEETALERT iOS */
        .ios-popup {
            font-family: -apple-system, BlinkMacSystemFont, "SF Pro Text", sans-serif !important;
            background: rgba(255, 255, 255, 0.98) !important;
            backdrop-filter: blur(20px) !important;
            border-radius: 14px !important;
            width: 270px !important;
            padding: 0 !important;
            border: none !important;
        }

        /* Ikon error iOS-style — SATU lingkaran bersih, bukan menimpa ikon
           bawaan SweetAlert2. Sebelumnya iconHtml diisi ikon error bawaan
           swal2 (yang punya garis X animasinya sendiri) DAN sebuah tanda X
           tambahan, lalu garis bawaan coba disembunyikan lewat
           [class^=swal2-x-mark-line] — hasilnya dua lapis ikon X yang saling
           tumpang tindih dan border lingkaran yang tidak center, persis
           seperti yang terlihat rusak di layar login. Perbaikannya: matikan
           seluruh render ikon bawaan swal2 (border/background di elemen
           .swal2-icon sendiri dilucuti), sisakan HANYA satu <svg> tanda X
           (bukan emoji/glyph Unicode) yang disuntik lewat iconHtml, lalu
           gambar satu lingkaran bersih di sekelilingnya di sini. */
        .ios-icon {
            width: 45px !important;
            height: 45px !important;
            border: 2px solid #f27474 !important;
            border-radius: 50% !important;
            background: transparent !important;
            color: #f27474 !important;
            margin: 20px auto 5px !important;
            padding: 0 !important;
            display: flex !important;
            justify-content: center !important;
            align-items: center !important;
            font-size: 20px !important;
            line-height: 1 !important;
            animation: none !important;
        }

        /* Matikan seluruhnya elemen ikon bawaan swal2 (garis X animasi,
           lingkaran belah dua warna, dsb) — .ios-icon di atas yang jadi
           satu-satunya elemen visual ikon. */
        .ios-icon [class^="swal2-x-mark-line"],
        .ios-icon .swal2-success-ring,
        .ios-icon .swal2-success-fix,
        .ios-icon .swal2-success-circular-line-left,
        .ios-icon .swal2-success-circular-line-right {
            display: none !important;
        }

        .ios-icon .swal2-icon-content {
            display: flex !important;
            align-items: center !important;
            justify-content: center !important;
            font-size: 20px !important;
            line-height: 1 !important;
        }

        .ios-title {
            font-size: 17px !important;
            font-weight: 600 !important;
            padding: 5px 15px !important;
        }

        .ios-text {
            font-size: 14px !important;
            color: #333 !important;
            padding: 0 15px 15px 15px !important;
            border-bottom: 0.5px solid rgba(0, 0, 0, 0.1) !important;
            width: 100%;
        }

        .ios-actions {
            display: flex !important;
            width: 100% !important;
            margin: 0 !important;
        }

        .ios-btn-allow,
        .ios-btn-deny {
            flex: 1 !important;
            border: none !important;
            background: transparent !important;
            color: #0050C1 !important;
            font-size: 15px !important;
            padding: 12px 0 !important;
            outline: none !important;
            box-shadow: none !important;
            -webkit-tap-highlight-color: transparent !important;
        }

        .ios-btn-allow {
            order: 2;
            font-weight: 400 !important;
            border-left: 0.5px solid rgba(0, 0, 0, 0.1) !important;
        }

        .ios-btn-deny {
            order: 1;
            font-weight: 400 !important;
        }

        .ios-btn-allow:active,
        .ios-btn-deny:active {
            background-color: rgba(0, 0, 0, 0.05) !important;
        }

        /* FIX UNTUK INPUT PASSWORD */
        #togglePassword:focus {
            outline: none !important;
        }

        .form-control:focus {
            box-shadow: 0 0 0 3px rgba(0, 80, 193, 0.35);
            border-color: #0050C1;
            background: #313C4C;
            color: #F5F5F5;
        }

        .btn-primary {
            background-color: #C6C62A !important;
            border-color: #C6C62A !important;
            color: #10242C !important;
            font-weight: 700;
        }

        .btn-primary:hover {
            background-color: #D7D73C !important;
            border-color: #D7D73C !important;
            color: #10242C !important;
        }
    </style>
</head>

<body>
    <div class="app-wrapper">
        <main class="p-0">
            <div class="container-fluid p-0 h-100">
                <div class="row g-0 h-100 justify-content-center align-items-center">
                    <div class="col-12 h-100">
                        <div class="login-form-container">

                            <div class="mb-3 text-center">
                                <a class="logo" href="{{ url('/') }}">
                                    <img alt="ALIGO" src="{{ \App\Support\Media::publicUrl('assets/images/logo/logo-aligo.webp') }}"
                                        class="img-fluid logo-img">
                                </a>
                            </div>

                            <div class="form_container">
                                <form class="app-form" method="POST" action="{{ route('login') }}">
                                    @csrf

                                    <div class="mb-3 text-center">
                                        <h3 class="mb-1">Masuk</h3>
                                        <p class="f-s-12 text-secondary mb-3">Masukkan email dan kata sandi Anda <br />
                                            dengan benar</p>
                                    </div>

                                    <div class="mb-3">
                                        <label class="form-label" for="email">Email atau Username</label>
                                        <input class="form-control @error('email') is-invalid @enderror" type="text"
                                            name="email" id="email" value="{{ old('email') }}" required
                                            autofocus placeholder="Email atau username">
                                        @error('email')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>

                                    <div class="mb-3">
                                        <label class="form-label" for="password">Kata Sandi</label>
                                        <div class="position-relative">
                                            <input class="form-control @error('password') is-invalid @enderror"
                                                type="password" name="password" id="password" autocomplete="current-password" required
                                                placeholder="Masukkan kata sandi" style="padding-right: 45px;">

                                            <button type="button" id="togglePassword"
                                                aria-label="Tampilkan kata sandi"
                                                class="position-absolute end-0 top-50 translate-middle-y border-0 bg-transparent pe-3 text-secondary"
                                                style="z-index: 10; cursor: pointer;">
                                                <i class="ti ti-eye" id="eyeIcon" aria-hidden="true" style="font-size: 1.25rem;"></i>
                                            </button>
                                        </div>
                                        @error('password')
                                            <div class="invalid-feedback d-block">{{ $message }}</div>
                                        @enderror
                                    </div>

                                    <x-turnstile-widget action="admin_login" theme="dark" />

                                    <div class="mt-4">
                                        <button type="submit" class="btn btn-primary w-100">MASUK</button>
                                    </div>
                                </form>
                            </div>

                            <p class="mt-3 text-center text-secondary f-s-12 mb-0">Copyright © {{ date('Y') }} ALIGO</p>

                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <script src="{{ asset('assets/vendor/bootstrap/bootstrap.bundle.min.js') }}"></script>
    {{-- SweetAlert2 dilayani lokal (dipin v11.7.20), bukan dari CDN floating @11. --}}
    <script src="{{ asset('vendor/sweetalert/sweetalert.all.js') }}"></script>

    <script nonce="{{ request()->attributes->get('csp_nonce') }}">
        /* 1. Fungsi Toggle Password (Eye Icon) */
        const togglePassword = document.querySelector('#togglePassword');
        const passwordInput = document.querySelector('#password');
        const eyeIcon = document.querySelector('#eyeIcon');

        togglePassword.addEventListener('click', function() {
            const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
            passwordInput.setAttribute('type', type);

            // Ganti ikon menggunakan class Tabler
            if (type === 'password') {
                eyeIcon.classList.replace('ti-eye-off', 'ti-eye');
            } else {
                eyeIcon.classList.replace('ti-eye', 'ti-eye-off');
            }
        });

        /* 2. Alert iOS Style untuk Error Login */
        @if ($errors->any())
            let errorMsg = '{{ $errors->first() }}';
            if (errorMsg.includes('credentials do not match')) {
                errorMsg = 'Email atau kata sandi yang Anda masukkan salah.';
            }

            Swal.fire({
                title: 'Login Gagal',
                text: errorMsg,
                icon: 'error',
                iconHtml: '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>',
                position: 'center',
                focusConfirm: false,
                focusCancel: false,
                returnFocus: false,
                allowEnterKey: false,
                buttonsStyling: false,
                showConfirmButton: true,
                showCancelButton: true,
                confirmButtonText: 'Coba Lagi',
                cancelButtonText: 'Tutup',
                customClass: {
                    popup: 'ios-popup',
                    title: 'ios-title',
                    htmlContainer: 'ios-text',
                    actions: 'ios-actions',
                    confirmButton: 'ios-btn-allow',
                    cancelButton: 'ios-btn-deny',
                    icon: 'ios-icon'
                },
                showClass: {
                    popup: 'animate__animated animate__ios-zoom animate__faster'
                },
                hideClass: {
                    popup: 'animate__animated animate__fadeOut animate__faster'
                }
            });
        @endif
    </script>
</body>

</html>
