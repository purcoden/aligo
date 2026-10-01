{{--
    Satu baris produk Flash Sale (compact). Dipakai halaman edit DAN respons picker
    (FlashSaleController::itemPick), supaya baris yang baru dipilih tampil persis sama.

    Variabel: $sale, $item (service.serviceCategory dimuat), $live (id item => jumlah pesanan hidup),
    $canEdit, $canDelete.
--}}
@php
    $service = $item->service;
    $formId  = 'item-' . $item->id;
    $sold    = $item->sold_offset + ($live[$item->id] ?? 0);
    $rp      = fn ($n) => 'Rp ' . number_format((int) $n, 0, ',', '.');
@endphp
<tr data-role="flash-item-row" data-service-id="{{ $item->vip_service_id }}">
    <td style="min-width:200px">
        <div class="fw-semibold small">{{ $service->display_name }}</div>
        <div class="text-muted" style="font-size:11.5px">
            {{ $service->serviceCategory?->label ?? $service->category }} &middot; {{ $service->code }}
        </div>
        <div style="font-size:11.5px" data-role="price-context">
            Modal {{ $rp($service->base_price) }} &middot; Jual normal {{ $rp($service->sell_price) }}<br>
            Margin {{ $rp($service->profit) }} / {{ number_format($service->margin_percent, 2, ',', '.') }}%
        </div>
        @if ($item->promo_price > $service->sell_price)
            <div class="text-danger" style="font-size:11.5px">Promo tidak berlaku: lebih mahal dari harga jual normal.</div>
        @elseif ($item->promo_price < $service->base_price)
            <div class="text-warning" style="font-size:11.5px">PERHATIAN: harga promo di bawah modal (rugi {{ $rp($service->base_price - $item->promo_price) }} per pesanan).</div>
        @endif
        @unless ($item->is_active)
            <div class="text-muted" style="font-size:11.5px">Nonaktif — belum tayang.</div>
        @endunless
    </td>
    <td style="width:110px" data-label="Harga promo"><input form="{{ $formId }}" type="number" name="promo_price" class="form-control form-control-sm" min="1" required value="{{ $item->promo_price }}" title="Harga Promo = harga yang dibayar pelanggan" @disabled(!$canEdit)></td>
    <td style="width:110px" data-label="Harga coret"><input form="{{ $formId }}" type="number" name="compare_at_price" class="form-control form-control-sm" min="1" required value="{{ $item->compare_at_price }}" title="Harga Coret = hanya harga marketing (tampilan), bukan harga transaksi/normal" @disabled(!$canEdit)></td>
    <td style="width:80px" data-label="Kuota"><input form="{{ $formId }}" type="number" name="quota" class="form-control form-control-sm" min="1" required value="{{ $item->quota }}" title="Kuota (jumlah pesanan)" @disabled(!$canEdit)></td>
    <td style="width:80px" data-label="Terjual awal"><input form="{{ $formId }}" type="number" name="sold_offset" class="form-control form-control-sm" min="0" value="{{ $item->sold_offset }}" title="Terjual awal" @disabled(!$canEdit)></td>
    <td style="width:70px" data-label="Urutan"><input form="{{ $formId }}" type="number" name="sort_order" class="form-control form-control-sm" min="1" value="{{ $item->sort_order }}" title="Urutan" @disabled(!$canEdit)></td>
    <td class="text-center" style="width:60px" data-label="Aktif">
        <input form="{{ $formId }}" type="hidden" name="is_active" value="0">
        <input form="{{ $formId }}" class="form-check-input" type="checkbox" name="is_active" value="1" title="Aktif" @checked($item->is_active) @disabled(!$canEdit)>
    </td>
    <td class="text-center small text-nowrap" style="width:70px" data-label="Terjual">{{ $sold }} / {{ $item->quota }}</td>
    <td class="text-nowrap" style="width:120px">
        @if ($canEdit)
            <button form="{{ $formId }}" class="btn btn-sm btn-outline-primary" title="Simpan"><i class="fa-solid fa-floppy-disk"></i></button>
        @endif
        @if ($canDelete)
            <button form="del-{{ $item->id }}" class="btn btn-sm btn-outline-danger" title="Hapus"
                    onclick="return confirm('Hapus produk ini dari Flash Sale?')"><i class="fa-solid fa-trash"></i></button>
        @endif
        <form id="{{ $formId }}" method="POST" action="{{ route('flash-sales.items.update', [$sale, $item]) }}">@csrf @method('PUT')</form>
        <form id="del-{{ $item->id }}" method="POST" action="{{ route('flash-sales.items.destroy', [$sale, $item]) }}">@csrf @method('DELETE')</form>
    </td>
</tr>
