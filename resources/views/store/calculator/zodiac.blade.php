@extends('store.layouts.app', ['page' => 'calculator', 'bodyClass' => 'tgz-page tgz-calculator'])

@section('title', 'Kalkulator Zodiac Mobile Legends (Diamond) — ALIGO')
@section('description', 'Perkirakan total diamond yang dibutuhkan untuk mendapatkan skin event Zodiac Mobile Legends.')
@section('canonical', route('storefront.calculator.zodiac'))

@section('content')
    @include('store.calculator._star-point', [
        'heading'     => 'Kalkulator Zodiac Mobile Legends',
        'lead'        => 'Digunakan untuk mengetahui total estimasi diamond yang dibutuhkan untuk mendapatkan skin Zodiac.',
        'sliderLabel' => 'Geser sesuai dengan Titik Zodiac Kamu',
        'computeFn'   => 'zodiacDiamond',
        'maxSlider'   => 99,
        'topupUrl'    => $topupUrl,
    ])
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/calculator.js') }}"></script>
@endpush
