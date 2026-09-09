@extends('store.layouts.app', ['page' => 'calculator'])

@section('title', 'Kalkulator Win Rate — ALIGO')
@section('description', 'Hitung berapa pertandingan yang harus kamu menangkan untuk mencapai win rate target di Mobile Legends.')
@section('canonical', route('storefront.calculator.winrate'))

@section('content')
    <main class="ag-page">
        <div class="ag-shell">
            <div class="ag-page__head">
                <h1>Kalkulator Win Rate</h1>
                <p>Hitung total pertandingan yang harus dimenangkan berturut-turut untuk mencapai win rate yang kamu targetkan.</p>
            </div>

            <div class="ag-calc-page">
                <div class="ag-card">
                    <form class="ag-calc-form" data-js="winrate-calculator" novalidate>
                        <div class="ag-field">
                            <label class="ag-field__label" for="wrTotalMatch">Total pertandingan saat ini</label>
                            <input class="ag-input" id="wrTotalMatch" type="number" inputmode="numeric" min="0" step="1"
                                   placeholder="Contoh: 223" autocomplete="off" data-role="total-match">
                        </div>

                        <div class="ag-field">
                            <label class="ag-field__label" for="wrRateNow">Win rate saat ini (%)</label>
                            <input class="ag-input" id="wrRateNow" type="number" inputmode="decimal" min="0" max="100" step="0.1"
                                   placeholder="Contoh: 54" autocomplete="off" data-role="win-rate-now">
                        </div>

                        <div class="ag-field">
                            <label class="ag-field__label" for="wrTarget">Win rate target (%)</label>
                            <input class="ag-input" id="wrTarget" type="number" inputmode="decimal" min="0" max="99.9" step="0.1"
                                   placeholder="Contoh: 70" autocomplete="off" data-role="target">
                        </div>

                        <div class="ag-calc__actions">
                            <button type="submit" class="ag-btn ag-btn--primary">
                                <x-ag-icon name="calculator" /> Hitung
                            </button>
                            <a class="ag-btn ag-btn--ghost" href="{{ $jokiUrl }}" target="_blank" rel="noopener">
                                <x-ag-icon name="whatsapp" /> Pesan Joki
                            </a>
                        </div>

                        <div class="ag-calc-result-panel" data-role="result-panel" role="status" aria-live="polite" hidden>
                            <p class="ag-calc-result-panel__text" data-role="result-text"></p>
                        </div>
                    </form>
                </div>

                <p class="ag-calc-note">
                    Perhitungan mengasumsikan kamu menang terus tanpa kalah. Angka win rate provider joki bisa berbeda dengan estimasi ini.
                </p>
            </div>
        </div>
    </main>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/calculator.js') }}"></script>
@endpush
