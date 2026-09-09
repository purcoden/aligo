@extends('store.layouts.app', ['page' => 'calculator'])

@section('title', 'Kalkulator Win Rate — ALIGO')
@section('description', 'Hitung total pertandingan yang harus dimenangkan untuk mencapai target win rate di Mobile Legends.')
@section('canonical', route('storefront.calculator.winrate'))

@section('content')
    <main class="ag-page">
        <div class="ag-shell ag-calcpage">
            <div class="ag-calcpage__intro">
                <img class="ag-calcpage__logo" src="{{ asset('assets/images/general/logo.webp') }}"
                     alt="{{ config('storefront.brand') }}" width="180" height="120">
                <h1 class="ag-calcpage__title">Kalkulator Win Rate</h1>
                <p class="ag-calcpage__lead">
                    Digunakan untuk menghitung total jumlah pertandingan yang harus diambil untuk mencapai target tingkat kemenangan yang diinginkan.
                </p>
            </div>

            <form class="ag-calcpage__form" data-js="winrate-calculator" novalidate>
                <div class="ag-calcpage__fields">
                    <div class="ag-calcpage__field">
                        <label class="ag-calcpage__label" for="wrTotalMatch">Total Pertandingan Kamu Saat Ini</label>
                        <input class="ag-calcpage__input" id="wrTotalMatch" type="number" inputmode="numeric" min="0" step="1"
                               placeholder="Contoh: 223" autocomplete="off" data-role="total-match">
                    </div>

                    <div class="ag-calcpage__field">
                        <label class="ag-calcpage__label" for="wrRateNow">Total Win Rate Kamu Saat Ini</label>
                        <input class="ag-calcpage__input" id="wrRateNow" type="number" inputmode="decimal" min="0" max="100" step="0.1"
                               placeholder="Contoh: 54" autocomplete="off" data-role="win-rate-now">
                    </div>

                    <div class="ag-calcpage__field">
                        <label class="ag-calcpage__label" for="wrTarget">Win Rate Total yang Kamu Inginkan</label>
                        <input class="ag-calcpage__input" id="wrTarget" type="number" inputmode="decimal" min="0" max="99.9" step="0.1"
                               placeholder="Contoh: 70" autocomplete="off" data-role="target">
                    </div>
                </div>

                <div class="ag-calcpage__actions">
                    <button type="submit" class="ag-btn ag-btn--primary">Hitung</button>
                    <a class="ag-btn ag-btn--primary" href="{{ $jokiUrl }}" target="_blank" rel="noopener">Pesan Joki</a>
                </div>

                <div class="ag-calcpage__result" data-role="result-panel" role="status" aria-live="polite" hidden>
                    <p class="ag-calcpage__result-text" data-role="result-text"></p>
                </div>
            </form>
        </div>
    </main>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/calculator.js') }}"></script>
@endpush
