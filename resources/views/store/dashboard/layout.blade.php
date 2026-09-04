{{--
    Shell dashboard pelanggan. Menyatukan sidebar + kolom konten supaya empat
    halaman dashboard tidak masing-masing menyalin struktur yang sama.

    Halaman turunan mengisi @section('dashboard') dan boleh menyetel
    @section('title') seperti biasa.
--}}
@extends('store.layouts.app', ['page' => $page ?? 'akun'])

@push('head')
    <meta name="robots" content="noindex,nofollow">
@endpush

@section('content')
    <main class="ag-page">
        <div class="ag-shell ag-dashboard">
            @include('store.dashboard.partials.sidebar')

            <div class="ag-dashboard__main">
                @if (session('status'))
                    <div class="ag-toast page-toast">
                        <x-ag-icon name="info" />
                        <span>{{ session('status') }}</span>
                    </div>
                @endif

                @yield('dashboard')
            </div>
        </div>
    </main>
@endsection
