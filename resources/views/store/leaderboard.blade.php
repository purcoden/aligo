@extends('store.layouts.app', ['page' => 'leaderboard'])

@section('title', 'Leaderboard — Pembeli Teraktif ALIGO')
@section('description', 'Peringkat pembeli teraktif di ALIGO untuk periode hari ini, minggu ini, dan bulan ini.')
@section('canonical', route('storefront.leaderboard'))

@section('content')
    <main class="ag-page">
        <div class="ag-shell">
            <div class="ag-page__head">
                <h1>Leaderboard Pembeli Teraktif</h1>
                <p>Peringkat total pembelian pelanggan ALIGO. Nama sengaja ditampilkan singkat demi privasi.</p>
            </div>

            <div class="ag-leaderboard" data-js="leaderboard">
                <div class="ag-period-tabs" role="tablist" aria-label="Pilih periode leaderboard">
                    @foreach ($periods as $i => $period)
                        <button type="button"
                                class="ag-period-tab{{ $i === 0 ? ' is-active' : '' }}"
                                role="tab"
                                id="lb-tab-{{ $period['key'] }}"
                                aria-controls="lb-panel-{{ $period['key'] }}"
                                aria-selected="{{ $i === 0 ? 'true' : 'false' }}"
                                tabindex="{{ $i === 0 ? '0' : '-1' }}"
                                data-period-tab="{{ $period['key'] }}">
                            {{ $period['label'] }}
                        </button>
                    @endforeach
                </div>

                @foreach ($periods as $i => $period)
                    <section class="ag-rank-list"
                             role="tabpanel"
                             id="lb-panel-{{ $period['key'] }}"
                             aria-labelledby="lb-tab-{{ $period['key'] }}"
                             tabindex="0"
                             data-period-panel="{{ $period['key'] }}">
                        <p class="ag-rank-list__caption">Peringkat &middot; {{ $period['label'] }}</p>

                        @foreach ($period['rows'] as $row)
                            <div class="ag-rank-row">
                                <span class="ag-rank-row__num{{ $row['rank'] <= 3 ? ' is-top' . $row['rank'] : '' }}">
                                    {{ $row['rank'] }}
                                </span>
                                <div class="ag-rank-row__body">
                                    <p class="ag-rank-row__name">{{ $row['name'] }}</p>
                                </div>
                                <span class="ag-rank-row__value">Rp&nbsp;{{ number_format($row['amount'], 0, ',', '.') }}</span>
                            </div>
                        @endforeach
                    </section>
                @endforeach
            </div>
        </div>
    </main>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/leaderboard.js') }}"></script>
@endpush
