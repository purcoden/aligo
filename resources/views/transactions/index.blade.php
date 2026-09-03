@section('title', 'Transaksi')
<x-app-layout>

    @include('vipayment.partials.table-styles')
    @include('vipayment.partials.modal-styles')

    @php
        $perms = DB::table('role_permissions')
            ->join('modules', 'role_permissions.module_id', '=', 'modules.id')
            ->where('role_id', auth()->user()->role_id)
            ->where('modules.slug', 'transactions')
            ->first();
    @endphp

    <div class="container-fluid">
        <div class="header-box d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4">
            <div>
                <h5 class="mb-0 fw-bold">Transaksi</h5>
                <span class="text-muted small">Pesanan ke VIP Reseller beserta status terkininya</span>
            </div>
            <div class="d-flex flex-column flex-sm-row gap-2 mt-3 mt-md-0 btn-group-wrapper">
                <button type="button" class="btn btn-ios-pink-shadow shadow-sm px-3" style="border-radius:10px;"
                    onclick="reloadTable(true)">
                    <i class="fa-solid fa-rotate me-2"></i> Muat Ulang
                </button>
            </div>
        </div>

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
                            <div class="col-md-4">
                                <label class="form-label small fw-bold text-secondary">Cari</label>
                                <div class="input-group ios-input-group">
                                    <span class="input-group-text bg-transparent border-end-0"><i
                                            class="fa-solid fa-magnifying-glass text-muted"></i></span>
                                    <input type="text" id="filterSearch" class="form-control border-start-0"
                                        placeholder="Referensi, trxid, tujuan, layanan...">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold text-secondary">Katalog</label>
                                <select id="filterKind" class="form-select ios-input">
                                    <option value="">- Semua -</option>
                                    @foreach ($kinds as $key => $meta)
                                        <option value="{{ $key }}">{{ $meta['label'] }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold text-secondary">Status</label>
                                <select id="filterStatus" class="form-select ios-input">
                                    <option value="">- Semua -</option>
                                    @foreach ($statuses as $key => $label)
                                        <option value="{{ $key }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="row g-3 mb-3">
                            <div class="col-md-3">
                                <label class="form-label small fw-bold text-secondary">Dari Tanggal</label>
                                <input type="date" id="filterFrom" class="form-control ios-input">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold text-secondary">Sampai Tanggal</label>
                                <input type="date" id="filterTo" class="form-control ios-input">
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
                <div class="stats-icon"><i class="fa-solid fa-receipt"></i></div>
                <div class="d-flex flex-column">
                    <span class="stats-label">Transaksi Terfilter</span>
                    <span class="stats-value"><span id="totalVisible">0</span> <small>transaksi</small></span>
                </div>
            </div>
        </div>

        <div class="card border-0 shadow-sm d-none d-md-block" style="border-radius:12px;">
            <div class="card-body p-0">
                <div class="app-datatable-default overflow-auto p-3">
                    <table id="trxTable" class="display app-data-table default-data-table service-table w-100">
                        <thead>
                            <tr>
                                <th class="text-center" style="width:4%;">No</th>
                                <th>Waktu</th>
                                <th>Referensi</th>
                                <th class="text-center">Katalog</th>
                                <th>Layanan</th>
                                <th>Tujuan</th>
                                <th class="text-end">Harga Jual</th>
                                <th class="text-center">Status</th>
                                <th class="text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="d-md-none">
            <div id="cardListContainer" class="row g-2"></div>
            <div id="mobilePager" class="d-flex justify-content-between align-items-center mt-3"></div>
        </div>
    </div>

    @include('transactions.partials.modals')

    @push('js')
        <script>
            const csrfToken = "{{ csrf_token() }}";
            const routes = {
                index: "{{ route('transactions.index') }}",
                base: "{{ route('transactions.index') }}".replace(/\/$/, ''),
            };

            const kindLabels = @json(collect($kinds)->map(fn($m) => $m['label']));
            const statusLabels = @json($statuses);
            const canRefresh = {{ $perms->can_edit ?? false ? 'true' : 'false' }};

            let trxTable;

            function esc(v) {
                if (v === null || v === undefined) return '';
                return String(v).replace(/[&<>"']/g, m => ({
                    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
                } [m]));
            }

            function rupiah(v) {
                return 'Rp' + Number(v || 0).toLocaleString('id-ID');
            }

            function statusPill(status) {
                const tone = {
                    pending: 'empty',
                    waiting: 'waiting',
                    processing: 'processing',
                    success: 'available',
                    error: 'failed'
                } [status] || 'empty';

                return `<span class="stage-pill ${tone}">${esc(statusLabels[status] || status)}</span>`;
            }

            function swalError(xhr) {
                Swal.fire({
                    ...iosConfig,
                    icon: 'error',
                    title: 'Gagal',
                    text: xhr.responseJSON?.message || 'Terjadi kesalahan.'
                });
            }

            function currentFilters() {
                return {
                    q: $('#filterSearch').val(),
                    kind: $('#filterKind').val(),
                    status: $('#filterStatus').val(),
                    from: $('#filterFrom').val(),
                    to: $('#filterTo').val(),
                };
            }

            function reloadTable(keepPage = false) {
                trxTable.ajax.reload(null, !keepPage);
            }

            function initTable() {
                trxTable = $('#trxTable').DataTable({
                    serverSide: true,
                    processing: true,
                    deferRender: true,
                    searching: false,
                    dom: 'lrtip',
                    pageLength: 25,
                    lengthMenu: [25, 50, 100, 250],
                    order: [[1, 'desc']],
                    ajax: {
                        url: routes.index,
                        type: 'GET',
                        headers: { 'Accept': 'application/json' },
                        data: d => Object.assign(d, currentFilters()),
                        dataSrc: function(json) {
                            $('#totalVisible').text(Number(json.recordsFiltered).toLocaleString('id-ID'));
                            return json.data;
                        },
                        error: () => Swal.fire({
                            ...iosConfig, icon: 'error', title: 'Gagal', text: 'Gagal memuat transaksi.'
                        })
                    },
                    columns: [
                        { data: null, className: 'text-center', orderable: false,
                          render: (d, t, r, m) => (m.settings._iDisplayStart || 0) + m.row + 1 },
                        { data: 'created_at' },
                        { data: 'reference', className: 'service-code text-pink-brand', render: (d) => esc(d) },
                        { data: 'kind', className: 'text-center', orderable: false,
                          render: (d) => esc(kindLabels[d] || d) },
                        { data: 'service_name', className: 'col-name', render: (d) => esc(d) },
                        { data: 'target', render: (d) => esc(d) },
                        { data: 'sell_price', className: 'text-end fw-bold', render: (d) => rupiah(d) },
                        { data: 'status', className: 'text-center', render: (d) => statusPill(d) },
                        { data: null, className: 'text-center', orderable: false, render: (d, t, row) => actionsHtml(row) },
                    ],
                    language: {
                        processing: '<i class="fa-solid fa-circle-notch fa-spin text-pink-brand"></i>',
                        emptyTable: 'Belum ada transaksi.',
                        zeroRecords: 'Transaksi tidak ditemukan',
                        info: 'Menampilkan _START_-_END_ dari _TOTAL_ transaksi',
                        infoEmpty: 'Menampilkan 0 transaksi',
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
                const refresh = canRefresh && !row.is_final ?
                    `<button type="button" class="icon-action text-success" title="Tarik Status"
                        onclick="refreshStatus(${row.id})"><i class="fa-solid fa-rotate"></i></button>` : '';

                return `<button type="button" class="icon-action text-primary" title="Detail"
                            onclick="openDetail(${row.id})"><i class="fa-solid fa-eye"></i></button>${refresh}`;
            }

            function renderMobileCards(api) {
                const container = $('#cardListContainer').empty();
                const data = api.rows({ page: 'current' }).data();

                if (data.length === 0) {
                    container.append('<div class="col-12 text-center py-5 text-muted">Transaksi tidak ditemukan</div>');
                    $('#mobilePager').empty();
                    return;
                }

                data.each(function(r) {
                    container.append(`
                        <div class="col-12">
                            <div class="card mobile-task-card">
                                <div class="card-body p-3">
                                    <div class="d-flex align-items-center justify-content-between mb-2 pb-2 border-bottom">
                                        <span class="service-code text-pink-brand">${esc(r.reference)}</span>
                                        ${statusPill(r.status)}
                                    </div>
                                    <div class="mtc-row"><span class="mtc-key">Waktu</span><span class="mtc-val">${esc(r.created_at)}</span></div>
                                    <div class="mtc-row"><span class="mtc-key">Layanan</span><span class="mtc-val">${esc(r.service_name)}</span></div>
                                    <div class="mtc-row"><span class="mtc-key">Tujuan</span><span class="mtc-val">${esc(r.target)}</span></div>
                                    <div class="mtc-row"><span class="mtc-key">Harga Jual</span><span class="mtc-val text-pink-brand">${rupiah(r.sell_price)}</span></div>
                                    <div class="mtc-actions">
                                        <button type="button" class="btn btn-ios-secondary" onclick="openDetail(${r.id})">
                                            <i class="fa-solid fa-eye me-1"></i> Detail
                                        </button>
                                        ${canRefresh && !r.is_final
                                            ? `<button type="button" class="btn btn-ios-pink-shadow" onclick="refreshStatus(${r.id})">
                                                   <i class="fa-solid fa-rotate me-1"></i> Status
                                               </button>` : ''}
                                    </div>
                                </div>
                            </div>
                        </div>`);
                });

                const info = api.page.info();
                $('#mobilePager').html(`
                    <button type="button" class="btn btn-ios-secondary px-3" ${info.page === 0 ? 'disabled' : ''}
                        onclick="trxTable.page('previous').draw('page')">
                        <i class="fa-solid fa-chevron-left"></i>
                    </button>
                    <span class="text-muted small">Halaman ${info.page + 1} dari ${Math.max(info.pages, 1)}</span>
                    <button type="button" class="btn btn-ios-secondary px-3" ${info.page + 1 >= info.pages ? 'disabled' : ''}
                        onclick="trxTable.page('next').draw('page')">
                        <i class="fa-solid fa-chevron-right"></i>
                    </button>`);
            }

            function openDetail(id) {
                $.ajax({
                    url: `${routes.base}/${id}`,
                    type: 'GET',
                    headers: { 'Accept': 'application/json' },
                    success: function(res) {
                        fillModal(res.data);
                        $('#trxModal').modal('show');
                    },
                    error: swalError
                });
            }

            function fillModal(t) {
                $('#trxTitle').text(t.service_name);
                $('#trxSubtitle').text(kindLabels[t.kind] || t.kind);
                $('#trxReference').text(t.reference);
                $('#trxProviderId').text(t.trx_id || 'Belum ada');
                $('#trxStatus').html(statusPill(t.status));
                $('#trxCode').text(t.service_code);
                $('#trxTarget').text(t.target);
                $('#trxZone').text(t.zone || '-');
                $('#trxQuantity').text(Number(t.quantity).toLocaleString('id-ID'));
                $('#trxCreated').text(t.created_at);
                $('#trxUpdated').text(t.last_status_at || '-');
                $('#trxCreator').text(t.creator || '-');
                $('#trxCost').text(rupiah(t.cost_price));
                $('#trxSell').text(rupiah(t.sell_price));
                $('#trxProfit').text(rupiah(t.profit));

                $('#trxZoneRow').toggleClass('d-none', !t.zone);
                $('#trxAdditionalRow').toggleClass('d-none', !t.additional_data);
                $('#trxAdditional').text(t.additional_data || '-');

                const noteWrap = $('#trxNoteWrap');
                $('#trxNote').text(t.note || '');
                noteWrap.toggleClass('d-none', !t.note);
            }

            function refreshStatus(id) {
                showLoadingIos('Menarik status...');

                $.ajax({
                    url: `${routes.base}/${id}/refresh`,
                    type: 'POST',
                    data: { _token: csrfToken },
                    success: function(res) {
                        Swal.close();
                        if (typeof toastSuccess === 'function') toastSuccess(res.message);
                        reloadTable(true);
                    },
                    error: function(xhr) {
                        Swal.close();
                        swalError(xhr);
                    }
                });
            }

            $(document).ready(function() {
                initTable();

                let searchTimer;
                $('#filterSearch').on('keyup', function() {
                    clearTimeout(searchTimer);
                    searchTimer = setTimeout(() => reloadTable(), 400);
                });

                $('#filterKind, #filterStatus, #filterFrom, #filterTo').on('change', () => reloadTable());

                $('#btnResetFilter').on('click', function() {
                    $('#filterSearch, #filterFrom, #filterTo').val('');
                    $('#filterKind, #filterStatus').val('');
                    reloadTable();
                });

                $(document).on('hidden.bs.modal', '.modal-ios', function() {
                    if ($('.modal.show').length === 0) {
                        $('body').removeClass('modal-open').css({ 'overflow': '', 'padding-right': '' });
                        $('.modal-backdrop').remove();
                    }
                });
            });
        </script>
    @endpush

</x-app-layout>
