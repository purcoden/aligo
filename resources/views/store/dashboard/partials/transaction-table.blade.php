{{--
    Kolom "ID Trx" (trx_id milik provider) sengaja TIDAK ditampilkan lagi —
    itu detail operasional, kosongnya bisa berarti "baru beberapa detik" atau
    "menunggu saldo admin", dan pelanggan tidak perlu tahu bedanya atau
    bertanya-tanya kenapa kolom itu kosong. Status sudah cukup memberi tahu
    yang perlu mereka tahu: sedang diproses, tidak perlu tindakan apa pun.

    Label dan warna badge berasal dari App\Support\CustomerOrderStatus, bukan
    status internal (`pending`, `waiting`) apa adanya — lihat catatan di
    kelas itu untuk kenapa.
--}}
<div class="ag-table-wrap">
    <table class="ag-table">
        <thead>
            <tr>
                <th>Nomor Invoice</th>
                <th>Item</th>
                <th>Tujuan</th>
                <th>Harga</th>
                <th>Tanggal</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($transactions as $trx)
                @php $orderStatus = \App\Support\CustomerOrderStatus::resolve($trx); @endphp
                <tr>
                    <td><span class="ag-mono">{{ $trx->reference }}</span></td>
                    <td><x-service-name :value="$trx->service_name" /></td>
                    <td>
                        {{ $trx->target }}@if ($trx->zone)<span class="ag-muted"> ({{ $trx->zone }})</span>@endif
                    </td>
                    <td>Rp {{ number_format((int) $trx->sell_price, 0, ',', '.') }}</td>
                    <td>{{ $trx->created_at->format('d/m/Y H:i') }}</td>
                    <td>
                        <span class="ag-badge ag-badge--{{ $orderStatus['tone'] }}">
                            {{ $orderStatus['label'] }}
                        </span>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6">
                        <p class="ag-empty-state">{{ $emptyText ?? 'Belum ada transaksi.' }}</p>
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
