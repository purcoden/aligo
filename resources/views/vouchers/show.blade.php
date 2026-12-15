@section('title', 'Pemakaian Voucher')
<x-app-layout>
    @php $rp = fn ($n) => 'Rp' . number_format((int) $n, 0, ',', '.'); @endphp

    <div class="container-fluid">
        <div class="header-box mb-4">
            <a href="{{ route('vouchers.index') }}" class="small text-muted"><i class="fa-solid fa-arrow-left me-1"></i> Daftar Voucher</a>
            <h5 class="mb-0 fw-bold mt-1">Voucher {{ $voucher->code }} <span class="stage-pill {{ $voucher->status_label === 'Aktif' ? 'available' : 'empty' }}">{{ $voucher->status_label }}</span></h5>
            <span class="small text-muted">
                {{ $voucher->type === 'percent' ? $voucher->value . '%' : $rp($voucher->value) }}
                &middot; min. {{ $rp($voucher->min_purchase) }}
                @if ($voucher->max_discount) &middot; maks. {{ $rp($voucher->max_discount) }} @endif
            </span>
        </div>

        <div class="row g-3 mb-4" data-role="voucher-stats">
            <div class="col-6 col-md-3"><div class="card border-0 shadow-sm"><div class="card-body"><div class="small text-muted">Pemakaian aktif</div><div class="fs-4 fw-bold">{{ $activeUses }}{{ $voucher->quota ? ' / ' . $voucher->quota : '' }}</div></div></div></div>
            <div class="col-6 col-md-3"><div class="card border-0 shadow-sm"><div class="card-body"><div class="small text-muted">Dilepas (batal/kedaluwarsa)</div><div class="fs-4 fw-bold">{{ $releasedUses }}</div></div></div></div>
            <div class="col-6 col-md-3"><div class="card border-0 shadow-sm"><div class="card-body"><div class="small text-muted">Total potongan (aktif)</div><div class="fs-4 fw-bold">{{ $rp($totalDiscount) }}</div></div></div></div>
        </div>

        <div class="card border-0 shadow-sm" style="border-radius:12px;">
            <div class="card-body p-0">
                <div class="table-responsive p-3">
                    <table class="table align-middle mb-0" data-role="redemption-table">
                        <thead>
                            <tr>
                                <th>Waktu</th>
                                <th>Pelanggan</th>
                                <th>Email</th>
                                <th>IP (dipotong)</th>
                                <th>Pesanan</th>
                                <th class="text-end">Harga awal</th>
                                <th class="text-end">Potongan</th>
                                <th class="text-end">Harga akhir</th>
                                <th class="text-center">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($redemptions as $r)
                                <tr>
                                    <td class="small">{{ $r->redeemed_at->format('d M Y H:i') }}</td>
                                    <td>{{ $r->customer?->name ?? $r->transaction?->customer_name ?? 'Tamu' }}</td>
                                    <td class="small">{{ $r->email }}</td>
                                    <td class="small text-muted">{{ $r->ip_masked ?? '-' }}</td>
                                    <td class="small">{{ $r->transaction?->reference ?? '(pesanan dihapus)' }}</td>
                                    <td class="text-end">{{ $rp($r->original_amount) }}</td>
                                    <td class="text-end text-success">-{{ $rp($r->discount_amount) }}</td>
                                    <td class="text-end fw-semibold">{{ $rp($r->final_amount) }}</td>
                                    <td class="text-center small">
                                        @if ($r->released_at)
                                            <span class="stage-pill empty" title="{{ $r->released_at->format('d M Y H:i') }}">Dilepas ({{ $r->release_reason }})</span>
                                        @else
                                            <span class="stage-pill available">Terpakai</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="9" class="text-center text-muted py-4">Voucher ini belum dipakai.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="mt-3">{{ $redemptions->links() }}</div>
    </div>
</x-app-layout>
