@extends('store.layouts.app', ['page' => 'calculator', 'bodyClass' => 'tgz-page tgz-calculator'])

@section('title', 'Kalkulator Magic Wheel Mobile Legends (Diamond) — ALIGO')
@section('description', 'Perkirakan total diamond yang dibutuhkan untuk mendapatkan skin event Magic Wheel Mobile Legends.')
@section('canonical', route('storefront.calculator.magic-wheel'))

@section('content')
    @include('store.calculator._star-point', [
        'heading'     => 'Kalkulator Magic Wheel Mobile Legends',
        'lead'        => 'Digunakan untuk mengetahui total estimasi diamond yang dibutuhkan untuk mendapatkan skin Magic Wheel.',
        'sliderLabel' => 'Geser sesuai dengan Titik Magic Wheel Kamu',
        'computeFn'   => 'magicWheelDiamond',
        'maxSlider'   => 199,
        'topupUrl'    => $topupUrl,
    ])
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/calculator.js') }}"></script>
@endpush
