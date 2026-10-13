{{--
    Kontrak halaman dashboard pelanggan: turunan mengisi @section('dashboard')
    dan boleh menyetel @section('title'). Seluruh shell (sidebar, topbar,
    drawer, bottom bar) ada di layouts/dashboard — dashboard BUKAN lagi
    halaman storefront publik yang ditambah sidebar.
--}}
@extends('store.layouts.dashboard')

@section('content')
    @yield('dashboard')
@endsection
