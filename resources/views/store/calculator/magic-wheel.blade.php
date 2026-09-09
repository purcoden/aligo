@extends('store.layouts.app', ['page' => 'calculator'])

@section('title', 'Kalkulator Magic Wheel — ALIGO')
@section('description', 'Perkirakan total diamond yang dibutuhkan untuk menuntaskan event Magic Wheel Mobile Legends.')
@section('canonical', route('storefront.calculator.magic-wheel'))

@section('content')
    @include('store.calculator._star-point', [
        'heading'   => 'Kalkulator Magic Wheel',
        'lead'      => 'Geser sesuai poin bintang Magic Wheel kamu untuk melihat estimasi diamond yang masih dibutuhkan.',
        'computeFn' => 'magicWheelDiamond',
        'maxSlider' => 199,
        'topupUrl'  => $topupUrl,
    ])
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/calculator.js') }}"></script>
@endpush
