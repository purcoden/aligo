@extends('store.layouts.app', ['page' => 'calculator'])

@section('title', 'Kalkulator Zodiac — ALIGO')
@section('description', 'Perkirakan total diamond yang dibutuhkan untuk menuntaskan event Zodiac Mobile Legends.')
@section('canonical', route('storefront.calculator.zodiac'))

@section('content')
    @include('store.calculator._star-point', [
        'heading'   => 'Kalkulator Zodiac',
        'lead'      => 'Geser sesuai poin bintang Zodiac kamu untuk melihat estimasi diamond yang masih dibutuhkan.',
        'computeFn' => 'zodiacDiamond',
        'maxSlider' => 99,
        'topupUrl'  => $topupUrl,
    ])
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/calculator.js') }}"></script>
@endpush
