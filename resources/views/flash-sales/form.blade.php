@section('title', $sale->exists ? 'Kelola Flash Sale' : 'Tambah Flash Sale')
<x-app-layout>

    @php
        $perms = DB::table('role_permissions')
            ->join('modules', 'role_permissions.module_id', '=', 'modules.id')
            ->where('role_id', auth()->user()->role_id)
            ->where('modules.slug', 'flash-sales')
            ->first();
        $canEdit   = (bool) ($perms->can_edit ?? false);
        $canCreate = (bool) ($perms->can_create ?? false);
        $canDelete = (bool) ($perms->can_delete ?? false);
        $rp = fn ($n) => 'Rp ' . number_format((int) $n, 0, ',', '.');
    @endphp

    <div class="container-fluid">
        <div class="header-box mb-4">
            <a href="{{ route('flash-sales.index') }}" class="small text-muted"><i class="fa-solid fa-arrow-left me-1"></i> Daftar Flash Sale</a>
            <h5 class="mb-0 fw-bold mt-1">{{ $sale->exists ? $sale->title : 'Tambah Flash Sale' }}</h5>
            @if ($sale->exists)
                <span class="small text-muted">Status: {{ $sale->status_label }} &middot; zona waktu {{ config('app.timezone') }}</span>
            @endif
        </div>

        {{-- ================= PENGATURAN PERIODE ================= --}}
        <form method="POST" class="card border-0 shadow-sm mb-4" style="border-radius:12px;"
              action="{{ $sale->exists ? route('flash-sales.update', $sale) : route('flash-sales.store') }}">
            @csrf
            @if ($sale->exists) @method('PUT') @endif
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Judul</label>
                        <input type="text" name="title" class="form-control" maxlength="120" required
                               value="{{ old('title', $sale->title) }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Mulai</label>
                        <input type="datetime-local" name="starts_at" class="form-control" required
                               value="{{ old('starts_at', optional($sale->starts_at)->format('Y-m-d\TH:i')) }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Berakhir</label>
                        <input type="datetime-local" name="ends_at" class="form-control" required
                               value="{{ old('ends_at', optional($sale->ends_at)->format('Y-m-d\TH:i')) }}">
                    </div>
                    <div class="col-12">
                        <input type="hidden" name="is_active" value="0">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="is_active" value="1" id="saleActive"
                                   @checked(old('is_active', $sale->is_active))>
                            <label class="form-check-label" for="saleActive">Aktif</label>
                        </div>
                    </div>
                </div>
            </div>
            @if (($sale->exists && $canEdit) || (!$sale->exists && $canCreate))
                <div class="card-footer bg-transparent border-0 pb-3">
                    <button class="btn btn-ios-pink-shadow px-4" style="border-radius:10px;">
                        {{ $sale->exists ? 'Simpan Perubahan' : 'Buat Flash Sale' }}
                    </button>
                </div>
            @endif
        </form>

        @if ($sale->exists)
            {{-- ================= DAFTAR ITEM ================= --}}
            <div class="card border-0 shadow-sm mb-4" style="border-radius:12px;">
                <div class="card-body">
                    <h6 class="fw-bold mb-1">Produk Flash Sale</h6>
                    <p class="text-muted small mb-3">
                        Kuota = jumlah pesanan. Terjual = &quot;Terjual awal&quot; + pesanan yang masih hidup
                        (pesanan kedaluwarsa/gagal/batal otomatis tidak dihitung). Urutan kecil tampil lebih dulu.
                    </p>

                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead>
                                <tr>
                                    <th>Produk</th>
                                    <th style="width:120px">Harga promo</th>
                                    <th style="width:120px">Harga coret</th>
                                    <th style="width:90px">Kuota</th>
                                    <th style="width:90px">Terjual awal</th>
                                    <th style="width:80px">Urutan</th>
                                    <th class="text-center" style="width:80px">Aktif</th>
                                    <th class="text-center">Terjual</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($items as $item)
                                    @php
                                        $service = $item->service;
                                        $formId  = 'item-' . $item->id;
                                        $sold    = $item->sold_offset + ($live[$item->id] ?? 0);
                                    @endphp
                                    <tr>
                                        <td>
                                            <div class="fw-semibold small">{{ $service->display_name }}</div>
                                            <div class="text-muted small">{{ $service->serviceCategory?->label ?? $service->category }}
                                                &middot; harga jual {{ $rp($service->sell_price) }} &middot; modal {{ $rp($service->base_price) }}</div>
                                            @if ($item->promo_price >= $service->sell_price)
                                                <div class="small text-danger">Promo tidak berlaku: tidak lebih murah dari harga jual saat ini.</div>
                                            @elseif ($item->promo_price < $service->base_price)
                                                <div class="small text-warning">Di bawah harga modal.</div>
                                            @endif
                                        </td>
                                        <td><input form="{{ $formId }}" type="number" name="promo_price" class="form-control form-control-sm" min="1" required value="{{ $item->promo_price }}" @disabled(!$canEdit)></td>
                                        <td><input form="{{ $formId }}" type="number" name="original_price" class="form-control form-control-sm" min="1" required value="{{ $item->original_price }}" @disabled(!$canEdit)></td>
                                        <td><input form="{{ $formId }}" type="number" name="quota" class="form-control form-control-sm" min="1" required value="{{ $item->quota }}" @disabled(!$canEdit)></td>
                                        <td><input form="{{ $formId }}" type="number" name="sold_offset" class="form-control form-control-sm" min="0" value="{{ $item->sold_offset }}" @disabled(!$canEdit)></td>
                                        <td><input form="{{ $formId }}" type="number" name="sort_order" class="form-control form-control-sm" min="1" value="{{ $item->sort_order }}" @disabled(!$canEdit)></td>
                                        <td class="text-center">
                                            <input form="{{ $formId }}" type="hidden" name="is_active" value="0">
                                            <input form="{{ $formId }}" class="form-check-input" type="checkbox" name="is_active" value="1" @checked($item->is_active) @disabled(!$canEdit)>
                                        </td>
                                        <td class="text-center small">{{ $sold }} / {{ $item->quota }}</td>
                                        <td class="text-nowrap">
                                            @if ($canEdit)
                                                <button form="{{ $formId }}" class="btn btn-sm btn-outline-primary">Simpan</button>
                                            @endif
                                            @if ($canDelete)
                                                <button form="del-{{ $item->id }}" class="btn btn-sm btn-outline-danger" title="Hapus"
                                                        onclick="return confirm('Hapus produk ini dari Flash Sale?')"><i class="fa-solid fa-trash"></i></button>
                                            @endif
                                            <form id="{{ $formId }}" method="POST" action="{{ route('flash-sales.items.update', [$sale, $item]) }}">@csrf @method('PUT')</form>
                                            <form id="del-{{ $item->id }}" method="POST" action="{{ route('flash-sales.items.destroy', [$sale, $item]) }}">@csrf @method('DELETE')</form>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="9" class="text-center text-muted py-4">Belum ada produk.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            {{-- ================= TAMBAH ITEM ================= --}}
            @if ($canCreate)
                <form method="POST" action="{{ route('flash-sales.items.store', $sale) }}" class="card border-0 shadow-sm mb-5" style="border-radius:12px;" id="addItemForm">
                    @csrf
                    <div class="card-body">
                        <h6 class="fw-bold mb-3">Tambah Produk</h6>
                        <div class="row g-3">
                            <div class="col-12 position-relative">
                                <label class="form-label fw-semibold">Cari produk (nama / kode)</label>
                                <input type="text" id="svcSearch" class="form-control" placeholder="mis. 86 Diamonds" autocomplete="off">
                                <input type="hidden" name="vip_service_id" id="svcId" value="{{ old('vip_service_id') }}">
                                <div id="svcResults" class="list-group position-absolute w-100 shadow" style="z-index:20; max-height:280px; overflow:auto;"></div>
                                <div id="svcPicked" class="small mt-2 text-muted">Belum ada produk dipilih.</div>
                            </div>
                            <div class="col-6 col-md-2">
                                <label class="form-label fw-semibold">Harga promo</label>
                                <input type="number" name="promo_price" id="fPromo" class="form-control" min="1" required value="{{ old('promo_price') }}">
                            </div>
                            <div class="col-6 col-md-2">
                                <label class="form-label fw-semibold">Harga coret</label>
                                <input type="number" name="original_price" id="fOriginal" class="form-control" min="1" required value="{{ old('original_price') }}">
                            </div>
                            <div class="col-4 col-md-2">
                                <label class="form-label fw-semibold">Kuota</label>
                                <input type="number" name="quota" class="form-control" min="1" required value="{{ old('quota', 100) }}">
                            </div>
                            <div class="col-4 col-md-2">
                                <label class="form-label fw-semibold">Terjual awal</label>
                                <input type="number" name="sold_offset" class="form-control" min="0" value="{{ old('sold_offset', 0) }}">
                            </div>
                            <div class="col-4 col-md-2">
                                <label class="form-label fw-semibold">Urutan</label>
                                <input type="number" name="sort_order" class="form-control" min="1" value="{{ old('sort_order') }}" placeholder="otomatis">
                            </div>
                            <div class="col-12">
                                <input type="hidden" name="is_active" value="0">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" name="is_active" value="1" id="newItemActive" checked>
                                    <label class="form-check-label" for="newItemActive">Aktif</label>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="card-footer bg-transparent border-0 pb-3">
                        <button class="btn btn-ios-pink-shadow px-4" style="border-radius:10px;">Tambah Produk</button>
                    </div>
                </form>

                @push('js')
                    <script>
                        (function () {
                            const input = document.getElementById('svcSearch');
                            const results = document.getElementById('svcResults');
                            const picked = document.getElementById('svcPicked');
                            const idField = document.getElementById('svcId');
                            const original = document.getElementById('fOriginal');
                            const url = @json(route('flash-sales.services.search'));
                            const rp = n => 'Rp ' + Number(n).toLocaleString('id-ID');
                            let timer = null;

                            function esc(v) {
                                return String(v ?? '').replace(/[&<>"']/g, m => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[m]));
                            }

                            input.addEventListener('input', function () {
                                clearTimeout(timer);
                                const q = input.value.trim();
                                if (q.length < 2) { results.innerHTML = ''; return; }
                                timer = setTimeout(async function () {
                                    const res = await fetch(url + '?q=' + encodeURIComponent(q), { headers: { 'Accept': 'application/json' } });
                                    if (!res.ok) { results.innerHTML = ''; return; }
                                    const body = await res.json();
                                    results.innerHTML = body.data.map(s =>
                                        '<button type="button" class="list-group-item list-group-item-action small" data-id="' + s.id + '"' +
                                        ' data-label="' + esc(s.game + ' — ' + s.name) + '" data-price="' + s.sell_price + '" data-base="' + s.base_price + '">' +
                                        '<b>' + esc(s.name) + '</b> <span class="text-muted">' + esc(s.game) + ' · ' + esc(s.code) + ' · ' + rp(s.sell_price) + '</span></button>'
                                    ).join('') || '<div class="list-group-item small text-muted">Tidak ada hasil.</div>';
                                }, 250);
                            });

                            results.addEventListener('click', function (e) {
                                const btn = e.target.closest('button[data-id]');
                                if (!btn) return;
                                idField.value = btn.dataset.id;
                                picked.textContent = btn.dataset.label + ' — harga jual ' + rp(btn.dataset.price) + ', modal ' + rp(btn.dataset.base);
                                if (!original.value) original.value = btn.dataset.price;
                                results.innerHTML = '';
                                input.value = '';
                            });
                        })();
                    </script>
                @endpush
            @endif
        @endif
    </div>
</x-app-layout>
