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
    @endphp

    @push('css')
        <style>
            /* Picker produk: muat di layar kecil, bisa di-scroll, target tap nyaman. */
            .fs-picker { max-height: 86vh; max-height: 86dvh; }
            .fs-picker .form-control, .fs-picker .form-select { font-size: 16px; } /* cegah auto-zoom iOS */
            .fs-pick-row { padding-top: .6rem; padding-bottom: .6rem; }
            [data-role="item-table"] td > form { display: none; } /* form kosong penampung CSRF; tombol memakai atribut form= */

            @media (max-width: 767.98px) {
                .fs-picker { max-height: calc(100dvh - 32px); }
                .fs-pick-row .btn { min-height: 40px; padding-inline: .9rem; }

                /* Daftar produk: tiap baris jadi kartu (tanpa scroll horizontal). */
                [data-role="item-table"] thead { display: none; }
                [data-role="item-table"] tbody tr[data-role="flash-item-row"] {
                    display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px 10px;
                    padding: 12px; margin-bottom: 10px;
                    border: 1px solid var(--bs-border-color, #dee2e6); border-radius: 12px;
                }
                [data-role="item-table"] tbody tr[data-role="flash-item-row"] > td {
                    display: block; width: auto !important; min-width: 0 !important; padding: 0; border: 0; text-align: left !important;
                }
                [data-role="item-table"] tbody tr[data-role="flash-item-row"] > td:first-child { grid-column: 1 / -1; }
                [data-role="item-table"] tbody tr[data-role="flash-item-row"] > td[data-label]::before {
                    content: attr(data-label); display: block; font-size: 11px; color: #6c757d; margin-bottom: 2px;
                }
                [data-role="item-table"] tbody tr[data-role="flash-item-row"] > td:last-child {
                    grid-column: 1 / -1; display: flex; justify-content: flex-end; gap: 8px;
                }
                [data-role="item-table"] tbody tr[data-role="flash-item-row"] input.form-control-sm { min-height: 38px; font-size: 16px; }
                [data-role="item-table"] tbody tr[data-role="flash-item-row"] .btn { min-height: 38px; min-width: 44px; }
                @media (max-width: 575.98px) {
                    /* 2 kolom: angka 5-6 digit (mis. 260000) tidak terpotong di layar ~390px. */
                    [data-role="item-table"] tbody tr[data-role="flash-item-row"] { grid-template-columns: repeat(2, minmax(0, 1fr)); }
                }
                [data-role="item-table"], [data-role="item-table"] tbody { display: block; width: 100%; }
                [data-role="item-table"] tbody tr[data-role="empty-row"]:not([hidden]) { display: block; }
                [data-role="item-table"] tbody tr[data-role="empty-row"] td { display: block; width: 100%; }
            }
        </style>
    @endpush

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
                <div class="card-footer bg-transparent border-0 pb-3 d-flex justify-content-end">
                    <button class="btn btn-ios-pink-shadow px-4" style="border-radius:10px;">
                        {{ $sale->exists ? 'Simpan Perubahan' : 'Buat Flash Sale' }}
                    </button>
                </div>
            @endif
        </form>

        @if ($sale->exists)
            {{-- ================= DAFTAR PRODUK ================= --}}
            <div class="card border-0 shadow-sm mb-5" style="border-radius:12px;">
                <div class="card-body">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2 fs-item-head">
                        <div style="flex:1 1 260px; min-width:0;">
                            <h6 class="fw-bold mb-0">Produk Flash Sale <span class="badge text-bg-light border ms-1" data-role="item-count">{{ $items->count() }}</span></h6>
                            <p class="text-muted small mb-0">
                                Kuota = jumlah pesanan. Terjual = &quot;Terjual awal&quot; + pesanan yang masih menahan kuota.
                                <b>Harga Promo</b> = harga yang dibayar pelanggan. <b>Harga Coret</b> = harga marketing yang dicoret di storefront (bukan harga normal produk, tidak memengaruhi margin/checkout). Urutan kecil tampil lebih dulu. Produk baru masuk <b>nonaktif</b> sampai harga promonya Anda atur.
                            </p>
                        </div>
                        @if ($canCreate)
                            <button type="button" class="btn btn-ios-pink-shadow px-3 ms-auto flex-shrink-0" style="border-radius:10px;" data-role="open-picker">
                                <i class="fa-solid fa-plus me-1"></i> Tambah Produk
                            </button>
                        @endif
                    </div>

                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0" data-role="item-table">
                            <thead>
                                <tr class="small text-muted">
                                    <th>Produk</th>
                                    <th title="Harga yang dibayar pelanggan">Harga Promo</th>
                                    <th title="Hanya harga marketing, bukan harga normal/transaksi">Harga Coret</th>
                                    <th>Kuota</th>
                                    <th>Terjual awal</th>
                                    <th>Urutan</th>
                                    <th class="text-center">Aktif</th>
                                    <th class="text-center">Terjual</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody data-role="item-body">
                                @foreach ($items as $item)
                                    @include('flash-sales.partials.item-row', ['sale' => $sale, 'item' => $item, 'live' => $live])
                                @endforeach
                                <tr data-role="empty-row" @if ($items->isNotEmpty()) hidden @endif>
                                    <td colspan="9" class="text-center text-muted py-4">
                                        Belum ada produk.@if ($canCreate) Klik <b>Tambah Produk</b> untuk memilih dari katalog.@endif
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            {{-- ================= PICKER PRODUK ================= --}}
            @if ($canCreate)
                <div data-role="picker" hidden
                     style="position:fixed; inset:0; z-index:1080; background:rgba(0,0,0,.45); display:none; align-items:center; justify-content:center; padding:16px;">
                    <div class="card border-0 shadow fs-picker" style="width:min(720px,100%); max-height:86vh; border-radius:14px; display:flex; flex-direction:column;">
                        <div class="card-body" style="overflow:auto; -webkit-overflow-scrolling:touch; overscroll-behavior:contain;">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <h6 class="fw-bold mb-0">Pilih Produk dari Katalog</h6>
                                <button type="button" class="btn-close" aria-label="Tutup" data-role="close-picker"></button>
                            </div>
                            <div class="row g-2 mb-2">
                                <div class="col-md-7">
                                    <input type="text" class="form-control" data-role="picker-q" placeholder="Cari nama / kode produk" autocomplete="off">
                                </div>
                                <div class="col-md-5">
                                    <select class="form-select" data-role="picker-category">
                                        <option value="">Semua Game / Brand</option>
                                        @foreach ($categories as $category)
                                            <option value="{{ $category->id }}">{{ $category->label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div class="small text-muted mb-2" data-role="picker-hint">Ketik nama/kode produk atau pilih Game/Brand.</div>
                            <div class="list-group" data-role="picker-results"></div>
                        </div>
                    </div>
                </div>

                @push('js')
                    <script>
                        (function () {
                            const picker = document.querySelector('[data-role="picker"]');
                            const qEl = picker.querySelector('[data-role="picker-q"]');
                            const catEl = picker.querySelector('[data-role="picker-category"]');
                            const hint = picker.querySelector('[data-role="picker-hint"]');
                            const results = picker.querySelector('[data-role="picker-results"]');
                            const body = document.querySelector('[data-role="item-body"]');
                            const emptyRow = body.querySelector('[data-role="empty-row"]');
                            const countEl = document.querySelector('[data-role="item-count"]');
                            const searchUrl = @json(route('flash-sales.services.search'));
                            const pickUrl = @json(route('flash-sales.items.pick', $sale));
                            const saleId = @json($sale->id);
                            const csrf = @json(csrf_token());
                            const rp = n => 'Rp ' + Number(n).toLocaleString('id-ID');
                            let timer = null;
                            let seq = 0;

                            function esc(v) {
                                return String(v ?? '').replace(/[&<>"']/g, m => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[m]));
                            }

                            function open() {
                                picker.hidden = false;
                                picker.style.display = 'flex';
                                qEl.focus();
                                search();
                            }

                            function close() {
                                picker.hidden = true;
                                picker.style.display = 'none';
                            }

                            function setCount() {
                                const n = body.querySelectorAll('[data-role="flash-item-row"]').length;
                                countEl.textContent = n;
                                emptyRow.hidden = n > 0;
                            }

                            async function search() {
                                const q = qEl.value.trim();
                                const cat = catEl.value;
                                clearTimeout(timer);

                                if (q.length < 2 && !cat) {
                                    results.innerHTML = '';
                                    hint.textContent = 'Ketik nama/kode produk atau pilih Game/Brand.';
                                    return;
                                }
                                if (q.length === 1) { hint.textContent = 'Ketik minimal 2 huruf.'; return; }

                                const mine = ++seq;
                                hint.textContent = 'Mencari...';
                                const params = new URLSearchParams({ flash_sale: saleId });
                                if (q) params.set('q', q);
                                if (cat) params.set('category_id', cat);

                                try {
                                    const res = await fetch(searchUrl + '?' + params, { headers: { 'Accept': 'application/json' } });
                                    if (mine !== seq) return;
                                    if (!res.ok) { hint.textContent = 'Gagal mencari produk.'; results.innerHTML = ''; return; }
                                    const rows = (await res.json()).data;
                                    hint.textContent = rows.length ? (rows.length >= 30 ? 'Menampilkan 30 teratas — persempit pencarian.' : rows.length + ' produk') : 'Tidak ada produk yang cocok (atau sudah dipilih semua).';
                                    results.innerHTML = rows.map(s =>
                                        '<div class="list-group-item d-flex justify-content-between align-items-center gap-2 fs-pick-row" data-id="' + s.id + '">' +
                                        '<div class="small" style="min-width:0; overflow-wrap:anywhere;"><div class="fw-semibold">' + esc(s.name) + '</div>' +
                                        '<div class="text-muted">' + esc(s.game) + ' &middot; ' + esc(s.code) + ' &middot; jual ' + rp(s.sell_price) + '</div></div>' +
                                        '<button type="button" class="btn btn-sm btn-outline-primary text-nowrap flex-shrink-0" data-role="pick">+ Tambah</button></div>'
                                    ).join('');
                                } catch (e) {
                                    hint.textContent = 'Gagal mencari produk.';
                                }
                            }

                            async function pick(rowEl) {
                                const btn = rowEl.querySelector('[data-role="pick"]');
                                btn.disabled = true;
                                try {
                                    const res = await fetch(pickUrl, {
                                        method: 'POST',
                                        headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
                                        body: JSON.stringify({ vip_service_id: Number(rowEl.dataset.id) }),
                                    });
                                    const j = await res.json().catch(() => ({}));
                                    if (!res.ok) {
                                        const msg = j.errors ? Object.values(j.errors)[0][0] : (j.message || 'Gagal menambahkan produk.');
                                        hint.textContent = msg;
                                        btn.disabled = false;
                                        return;
                                    }
                                    emptyRow.insertAdjacentHTML('beforebegin', j.html);
                                    rowEl.remove(); // yang sudah dipilih tidak muncul lagi di picker
                                    setCount();
                                    hint.textContent = j.message;
                                    body.lastElementChild.previousElementSibling.scrollIntoView({ block: 'nearest' });
                                } catch (e) {
                                    hint.textContent = 'Gagal menambahkan produk.';
                                    btn.disabled = false;
                                }
                            }

                            document.querySelector('[data-role="open-picker"]').addEventListener('click', open);
                            picker.querySelector('[data-role="close-picker"]').addEventListener('click', close);
                            picker.addEventListener('mousedown', e => { if (e.target === picker) close(); });
                            document.addEventListener('keydown', e => { if (e.key === 'Escape' && !picker.hidden) close(); });
                            qEl.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(search, 250); });
                            catEl.addEventListener('change', search);
                            results.addEventListener('click', e => {
                                const b = e.target.closest('[data-role="pick"]');
                                if (b) pick(b.closest('[data-id]'));
                            });
                        })();
                    </script>
                @endpush
            @endif
        @endif
    </div>
</x-app-layout>
