@section('title', 'Layanan ' . $meta['label'])
<x-app-layout>

    @include('vipayment.partials.table-styles')
    @include('vipayment.partials.modal-styles')

    @php
        $perms = DB::table('role_permissions')
            ->join('modules', 'role_permissions.module_id', '=', 'modules.id')
            ->where('role_id', auth()->user()->role_id)
            ->where('modules.slug', 'services')
            ->first();
    @endphp

    <div class="container-fluid">
        <div class="header-box d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4">
            <div>
                <h5 class="mb-0 fw-bold">Layanan {{ $meta['label'] }}</h5>
                <span class="text-muted small">
                    Katalog Digiflazz (provider operasional) &middot; data VIP Reseller = legacy/historis
                    @if ($lastSynced)
                        — sinkron terakhir {{ \Illuminate\Support\Carbon::parse($lastSynced)->format('d/m/Y H:i') }}
                    @else
                        — belum pernah disinkronkan
                    @endif
                </span>
            </div>
            <div class="d-flex flex-column flex-sm-row gap-2 mt-3 mt-md-0 btn-group-wrapper">
                <button type="button" class="btn btn-ios-secondary shadow-sm px-3" style="border-radius:10px;"
                    data-action="test-connection">
                    <i class="fa-solid fa-plug me-2"></i> Tes Koneksi
                </button>
                @if ($perms->can_create ?? false)
                    <button type="button" class="btn btn-ios-secondary shadow-sm px-3" style="border-radius:10px;"
                        data-action="sync-catalog">
                        <i class="fa-solid fa-cloud-arrow-down me-2"></i> Sinkronisasi
                    </button>
                @endif
                <button type="button" class="btn btn-ios-pink-shadow shadow-sm px-3" style="border-radius:10px;"
                    data-action="reload-table">
                    <i class="fa-solid fa-rotate me-2"></i> Muat Ulang
                </button>
            </div>
        </div>

        {{-- ================= FILTER ================= --}}
        <div class="accordion border-0 mb-4" id="accordionFilter">
            <div class="accordion-item border-0 shadow-sm" style="border-radius:12px; overflow:hidden;">
                <h2 class="accordion-header">
                    <button class="accordion-button bg-white fw-bold px-4" type="button" data-bs-toggle="collapse"
                        data-bs-target="#collapseFilter" aria-expanded="true" style="color:#ec008c !important;">
                        <i class="fa-solid fa-filter me-2"></i> Filter &amp; Pencarian
                    </button>
                </h2>
                <div id="collapseFilter" class="accordion-collapse collapse show" data-bs-parent="#accordionFilter">
                    <div class="accordion-body bg-white pt-2 px-4">
                        <div class="row g-3 mb-3">
                            <div class="col-md-5">
                                <label class="form-label small fw-bold text-secondary">Cari</label>
                                <div class="input-group ios-input-group">
                                    <span class="input-group-text bg-transparent border-end-0"><i
                                            class="fa-solid fa-magnifying-glass text-muted"></i></span>
                                    <input type="text" id="filterSearch" class="form-control border-start-0"
                                        placeholder="Kode, nama layanan, brand...">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label
                                    class="form-label small fw-bold text-secondary">{{ $meta['category_label'] }}</label>
                                <select id="filterCategory" class="form-select ios-input">
                                    <option value="">- Semua -</option>
                                    @foreach (($serviceCategories ?? collect()) as $sc)
                                        @php
                                            $scCc = strtoupper(trim((string) ($sc->country_code ?? '')));
                                            $scLabel = $sc->label ?: $sc->name;
                                        @endphp
                                        <option value="{{ $sc->id }}" data-name="{{ $sc->name }}">{{ $scLabel }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold text-secondary">Status Provider</label>
                                <select id="filterStatus" class="form-select ios-input">
                                    <option value="">- Semua Status -</option>
                                    <option value="available">Tersedia</option>
                                    <option value="empty">Kosong</option>
                                </select>
                            </div>
                        </div>
                        <div class="row g-3 mb-3">
                            <div class="col-md-4">
                                <label class="form-label small fw-bold text-secondary">Wilayah</label>
                                <select id="filterCountry" class="form-select ios-input">
                                    <option value="">- Semua Wilayah -</option>
                                    <option value="ID">Indonesia (ID)</option>
                                    <option value="INTL">Internasional (Semua)</option>
                                    @php
                                        $sortedCountryOpts = collect($countryOptions ?? [])
                                            ->reject(fn ($label, $code) => $code === 'ID')
                                            ->sortBy(fn ($label) => mb_strtolower((string) $label));
                                    @endphp
                                    @foreach ($sortedCountryOpts as $cc => $cLabel)
                                        <option value="{{ $cc }}">{{ $cLabel }} ({{ $cc }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold text-secondary">Provider</label>
                                <select id="filterProvider" class="form-select ios-input">
                                    <option value="">- Semua -</option>
                                    <option value="digiflazz">Digiflazz</option>
                                    <option value="vipayment">VIPayment (legacy)</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold text-secondary">Status Jual</label>
                                <select id="filterActive" class="form-select ios-input">
                                    <option value="">- Semua -</option>
                                    <option value="1">Aktif</option>
                                    <option value="0">Nonaktif</option>
                                </select>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-12 d-flex justify-content-end pt-3 border-top">
                                <button type="button" class="btn btn-ios-danger rounded-pill px-4 py-2 shadow-sm"
                                    id="btnResetFilter" style="font-size:13.5px;">
                                    <i class="fa-solid fa-rotate-left me-1"></i> Reset
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="d-flex justify-content-end mb-3 px-1 px-md-3">
            <div class="stats-badge-ios shadow-sm">
                <div class="stats-icon"><i class="fa-solid fa-layer-group"></i></div>
                <div class="d-flex flex-column">
                    <span class="stats-label">Layanan Terfilter</span>
                    <span class="stats-value"><span id="totalVisible">0</span> <small>layanan</small></span>
                </div>
            </div>
        </div>

        {{-- ================= DESKTOP TABLE ================= --}}
        <div class="card border-0 shadow-sm d-none d-md-block" style="border-radius:12px;">
            <div class="card-body p-0">
                <div class="app-datatable-default overflow-auto p-3">
                    <table id="serviceTable" class="display app-data-table default-data-table service-table w-100">
                        <thead>
                            <tr>
                                <th class="text-center" style="width:4%;">No</th>
                                <th>Kode</th>
                                <th>{{ $meta['category_label'] }}</th>
                                <th>Nama Layanan</th>
                                <th class="text-center">{{ $meta['info_label'] }}</th>
                                <th class="text-end">Modal</th>
                                <th class="text-center">Margin</th>
                                <th class="text-end">Harga Jual</th>
                                <th class="text-center">Provider</th>
                                <th class="text-center">Jual</th>
                                <th class="text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- ================= MOBILE CARDS ================= --}}
        <div class="d-md-none">
            <div id="cardListContainer" class="row g-2"></div>
            <div id="mobilePager" class="d-flex justify-content-between align-items-center mt-3"></div>
        </div>
    </div>

    @include('services.partials.modals')
    @include('vipayment.partials.order-modal')

    @push('js')
        <script nonce="{{ request()->attributes->get('csp_nonce') }}">
            const csrfToken = "{{ csrf_token() }}";
            const routes = {
                index: "{{ route('services.index', $kind) }}",
                item: "{{ route('services.item-base') }}",
                sync: "{{ route('services.sync', $kind) }}",
                ping: "{{ route('services.ping') }}",
            };

            const kindLabel = @json($meta['label']);

            window.vipRoutes = {
                csrf: csrfToken,
                order: "{{ route('transactions.store') }}",
                item: routes.item,
                customerSearch: "{{ route('customers.search') }}",
            };

            const canOrder = {{ $canOrder ? 'true' : 'false' }};

            const canEdit = {{ $perms->can_edit ?? false ? 'true' : 'false' }};
            const defaultRounding = {
                digiflazz: {{ (int) config('digiflazz.price_rounding', 100) }},
                vipayment: {{ (int) config('vipayment.price_rounding', 0) }},
            };

            let serviceTable;
            let currentService = null;

            // ============================================================
            // UTIL
            // ============================================================
            function esc(v) {
                if (v === null || v === undefined) return '';
                return String(v).replace(/[&<>"']/g, m => ({
                    '&': '&amp;',
                    '<': '&lt;',
                    '>': '&gt;',
                    '"': '&quot;',
                    "'": '&#39;'
                } [m]));
            }

            function rupiah(v) {
                return 'Rp' + Number(v || 0).toLocaleString('id-ID');
            }

            // Gambar yang sedang dipakai produk (gambar kategori/brand-nya); kosong = belum ada gambar lokal.
            function thumbHtml(url, label, w, h) {
                w = w || 34; h = h || 44;
                return url ?
                    `<img src="${esc(url)}" alt="${esc(label)}" loading="lazy" style="width:${w}px;height:${h}px;object-fit:cover;border-radius:6px;flex:0 0 auto;background:#eee" data-fallback-text="gambar rusak">` :
                    `<span class="d-inline-flex align-items-center justify-content-center text-muted" style="width:${w}px;height:${h}px;border:1px dashed #cbd5e1;border-radius:6px;font-size:10px;flex:0 0 auto" title="Belum ada gambar">-</span>`;
            }

            function providerBadge(row) {
                return row.provider === 'digiflazz' ?
                    ' <span class="badge bg-success-subtle text-success-emphasis" style="font-size:10px;">DIGIFLAZZ</span>' :
                    ' <span class="badge bg-secondary-subtle text-secondary-emphasis" style="font-size:10px;" title="Provider lama, data historis">LEGACY</span>';
            }

            function statusPill(status) {
                return status === 'available' ?
                    '<span class="stage-pill available">Tersedia</span>' :
                    '<span class="stage-pill empty">Kosong</span>';
            }

            function marginTag(row) {
                const label = row.margin_type === 'flat' ?
                    rupiah(row.margin_value) :
                    Number(row.margin_value).toLocaleString('id-ID') + '%';
                return `<span class="margin-tag">${esc(label)}</span>`;
            }

            // Margin % = margin / harga jual normal (bukan / modal).
            function profitLabel(v, sell) {
                const pct = sell > 0 ? ` (${(v / sell * 100).toFixed(2).replace('.', ',')}%)` : '';
                return v > 0 ?
                    `<span class="profit-up">+${rupiah(v)}${pct}</span>` :
                    '<span class="profit-zero">Tanpa margin</span>';
            }

            /**
             * Cermin dari VipService::calculateSellPrice() di PHP, dipakai untuk
             * preview live di modal. Memakai kelipatan pembulatan per provider
             * (Digiflazz Rp100, VIPayment mengikuti config) + guard floating-point.
             */
            function calcSellPrice(base, type, value, roundingStep) {
                let price = type === 'flat' ?
                    Number(base) + Number(value) :
                    Number(base) * (1 + Number(value) / 100);
                price = Math.max(0, Math.ceil(Math.round(price * 1e6) / 1e6));
                const step = Number(roundingStep || 0);
                return step > 1 ? Math.ceil(price / step) * step : price;
            }

            function countryBadges(row) {
                const list = Array.isArray(row.countries) ? row.countries : [];
                const intl = list.filter(c => c && c !== 'ID');
                if (!intl.length) return '';
                return ' ' + intl.map(c => `<span class="badge bg-info-subtle text-info-emphasis" style="font-size:10px;">${esc(c)}</span>`).join(' ');
            }

            function currentFilters() {
                const catVal = $('#filterCategory').val();
                const isNumericId = /^\d+$/.test(String(catVal || ''));
                return {
                    q: $('#filterSearch').val(),
                    category_id: isNumericId ? catVal : '',
                    category: (!isNumericId && catVal) ? catVal : '',
                    country: $('#filterCountry').val(),
                    status: $('#filterStatus').val(),
                    active: $('#filterActive').val(),
                    provider: $('#filterProvider').val(),
                };
            }

            function swalError(xhr) {
                const errors = xhr.responseJSON?.errors;
                const firstError = errors ? Object.values(errors)[0]?.[0] : null;

                Swal.fire({
                    ...iosConfig,
                    icon: 'error',
                    title: 'Gagal',
                    text: firstError || xhr.responseJSON?.message || 'Terjadi kesalahan.'
                });
            }

            function reloadTable(keepPage = false) {
                serviceTable.ajax.reload(null, !keepPage);
            }

            // ============================================================
            // DATATABLE — server-side processing
            // ============================================================
            function initTable() {
                serviceTable = $('#serviceTable').DataTable({
                    serverSide: true,
                    processing: true,
                    deferRender: true,
                    searching: false,
                    dom: 'lrtip',
                    pageLength: 25,
                    lengthMenu: [25, 50, 100, 250],
                    order: [],
                    ajax: {
                        url: routes.index,
                        type: 'GET',
                        headers: {
                            'Accept': 'application/json'
                        },
                        data: d => Object.assign(d, currentFilters()),
                        dataSrc: function(json) {
                            $('#totalVisible').text(Number(json.recordsFiltered).toLocaleString('id-ID'));
                            return json.data;
                        },
                        error: function() {
                            Swal.fire({
                                ...iosConfig,
                                icon: 'error',
                                title: 'Gagal',
                                text: 'Gagal memuat daftar layanan.'
                            });
                        }
                    },
                    columns: [{
                            data: null,
                            className: 'text-center',
                            orderable: false,
                            render: (d, t, r, m) => (m.settings._iDisplayStart || 0) + m.row + 1
                        },
                        {
                            data: 'code',
                            className: 'service-code text-pink-brand',
                            render: (d, t, row) => esc(d) + providerBadge(row)
                        },
                        {
                            data: 'category',
                            render: (d, t, row) => `<div class="d-flex align-items-center gap-2">${thumbHtml(row.image, d)}<span>${esc(d) || '-'}${countryBadges(row)}</span></div>`
                        },
                        {
                            data: 'name',
                            className: 'col-name',
                            render: (d) => esc(d) || '-'
                        },
                        {
                            data: 'info',
                            className: 'text-center',
                            orderable: false,
                            render: (d) => esc(d) || '<span class="text-muted">-</span>'
                        },
                        {
                            data: 'base_price',
                            className: 'text-end',
                            render: (d) => rupiah(d)
                        },
                        {
                            data: null,
                            className: 'text-center',
                            orderable: false,
                            render: (d, t, row) => marginTag(row)
                        },
                        {
                            data: 'sell_price',
                            className: 'text-end fw-bold',
                            render: (d, t, row) => `${rupiah(d)}<br>${profitLabel(row.profit, row.sell_price)}`
                        },
                        {
                            data: 'status',
                            className: 'text-center',
                            render: (d, t, row) => statusPill(d) + (row.stock_label ? `<div class="small text-muted">${esc(row.stock_label)}</div>` : '')
                        },
                        {
                            data: 'is_active',
                            className: 'text-center',
                            render: (d, t, row) => toggleHtml(row)
                        },
                        {
                            data: null,
                            className: 'text-center',
                            orderable: false,
                            render: (d, t, row) => actionsHtml(row)
                        },
                    ],
                    language: {
                        processing: '<i class="fa-solid fa-circle-notch fa-spin text-pink-brand"></i>',
                        emptyTable: 'Belum ada layanan. Jalankan sinkronisasi terlebih dahulu.',
                        zeroRecords: 'Layanan tidak ditemukan',
                        info: 'Menampilkan _START_-_END_ dari _TOTAL_ layanan',
                        infoEmpty: 'Menampilkan 0 layanan',
                        infoFiltered: '',
                        lengthMenu: 'Tampilkan _MENU_ per halaman',
                        paginate: {
                            previous: '<i class="fa-solid fa-chevron-left"></i>',
                            next: '<i class="fa-solid fa-chevron-right"></i>'
                        }
                    },
                    drawCallback: function() {
                        renderMobileCards(this.api());
                    }
                });
            }

            function actionsHtml(row) {
                const order = canOrder && row.is_active && row.status === 'available' ?
                    `<button type="button" class="icon-action text-pink-brand" title="Pesan"
                        data-action="order-from-row" data-id="${row.id}"><i class="fa-solid fa-cart-plus"></i></button>` : '';

                return `<button type="button" class="icon-action text-primary" title="Detail &amp; Harga"
                            data-action="open-detail" data-id="${row.id}"><i class="fa-solid fa-eye"></i></button>${order}`;
            }

            /** Ambil detail terbaru dulu supaya harga & batas kuantitas tidak basi. */
            function orderFromRow(id) {
                $.ajax({
                    url: `${routes.item}/${id}`,
                    type: 'GET',
                    headers: {
                        'Accept': 'application/json'
                    },
                    success: function(res) {
                        const s = res.data;
                        openOrderModal({
                            id: s.id,
                            kind: s.kind,
                            code: s.code,
                            name: s.name,
                            sell_price: s.sell_price,
                            joki: s.joki,
                            nickname: s.nickname,
                            stock_check: s.stock_check,
                            min: s.min,
                            max: s.max,
                        });
                    },
                    error: swalError
                });
            }

            window.onOrderPlaced = function() {
                window.location.href = "{{ route('transactions.index') }}";
            };

            function toggleHtml(row) {
                const disabled = canEdit ? '' : 'disabled';
                return `<div class="form-check form-switch d-flex justify-content-center m-0">
                            <input class="form-check-input" type="checkbox" ${row.is_active ? 'checked' : ''} ${disabled}
                                data-change-action="toggle-active" data-id="${row.id}">
                        </div>`;
            }

            // ============================================================
            // MOBILE CARDS — mengikuti paginasi server yang sama
            // ============================================================
            function renderMobileCards(api) {
                const container = $('#cardListContainer').empty();
                const data = api.rows({
                    page: 'current'
                }).data();

                if (data.length === 0) {
                    container.append(
                        '<div class="col-12 text-center py-5 text-muted">Layanan tidak ditemukan</div>');
                    $('#mobilePager').empty();
                    return;
                }

                data.each(function(r) {
                    container.append(`
                        <div class="col-12">
                            <div class="card mobile-task-card">
                                <div class="card-body p-3">
                                    <div class="d-flex align-items-center justify-content-between mb-2 pb-2 border-bottom">
                                        <span class="service-code text-pink-brand">${esc(r.code)}${providerBadge(r)}</span>
                                        ${statusPill(r.status)}
                                    </div>
                                    <div class="mtc-row"><span class="mtc-key">Kategori</span><span class="mtc-val d-inline-flex align-items-center gap-2 flex-wrap">${thumbHtml(r.image, r.category, 28, 36)}<span>${esc(r.category) || '-'}${countryBadges(r)}</span></span></div>
                                    <div class="mtc-row"><span class="mtc-key">Layanan</span><span class="mtc-val">${esc(r.name) || '-'}</span></div>
                                    <div class="mtc-row"><span class="mtc-key">Modal</span><span class="mtc-val">${rupiah(r.base_price)}</span></div>
                                    <div class="mtc-row"><span class="mtc-key">Margin</span><span>${marginTag(r)}</span></div>
                                    <div class="mtc-row"><span class="mtc-key">Harga Jual</span><span class="mtc-val text-pink-brand">${rupiah(r.sell_price)}</span></div>
                                    <div class="mtc-row align-items-center"><span class="mtc-key">Dijual</span><span>${toggleHtml(r)}</span></div>
                                    <div class="mtc-actions">
                                        <button type="button" class="btn btn-ios-secondary" data-action="open-detail" data-id="${r.id}">
                                            <i class="fa-solid fa-eye me-1"></i> Detail
                                        </button>
                                        ${canOrder && r.is_active && r.status === 'available'
                                            ? `<button type="button" class="btn btn-ios-pink-shadow" data-action="order-from-row" data-id="${r.id}">
                                                           <i class="fa-solid fa-cart-plus me-1"></i> Pesan
                                                       </button>` : ''}
                                    </div>
                                </div>
                            </div>
                        </div>`);
                });

                const info = api.page.info();
                $('#mobilePager').html(`
                    <button type="button" class="btn btn-ios-secondary px-3" ${info.page === 0 ? 'disabled' : ''}
                        data-action="service-page" data-page="previous">
                        <i class="fa-solid fa-chevron-left"></i>
                    </button>
                    <span class="text-muted small">Halaman ${info.page + 1} dari ${Math.max(info.pages, 1)}</span>
                    <button type="button" class="btn btn-ios-secondary px-3" ${info.page + 1 >= info.pages ? 'disabled' : ''}
                        data-action="service-page" data-page="next">
                        <i class="fa-solid fa-chevron-right"></i>
                    </button>`);
            }

            $(document).on('click', '[data-action="test-connection"]', () => testConnection());
            $(document).on('click', '[data-action="sync-catalog"]', () => syncCatalog());
            $(document).on('click', '[data-action="reload-table"]', () => reloadTable());
            $(document).on('click', '[data-action="open-detail"]', function() {
                openDetail(Number(this.dataset.id));
            });
            $(document).on('click', '[data-action="order-from-row"]', function() {
                orderFromRow(Number(this.dataset.id));
            });
            $(document).on('click', '[data-action="service-page"]', function() {
                if (serviceTable) serviceTable.page(this.dataset.page).draw('page');
            });
            $(document).on('change', '[data-change-action="toggle-active"]', function() {
                toggleActive(Number(this.dataset.id), this);
            });
            document.addEventListener('error', function(e) {
                const target = e.target;
                if (target && target.tagName === 'IMG' && target.dataset.fallbackText) {
                    const span = document.createElement('span');
                    span.className = 'text-danger small';
                    span.textContent = target.dataset.fallbackText;
                    target.replaceWith(span);
                }
            }, true);

            // ============================================================
            // AKSI
            // ============================================================
            // id layanan yang togglenya sedang dikirim ke server — dicek di
            // AWAL toggleActive() sebelum apa pun lain, supaya dua request untuk
            // id yang sama tidak pernah terkirim bersamaan (mis. baris desktop
            // dan kartu mobile merender toggle yang sama untuk satu baris data,
            // masing-masing checkbox-nya independen). Checkbox yang memicu
            // request juga langsung di-disable, jadi klik ganda pada elemen
            // yang SAMA sudah tidak mungkin memicu onchange kedua.
            const pendingServiceToggles = new Set();

            // Toast ringan KHUSUS kegagalan toggle: mode `toast` SweetAlert2
            // (bukan `swalError()` yang dipakai aksi lain di file ini) supaya
            // TIDAK ada backdrop yang mem-blok klik ke baris lain — beda dengan
            // swalError()/toastSuccess() (mode "popup" + allowOutsideClick:false)
            // yang justru sumber keluhan "menunggu popup" pada toggle.
            function toggleErrorToast(message) {
                Swal.fire({
                    toast: true,
                    position: 'top-end',
                    icon: 'error',
                    title: message || 'Gagal mengubah status layanan.',
                    showConfirmButton: false,
                    timer: 2500,
                    timerProgressBar: true,
                });
            }

            /**
             * Toggle Aktif/Nonaktif satu layanan (Game/Prepaid/Social — satu
             * mekanisme dipakai ketiganya lewat view ini).
             *
             * Checkbox sudah dibalik oleh browser SENDIRI sebelum onchange ini
             * jalan (perilaku native <input type=checkbox>), jadi tampilannya
             * sudah optimistik tanpa kode tambahan — checkbox.prop('checked')
             * di baris pertama adalah state BARU yang baru saja dipilih admin.
             * Sukses: biarkan di state baru, TANPA modal/toast apa pun (sesuai
             * permintaan — dulu toastSuccess() memblokir UI ~2 detik lewat
             * SweetAlert mode popup). Gagal: rollback ke state semula + toast
             * ringan non-blocking, admin bisa langsung klik baris lain.
             */
            function toggleActive(id, el) {
                if (pendingServiceToggles.has(id)) {
                    return;
                }

                const checkbox = $(el);
                const nextState = checkbox.prop('checked');

                pendingServiceToggles.add(id);
                checkbox.prop('disabled', true);

                $.ajax({
                    url: `${routes.item}/${id}/toggle`,
                    type: 'PATCH',
                    data: {
                        _token: csrfToken
                    },
                    success: function(res) {
                        checkbox.prop('checked', res.is_active);
                    },
                    error: function(xhr) {
                        checkbox.prop('checked', !nextState);
                        toggleErrorToast(xhr.responseJSON?.message);
                    },
                    complete: function() {
                        checkbox.prop('disabled', false);
                        pendingServiceToggles.delete(id);
                    }
                });
            }

            function openDetail(id) {
                $.ajax({
                    url: `${routes.item}/${id}`,
                    type: 'GET',
                    headers: {
                        'Accept': 'application/json'
                    },
                    success: function(res) {
                        currentService = res.data;
                        fillModal(res.data);
                        $('#serviceModal').modal('show');
                    },
                    error: swalError
                });
            }

            function fillModal(s) {
                $('#svcTitle').text(s.name);
                $('#svcGame').text(s.category);
                $('#svcCode').text(s.code);
                $('#svcImage').html(thumbHtml(s.image, s.category_label || s.category, 54, 72));
                $('#svcImageNote').text(s.image ? (s.category_label || s.category) : 'Belum ada gambar lokal untuk kategori ini'); 
                $('#svcStatus').html(statusPill(s.status));
                $('#svcSynced').text(s.last_synced_at || '-');
                $('#svcPriceBasic').text(rupiah(s.price_basic));
                $('#svcPricePremium').text(rupiah(s.price_premium));
                $('#svcPriceSpecial').text(rupiah(s.price_special));
                $('#svcBasePrice').text(rupiah(s.base_price));

                const metaWrap = $('#svcMetaWrap');
                const metaBox = $('#svcMeta').empty();
                if ((s.meta_rows || []).length) {
                    s.meta_rows.forEach(row => metaBox.append(
                        `<div class="ios-row"><span class="label">${esc(row.label)}</span><span class="value">${esc(row.value)}</span></div>`
                    ));
                    metaWrap.removeClass('d-none');
                } else {
                    metaWrap.addClass('d-none');
                }

                const descWrap = $('#svcDescWrap');
                const desc = $('#svcDesc').empty();
                if ((s.note_lines || []).length) {
                    s.note_lines.forEach(line => desc.append(`<li>${esc(line)}</li>`));
                    descWrap.removeClass('d-none');
                } else {
                    descWrap.addClass('d-none');
                }

                $('#svcNominalGroup').val(s.nominal_group || '');
                $('#svcMarginType').val(s.margin_type);
                $('#svcMarginValue').val(s.margin_value);
                $('#svcIsActive').prop('checked', s.is_active).prop('disabled', !canEdit);
                $('#svcNominalGroup, #svcMarginType, #svcMarginValue').prop('disabled', !canEdit);
                $('#btnSaveService').prop('disabled', !canEdit);

                updatePricePreview();
            }

            function updatePricePreview() {
                if (!currentService) return;

                const type = $('#svcMarginType').val();
                const step = currentService.rounding_step !== undefined
                    ? currentService.rounding_step
                    : (defaultRounding[currentService.provider] ?? 0);
                const sell = calcSellPrice(currentService.base_price, type, $('#svcMarginValue').val() || 0, step);

                $('#svcSellPrice').text(rupiah(sell));
                $('#svcProfit').html(profitLabel(sell - currentService.base_price, sell));
                $('#svcMarginHint').text(
                    type === 'flat' ?
                    'Nilai ditambahkan langsung ke harga modal.' :
                    'Persentase dihitung dari harga modal.'
                );
            }

            function saveService() {
                if (!currentService) return;

                const btn = $('#btnSaveService').prop('disabled', true);

                $.ajax({
                    url: `${routes.item}/${currentService.id}`,
                    type: 'PUT',
                    data: {
                        _token: csrfToken,
                        nominal_group: $('#svcNominalGroup').val().trim(),
                        margin_type: $('#svcMarginType').val(),
                        margin_value: $('#svcMarginValue').val() || 0,
                        is_active: $('#svcIsActive').is(':checked') ? 1 : 0,
                    },
                    success: function(res) {
                        $('#serviceModal').modal('hide');
                        if (typeof toastSuccess === 'function') toastSuccess(res.message);
                        reloadTable(true);
                    },
                    error: swalError,
                    complete: () => btn.prop('disabled', false)
                });
            }

            // Sinkronisasi katalog Digiflazz langsung dari halaman ini (POST services.sync).
            function syncCatalog() {
                Swal.fire({
                    ...iosConfig,
                    icon: 'question',
                    title: 'Sinkronisasi Katalog?',
                    text: 'Daftar harga Digiflazz akan dibaca dan katalog diperbarui. Tidak ada transaksi yang dikirim. Margin, gambar, dan status jual yang Anda atur tidak ditimpa.',
                    showCancelButton: true,
                    confirmButtonText: 'Sinkronkan',
                    cancelButtonText: 'Batal'
                }).then(result => {
                    if (!result.isConfirmed) return;

                    showLoadingIos('Menyinkronkan katalog Digiflazz...');

                    $.ajax({
                        url: routes.sync,
                        type: 'POST',
                        data: { _token: csrfToken },
                        headers: { 'Accept': 'application/json' },
                        success: function(res) {
                            Swal.fire({
                                ...iosConfig,
                                icon: 'success',
                                title: 'Sinkronisasi Selesai',
                                text: res.message,
                                confirmButtonText: 'Tutup'
                            }).then(() => window.location.reload());
                        },
                        error: function(xhr) {
                            Swal.close();
                            swalError(xhr);
                        }
                    });
                });
            }

            function testConnection() {
                showLoadingIos('Menghubungi Digiflazz...');

                $.ajax({
                    url: routes.ping,
                    type: 'GET',
                    headers: {
                        'Accept': 'application/json'
                    },
                    success: function(res) {
                        Swal.close();
                        Swal.fire({
                            ...iosConfig,
                            icon: 'success',
                            title: 'Koneksi Berhasil',
                            text: res.message
                        });
                    },
                    error: function(xhr) {
                        Swal.close();
                        swalError(xhr);
                    }
                });
            }

            // ============================================================
            // INIT
            // ============================================================
            /**
             * Halaman Kategori Layanan menautkan jumlah layanan ke halaman ini
             * lewat ?category=. Nilai itu dipasang ke select sebelum tabel
             * diinisialisasi supaya ikut terkirim pada permintaan pertama.
             */
            function applyPresetFilter() {
                const params = new URLSearchParams(window.location.search);
                const presetId = params.get('category_id');
                const presetName = params.get('category');
                const presetCountry = params.get('country');
                const select = $('#filterCategory');

                if (presetCountry && $('#filterCountry option[value="' + presetCountry.replace(/"/g, '\\"') + '"]').length) {
                    $('#filterCountry').val(presetCountry);
                }

                if (presetId && select.find(`option[value="${presetId.replace(/"/g, '\\"')}"]`).length) {
                    select.val(presetId);
                    return;
                }

                if (!presetName) return;

                const matchedByName = select.find('option').filter(function() {
                    return $(this).data('name') === presetName || $(this).text().trim() === presetName;
                }).first();

                if (matchedByName.length) {
                    select.val(matchedByName.val());
                    return;
                }

                if (!select.find(`option[value="${presetName.replace(/"/g, '\\"')}"]`).length) {
                    select.append(new Option(presetName, presetName));
                }

                select.val(presetName);
            }

            $(document).ready(function() {
                applyPresetFilter();
                initTable();

                let searchTimer;
                $('#filterSearch').on('keyup', function() {
                    clearTimeout(searchTimer);
                    searchTimer = setTimeout(() => reloadTable(), 400);
                });

                $('#filterCategory, #filterCountry, #filterStatus, #filterActive, #filterProvider').on('change', () => reloadTable());

                $('#btnResetFilter').on('click', function() {
                    $('#filterSearch').val('');
                    $('#filterCategory, #filterCountry, #filterStatus, #filterActive, #filterProvider').val('');
                    reloadTable();
                });

                $('#svcMarginType, #svcMarginValue').on('input change', updatePricePreview);
                $('#btnSaveService').on('click', saveService);

                $(document).on('hidden.bs.modal', '.modal-ios', function() {
                    currentService = null;
                    if ($('.modal.show').length === 0) {
                        $('body').removeClass('modal-open').css({
                            'overflow': '',
                            'padding-right': ''
                        });
                        $('.modal-backdrop').remove();
                    }
                });
            });
        </script>

        @include('vipayment.partials.order-script')
    @endpush

</x-app-layout>
