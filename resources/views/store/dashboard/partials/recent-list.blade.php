{{--
    Daftar ringkas transaksi terbaru (beranda dashboard). Baris menautkan ke
    /pembayaran/{reference} (halaman yang sudah ada). Variabel: $transactions.
--}}
@if ($transactions->isEmpty())
    <div class="ag-empty">
        <span class="ag-empty__icon" aria-hidden="true"><x-ag-icon name="receipt" /></span>
        <p class="ag-empty__text">Kamu belum punya transaksi.</p>
    </div>
@else
    <ul class="ag-recent">
        @foreach ($transactions as $trx)
            @php $orderStatus = \App\Support\CustomerOrderStatus::resolve($trx); @endphp
            <li>
                <a href="{{ route('storefront.payment.show', $trx->reference) }}" class="ag-recent__row">
                    <span class="ag-recent__main">
                        <span class="ag-recent__name"><x-service-name :value="$trx->service_name" :icons="false" /></span>
                        <span class="ag-recent__meta">{{ $trx->created_at->format('d/m/Y H:i') }} · Rp {{ number_format((int) $trx->sell_price, 0, ',', '.') }}</span>
                    </span>
                    <span class="ag-badge ag-badge--{{ $orderStatus['tone'] }}">{{ $orderStatus['label'] }}</span>
                </a>
            </li>
        @endforeach
    </ul>
@endif
