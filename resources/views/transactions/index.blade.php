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
                <span class="text-muted small">Pesanan pelanggan, status pembayaran, dan pengiriman ke provider (Digiflazz)</span>
            </div>
            <div class="d-flex flex-column flex-sm-row gap-2 mt-3 mt-md-0 btn-group-wrapper">
                <button type="button" class="btn btn-ios-pink-shadow shadow-sm px-3" style="border-radius:10px;"
                    onclick="reloadTable(true)">
                    <i class="fa-solid fa-rotate me-2"></i> Muat Ulang
                </button>
            </div>
        </div>

        @if (isset($transactionIssues) && ($transactionIssues['total'] ?? 0) > 0)
            <div class="card border-0 shadow-sm mb-4" id="transactionIssuesPanel" style="border-radius:12px; overflow:hidden; border-left:4px solid #dc3545 !important;">
                <div class="card-body p-3 p-md-4">
                    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
                        <div class="fw-bold text-dark">
                            <i class="fa-solid fa-triangle-exclamation text-danger me-2"></i>
                            Kendala Transaksi ({{ $transactionIssues['total'] }})
                        </div>
                        <span class="small text-muted">
                            Fokus 3 kategori: Margin &lt; Rp50 · Antrean Saldo Digiflazz Otomatis · Kendala Seller/Provider
                        </span>
                    </div>

                    <div class="d-flex flex-column gap-3">
                        {{-- 1. Margin di bawah Rp50 --}}
                        @if (!empty($transactionIssues['price_hold']))
                            <div class="p-3 rounded-3" style="background:#fff5f5; border:1px solid #f5c2c7;">
                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                    <div class="fw-bold text-danger small">
                                        <i class="fa-solid fa-shield-halved me-1"></i>
                                        Margin &lt; Rp50 — Membutuhkan Keputusan Admin ({{ count($transactionIssues['price_hold']) }})
                                    </div>
                                    <span class="text-muted" style="font-size:11.5px;">Ditahan &amp; tidak dikirim otomatis sampai keputusan harga aman.</span>
                                </div>
                                <div class="d-flex flex-column gap-2">
                                    @foreach ($transactionIssues['price_hold'] as $item)
                                        <div class="bg-white rounded-2 border p-2 px-3 d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2">
                                            <div class="min-w-0">
                                                <div class="d-flex flex-wrap align-items-center gap-2">
                                                    <span class="fw-bold service-code text-danger">{{ $item['reference'] }}</span>
                                                    <span class="fw-semibold text-dark small">{{ $item['service_name'] }}</span>
                                                    <span class="fw-bold small text-dark">Rp{{ number_format($item['sell_price'], 0, ',', '.') }}</span>
                                                    <span class="badge bg-danger-subtle text-danger-emphasis border border-danger-subtle" style="font-size:11px;">{{ $item['handling_status'] }}</span>
                                                </div>
                                                <div class="small text-muted mt-1">
                                                    <span>{{ $item['issue_at'] }}</span> · <span>{{ $item['reason'] }}</span>
                                                </div>
                                            </div>
                                            <button type="button" class="btn btn-sm btn-danger flex-shrink-0" style="border-radius:8px;"
                                                    onclick="openDetail({{ $item['id'] }})">
                                                <i class="fa-solid fa-shield-halved me-1"></i> {{ $item['action_label'] }}
                                            </button>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif

                        {{-- 2. Saldo Digiflazz tidak mencukupi --}}
                        @if (!empty($transactionIssues['waiting_balance']))
                            <div class="p-3 rounded-3" style="background:#fffbeb; border:1px solid #fde68a;">
                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                    <div class="fw-bold text-warning-emphasis small">
                                        <i class="fa-solid fa-hourglass-half me-1"></i>
                                        Saldo Digiflazz Tidak Mencukupi — Antrean Otomatis ({{ count($transactionIssues['waiting_balance']) }})
                                    </div>
                                    <span class="text-muted" style="font-size:11.5px;">
                                        @if ($transactionIssues['auto_recovery_enabled'])
                                            Lanjut otomatis tiap {{ $transactionIssues['interval_minutes'] }} menit setelah deposit mencukupi (tanpa retry manual).
                                        @else
                                            Auto-recovery sedang nonaktif.
                                        @endif
                                    </span>
                                </div>
                                <div class="d-flex flex-column gap-2">
                                    @foreach ($transactionIssues['waiting_balance'] as $item)
                                        <div class="bg-white rounded-2 border p-2 px-3 d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2">
                                            <div class="min-w-0">
                                                <div class="d-flex flex-wrap align-items-center gap-2">
                                                    <span class="fw-bold service-code text-dark">{{ $item['reference'] }}</span>
                                                    <span class="fw-semibold text-dark small">{{ $item['service_name'] }}</span>
                                                    <span class="fw-bold small text-dark">Rp{{ number_format($item['sell_price'], 0, ',', '.') }}</span>
                                                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle" style="font-size:11px;">{{ $item['handling_status'] }}</span>
                                                </div>
                                                <div class="small text-muted mt-1">
                                                    <span>{{ $item['issue_at'] }}</span> · <span>{{ $item['reason'] }}</span>
                                                </div>
                                            </div>
                                            <button type="button" class="btn btn-sm btn-outline-secondary flex-shrink-0" style="border-radius:8px;"
                                                    onclick="openDetail({{ $item['id'] }})">
                                                <i class="fa-solid fa-eye me-1"></i> {{ $item['action_label'] }}
                                            </button>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif

                        {{-- 3. Kegagalan dari seller/provider --}}
                        @if (!empty($transactionIssues['provider_failure']))
                            <div class="p-3 rounded-3" style="background:#f8fafc; border:1px solid #cbd5e1;">
                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                    <div class="fw-bold text-dark small">
                                        <i class="fa-solid fa-circle-exclamation text-secondary me-1"></i>
                                        Kegagalan Seller / Provider ({{ count($transactionIssues['provider_failure']) }})
                                    </div>
                                    <span class="text-muted" style="font-size:11.5px;">Tindakan pemulihan aman sesuai status &amp; RC provider.</span>
                                </div>
                                <div class="d-flex flex-column gap-2">
                                    @foreach ($transactionIssues['provider_failure'] as $item)
                                        <div class="bg-white rounded-2 border p-2 px-3 d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2">
                                            <div class="min-w-0">
                                                <div class="d-flex flex-wrap align-items-center gap-2">
                                                    <span class="fw-bold service-code text-dark">{{ $item['reference'] }}</span>
                                                    <span class="fw-semibold text-dark small">{{ $item['service_name'] }}</span>
                                                    <span class="fw-bold small text-dark">Rp{{ number_format($item['sell_price'], 0, ',', '.') }}</span>
                                                    <span class="badge bg-secondary-subtle text-dark border" style="font-size:11px;">{{ $item['handling_status'] }}</span>
                                                </div>
                                                <div class="small text-muted mt-1">
                                                    <span>{{ $item['issue_at'] }}</span> · <span>{{ $item['reason'] }}</span>
                                                </div>
                                            </div>
                                            @if ($item['action_type'] === 'check_status')
                                                <button type="button" class="btn btn-sm btn-outline-primary flex-shrink-0" style="border-radius:8px;"
                                                        onclick="refreshStatus({{ $item['id'] }})">
                                                    <i class="fa-solid fa-rotate me-1"></i> {{ $item['action_label'] }}
                                                </button>
                                            @elseif ($item['action_type'] === 'retry_failed')
                                                <button type="button" class="btn btn-sm btn-warning fw-semibold flex-shrink-0" style="border-radius:8px;"
                                                        onclick="openDetail({{ $item['id'] }})">
                                                    <i class="fa-solid fa-paper-plane me-1"></i> {{ $item['action_label'] }}
                                                </button>
                                            @else
                                                <button type="button" class="btn btn-sm btn-outline-dark flex-shrink-0" style="border-radius:8px;"
                                                        onclick="openDetail({{ $item['id'] }})">
                                                    <i class="fa-solid fa-eye me-1"></i> {{ $item['action_label'] }}
                                                </button>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        @endif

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
                            if (row.awaiting_price_decision) {
                                extra += ` <span class="stage-pill failed">Margin &lt; Rp50</span>`;
                            } else if (row.awaiting_balance) {
                                extra += ` <span class="stage-pill waiting">Antrean Saldo</span>`;
                            } else if (row.dispatch_state === 'ambiguous' || row.recovery_status === 'needs_admin_review') {
                                extra += ` <span class="stage-pill failed">Perlu Pemeriksaan</span>`;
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

            /**
             * Aksi utama untuk satu baris, dipakai BERSAMA oleh tabel desktop
             * dan kartu mobile.
             *
             * Sebelumnya percabangannya hanya ada di actionsHtml(), sementara
             * renderMobileCards() menulis tombolnya sendiri dan selalu
             * memanggil refreshStatus(). Akibatnya di layar kecil transaksi
             * yang belum punya trx_id — justru yang paling butuh campur tangan
             * admin — tidak punya tombol "Kirim Ulang" sama sekali, dan tombol
             * "Status" yang muncul selalu dibalas "Transaksi belum punya ID
             * dari provider". Satu sumber di sini supaya keduanya tidak bisa
             * berbeda lagi.
             *
             * - trx_id KOSONG -> pesanan belum pernah sampai ke provider
             *   (paling sering: saldo VIP Reseller habis saat pembayaran
             *   lunas). Aksinya kirim ulang (POST .../retry).
             * - trx_id TERISI -> pesanan sudah ada di provider, tinggal
             *   ditanya statusnya (POST .../refresh).
             */
            function primaryAction(row) {
                if (!canRefresh) {
                    return null;
                }

                if (row.awaiting_price_decision) {
                    return {
                        handler: `openDetail(${row.id})`,
                        opensDetail: true,
                        icon:    'fa-shield-halved',
                        label:   'Putuskan Harga',
                        title:   'Keputusan Kenaikan Harga Seller',
                        iconTone:'text-danger',
                        btnClass:'btn-ios-danger',
                    };
                }

                // Transaksi tertahan saldo internal dilanjutkan otomatis oleh scheduler (tanpa retry manual).
                if (row.awaiting_balance) {
                    return null;
                }

                // Transaksi ambigu: hanya cek status dengan ref_id yang sama.
                if (row.dispatch_state === 'ambiguous') {
                    return {
                        handler: `refreshStatus(${row.id})`,
                        opensDetail: false,
                        icon:    'fa-rotate',
                        label:   'Cek Status',
                        title:   'Cek Status Provider (Ref Sama)',
                        iconTone:'text-primary',
                        btnClass:'btn-ios-secondary',
                    };
                }

                if (row.can_retry_failed) {
                    return {
                        handler: `openDetail(${row.id})`,
                        opensDetail: true,
                        icon:    'fa-paper-plane',
                        label:   'Kirim Ulang',
                        title:   'Kirim Ulang Transaksi Gagal',
                        iconTone:'text-warning',
                        btnClass:'btn-ios-warning',
                    };
                }

                if (row.is_final) {
                    return null;
                }

                return row.trx_id
                    ? {
                        handler: `refreshStatus(${row.id})`,
                        opensDetail: false,
                        icon:    'fa-rotate',
                        label:   'Status',
                        title:   'Tarik Status',
                        iconTone:'text-success',
                        btnClass:'btn-ios-pink-shadow',
                    }
                    : null;
            }

            function actionsHtml(row) {
                const act = primaryAction(row);

                // Hindari tombol duplikat: jika aksi utama juga membuka modal detail (Putuskan Harga / Kirim Ulang),
                // tampilkan 1 tombol spesifik saja tanpa tombol Detail ganda di sebelahnya.
                if (act && act.opensDetail) {
                    return `<button type="button" class="icon-action ${act.iconTone}" title="${act.title}"
                        onclick="${act.handler}"><i class="fa-solid ${act.icon}"></i></button>`;
                }

                const action = act
                    ? `<button type="button" class="icon-action ${act.iconTone}" title="${act.title}"
                        onclick="${act.handler}"><i class="fa-solid ${act.icon}"></i></button>`
                    : '';

                return `<button type="button" class="icon-action text-primary" title="Detail"
                            onclick="openDetail(${row.id})"><i class="fa-solid fa-eye"></i></button>${action}`;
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
                    const act = primaryAction(r);
                    let mobileActions = '';
                    if (act && act.opensDetail) {
                        mobileActions = `<button type="button" class="btn ${act.btnClass}" onclick="${act.handler}">
                               <i class="fa-solid ${act.icon} me-1"></i> ${act.label}
                           </button>`;
                    } else {
                        const actionBtn = act
                            ? `<button type="button" class="btn ${act.btnClass}" onclick="${act.handler}">
                                   <i class="fa-solid ${act.icon} me-1"></i> ${act.label}
                               </button>`
                            : '';
                        mobileActions = `<button type="button" class="btn btn-ios-secondary" onclick="openDetail(${r.id})">
                                <i class="fa-solid fa-eye me-1"></i> Detail
                            </button>${actionBtn}`;
                    }

                    const issueBadge = r.awaiting_price_decision
                        ? '<span class="stage-pill failed">Margin &lt; Rp50</span>'
                        : (r.awaiting_balance
                            ? '<span class="stage-pill waiting">Antrean Saldo</span>'
                            : ((r.dispatch_state === 'ambiguous' || r.recovery_status === 'needs_admin_review')
                                ? '<span class="stage-pill failed">Perlu Pemeriksaan</span>'
                                : ''));

                    container.append(`
                        <div class="col-12">
                            <div class="card mobile-task-card">
                                <div class="card-body p-3">
                                    <div class="d-flex align-items-center justify-content-between gap-2 mb-2 pb-2 border-bottom">
                                        <span class="service-code text-pink-brand text-truncate">${esc(r.reference)}</span>
                                        <div class="d-flex align-items-center gap-1 flex-shrink-0">${issueBadge}${statusPill(r.status)}</div>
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

                // ---- Pengiriman Provider, Kirim Ulang & Riwayat Percobaan ----
                currentTrxDetail = t;
                renderPriceDecisionSection(t);
                renderBalanceQueueSection(t);
                renderProviderRetrySection(t);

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

            function renderPriceDecisionSection(t) {
                const pd = t.price_decision || null;
                const $wrap = $('#trxPriceDecisionWrap');

                if (!pd || !pd.state) {
                    $wrap.addClass('d-none');
                    return;
                }

                $wrap.removeClass('d-none');

                const stateBadge = pd.is_pending
                    ? '<span class="stage-pill failed">Menunggu Keputusan Admin</span>'
                    : (pd.state === 'approved'
                        ? '<span class="stage-pill available">Disetujui (LANJUTKAN)</span>'
                        : '<span class="stage-pill empty">Dibatalkan (JANGAN LANJUTKAN)</span>');
                $('#pdStateBadge').html(stateBadge);

                const sellerPart = pd.seller_name ? `${pd.seller_name} · ` : '';
                $('#pdSellerSku').text(`${sellerPart}${t.service_code || '-'}`);
                $('#pdSellPrice').text(rupiah(pd.sell_price ?? t.sell_price));
                $('#pdOriginalCost').text(rupiah(pd.original_cost_price ?? t.cost_price));
                $('#pdActualCost').text(rupiah(pd.approved_actual_cost ?? pd.actual_cost_price ?? t.cost_price));
                $('#pdGatewayFee').text(rupiah(pd.gateway_fee ?? 0));
                $('#pdOtherCosts').text(rupiah(pd.other_variable_costs ?? 0));
                $('#pdNetRevenue').text(rupiah(pd.net_revenue ?? t.sell_price));

                const netProfit = Number(pd.estimated_net_profit ?? pd.net_profit ?? 0);
                const profitClass = netProfit <= 0 ? 'text-danger' : 'text-warning';
                $('#pdNetProfit')
                    .removeClass('text-danger text-warning text-success')
                    .addClass(profitClass)
                    .text(netProfit < 0 ? `RUGI ${rupiahSigned(netProfit)}` : rupiahSigned(netProfit));

                const isPending = !!pd.is_pending && canRefresh;
                const isLoss = netProfit < 0;

                $('#pdLossAlert').toggleClass('d-none', !isLoss);
                if (isLoss) {
                    $('#pdLossAmount').text(rupiah(Math.abs(netProfit)));
                }

                $('#pdEstimatedNotice').toggleClass('d-none', !(isPending && pd.actual_cost_estimated));
                $('#pdOverrideActualCost').val('');

                $('#pdActionControls').toggleClass('d-none', !isPending);
                $('#pdConfirmLossWrap').toggleClass('d-none', !(isPending && isLoss));
                $('#pdConfirmLossCheckbox').prop('checked', false);
                $('#pdAdminNote').val('');
                $('#btnPriceContinue, #btnPriceCancel').prop('disabled', false);

                if (!isPending && pd.decided_by_name) {
                    const noteText = pd.admin_reason || pd.admin_note || '-';
                    $('#pdAuditTrail')
                        .removeClass('d-none')
                        .html(`
                            <div><strong>Keputusan:</strong> ${esc(pd.decision === 'continue' ? 'LANJUTKAN' : 'JANGAN LANJUTKAN')}</div>
                            <div><strong>Admin:</strong> ${esc(pd.decided_by_name)} · <strong>Waktu:</strong> ${esc(pd.decided_at || '-')}</div>
                            <div><strong>Estimasi Profit/Rugi:</strong> ${esc(rupiahSigned(netProfit))}</div>
                            <div><strong>Catatan/Alasan:</strong> ${esc(noteText)}</div>
                        `);
                } else {
                    $('#pdAuditTrail').addClass('d-none').empty();
                }
            }

            function submitPriceDecision(action) {
                if (!currentTrxDetail || !currentTrxId || isSubmittingPriceDecision) return;
                const t = currentTrxDetail;
                const pd = t.price_decision || {};
                const netProfit = Number(pd.net_profit ?? 0);
                const isLoss = netProfit < 0;
                const note = ($('#pdAdminNote').val() || '').trim();
                const overrideCost = parseInt($('#pdOverrideActualCost').val(), 10) || null;
                const confirmLoss = $('#pdConfirmLossCheckbox').is(':checked');

                if (action === 'cancel') {
                    // JANGAN LANJUTKAN adalah tindakan pure no-op tanpa efek sistem apa pun.
                    $('#trxModal').modal('hide');
                    if (typeof toastSuccess === 'function') {
                        toastSuccess(`Tidak ada perubahan dilakukan. Transaksi ${t.reference} tetap menunggu keputusan admin.`);
                    }
                    return;
                }

                if (action === 'continue' && isLoss && !confirmLoss) {
                    Swal.fire({
                        ...iosConfig,
                        icon: 'warning',
                        title: 'Konfirmasi Kerugian Wajib',
                        text: `Transaksi ini berpotensi rugi ${rupiah(Math.abs(netProfit))}. Centang konfirmasi kerugian terlebih dahulu sebelum menekan LANJUTKAN.`,
                    });
                    return;
                }

                const title = isLoss ? 'PERINGATAN RUGI — Konfirmasi LANJUTKAN?' : 'Konfirmasi LANJUTKAN Transaksi?';
                const html = `<div class="text-start small">
                            <div class="mb-1">Order: <strong>${esc(t.reference)}</strong> (${esc(t.buyer || 'Tamu')})</div>
                            <div class="mb-1">Produk: <strong>${esc(t.service_name)}</strong> (${esc(t.service_code)})</div>
                            <div class="mb-1">Modal Aktual: <strong>${rupiah(overrideCost || pd.actual_cost_price || t.cost_price)}</strong></div>
                            <div class="mb-1">Estimasi Profit Bersih: <strong class="${netProfit <= 0 ? 'text-danger' : 'text-warning'}">${rupiahSigned(netProfit)}</strong></div>
                            <div class="text-muted mt-2">Sistem akan memeriksa saldo Digiflazz lalu melanjutkan pengiriman ke seller/SKU yang sama tanpa menagih biaya tambahan ke pelanggan.</div>
                       </div>`;

                Swal.fire({
                    ...iosConfig,
                    icon: !isLoss ? 'question' : 'warning',
                    title,
                    html,
                    showCancelButton: true,
                    confirmButtonText: 'Ya, LANJUTKAN',
                    cancelButtonText: 'Batal',
                    reverseButtons: true,
                }).then((choice) => {
                    if (!choice.isConfirmed || isSubmittingPriceDecision) return;

                    isSubmittingPriceDecision = true;
                    $('#btnPriceContinue, #btnPriceCancel').prop('disabled', true);
                    showLoadingIos('Memverifikasi saldo & melanjutkan fulfillment...');

                    $.ajax({
                        url: `${routes.base}/${t.id}/price-decision`,
                        type: 'POST',
                        data: {
                            _token: csrfToken,
                            action: 'continue',
                            confirm_loss: confirmLoss ? 1 : 0,
                            note,
                            actual_cost_price: overrideCost || '',
                        },
                        timeout: 120000,
                        success: function(res) {
                            Swal.close();
                            Swal.fire({
                                ...iosConfig,
                                icon: res.awaiting_price_decision ? 'warning' : 'success',
                                title: 'Keputusan LANJUTKAN Diproses',
                                text: res.message || 'Keputusan berhasil disimpan.',
                            });
                            reloadTable(true);
                            openDetail(t.id);
                        },
                        error: function(xhr) {
                            Swal.close();
                            swalError(xhr);
                            reloadTable(true);
                            openDetail(t.id);
                        },
                        complete: function() {
                            isSubmittingPriceDecision = false;
                            $('#btnPriceContinue, #btnPriceCancel').prop('disabled', false);
                        },
                    });
                });
            }

            function providerOutcomePill(fulfillmentStatus) {
                const map = {
                    success:    { tone: 'available',  label: 'Success (Berhasil)' },
                    processing: { tone: 'processing', label: 'Processing (Diproses)' },
                    pending:    { tone: 'waiting',    label: 'Pending (Menunggu)' },
                    waiting:    { tone: 'waiting',    label: 'Pending (Antri)' },
                    error:      { tone: 'failed',     label: 'Failed (Gagal)' },
                    unpaid:     { tone: 'empty',      label: 'Belum Dikirim' },
                    canceled:   { tone: 'empty',      label: 'Batal' },
                };
                const item = map[fulfillmentStatus] || { tone: 'empty', label: fulfillmentStatus || '-' };
                return `<span class="stage-pill ${item.tone}">${esc(item.label)}</span>`;
            }

            function renderBalanceQueueSection(t) {
                const rec = t.recovery || {};
                const show = (!!t.awaiting_balance || !!rec.status) && !t.awaiting_price_decision;
                $('#trxBalanceQueueWrap').toggleClass('d-none', !show);
                if (!show) return;

                const statusLabel = rec.status_label || (t.awaiting_balance ? 'Menunggu Saldo' : '-');
                const pillTone = {
                    waiting_supplier_balance: 'waiting',
                    recovering: 'processing',
                    recovered: 'available',
                    needs_admin_review: 'failed',
                }[rec.status] || 'waiting';

                $('#bqStatusBadge').html(`<span class="stage-pill ${pillTone}">${esc(statusLabel)}</span>`);
                $('#bqFailedAt').text(rec.failed_at || t.last_status_at || '-');
                $('#bqAttempts').text(`${Number(rec.attempts || 0)} / ${Number(rec.max_attempts || 5)}`);
                $('#bqReason').text(rec.last_error || t.dispatch_detail || 'Saldo Digiflazz belum mencukupi.');

                if (rec.status === 'recovered') {
                    $('#bqAutoHint').text(`Berhasil dipulihkan otomatis${rec.recovered_at ? ' pada ' + rec.recovered_at : ''}.`);
                } else if (rec.status === 'needs_admin_review') {
                    $('#bqAutoHint').text('Recovery otomatis dihentikan demi keamanan. Periksa status provider sebelum mengambil tindakan.');
                } else {
                    const interval = Number(rec.interval_minutes || 2);
                    $('#bqAutoHint').text(
                        rec.auto_recovery_enabled
                            ? `Setelah deposit Digiflazz mencukupi, scheduler otomatis melanjutkan transaksi ini tiap ${interval} menit tanpa retry manual.`
                            : 'Auto-recovery sedang nonaktif.'
                    );
                }
            }

            function renderProviderRetrySection(t) {
                const retry = t.retry || { eligible: false, reason: null, next_ref_id: null, attempts: [] };
                const attempts = Array.isArray(retry.attempts) ? retry.attempts : [];
                const showSection = t.provider === 'digiflazz' || attempts.length > 0 || !!t.provider_ref_id;

                $('#trxProviderRetryWrap').toggleClass('d-none', !showSection);
                if (!showSection) return;

                $('#trxProviderRef').text(t.provider_ref_id || t.trx_id || 'Belum ada');
                $('#trxProviderOutcome').html(providerOutcomePill(t.fulfillment_status));

                const respParts = [];
                if (t.provider_rc) respParts.push(`RC ${t.provider_rc}`);
                if (t.provider_message) respParts.push(t.provider_message);
                const respText = respParts.join(' · ');
                $('#trxProviderApiRespRow').toggleClass('d-none', !respText);
                $('#trxProviderApiResp').text(respText || '-');

                $('#trxProviderSnRow').toggleClass('d-none', !(t.effective_provider_sn || t.provider_sn));
                $('#trxProviderSn').text(t.effective_provider_sn || t.provider_sn || '-');

                renderReplacementSection(t);

                const isAmbiguous = t.dispatch_state === 'ambiguous';
                const showRetryControls = canRefresh && !t.awaiting_price_decision && !t.awaiting_balance && (
                    isAmbiguous
                    || t.fulfillment_status === 'error'
                    || t.fulfillment_status === 'processing'
                    || t.fulfillment_status === 'pending'
                    || t.fulfillment_status === 'waiting'
                );
                $('#trxRetryActionRow').toggleClass('d-none', !showRetryControls);

                if (showRetryControls) {
                    const $btn = $('#btnRetryFailedTrx');
                    const $btnCheck = $('#btnCheckAmbiguousTrx');

                    if (isAmbiguous) {
                        $btn.addClass('d-none');
                        $btnCheck.removeClass('d-none');
                        $('#trxRetryHint').text('Status pengiriman sebelumnya ambigu (timeout/jaringan). Gunakan Cek Status agar Digiflazz dicek ulang dengan ref_id yang sama tanpa membuat order baru.');
                    } else {
                        $btnCheck.addClass('d-none');
                        $btn.removeClass('d-none');
                        $btn.prop('disabled', !retry.eligible || isRetryingFailed);
                        $btn.html('<i class="fa-solid fa-paper-plane me-1"></i> Kirim Ulang');

                        if (retry.eligible) {
                            $('#trxRetryHint').html(
                                `Akan mengirim ulang pada order yang sama dengan ref baru <span class="service-code">${esc(retry.next_ref_id || '-')}</span>.`
                            );
                        } else {
                            $('#trxRetryHint').text(retry.reason || 'Tombol Kirim Ulang dinonaktifkan untuk status transaksi ini.');
                        }
                    }
                }

                $('#trxAttemptHistoryWrap').toggleClass('d-none', attempts.length === 0);
                const $list = $('#trxAttemptHistoryList').empty();
                attempts.forEach(function(a) {
                    const rcPart = a.provider_rc ? `RC ${esc(a.provider_rc)}` : '';
                    const msgPart = a.provider_message ? esc(a.provider_message) : '';
                    const respLine = [rcPart, msgPart].filter(Boolean).join(' · ') || '-';
                    const snLine = a.provider_sn ? `<div class="small text-muted mt-1">SN: <span class="service-code">${esc(a.provider_sn)}</span></div>` : '';
                    const actorLine = a.retried_by_name ? `<div class="small text-muted">Oleh: ${esc(a.retried_by_name)}</div>` : '';
                    const currentBadge = a.is_current ? '<span class="badge bg-light text-dark border ms-1">Terbaru</span>' : '';

                    $list.append(`
                        <div class="ios-item" style="font-size:12.5px;">
                            <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
                                <span class="fw-semibold service-code">#${esc(a.attempt)} · ${esc(a.provider_ref_id || '-')}${currentBadge}</span>
                                ${providerOutcomePill(a.status)}
                            </div>
                            <div class="small text-muted">Waktu: ${esc(a.at || '-')}</div>
                            <div class="small text-break">Respons: ${respLine}</div>
                            ${snLine}
                            ${actorLine}
                        </div>
                    `);
                });
            }

            function renderReplacementSection(t) {
                const $wrap = $('#trxReplacementWrap');
                const $body = $('#trxReplacementBody').empty();

                if (t.has_completed_replacement && t.replacement_order) {
                    const r = t.replacement_order;
                    const opCost = Number(r.owner_operational_cost_idr || 0);
                    $('#trxReplacementTitle').text('Fulfillment Replacement (Selesai — Internal ALIGO)');
                    $body.html(`
                        <div class="ios-row"><span class="label">Order Pengganti</span><span class="value service-code">#${esc(r.id)} · ${esc(r.reference || '-')}</span></div>
                        <div class="ios-row"><span class="label">Seller Pengganti</span><span class="value">${esc(r.seller_name || '-')}</span></div>
                        <div class="ios-row"><span class="label">Ref. Digiflazz</span><span class="value service-code">${esc(r.provider_ref_id || '-')}</span></div>
                        <div class="ios-row"><span class="label">Status / RC</span><span class="value"><span class="stage-pill available">Berhasil (RC ${esc(r.provider_rc || '00')})</span></span></div>
                        <div class="ios-row"><span class="label">SN Pengiriman</span><span class="value service-code text-break">${esc(r.provider_sn || '-')}</span></div>
                        <div class="ios-row"><span class="label">Modal Replacement</span><span class="value">${rupiah(r.replacement_cost || 0)}</span></div>
                        <div class="ios-row"><span class="label">Biaya Operasional Internal</span><span class="value text-muted">${rupiah(opCost)} <small>(ditanggung ALIGO, bukan pelanggan)</small></span></div>
                    `);
                    $wrap.removeClass('d-none');
                    return;
                }

                if (t.is_owner_replacement && t.owner_replacement) {
                    const o = t.owner_replacement;
                    $('#trxReplacementTitle').text('Fulfillment Pengganti Internal (Owner Replacement)');
                    $body.html(`
                        <div class="ios-row"><span class="label">Order Pelanggan Asal</span><span class="value service-code">#${esc(o.replaces_order_id)} · ${esc(o.replaces_order_reference || '-')}</span></div>
                        <div class="ios-row"><span class="label">Seller Pengganti</span><span class="value">${esc(o.seller_name || '-')}</span></div>
                        <div class="ios-row"><span class="label">Modal Replacement</span><span class="value">${rupiah(o.replacement_modal_idr || 0)}</span></div>
                        <div class="ios-row"><span class="label">Biaya Operasional Internal</span><span class="value text-muted">${rupiah(o.owner_net_subsidy_vs_sell || 0)} <small>(selisih ditanggung owner)</small></span></div>
                        <div class="ios-row"><span class="label">Otorisasi</span><span class="value">${esc(o.authorized_by || '-')}</span></div>
                    `);
                    $wrap.removeClass('d-none');
                    return;
                }

                $wrap.addClass('d-none');
            }

            function retryFailedFromDetail() {
                if (!currentTrxDetail || !currentTrxId || isRetryingFailed) return;
                const t = currentTrxDetail;
                const retry = t.retry || {};
                if (!retry.eligible) {
                    Swal.fire({
                        ...iosConfig,
                        icon: 'warning',
                        title: 'Tidak Dapat Dikirim Ulang',
                        text: retry.reason || 'Transaksi ini tidak memenuhi syarat untuk dikirim ulang.'
                    });
                    return;
                }

                const targetDisplay = t.zone ? `${t.target} (${t.zone})` : (t.target || '-');

                Swal.fire({
                    ...iosConfig,
                    icon: 'warning',
                    title: 'Konfirmasi Kirim Ulang',
                    html: `
                        <div class="text-start small" style="background:#f8f9fa; border:1px solid #e9ecef; border-radius:10px; padding:12px;">
                            <div class="mb-1"><span class="text-muted">Referensi Order:</span> <strong class="service-code">${esc(t.reference)}</strong></div>
                            <div class="mb-1"><span class="text-muted">Produk:</span> <strong>${esc(t.service_name)}</strong> (${esc(t.service_code)})</div>
                            <div class="mb-1"><span class="text-muted">Nomor Tujuan:</span> <strong>${esc(targetDisplay)}</strong></div>
                            <div class="mb-1"><span class="text-muted">Nominal:</span> <strong class="text-pink-brand">${rupiah(t.sell_price)}</strong></div>
                            <div><span class="text-muted">Ref Provider Baru:</span> <strong class="service-code">${esc(retry.next_ref_id || '-')}</strong></div>
                        </div>
                        <div class="small text-muted mt-2">Sistem akan memeriksa status transaksi sebelumnya di Digiflazz terlebih dahulu sebelum mengirim ulang pada order yang sama.</div>
                    `,
                    showCancelButton: true,
                    confirmButtonText: 'Ya, Kirim Ulang',
                    cancelButtonText: 'Batal',
                    reverseButtons: true,
                }).then((choice) => {
                    if (!choice.isConfirmed || isRetryingFailed) return;

                    isRetryingFailed = true;
                    const $btn = $('#btnRetryFailedTrx');
                    $btn.prop('disabled', true).html('<i class="fa-solid fa-circle-notch fa-spin me-1"></i> Memproses...');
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
                                : (res.status === 'processing' ? 'Sedang Diproses Provider' : 'Kirim Ulang Gagal');
                            Swal.fire({
                                ...iosConfig,
                                icon,
                                title,
                                text: res.message || 'Kirim ulang diproses.',
                            });
                            reloadTable(true);
                            openDetail(t.id);
                        },
                        error: function(xhr) {
                            Swal.close();
                            swalError(xhr);
                            reloadTable(true);
                            openDetail(t.id);
                        },
                        complete: function() {
                            isRetryingFailed = false;
                        }
                    });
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

            // Untuk baris yang trx_id-nya masih kosong: pesanan sudah lunas
            // tapi belum diterima provider (paling sering saldo VIP Reseller
            // habis saat percobaan pertama). Dikonfirmasi dulu karena aksi ini
            // benar-benar mengirim order ke provider, bukan cuma menarik
            // status seperti refreshStatus().
            function retryOrder(id) {
                confirmAction({
                    title: 'Kirim Ulang ke Provider?',
                    text: 'Pastikan saldo provider (Digiflazz) sudah cukup. Pembayaran pelanggan sudah diverifikasi — ini mencoba lagi mengirim pesanannya dengan ref_id yang sama.',
                    confirmText: 'Ya, Kirim Ulang'
                }, () => {
                    showLoadingIos('Mengirim ulang ke provider...');

                    $.ajax({
                        url: `${routes.base}/${id}/retry`,
                        type: 'POST',
                        data: { _token: csrfToken },
                        timeout: 120000,
                        success: function(res) {
                            Swal.close();
                            if (typeof toastSuccess === 'function') toastSuccess(res.message);
                            reloadTable(true);
                        },
                        error: function(xhr) {
                            Swal.close();

                            // Hasil pengiriman sebelumnya belum pasti (timeout dsb):
                            // TIDAK dikirim ulang. Operator memeriksa dashboard
                            // provider lalu menandai hasilnya.
                            if (xhr.status === 409 && xhr.responseJSON && xhr.responseJSON.needs_resolution) {
                                resolveDispatchDialog(id, xhr.responseJSON.message);
                                return;
                            }

                            swalError(xhr);
                        }
                    });
                });
            }

            // Tandai hasil pengiriman ke provider yang ambigu. Dua pilihan,
            // keduanya dicatat ke log aktivitas (OrderService::resolveDispatch).
            function resolveDispatchDialog(id, message) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Hasil pengiriman belum pasti',
                    text: message,
                    input: 'text',
                    inputPlaceholder: 'ID transaksi provider (isi bila SUDAH diterima)',
                    showDenyButton: true,
                    showCancelButton: true,
                    confirmButtonText: 'Sudah diterima provider',
                    denyButtonText: 'Belum diterima',
                    cancelButtonText: 'Tutup',
                    preConfirm: (value) => {
                        if (!value || !value.trim()) {
                            Swal.showValidationMessage('Isi ID transaksi provider dari dashboard provider (Digiflazz).');
                            return false;
                        }
                        return value.trim();
                    }
                }).then((result) => {
                    if (!result.isConfirmed && !result.isDenied) return;

                    $.ajax({
                        url: `${routes.base}/${id}/resolve-dispatch`,
                        type: 'POST',
                        data: {
                            _token: csrfToken,
                            outcome: result.isConfirmed ? 'received' : 'not_received',
                            trx_id: result.isConfirmed ? result.value : ''
                        },
                        success: function(res) {
                            if (typeof toastSuccess === 'function') toastSuccess(res.message);
                            reloadTable(true);
                        },
                        error: function(xhr) { swalError(xhr); }
                    });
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
                    setTimeout(() => openDetail(Number(urlOpenId)), 350);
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
