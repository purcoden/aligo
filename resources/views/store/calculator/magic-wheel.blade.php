@extends('store.layouts.app', ['page' => 'calculator', 'bodyClass' => 'tgz-page tgz-calculator'])

@section('title', 'Kalkulator Magic Wheel MLBB — Hitung Estimasi Diamond Skin Legend | ALIGO')
@section('description', 'Hitung estimasi total diamond yang dibutuhkan untuk mendapatkan Magic Core dan skin Legend di event Magic Wheel Mobile Legends (MLBB) dari poin saat ini.')
@section('canonical', route('storefront.calculator.magic-wheel'))

@section('content')
    @include('store.calculator._star-point', [
        'heading'     => 'Kalkulator Magic Wheel Mobile Legends',
        'lead'        => 'Digunakan untuk mengetahui total estimasi diamond yang dibutuhkan untuk mendapatkan skin Legend di event Magic Wheel MLBB.',
        'sliderLabel' => 'Geser sesuai dengan Titik Magic Wheel Kamu',
        'computeFn'   => 'magicWheelDiamond',
        'maxSlider'   => 199,
        'topupUrl'    => $topupUrl,
        'guideTitle'  => 'Cara Menghitung Estimasi Diamond Magic Wheel MLBB',
        'guideIntro'  => 'Geser slider sesuai jumlah poin Magic Wheel yang sudah kamu kumpulkan di dalam game Mobile Legends. Kalkulator menghitung estimasi maksimal diamond hingga poin 200 dengan skema 5x draw (270 diamond) dan 1x draw (60 diamond).',
        'faqs'        => [
            ['Berapa poin maksimal untuk mendapatkan Magic Core di Magic Wheel?', 'Skala estimasi menggunakan batas 200 poin sebagai acuan perhitungan maksimal draw di Magic Wheel Mobile Legends.'],
            ['Apakah jumlah diamond bisa lebih hemat dari estimasi?', 'Bisa. Jika kamu memiliki Crystal of Aurora (CoA) atau Magic Wheel Potion, jumlah diamond yang dibutuhkan akan berkurang sesuai item yang dimiliki.'],
        ],
        'relatedLinks' => [
            ['Kalkulator Win Rate Mobile Legends (MLBB)', route('storefront.calculator.winrate')],
            ['Kalkulator Skin Zodiac Mobile Legends', route('storefront.calculator.zodiac')],
            ['Top Up Diamond Mobile Legends', route('storefront.product', 'mobile-legends')],
        ],
    ])
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/calculator.js') }}"></script>
@endpush
