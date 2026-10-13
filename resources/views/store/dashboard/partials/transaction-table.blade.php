{{--
    Daftar transaksi pelanggan (Riwayat Transaksi). Struktur mengikuti referensi:
    kolom Tanggal (tanggal panjang + jam WIB) · Layanan (nama, ikon status, nomor
    invoice, harga) · Tujuan (kotak baca-saja + tombol salin) · Detail (tombol ikon
    yang membuka jendela "Detail Pesanan").

    Dirender SEKALI sebagai tabel (lebar) dan SEKALI sebagai daftar kartu (sempit);
    container query (.ag-trx-wrap) menampilkan salah satunya dan menyembunyikan yang
    lain dengan display:none, jadi hanya satu yang terbaca pembaca layar. Tanpa
    container query, daftar kartu yang tampil.

    Detail pesanan: tombol .ag-detail-btn membawa rincian di data-detail (JSON dari
    CustomerTransactionDetail::rows) dan dibuka oleh dashboard-history.js lewat
    <dialog>. Tanpa JS tombol tetap tautan biasa ke /pembayaran/{reference}.
    ID transaksi provider, kode layanan, harga modal, dan hasil pesanan TIDAK ikut.

    Variabel: $transactions, $emptyText (opsional), $orderUrl (opsional, CTA empty state).
--}}
@php
    $orderUrl = $orderUrl ?? route('storefront.dashboard.order');
@endphp

<div class="ag-trx-wrap">
    @if ($transactions->isEmpty())
        <div class="ag-empty ag-empty--inline">
            <span class="ag-empty__icon" aria-hidden="true"><x-ag-icon name="receipt" /></span>
            <p class="ag-empty__text">{{ $emptyText ?? 'Belum ada transaksi.' }}</p>
            <a href="{{ $orderUrl }}" class="ag-btn ag-btn--primary">Mulai top up</a>
        </div>
    @else
        @php
            $prepared = $transactions->map(function ($trx) {
                $status = \App\Support\CustomerOrderStatus::resolve($trx);

                return [
                    'trx'    => $trx,
                    'status' => $status,
                    'icon'   => \App\Support\CustomerOrderStatus::iconFor($status['tone']),
                    'pay'    => \App\Support\CustomerOrderStatus::needsPayment($trx),
                    'url'    => route('storefront.payment.show', $trx->reference),
                    'date'   => \App\Support\CustomerTransactionDetail::dateParts($trx->created_at),
                    'detail' => json_encode(
                        \App\Support\CustomerTransactionDetail::rows($trx),
                        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
                    ),
                    'target' => trim((string) $trx->target) . ($trx->zone ? ' (' . $trx->zone . ')' : ''),
                ];
            });
        @endphp

        {{-- Tabel: >= 940px lebar wadah --}}
        <div class="ag-trx-table ag-table-wrap">
            <table class="ag-table">
                <thead>
                    <tr>
                        <th scope="col" class="ag-col-date">Tanggal</th>
                        <th scope="col">Layanan</th>
                        <th scope="col" class="ag-col-target">Tujuan</th>
                        <th scope="col" class="ag-col-action">Detail</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($prepared as $row)
                        @php $trx = $row['trx']; @endphp
                        <tr>
                            <td class="ag-col-date">
                                <span class="ag-trx__day">{{ $row['date'][0] }}</span>
                                <span class="ag-trx__time">{{ $row['date'][1] }}</span>
                            </td>
                            <td class="ag-col-item">
                                <span class="ag-trx__svc" title="{{ $trx->service_name }}"><x-service-name :value="$trx->service_name" :icons="false" /></span>
                                <span class="ag-trx__line ag-trx__line--{{ $row['status']['tone'] }}" title="{{ $row['status']['label'] }}">
                                    <x-ag-icon :name="$row['icon']" />
                                    <span>Trx: <span class="ag-mono">{{ $trx->reference }}</span></span>
                                </span>
                                <span class="ag-trx__status ag-trx__status--{{ $row['status']['tone'] }}">{{ $row['status']['label'] }}</span>
                                <span class="ag-trx__price">Harga: Rp {{ number_format((int) $trx->sell_price, 0, ',', '.') }}</span>
                            </td>
                            <td class="ag-col-target">
                                <span class="ag-copybox">
                                    <input type="text" readonly value="{{ $row['target'] }}" aria-label="Tujuan pesanan {{ $trx->reference }}">
                                    <button type="button" class="ag-copybox__btn" data-role="copy-target" data-copy="{{ $row['target'] }}"
                                            aria-label="Salin tujuan {{ $row['target'] }}" title="Salin">
                                        <x-ag-icon name="doc" />
                                    </button>
                                </span>
                            </td>
                            <td class="ag-col-action">
                                <a href="{{ $row['url'] }}" class="ag-detail-btn" data-role="trx-detail" data-detail='{!! $row['detail'] !!}'
                                   data-url="{{ $row['url'] }}" data-pay="{{ $row['pay'] ? '1' : '0' }}"
                                   aria-label="Detail pesanan {{ $trx->reference }}" title="Detail">
                                    <x-ag-icon name="grid" />
                                </a>
                                @if ($row['pay'])
                                    <a href="{{ $row['url'] }}" class="ag-pay-link">Bayar</a>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{-- Kartu: < 940px lebar wadah --}}
        <ul class="ag-trx-list">
            @foreach ($prepared as $row)
                @php $trx = $row['trx']; @endphp
                <li class="ag-trx">
                    <div class="ag-trx__top">
                        <p class="ag-trx__name"><x-service-name :value="$trx->service_name" :icons="false" /></p>
                        <span class="ag-badge ag-badge--{{ $row['status']['tone'] }}">{{ $row['status']['label'] }}</span>
                    </div>

                    <p class="ag-trx__when">{{ $row['date'][0] }} · {{ $row['date'][1] }}</p>

                    <span class="ag-copybox">
                        <input type="text" readonly value="{{ $row['target'] }}" aria-label="Tujuan pesanan {{ $trx->reference }}">
                        <button type="button" class="ag-copybox__btn" data-role="copy-target" data-copy="{{ $row['target'] }}"
                                aria-label="Salin tujuan {{ $row['target'] }}" title="Salin">
                            <x-ag-icon name="doc" />
                        </button>
                    </span>

                    <div class="ag-trx__foot">
                        <div class="ag-trx__facts">
                            <strong>Rp {{ number_format((int) $trx->sell_price, 0, ',', '.') }}</strong>
                            <span class="ag-mono ag-trx__ref">{{ $trx->reference }}</span>
                        </div>
                        <div class="ag-trx__actions">
                            @if ($row['pay'])
                                <a href="{{ $row['url'] }}" class="ag-btn ag-btn--sm ag-btn--primary" aria-label="Bayar pesanan {{ $trx->reference }}">Bayar</a>
                            @endif
                            <a href="{{ $row['url'] }}" class="ag-detail-btn" data-role="trx-detail" data-detail='{!! $row['detail'] !!}'
                               data-url="{{ $row['url'] }}" data-pay="{{ $row['pay'] ? '1' : '0' }}"
                               aria-label="Detail pesanan {{ $trx->reference }}" title="Detail">
                                <x-ag-icon name="grid" />
                            </a>
                        </div>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</div>
