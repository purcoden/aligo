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
                        { data: 'reference', className: 'service-code text-pink-brand', render: (d, t, row) => `${esc(d)}<div class="mt-1">${accountTypePill(row.account_type)}</div>` },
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
                if (!canRefresh || row.is_final) {
                    return null;
                }

                return row.trx_id
                    ? {
                        handler: `refreshStatus(${row.id})`,
                        icon:    'fa-rotate',
                        label:   'Status',
                        title:   'Tarik Status',
                        iconTone:'text-success',
                        btnClass:'btn-ios-pink-shadow',
                    }
                    : {
                        handler: `retryOrder(${row.id})`,
                        icon:    'fa-paper-plane',
                        label:   'Kirim Ulang',
                        title:   'Kirim Ulang ke Provider',
                        iconTone:'text-warning',
                        btnClass:'btn-ios-warning',
                    };
            }

            function actionsHtml(row) {
                const act = primaryAction(row);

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
                    const actionBtn = act
                        ? `<button type="button" class="btn ${act.btnClass}" onclick="${act.handler}">
                               <i class="fa-solid ${act.icon} me-1"></i> ${act.label}
                           </button>`
                        : '';

                    container.append(`
                        <div class="col-12">
                            <div class="card mobile-task-card">
                                <div class="card-body p-3">
                                    <div class="d-flex align-items-center justify-content-between mb-2 pb-2 border-bottom">
                                        <span class="service-code text-pink-brand">${esc(r.reference)}</span>
                                        ${statusPill(r.status)}
                                    </div>
                                    <div class="mtc-row"><span class="mtc-key">Waktu</span><span class="mtc-val">${esc(r.created_at)}</span></div>
                                    <div class="mtc-row"><span class="mtc-key">Jenis Akun</span><span class="mtc-val">${accountTypePill(r.account_type)}</span></div>
                                    <div class="mtc-row"><span class="mtc-key">Layanan</span><span class="mtc-val">${esc(r.service_name)}</span></div>
                                    <div class="mtc-row"><span class="mtc-key">Tujuan</span><span class="mtc-val">${esc(r.target)}</span></div>
                                    <div class="mtc-row"><span class="mtc-key">Harga Jual</span><span class="mtc-val text-pink-brand">${rupiah(r.sell_price)}</span></div>
                                    <div class="mtc-actions">
                                        <button type="button" class="btn btn-ios-secondary" onclick="openDetail(${r.id})">
                                            <i class="fa-solid fa-eye me-1"></i> Detail
                                        </button>
                                        ${actionBtn}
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
                const rfStatus = t.refund_status || 'none';
                const hasRefundRecord = Boolean(rf) || rfStatus !== 'none';
                $('#trxRefundSection').toggleClass('d-none', !hasRefundRecord);
                if (hasRefundRecord) {
                    const statusLabelMap = {
                        pending: 'Belum Diproses',
                        processing: 'Sedang Diproses',
                        refunded: 'Dana Dikembalikan (Berhasil)',
                        failed: 'Refund Gagal',
                    };
                    $('#trxRefundStatusBadge').text(statusLabelMap[rfStatus] || 'Dana Dikembalikan');
                    $('#trxRefundAmount').text(rupiah((rf && rf.amount) || t.refund_amount || 0));
                    $('#trxRefundMethod').text(`Manual · ${(rf && rf.method) || t.refund_method || '-'}`);
                    $('#trxRefundedAt').text((rf && rf.refunded_at) || '-');
                    $('#trxRefundReference').text((rf && rf.reference) || '-');
                    $('#trxRefundActor').text((rf && rf.actor) || '-');
                    $('#trxRefundReason').text((rf && rf.reason) || '-');
                }

                const canManualRefund = canRefresh
                    && ['paid', 'manual'].includes(t.payment_status)
                    && rfStatus !== 'refunded';
                $('#trxManualRefundFormWrap').toggleClass('d-none', !canManualRefund);
                if (canManualRefund) {
                    $('#manualRefundStatus').val(['pending', 'processing', 'failed'].includes(rfStatus) ? rfStatus : 'pending');
                    $('#manualRefundAmount').val(t.payment_amount || t.sell_price || '');
                    $('#manualRefundMethod').val((rf && rf.method) || '');
                    $('#manualRefundReference').val((rf && rf.reference) || '');
                    $('#manualRefundReason').val((rf && rf.reason) || '');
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

            // Perbarui status refund manual via WhatsApp dari modal detail transaksi admin (tanpa transfer/WA otomatis).
            function submitManualRefund() {
                if (!currentTrxId) return;
                const status = ($('#manualRefundStatus').val() || 'pending').trim();
                const payload = {
                    _token: csrfToken,
                    status: status,
                    amount: parseInt($('#manualRefundAmount').val(), 10) || 0,
                    method: ($('#manualRefundMethod').val() || '').trim(),
                    reference: ($('#manualRefundReference').val() || '').trim(),
                    reason: ($('#manualRefundReason').val() || '').trim(),
                };
                if (!payload.reason || (status === 'refunded' && (!payload.amount || !payload.method))) {
                    Swal.fire({ icon: 'warning', title: 'Data Belum Lengkap', text: status === 'refunded' ? 'Untuk status Berhasil, nominal, metode refund, dan alasan wajib diisi.' : 'Alasan / catatan status refund wajib diisi.' });
                    return;
                }
                showLoadingIos('Menyimpan status refund manual...');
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
