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

    <style>
        .btn-kirim-ulang {
            background: #f59e0b !important;
            border: 1px solid #d97706 !important;
            color: #111827 !important;
            border-radius: 3px !important;
            font-weight: 700 !important;
            font-size: 12px !important;
            padding: 5px 11px !important;
            line-height: 1.25 !important;
            white-space: nowrap;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 5px;
            transition: background 0.15s ease;
        }
        .btn-kirim-ulang:hover,
        .btn-kirim-ulang:focus {
            background: #d97706 !important;
            color: #ffffff !important;
        }
        #trxTable th,
        #trxTable td {
            padding: 9px 7px !important;
            font-size: 12.5px;
        }
        #trxTable th:last-child,
        #trxTable td:last-child {
            white-space: nowrap;
        }
        .trx-popup-head {
            display: flex;
            align-items: center;
            gap: 12px;
            text-align: left;
            padding-bottom: 12px;
            margin-bottom: 14px;
            border-bottom: 1px solid #e2e8f0;
        }
        .trx-popup-badge {
            width: 38px;
            height: 38px;
            border-radius: 10px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 16px;
            flex-shrink: 0;
        }
        .trx-popup-badge--warn { background: #fef3c7; color: #b45309; }
        .trx-popup-badge--info { background: #e0f2fe; color: #0369a1; }
        .trx-popup-badge--err  { background: #fee2e2; color: #b91c1c; }
        .trx-popup-title {
            font-size: 16px;
            font-weight: 700;
            color: #0f172a;
            line-height: 1.25;
            margin: 0;
        }
        .trx-popup-sub {
            font-size: 12.5px;
            color: #64748b;
            margin: 2px 0 0;
            line-height: 1.35;
        }
        .trx-popup-grid {
            display: grid;
            grid-template-columns: 1fr 1.15fr;
            gap: 12px;
            text-align: left;
        }
        .trx-popup-col {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 11px 14px;
            font-size: 12.5px;
            color: #1e293b;
        }
        .trx-popup-col-title {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #64748b;
            margin-bottom: 6px;
        }
        .trx-popup-row {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 10px;
            padding: 4px 0;
            border-bottom: 1px dashed #e2e8f0;
        }
        .trx-popup-row:last-child {
            border-bottom: 0;
        }
        .trx-popup-label {
            color: #64748b;
            flex-shrink: 0;
        }
        .trx-popup-val {
            font-weight: 600;
            text-align: right;
            word-break: break-word;
            color: #0f172a;
        }
        .trx-popup-alert {
            margin-top: 12px;
            padding: 10px 14px;
            border-radius: 9px;
            background: #fef2f2;
            border: 1px solid #fecaca;
            color: #b91c1c;
            font-size: 12.5px;
            text-align: left;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 8px 16px;
        }
        .swal2-popup.swal-trx-wide,
        .swal2-popup.ios-alert-popup.swal-trx-wide {
            width: min(680px, 94vw) !important;
            max-width: 94vw !important;
            padding: 0 !important;
            border-radius: 14px !important;
            background: #ffffff !important;
            box-shadow: 0 20px 50px rgba(15, 23, 42, 0.2) !important;
            overflow: hidden;
        }
        .swal2-popup.swal-trx-wide .swal2-html-container {
            margin: 0 !important;
            padding: 20px 22px 16px !important;
            text-align: left !important;
            overflow: visible !important;
        }
        .swal2-popup.swal-trx-wide .swal2-validation-message {
            margin: 0 22px 12px !important;
            border-radius: 8px !important;
            font-size: 12.5px !important;
        }
        .swal2-popup.swal-trx-wide .swal2-actions {
            width: 100% !important;
            margin: 0 !important;
            padding: 12px 22px 16px !important;
            border-top: 1px solid #e2e8f0 !important;
            background: #f8fafc !important;
            display: flex !important;
            flex-direction: row !important;
            justify-content: flex-end !important;
            align-items: center !important;
            gap: 10px !important;
        }
        .swal2-popup.swal-trx-wide .swal2-actions button {
            margin: 0 !important;
            flex: 0 0 auto !important;
            width: auto !important;
            min-width: 120px !important;
            padding: 8px 18px !important;
            border-radius: 8px !important;
            font-size: 13px !important;
            font-weight: 700 !important;
            border: 0 !important;
            line-height: 1.3 !important;
        }
        .swal2-popup.swal-trx-wide .swal2-confirm {
            background: #f59e0b !important;
            color: #111827 !important;
        }
        .swal2-popup.swal-trx-wide .swal2-confirm:hover {
            background: #d97706 !important;
            color: #ffffff !important;
        }
        .swal2-popup.swal-trx-wide .swal2-cancel {
            background: #ffffff !important;
            color: #475569 !important;
            border: 1px solid #cbd5e1 !important;
        }
        .swal2-popup.swal-trx-wide .swal2-cancel:hover {
            background: #f1f5f9 !important;
            color: #0f172a !important;
        }
        @media (max-width: 575.98px) {
            .trx-popup-grid {
                grid-template-columns: 1fr;
                gap: 10px;
            }
            .swal2-popup.swal-trx-wide .swal2-html-container {
                padding: 16px 16px 12px !important;
            }
            .swal2-popup.swal-trx-wide .swal2-actions {
                padding: 12px 16px !important;
                justify-content: stretch !important;
            }
            .swal2-popup.swal-trx-wide .swal2-actions button {
                flex: 1 1 0% !important;
                min-width: 0 !important;
                padding: 9px 10px !important;
                font-size: 12.5px !important;
            }
        }
    </style>

    <div class="container-fluid">
        <div class="header-box d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4">
            <div>
                <h5 class="mb-0 fw-bold">Transaksi</h5>
                <span class="text-muted small">Pesanan pelanggan, status pembayaran, dan pengiriman ke provider (Digiflazz)</span>
            </div>
            <div class="d-flex flex-column flex-sm-row gap-2 mt-3 mt-md-0 btn-group-wrapper">
                <button type="button" class="btn btn-ios-pink-shadow shadow-sm px-3" style="border-radius:10px;"
                    data-action="reload-table">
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
                                <label class="form-label small fw-bold text-secondary">Jenis Akun</label>
                                <select id="filterAccountType" class="form-select ios-input">
                                    <option value="">- Semua -</option>
                                    @foreach ($accountTypes as $key => $label)
                                        <option value="{{ $key }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold text-secondary">Metode Pembayaran</label>
                                <select id="filterPaymentGroup" class="form-select ios-input">
                                    <option value="">- Semua -</option>
                                    @foreach ($paymentGroups as $key => $label)
                                        <option value="{{ $key }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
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

        <div class="d-flex flex-wrap justify-content-end gap-2 mb-3 px-1 px-md-3">
            <div class="stats-badge-ios shadow-sm">
                <div class="stats-icon"><i class="fa-solid fa-receipt"></i></div>
                <div class="d-flex flex-column">
                    <span class="stats-label">Transaksi Terfilter</span>
                    <span class="stats-value"><span id="totalVisible">0</span> <small>transaksi</small></span>
                </div>
            </div>
            <div class="stats-badge-ios shadow-sm">
                <div class="stats-icon"><i class="fa-solid fa-coins"></i></div>
                <div class="d-flex flex-column">
                    <span class="stats-label">Total Nominal</span>
                    <span class="stats-value"><span id="totalFilteredAmount">Rp0</span></span>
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
        <script nonce="{{ request()->attributes->get('csp_nonce') }}">
            const csrfToken = "{{ csrf_token() }}";
            const routes = {
                index: "{{ route('transactions.index') }}",
                base: "{{ route('transactions.index') }}".replace(/\/$/, ''),
            };

            const kindLabels = @json(collect($kinds)->map(fn($m) => $m['label']));
            const statusLabels = @json($statuses);
            const canRefresh = {{ $perms->can_edit ?? false ? 'true' : 'false' }};

            let trxTable;
            let currentTrxId = null;
            let currentTrxDetail = null;
            let isRetryingFailed = false;
            let isSubmittingPriceDecision = false;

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
                    unpaid: 'empty',
                    awaiting_verification: 'waiting',
                    pending: 'waiting',
                    waiting: 'waiting',
                    processing: 'processing',
                    success: 'available',
                    error: 'failed',
                    canceled: 'empty',
                    refund: 'processing'
                } [status] || 'empty';

                return `<span class="stage-pill ${tone}">${esc(statusLabels[status] || status)}</span>`;
            }

            function accountTypePill(type) {
                return type === 'registered'
                    ? '<span class="stage-pill available">Terdaftar</span>'
                    : '<span class="stage-pill processing">Tamu</span>';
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
                    account_type: $('#filterAccountType').val(),
                    payment_group: $('#filterPaymentGroup').val(),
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
                            $('#totalFilteredAmount').text(rupiah(json.filteredTotal || 0));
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
                        { data: 'reference', className: 'service-code text-pink-brand', render: (d, t, row) => {
                            let extra = `<div class="mt-1">${accountTypePill(row.account_type)}`;
                            if (row.issue_category && row.issue_label) {
                                const tone = row.issue_category === 'waiting_balance' ? 'waiting' : 'failed';
                                extra += ` <span class="stage-pill ${tone}">${esc(row.issue_label)}</span>`;
                            }
                            if (row.is_owner_replacement && row.owner_replacement) {
                                extra += ` <span class="stage-pill processing">Replacement Internal #${esc(row.owner_replacement.replaces_order_id)}</span>`;
                            } else if (row.has_completed_replacement && row.replacement_order) {
                                extra += ` <span class="stage-pill available">Via Replacement #${esc(row.replacement_order.id)}</span>`;
                            }
                            extra += '</div>';
                            return `${esc(d)}${extra}`;
                        } },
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

            function issuePill(row) {
                if (!row.issue_category || !row.issue_label) return '';
                const tone = row.issue_category === 'waiting_balance' ? 'waiting' : 'failed';
                return `<span class="stage-pill ${tone}">${esc(row.issue_label)}</span>`;
            }

            /**
             * Tombol aksi minimalis di daftar transaksi:
             * - Seluruh 3 kategori kendala ditangani lewat SATU tombol kuning lancip "Kirim Ulang"
             *   yang membuka popup konfirmasi dinamis sesuai kondisi aktual transaksi.
             * - Tidak ada tombol khusus terpisah per jenis kendala.
             */
            function actionsHtml(row) {
                const retryBtn = (canRefresh && row.issue_category)
                    ? `<button type="button" class="btn btn-kirim-ulang ms-1" data-action="open-issue-popup" data-id="${row.id}">Kirim Ulang</button>`
                    : '';

                return `<div class="d-inline-flex align-items-center justify-content-center gap-1">
                    <button type="button" class="icon-action text-primary" title="Detail"
                            data-action="open-detail" data-id="${row.id}"><i class="fa-solid fa-eye"></i></button>${retryBtn}
                </div>`;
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
                    const retryBtn = (canRefresh && r.issue_category)
                        ? `<button type="button" class="btn btn-kirim-ulang flex-fill" data-action="open-issue-popup" data-id="${r.id}">Kirim Ulang</button>`
                        : '';
                    const mobileActions = `<button type="button" class="btn btn-ios-secondary" data-action="open-detail" data-id="${r.id}">
                            <i class="fa-solid fa-eye me-1"></i> Detail
                        </button>${retryBtn}`;

                    container.append(`
                        <div class="col-12">
                            <div class="card mobile-task-card">
                                <div class="card-body p-3">
                                    <div class="d-flex align-items-center justify-content-between gap-2 mb-2 pb-2 border-bottom">
                                        <span class="service-code text-pink-brand text-truncate">${esc(r.reference)}</span>
                                        <div class="d-flex align-items-center gap-1 flex-shrink-0">${issuePill(r)}${statusPill(r.status)}</div>
                                    </div>
                                    <div class="mtc-row"><span class="mtc-key">Waktu</span><span class="mtc-val">${esc(r.created_at)}</span></div>
                                    <div class="mtc-row"><span class="mtc-key">Jenis Akun</span><span class="mtc-val">${accountTypePill(r.account_type)}</span></div>
                                    <div class="mtc-row"><span class="mtc-key">Layanan</span><span class="mtc-val">${esc(r.service_name)}</span></div>
                                    <div class="mtc-row"><span class="mtc-key">Tujuan</span><span class="mtc-val">${esc(r.target)}</span></div>
                                    <div class="mtc-row"><span class="mtc-key">Harga Jual</span><span class="mtc-val text-pink-brand">${rupiah(r.sell_price)}</span></div>
                                    <div class="mtc-actions">${mobileActions}</div>
                                </div>
                            </div>
                        </div>`);
                });

                const info = api.page.info();
                $('#mobilePager').html(`
                    <button type="button" class="btn btn-ios-secondary px-3" ${info.page === 0 ? 'disabled' : ''}
                        data-action="trx-page" data-page="previous">
                        <i class="fa-solid fa-chevron-left"></i>
                    </button>
                    <span class="text-muted small">Halaman ${info.page + 1} dari ${Math.max(info.pages, 1)}</span>
                    <button type="button" class="btn btn-ios-secondary px-3" ${info.page + 1 >= info.pages ? 'disabled' : ''}
                        data-action="trx-page" data-page="next">
                        <i class="fa-solid fa-chevron-right"></i>
                    </button>`);
            }

            $(document).on('click', '[data-action="reload-table"]', () => reloadTable(true));
            $(document).on('click', '[data-action="open-issue-popup"]', function() {
                openIssuePopup(Number(this.dataset.id));
            });
            $(document).on('click', '[data-action="open-detail"]', function() {
                openDetail(Number(this.dataset.id));
            });
            $(document).on('click', '[data-action="trx-page"]', function() {
                if (trxTable) trxTable.page(this.dataset.page).draw('page');
            });
            $(document).on('click', '[data-action="sync-gateway-payment"]', () => syncGatewayPayment());
            $(document).on('click', '[data-action="submit-manual-refund"]', () => submitManualRefund());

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

            // Nomor lokal (08xx) diubah ke format internasional untuk tautan WhatsApp.
            function waNumber(phone) {
                const digits = String(phone).replace(/\D/g, '');
                if (digits.startsWith('0')) return '62' + digits.slice(1);
                return digits;
            }

            function fillBuyer(t) {
                $('#trxBuyerName').text(t.buyer || 'Tamu');

                const email = $('#trxBuyerEmail').empty();
                if (t.customer_email) {
                    $('<a>', { href: `mailto:${t.customer_email}`, text: t.customer_email }).appendTo(email);
                } else {
                    email.text('-');
                }

                const phone = $('#trxBuyerPhone').empty();
                const wa = t.customer_phone ? waNumber(t.customer_phone) : '';
                if (wa) {
                    $('<a>', {
                        href: `https://wa.me/${wa}`,
                        target: '_blank',
                        rel: 'noopener',
                        text: t.customer_phone,
                    }).appendTo(phone);
                } else {
                    phone.text('-');
                }

                const account = t.customer_account;
                $('#trxBuyerAccount').text(account ? (account.username ? `Terdaftar (@${account.username})` : 'Terdaftar') : 'Tamu');
            }

            function fillModal(t) {
                $('#trxTitle').text(t.service_name);
                $('#trxSubtitle').text(kindLabels[t.kind] || t.kind);
                $('#trxReference').text(t.reference);
                $('#trxProviderId').text(t.trx_id || 'Belum ada');
                $('#trxStatus').html(statusPill(t.status));
                fillBuyer(t);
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

                currentTrxDetail = t;

                // ---- Pembayaran ----
                currentTrxId = t.id;

                const paymentLabels = {
                    unpaid: 'Belum Dibayar',
                    awaiting_verification: 'Menunggu Verifikasi',
                    paid: 'Lunas',
                    failed: 'Gagal',
                    expired: 'Kedaluwarsa',
                    refund: 'Refund',
                    manual: 'Manual (Admin)',
                };
                const groupLabels = {
                    virtual_account: 'Virtual Account',
                    cstore: 'Gerai Retail (Alfamart/Indomaret)',
                    qris: 'QRIS Otomatis (Duitku)',
                    qris_manual: 'QRIS Manual',
                    ewallet: 'E-Wallet',
                    manual_transfer: 'Transfer Manual',
                    credit_card: 'Kartu Kredit (lama)',
                };

                $('#trxPaymentStatus').text(paymentLabels[t.payment_status] || t.payment_status || '-');
                const groupText = groupLabels[t.payment_group] || (t.payment_method || '-');
                const channelText = t.tripay && t.payment_method ? ` · ${t.payment_method}` : '';
                const gatewayText = t.payment_gateway === 'midtrans' ? ' (Midtrans, lama)' : '';
                $('#trxPaymentGroup').text(groupText + channelText + gatewayText);

                const tp = t.tripay || {};
                $('#trxTripayRefRow').toggleClass('d-none', !tp.reference);
                $('#trxTripayRef').text(tp.reference || '-');
                $('#trxMerchantRefRow').toggleClass('d-none', !t.tripay || !t.payment_reference);
                $('#trxMerchantRef').text(t.payment_reference || '-');
                $('#trxPayCodeRow').toggleClass('d-none', !tp.pay_code);
                $('#trxPayCode').text(tp.pay_code || '-');
                $('#trxPaymentExpiredRow').toggleClass('d-none', !t.payment_expired_at || t.payment_status === 'paid');
                $('#trxPaymentExpired').text(t.payment_expired_at || '-');
                $('#trxPaidAtRow').toggleClass('d-none', !t.paid_at);
                $('#trxPaidAt').text(t.paid_at || '-');
                $('#trxTripaySyncRow').toggleClass('d-none', !tp.can_sync || !canRefresh);

                $('#trxPaymentFeeRow').toggleClass('d-none', !t.payment_fee);
                $('#trxPaymentFee').text(rupiah(t.payment_fee));

                $('#trxUniqueCodeRow').toggleClass('d-none', !t.payment_unique_code);
                $('#trxLatePaymentRow').toggleClass('d-none', !t.late_payment);
                $('#trxUniqueCode').text(t.payment_unique_code ? ('+' + rupiah(t.payment_unique_code)) : '-');

                $('#trxManualAccountRow').toggleClass('d-none', !t.manual_transfer_account);
                if (t.manual_transfer_account) {
                    $('#trxManualAccount').text(`${t.manual_transfer_account.bank_name} — ${t.manual_transfer_account.account_number} a.n. ${t.manual_transfer_account.account_holder}`);
                }

                $('#trxPaymentRejectRow').toggleClass('d-none', !t.payment_reject_reason);
                $('#trxPaymentReject').text(t.payment_reject_reason || '-');

                const rf = t.refund || null;
                const isRefunded = (t.refund_status === 'refunded') || (t.payment_status === 'refund');
                $('#trxRefundSection').toggleClass('d-none', !isRefunded);
                if (isRefunded) {
                    $('#trxRefundStatusBadge').text('Refund');
                    $('#trxRefundAmount').text(rupiah((rf && rf.amount) || t.refund_amount || t.payment_amount || 0));
                    $('#trxRefundMethod').text(`Manual · ${(rf && rf.method) || t.refund_method || '-'}`);
                    $('#trxRefundedAt').text((rf && rf.refunded_at) || '-');
                    $('#trxRefundReference').text((rf && rf.reference) || '-');
                    $('#trxRefundActor').text((rf && rf.actor) || '-');
                    $('#trxRefundReason').text((rf && rf.reason) || '-');
                }

                const hasActiveOrAmbiguousAttempt = ['pending', 'waiting', 'processing'].includes(t.fulfillment_status)
                    || ['sending', 'ambiguous', 'price_hold'].includes(t.dispatch_state)
                    || !!t.awaiting_price_decision;
                const canManualRefund = canRefresh
                    && ['paid', 'manual'].includes(t.payment_status)
                    && !isRefunded
                    && !t.has_completed_replacement
                    && !t.is_owner_replacement
                    && !hasActiveOrAmbiguousAttempt;
                $('#trxManualRefundFormWrap').toggleClass('d-none', !canManualRefund);
                if (canManualRefund) {
                    $('#manualRefundAmount').val(t.payment_amount || t.sell_price || '');
                    $('#manualRefundMethod').val('');
                    $('#manualRefundReference').val('');
                    $('#manualRefundReason').val('');
                    $('#manualRefundConfirmed').prop('checked', false);
                }

                const awaitingVerification = t.payment_status === 'awaiting_verification';
                $('#trxVerifyWrap').toggleClass('d-none', !awaitingVerification || !canRefresh);

                if (awaitingVerification) {
                    $('#trxSenderName').text(t.transfer_sender_name || '-');
                    $('#trxSenderBank').text(t.transfer_sender_bank || '-');
                    $('#trxTransferAmount').text(t.transfer_amount ? rupiah(t.transfer_amount) : '-');
                    $('#trxTransferDate').text(t.transferred_at || '-');

                    $('#trxTransferNoteRow').toggleClass('d-none', !t.transfer_note);
                    $('#trxTransferNote').text(t.transfer_note || '-');

                    // Selisih nol dan selisih null berbeda maknanya: null =
                    // pelanggan belum mengisi nominal (konfirmasi lama, sebelum
                    // form diperluas), nol = cocok persis.
                    const diff = t.transfer_difference;
                    const hasDiff = diff !== null && diff !== undefined && diff !== 0;

                    $('#trxTransferDiffAlert').toggleClass('d-none', !hasDiff);
                    if (hasDiff) {
                        $('#trxTransferDiffText').text(
                            diff > 0
                                ? `Nominal yang dikonfirmasi LEBIH ${rupiah(diff)} dari tagihan.`
                                : `Nominal yang dikonfirmasi KURANG ${rupiah(Math.abs(diff))} dari tagihan.`
                        );
                    }

                    if (t.payment_proof_url) {
                        $('#trxProofImage').attr('src', t.payment_proof_url);
                        $('#trxProofLink').attr('href', t.payment_proof_url);
                    }
                }
            }

            function rupiahSigned(v) {
                const n = Number(v || 0);
                return n < 0 ? ('-Rp' + Math.abs(n).toLocaleString('id-ID')) : ('Rp' + n.toLocaleString('id-ID'));
            }

            /**
             * Popup dinamis untuk tombol kuning lancip "Kirim Ulang".
             * Selalu membaca kondisi aktual transaksi dari server sebelum menampilkan
             * konfirmasi dan tidak pernah menjalankan proses tanpa persetujuan admin.
             */
            function openIssuePopup(id) {
                if (!canRefresh || isRetryingFailed || isSubmittingPriceDecision) return;

                showLoadingIos('Memuat kondisi transaksi...');

                $.ajax({
                    url: `${routes.base}/${id}`,
                    type: 'GET',
                    headers: { 'Accept': 'application/json' },
                    success: function(res) {
                        Swal.close();
                        const t = res.data;
                        if (!t) return;

                        if (t.issue_category === 'price_hold' || t.awaiting_price_decision) {
                            showPriceHoldPopup(t);
                        } else if (t.issue_category === 'waiting_balance' || t.awaiting_balance) {
                            showBalanceWaitingPopup(t);
                        } else if (t.issue_category === 'provider_failure') {
                            showProviderFailurePopup(t);
                        } else {
                            Swal.fire({
                                ...iosConfig,
                                icon: 'info',
                                title: 'Tidak Ada Kendala Aktif',
                                text: `Transaksi ${t.reference} saat ini tidak memiliki kendala aktif yang perlu ditangani.`,
                                confirmButtonText: 'Tutup',
                            });
                            reloadTable(true);
                        }
                    },
                    error: function(xhr) {
                        Swal.close();
                        swalError(xhr);
                    }
                });
            }

            function issueSwalBase() {
                return {
                    width: 'min(680px, 94vw)',
                    buttonsStyling: false,
                    reverseButtons: true,
                    customClass: {
                        popup: 'swal-trx-wide',
                    },
                };
            }

            function popupHead(tone, icon, title, subtitle) {
                return `<div class="trx-popup-head">
                    <span class="trx-popup-badge trx-popup-badge--${tone}"><i class="fa-solid ${icon}"></i></span>
                    <div class="min-w-0">
                        <h6 class="trx-popup-title">${esc(title)}</h6>
                        <p class="trx-popup-sub">${subtitle}</p>
                    </div>
                </div>`;
            }

            // 1. Popup Margin di bawah Rp50 (layout lebar 2 kolom)
            function showPriceHoldPopup(t) {
                const pd = t.price_decision || {};
                const origCost = Number(pd.original_cost_price ?? t.cost_price ?? 0);
                const actCost = Number(pd.actual_cost_price ?? t.cost_price ?? 0);
                const netProfit = Number(pd.net_profit ?? 0);
                const isLoss = netProfit < 0;
                const profitColor = netProfit <= 0 ? '#dc2626' : '#d97706';
                const profitText = isLoss ? `RUGI ${rupiahSigned(netProfit)}` : rupiahSigned(netProfit);

                const lossWarningHtml = isLoss
                    ? `<div class="trx-popup-alert">
                           <span class="fw-semibold"><i class="fa-solid fa-triangle-exclamation me-1"></i>Rugi ${rupiah(Math.abs(netProfit))} ditanggung ALIGO (tanpa tagihan tambahan ke pelanggan).</span>
                           <label class="form-check mb-0 d-inline-flex align-items-center gap-2" style="cursor:pointer;">
                               <input class="form-check-input mt-0" type="checkbox" id="swalConfirmLoss">
                               <span class="fw-bold">Setujui selisih rugi</span>
                           </label>
                       </div>`
                    : '';

                const overrideCostHtml = pd.actual_cost_estimated
                    ? `<div class="mt-2">
                           <input type="number" min="1" id="swalOverrideCost" class="form-control form-control-sm"
                                  placeholder="Modal aktual terverifikasi di Digiflazz (opsional)">
                       </div>`
                    : '';

                Swal.fire({
                    ...issueSwalBase(),
                    html: `
                        ${popupHead('warn', 'fa-shield-halved', 'Margin di Bawah Rp50', 'Margin tidak memenuhi batas minimum <strong>Rp50</strong>; butuh keputusan admin sebelum diproses.')}
                        <div class="trx-popup-grid">
                            <div class="trx-popup-col">
                                <div class="trx-popup-col-title">Transaksi</div>
                                <div class="trx-popup-row"><span class="trx-popup-label">Order</span><span class="trx-popup-val service-code">${esc(t.reference)}</span></div>
                                <div class="trx-popup-row"><span class="trx-popup-label">Produk</span><span class="trx-popup-val">${esc(t.service_name)}</span></div>
                                <div class="trx-popup-row"><span class="trx-popup-label">Harga Jual</span><span class="trx-popup-val">${rupiah(pd.sell_price ?? t.sell_price)}</span></div>
                            </div>
                            <div class="trx-popup-col">
                                <div class="trx-popup-col-title">Detail Margin Aktual</div>
                                <div class="trx-popup-row"><span class="trx-popup-label">Modal Lama</span><span class="trx-popup-val text-muted">${rupiah(origCost)}</span></div>
                                <div class="trx-popup-row"><span class="trx-popup-label">Modal Aktual</span><span class="trx-popup-val" style="color:#dc2626;">${rupiah(actCost)}</span></div>
                                <div class="trx-popup-row"><span class="trx-popup-label">Estimasi Profit</span><span class="trx-popup-val" style="color:${profitColor};">${esc(profitText)}</span></div>
                            </div>
                        </div>
                        ${lossWarningHtml}
                        ${overrideCostHtml}
                    `,
                    showCancelButton: true,
                    confirmButtonText: 'Lanjutkan Transaksi',
                    cancelButtonText: 'Jangan Lanjutkan',
                    preConfirm: () => {
                        if (isLoss && !document.getElementById('swalConfirmLoss')?.checked) {
                            Swal.showValidationMessage('Centang persetujuan selisih rugi terlebih dahulu untuk melanjutkan.');
                            return false;
                        }
                        const rawOverride = document.getElementById('swalOverrideCost')?.value;
                        const overrideCost = rawOverride ? (parseInt(rawOverride, 10) || '') : '';
                        return { confirmLoss: isLoss ? 1 : 0, overrideCost };
                    }
                }).then((choice) => {
                    // Jangan Lanjutkan = pure no-op (tidak memanggil API, status tetap menunggu keputusan)
                    if (!choice.isConfirmed || isSubmittingPriceDecision) return;

                    isSubmittingPriceDecision = true;
                    showLoadingIos('Memverifikasi saldo & melanjutkan transaksi...');

                    $.ajax({
                        url: `${routes.base}/${t.id}/price-decision`,
                        type: 'POST',
                        data: {
                            _token: csrfToken,
                            action: 'continue',
                            confirm_loss: choice.value.confirmLoss,
                            actual_cost_price: choice.value.overrideCost,
                        },
                        timeout: 120000,
                        success: function(res) {
                            Swal.close();
                            Swal.fire({
                                ...iosConfig,
                                icon: res.awaiting_price_decision ? 'warning' : 'success',
                                title: 'Keputusan Diproses',
                                text: res.message || 'Transaksi berhasil dilanjutkan.',
                            });
                            reloadTable(true);
                        },
                        error: function(xhr) {
                            Swal.close();
                            swalError(xhr);
                            reloadTable(true);
                        },
                        complete: function() {
                            isSubmittingPriceDecision = false;
                        }
                    });
                });
            }

            // 2. Popup Saldo Digiflazz Tidak Cukup (layout lebar 2 kolom, tanpa aksi paksa)
            function showBalanceWaitingPopup(t) {
                const rec = t.recovery || {};
                const hasBalance = rec.latest_balance !== null && rec.latest_balance !== undefined;
                const requiredCost = Number(rec.required_cost ?? t.cost_price ?? 0);
                const shortfall = Number(rec.shortfall ?? 0);
                const interval = Number(rec.interval_minutes || 2);

                const balanceRow = hasBalance
                    ? `<div class="trx-popup-row"><span class="trx-popup-label">Saldo Terkini</span><span class="trx-popup-val">${rupiah(rec.latest_balance)}${rec.latest_balance_at ? ` <small class="text-muted fw-normal">(${esc(rec.latest_balance_at)})</small>` : ''}</span></div>`
                    : '';
                const shortfallRow = (hasBalance && shortfall > 0)
                    ? `<div class="trx-popup-row"><span class="trx-popup-label">Kekurangan</span><span class="trx-popup-val" style="color:#d97706;">${rupiah(shortfall)}</span></div>`
                    : '';

                Swal.fire({
                    ...issueSwalBase(),
                    html: `
                        ${popupHead('info', 'fa-wallet', 'Saldo Digiflazz Tidak Cukup', `Menunggu deposit — sistem otomatis melanjutkan tiap <strong>${interval} menit</strong> saat saldo mencukupi.`)}
                        <div class="trx-popup-grid">
                            <div class="trx-popup-col">
                                <div class="trx-popup-col-title">Transaksi</div>
                                <div class="trx-popup-row"><span class="trx-popup-label">Order</span><span class="trx-popup-val service-code">${esc(t.reference)}</span></div>
                                <div class="trx-popup-row"><span class="trx-popup-label">Produk</span><span class="trx-popup-val">${esc(t.service_name)}</span></div>
                                <div class="trx-popup-row"><span class="trx-popup-label">Percobaan</span><span class="trx-popup-val">${Number(rec.attempts || 0)} / ${Number(rec.max_attempts || 5)} otomatis</span></div>
                            </div>
                            <div class="trx-popup-col">
                                <div class="trx-popup-col-title">Kebutuhan Dana</div>
                                <div class="trx-popup-row"><span class="trx-popup-label">Modal Order</span><span class="trx-popup-val">${rupiah(requiredCost)}</span></div>
                                ${balanceRow}
                                ${shortfallRow}
                            </div>
                        </div>
                    `,
                    showConfirmButton: false,
                    showCancelButton: true,
                    cancelButtonText: 'Tutup',
                });
            }

            // 3. Popup Kegagalan Seller / Provider (layout lebar 2 kolom: Ambigu vs Retryable vs Non-Retryable)
            function showProviderFailurePopup(t) {
                const retry = t.retry || { eligible: false, reason: null, next_ref_id: null };
                const isAmbiguous = t.dispatch_state === 'ambiguous';
                const targetDisplay = t.zone ? `${t.target} (${t.zone})` : (t.target || '-');
                const actualReason = t.issue_reason || t.provider_message || 'Kegagalan dari seller/provider.';

                // 3A. Status Ambigu -> hanya Cek Status menggunakan ref_id yang sama
                if (isAmbiguous) {
                    Swal.fire({
                        ...issueSwalBase(),
                        html: `
                            ${popupHead('warn', 'fa-circle-question', 'Status Provider Belum Pasti', 'Cek ulang menggunakan <strong>referensi yang sama</strong> agar tidak terjadi transaksi ganda.')}
                            <div class="trx-popup-grid">
                                <div class="trx-popup-col">
                                    <div class="trx-popup-col-title">Transaksi</div>
                                    <div class="trx-popup-row"><span class="trx-popup-label">Order</span><span class="trx-popup-val service-code">${esc(t.reference)}</span></div>
                                    <div class="trx-popup-row"><span class="trx-popup-label">Produk</span><span class="trx-popup-val">${esc(t.service_name)}</span></div>
                                    <div class="trx-popup-row"><span class="trx-popup-label">Nominal</span><span class="trx-popup-val">${rupiah(t.sell_price)}</span></div>
                                </div>
                                <div class="trx-popup-col">
                                    <div class="trx-popup-col-title">Kendala Provider</div>
                                    <div class="trx-popup-row"><span class="trx-popup-label">Ref. Sama</span><span class="trx-popup-val service-code">${esc(t.provider_ref_id || '-')}</span></div>
                                    <div class="trx-popup-row"><span class="trx-popup-label">Alasan</span><span class="trx-popup-val text-danger">${esc(actualReason)}</span></div>
                                </div>
                            </div>
                        `,
                        showCancelButton: true,
                        confirmButtonText: 'Cek Status Provider',
                        cancelButtonText: 'Batal',
                    }).then((choice) => {
                        if (!choice.isConfirmed) return;
                        refreshStatus(t.id);
                    });
                    return;
                }

                // 3B. Kegagalan final yang aman untuk dikirim ulang (retryable RC)
                if (retry.eligible) {
                    Swal.fire({
                        ...issueSwalBase(),
                        html: `
                            ${popupHead('warn', 'fa-paper-plane', 'Kegagalan Seller / Provider', 'Aman dikirim ulang pada order yang sama (cek status lama, saldo, dan margin ≥ Rp50).')}
                            <div class="trx-popup-grid">
                                <div class="trx-popup-col">
                                    <div class="trx-popup-col-title">Transaksi</div>
                                    <div class="trx-popup-row"><span class="trx-popup-label">Order</span><span class="trx-popup-val service-code">${esc(t.reference)}</span></div>
                                    <div class="trx-popup-row"><span class="trx-popup-label">Produk</span><span class="trx-popup-val">${esc(t.service_name)}</span></div>
                                    <div class="trx-popup-row"><span class="trx-popup-label">Tujuan</span><span class="trx-popup-val">${esc(targetDisplay)}</span></div>
                                    <div class="trx-popup-row"><span class="trx-popup-label">Nominal</span><span class="trx-popup-val text-pink-brand">${rupiah(t.sell_price)}</span></div>
                                </div>
                                <div class="trx-popup-col">
                                    <div class="trx-popup-col-title">Alasan &amp; Pemulihan</div>
                                    <div class="trx-popup-row"><span class="trx-popup-label">Alasan Gagal</span><span class="trx-popup-val text-danger">${esc(actualReason)}</span></div>
                                    <div class="trx-popup-row"><span class="trx-popup-label">Ref. Baru</span><span class="trx-popup-val service-code">${esc(retry.next_ref_id || '-')}</span></div>
                                    <div class="trx-popup-row"><span class="trx-popup-label">Pengamanan</span><span class="trx-popup-val text-success">Anti-ganda · Min Rp50</span></div>
                                </div>
                            </div>
                        `,
                        showCancelButton: true,
                        confirmButtonText: 'Ya, Kirim Ulang',
                        cancelButtonText: 'Batal',
                    }).then((choice) => {
                        if (!choice.isConfirmed || isRetryingFailed) return;

                        isRetryingFailed = true;
                        showLoadingIos('Memverifikasi & mengirim ulang ke Digiflazz...');

                        $.ajax({
                            url: `${routes.base}/${t.id}/retry`,
                            type: 'POST',
                            data: { _token: csrfToken },
                            timeout: 120000,
                            success: function(res) {
                                Swal.close();
                                const icon = res.status === 'success' ? 'success' : (res.status === 'processing' ? 'info' : 'warning');
                                const title = res.status === 'success'
                                    ? 'Kirim Ulang Berhasil'
                                    : (res.status === 'processing' ? 'Sedang Diproses Provider' : 'Kirim Ulang Ditahan / Gagal');
                                Swal.fire({
                                    ...iosConfig,
                                    icon,
                                    title,
                                    text: res.message || 'Kirim ulang diproses.',
                                });
                                reloadTable(true);
                            },
                            error: function(xhr) {
                                Swal.close();
                                swalError(xhr);
                                reloadTable(true);
                            },
                            complete: function() {
                                isRetryingFailed = false;
                            }
                        });
                    });
                    return;
                }

                // 3C. Kegagalan permanen / non-retryable -> tanpa tombol aksi yang tidak relevan
                Swal.fire({
                    ...issueSwalBase(),
                    html: `
                        ${popupHead('err', 'fa-circle-xmark', 'Kegagalan Seller / Provider', 'Tidak dapat dikirim ulang otomatis demi keamanan transaksi.')}
                        <div class="trx-popup-grid">
                            <div class="trx-popup-col">
                                <div class="trx-popup-col-title">Transaksi</div>
                                <div class="trx-popup-row"><span class="trx-popup-label">Order</span><span class="trx-popup-val service-code">${esc(t.reference)}</span></div>
                                <div class="trx-popup-row"><span class="trx-popup-label">Produk</span><span class="trx-popup-val">${esc(t.service_name)}</span></div>
                                <div class="trx-popup-row"><span class="trx-popup-label">Nominal</span><span class="trx-popup-val">${rupiah(t.sell_price)}</span></div>
                            </div>
                            <div class="trx-popup-col">
                                <div class="trx-popup-col-title">Detail Penolakan</div>
                                <div class="trx-popup-row"><span class="trx-popup-label">Alasan Gagal</span><span class="trx-popup-val text-danger">${esc(actualReason)}</span></div>
                                <div class="trx-popup-row"><span class="trx-popup-label">Status</span><span class="trx-popup-val">${esc(retry.reason || 'Tidak memenuhi syarat kirim ulang.')}</span></div>
                            </div>
                        </div>
                    `,
                    showConfirmButton: false,
                    showCancelButton: true,
                    cancelButtonText: 'Tutup',
                });
            }

            // Tarik status pembayaran dari Duitku (callback tidak sampai).
            function syncGatewayPayment() {
                if (!currentTrxId) return;

                showLoadingIos('Mengecek status di Duitku...');

                $.ajax({
                    url: `${routes.base}/${currentTrxId}/sync-payment`,
                    type: 'POST',
                    data: { _token: csrfToken },
                    success: function(res) {
                        Swal.close();
                        if (typeof toastSuccess === 'function') toastSuccess(res.message);
                        reloadTable(true);
                        openDetail(currentTrxId);
                    },
                    error: function(xhr) {
                        Swal.close();
                        swalError(xhr);
                    }
                });
            }

            // Konfirmasi refund manual via WhatsApp (hanya mengubah status utama menjadi Refund setelah dana benar-benar dikembalikan).
            function submitManualRefund() {
                if (!currentTrxId) return;
                if (!$('#manualRefundConfirmed').is(':checked')) {
                    Swal.fire({ icon: 'warning', title: 'Konfirmasi Diperlukan', text: 'Centang konfirmasi bahwa dana benar-benar sudah dikembalikan ke pelanggan via WhatsApp/manual.' });
                    return;
                }
                const payload = {
                    _token: csrfToken,
                    status: 'refunded',
                    amount: parseInt($('#manualRefundAmount').val(), 10) || 0,
                    method: ($('#manualRefundMethod').val() || '').trim(),
                    reference: ($('#manualRefundReference').val() || '').trim(),
                    reason: ($('#manualRefundReason').val() || '').trim(),
                };
                if (!payload.amount || !payload.method || !payload.reason) {
                    Swal.fire({ icon: 'warning', title: 'Data Belum Lengkap', text: 'Nominal, metode refund, dan alasan wajib diisi.' });
                    return;
                }
                showLoadingIos('Menyimpan konfirmasi refund...');
                $.ajax({
                    url: `${routes.base}/${currentTrxId}/refund`,
                    type: 'POST',
                    data: payload,
                    success: function(res) {
                        Swal.close();
                        if (typeof toastSuccess === 'function') toastSuccess(res.message);
                        reloadTable(true);
                        openDetail(currentTrxId);
                    },
                    error: function(xhr) {
                        Swal.close();
                        swalError(xhr);
                    }
                });
            }

            // Tarik status provider dengan ref_id yang sama (dipanggil dari popup konfirmasi status ambigu).
            function refreshStatus(id) {
                showLoadingIos('Mengecek status di provider...');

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

            // Setuju bukti transfer manual — pesanan lunas, diteruskan ke
            // provider (lihat PaymentService::approveManualTransfer()).
            function verifyPayment() {
                if (!currentTrxId) return;

                confirmAction({
                    title: 'Setujui Pembayaran?',
                    text: 'Pastikan nominal transfer sudah sesuai dengan mutasi rekening. Pesanan akan langsung diteruskan ke provider.',
                    confirmText: 'Ya, Setujui'
                }, () => {
                    showLoadingIos('Menyetujui pembayaran...');

                    $.ajax({
                        url: `${routes.base}/${currentTrxId}/verify-payment`,
                        type: 'POST',
                        data: { _token: csrfToken },
                        success: function(res) {
                            Swal.close();
                            if (typeof toastSuccess === 'function') toastSuccess(res.message);
                            $('#trxModal').modal('hide');
                            reloadTable(true);
                        },
                        error: function(xhr) {
                            Swal.close();
                            swalError(xhr);
                        }
                    });
                });
            }

            // Tolak bukti transfer manual — alasan wajib diisi, dikirim ke
            // pelanggan lewat email (lihat ManualTransferRejectedMail).
            function rejectPayment() {
                if (!currentTrxId) return;
                $('#rejectReason').val('');
                $('#rejectPaymentModal').modal('show');
            }

            function submitRejectPayment() {
                const reason = $('#rejectReason').val().trim();

                if (!reason) {
                    Swal.fire({ ...iosConfig, icon: 'warning', title: 'Perhatian', text: 'Alasan penolakan wajib diisi.' });
                    return;
                }

                showLoadingIos('Menolak bukti transfer...');

                $.ajax({
                    url: `${routes.base}/${currentTrxId}/reject-payment`,
                    type: 'POST',
                    data: { _token: csrfToken, reason },
                    success: function(res) {
                        Swal.close();
                        if (typeof toastSuccess === 'function') toastSuccess(res.message);
                        $('#rejectPaymentModal').modal('hide');
                        $('#trxModal').modal('hide');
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

                const urlOpenId = new URLSearchParams(window.location.search).get('open');
                if (urlOpenId && /^\d+$/.test(urlOpenId)) {
                    setTimeout(() => openIssuePopup(Number(urlOpenId)), 350);
                }

                $('#btnVerifyPayment').on('click', verifyPayment);
                $('#btnRejectPayment').on('click', rejectPayment);
                $('#btnConfirmRejectPayment').on('click', submitRejectPayment);

                let searchTimer;
                $('#filterSearch').on('keyup', function() {
                    clearTimeout(searchTimer);
                    searchTimer = setTimeout(() => reloadTable(), 400);
                });

                $('#filterKind, #filterStatus, #filterAccountType, #filterPaymentGroup, #filterFrom, #filterTo').on('change', () => reloadTable());

                $('#btnResetFilter').on('click', function() {
                    $('#filterSearch, #filterFrom, #filterTo').val('');
                    $('#filterKind, #filterStatus, #filterAccountType, #filterPaymentGroup').val('');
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
