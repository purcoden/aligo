@extends('store.layouts.app', ['page' => 'calculator', 'bodyClass' => 'tgz-page tgz-calculator'])

@section('title', 'Kalkulator Zodiac MLBB — Hitung Estimasi Diamond Skin Zodiac | ALIGO')
@section('description', 'Hitung estimasi maksimal diamond untuk mendapatkan skin Zodiac Mobile Legends (MLBB) berdasarkan Star Power kamu saat ini. Gratis dan langsung tampil.')
@section('canonical', route('storefront.calculator.zodiac'))

@section('content')
    @include('store.calculator._star-point', [
        'heading'     => 'Kalkulator Zodiac Mobile Legends',
        'lead'        => 'Digunakan untuk mengetahui total estimasi diamond yang dibutuhkan untuk mendapatkan skin Zodiac MLBB dari Star Power saat ini.',
        'sliderLabel' => 'Geser sesuai dengan Titik Zodiac Kamu',
        'computeFn'   => 'zodiacDiamond',
        'maxSlider'   => 99,
        'topupUrl'    => $topupUrl,
        'guideTitle'  => 'Cara Menghitung Estimasi Diamond Skin Zodiac MLBB',
        'guideIntro'  => 'Geser slider sesuai angka Star Power Zodiac yang sudah kamu miliki di menu Summon Zodiac Mobile Legends. Kalkulator menghitung estimasi maksimal diamond hingga mencapai 100 Star Power.',
        'faqs'        => [
            ['Berapa Star Power yang dibutuhkan untuk mendapatkan skin Zodiac?', 'Kamu membutuhkan 100 Star Power di event Zodiac Summon Mobile Legends untuk membuka skin Zodiac yang sedang berlangsung.'],
            ['Apakah Star Power Zodiac hangus saat pergantian bulan?', 'Tidak. Star Power yang sudah terkumpul tetap tersimpan dan bisa dilanjutkan pada rotasi skin Zodiac berikutnya, plus bonus poin jika kamu sudah memiliki skin Zodiac lain.'],
        ],
        'relatedLinks' => [
            ['Kalkulator Win Rate Mobile Legends (MLBB)', route('storefront.calculator.winrate')],
            ['Kalkulator Magic Wheel Mobile Legends', route('storefront.calculator.magic-wheel')],
            ['Top Up Diamond Mobile Legends', route('storefront.product', 'mobile-legends')],
        ],
    ])
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/calculator.js') }}"></script>
@endpush
