@section('title', 'Customer')
<x-app-layout>

    @include('vipayment.partials.table-styles')
    @include('vipayment.partials.modal-styles')

    @php
        $perms = DB::table('role_permissions')
            ->join('modules', 'role_permissions.module_id', '=', 'modules.id')
            ->where('role_id', auth()->user()->role_id)
            ->where('modules.slug', 'customers')
            ->first();
    @endphp

    <div class="container-fluid">
        <div class="header-box d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4">
            <div>
                <h5 class="mb-0 fw-bold">Customer</h5>
                <span class="text-muted small">Akun pelanggan storefront beserta riwayat transaksinya</span>
            </div>
            <div class="d-flex flex-column flex-sm-row gap-2 mt-3 mt-md-0 btn-group-wrapper">
                @if ($perms->can_create ?? false)
                    <button type="button" class="btn btn-ios-pink-shadow shadow-sm px-3" style="border-radius:10px;"
                        onclick="openCustomerForm()">
                        <i class="fa-solid fa-plus me-2"></i> Tambah Pelanggan
                    </button>
                @endif
                <button type="button" class="btn btn-ios-secondary shadow-sm px-3" style="border-radius:10px;"
                    onclick="reloadTable()">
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
                                        placeholder="Nama, username, email, atau nomor WhatsApp...">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold text-secondary">Jenis</label>
                                <select id="filterStatus" class="form-select ios-input">
                                    <option value="">- Semua -</option>
                                    <option value="registered">Terdaftar</option>
                                    <option value="guest">Tamu</option>
                                    <option value="deleted">Dihapus</option>
                                    <option value="review">Perlu Ditinjau</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold text-secondary">Status Akun</label>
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
                <div class="stats-icon"><i class="fa-solid fa-users"></i></div>
                <div class="d-flex flex-column">
                    <span class="stats-label">Pelanggan Terfilter</span>
                    <span class="stats-value"><span id="totalVisible">0</span> <small>akun</small></span>
                </div>
            </div>
        </div>

        {{-- ================= DESKTOP TABLE ================= --}}
        <div class="card border-0 shadow-sm d-none d-md-block" style="border-radius:12px;">
            <div class="card-body p-0">
                <div class="app-datatable-default overflow-auto p-3">
                    <table id="customerTable" class="display app-data-table default-data-table service-table w-100">
                        <thead>
                            <tr>
                                <th class="text-center" style="width:4%;">No</th>
                                <th data-field="name">Nama</th>
                                <th data-field="username">Username</th>
                                <th data-field="email">Email</th>
                                <th data-field="phone">WhatsApp</th>
                                <th class="text-center">Jenis</th>
                                <th class="text-center">Transaksi</th>
                                <th class="text-end">Total Bayar</th>
                                <th class="text-center">Status</th>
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

    <style>
        .cp-popup { padding: 1.25rem 1rem 1rem !important; max-height: 92vh; display: flex; flex-direction: column; }
        .cp-popup .swal2-html-container { margin: 0 !important; padding: 0 .25rem !important; overflow-y: auto; overflow-x: hidden; text-align: left; flex: 1 1 auto; }
        .cp-wrap { display: flex; flex-direction: column; gap: 14px; font-size: 13px; color: #1c1c1e; text-align: left; }
        .cp-wrap * { box-sizing: border-box; min-width: 0; }
        .cp-head { display: flex; align-items: center; gap: 12px; padding-right: 28px; }
        .cp-avatar { flex: 0 0 48px; width: 48px; height: 48px; border-radius: 14px; background: #fdeaf5; color: #ec008c; font-weight: 800; font-size: 20px; display: flex; align-items: center; justify-content: center; }
        .cp-name { font-size: 17px; font-weight: 700; line-height: 1.3; overflow-wrap: anywhere; }
        .cp-badges { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 4px; }
        .cp-stats { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; }
        .cp-stat { background: #f7f7fa; border: 1px solid #ececf1; border-radius: 12px; padding: 10px 12px; }
        .cp-stat span { display: block; font-size: 11px; color: #8e8e93; font-weight: 600; }
        .cp-stat b { font-size: 16px; font-weight: 800; overflow-wrap: anywhere; }
        .cp-cols { display: grid; grid-template-columns: 1fr 1.3fr; gap: 14px; align-items: start; }
        .cp-card { background: #fff; border: 1px solid #ececf1; border-radius: 14px; padding: 14px; }
        .cp-card h6 { font-size: 13px; font-weight: 700; margin: 0 0 10px; display: flex; flex-wrap: wrap; align-items: center; gap: 6px; }
        .cp-card h6 i { color: #ec008c; }
        .cp-card h6 small { font-weight: 500; color: #8e8e93; }
        .cp-dl { display: grid; grid-template-columns: 82px 1fr; gap: 8px 10px; margin: 0; }
        .cp-dl dt { color: #8e8e93; font-weight: 600; font-size: 12px; }
        .cp-dl dd { margin: 0; overflow-wrap: anywhere; }
        .cp-list { display: flex; flex-direction: column; gap: 8px; }
        .cp-trx-list { max-height: 300px; overflow-y: auto; padding-right: 2px; }
        .cp-item, .cp-trx { background: #f7f7fa; border-radius: 10px; padding: 10px 12px; }
        .cp-item-top { display: flex; justify-content: space-between; align-items: center; gap: 8px; }
        .cp-item-title { font-weight: 700; overflow-wrap: anywhere; }
        .cp-item-sub { color: #636366; font-size: 12px; margin-top: 2px; overflow-wrap: anywhere; }
        .cp-item-meta { font-size: 11.5px; color: #8e8e93; margin-top: 4px; }
        .cp-item-act { margin-top: 8px; }
        .cp-trx { display: grid; grid-template-columns: 1.4fr 1.2fr auto; gap: 10px; align-items: center; }
        .cp-trx-ref { display: block; font-weight: 700; overflow-wrap: anywhere; }
        .cp-trx-date { font-size: 11.5px; color: #8e8e93; }
        .cp-trx-pills { display: flex; flex-wrap: wrap; gap: 4px; }
        .cp-trx-price { font-weight: 700; text-align: right; white-space: nowrap; }
        .cp-empty { color: #8e8e93; text-align: center; padding: 14px 0; }
        @media (max-width: 767.98px) {
            .cp-cols { grid-template-columns: 1fr; }
            .cp-trx { grid-template-columns: 1fr auto; }
            .cp-trx-pills { grid-column: 1 / -1; order: 3; }
        }
        @media (max-width: 480px) {
            .cp-stats { grid-template-columns: 1fr 1fr; }
            .cp-stat-wide { grid-column: 1 / -1; }
            .cp-dl { grid-template-columns: 1fr; gap: 0; }
            .cp-dl dd { margin-bottom: 8px; }
        }
    </style>

    @include('customers.partials.modals')

    @push('js')
        <script>
            const csrfToken = "{{ csrf_token() }}";
            const routes = {
                index: "{{ route('customers.index') }}",
                store: "{{ route('customers.store') }}",
                item: "{{ route('customers.index') }}",
            };

            const canEdit = {{ $perms->can_edit ?? false ? 'true' : 'false' }};
            const canDelete = {{ $perms->can_delete ?? false ? 'true' : 'false' }};

            let customerTable;
            let editingId = null;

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

            function statusPill(active) {
                return active ?
                    '<span class="stage-pill available">Aktif</span>' :
                    '<span class="stage-pill empty">Nonaktif</span>';
            }

            // Jenis identitas dari database: Terdaftar / Tamu (transaksi tanpa akun) / Dihapus (soft delete).
            // "Duplikat" muncul bila email atau nomor yang sama dipakai oleh lebih dari satu identitas.
            const kindLabels = {
                registered: ['available', 'Terdaftar'],
                guest: ['processing', 'Tamu'],
                deleted: ['failed', 'Dihapus'],
            };

            function kindPills(row) {
                const [cls, label] = kindLabels[row.status] || ['empty', '-'];
                const dup = row.needs_review ?
                    ` <span class="stage-pill waiting" title="Dipakai identitas lain: ${esc(row.duplicate_on.join(' & '))}">Perlu Ditinjau</span>` :
                    '';
                return `<span class="stage-pill ${cls}">${label}</span>${dup}`;
            }

            function currentFilters() {
                return {
                    status: $('#filterStatus').val(),
                    q: $('#filterSearch').val(),
                    active: $('#filterActive').val(),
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

            function reloadTable(keepPage = true) {
                customerTable.ajax.reload(null, !keepPage);
            }

            function initTable() {
                customerTable = $('#customerTable').DataTable({
                    serverSide: true,
                    processing: true,
                    deferRender: true,
                    searching: false,
                    dom: 'lrtip',
                    pageLength: 25,
                    lengthMenu: [25, 50, 100],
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
                                text: 'Gagal memuat daftar pelanggan.'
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
                            data: 'name',
                            className: 'col-name fw-semibold',
                            render: (d) => esc(d)
                        },
                        {
                            data: 'username',
                            className: 'service-code text-pink-brand',
                            render: (d) => esc(d)
                        },
                        {
                            data: 'email',
                            render: (d) => esc(d)
                        },
                        {
                            data: 'phone',
                            render: (d) => esc(d)
                        },
                        {
                            data: 'status',
                            className: 'text-center',
                            orderable: false,
                            render: (d, t, row) => kindPills(row)
                        },
                        {
                            data: 'transactions_count',
                            className: 'text-center',
                            orderable: false,
                            render: (d) => d ? `<span class="margin-tag">${d}</span>` :
                                '<span class="text-muted">0</span>'
                        },
                        {
                            data: 'paid_total',
                            className: 'text-end',
                            render: (d) => rupiah(d)
                        },
                        {
                            data: 'is_active',
                            className: 'text-center',
                            orderable: false,
                            render: (d, t, row) => toggleHtml(row)
                        },
                        {
                            data: null,
                            className: 'text-center',
                            orderable: false,
                            render: (d, t, row, m) => actionsHtml(row, m.row)
                        },
                    ],
                    language: {
                        processing: '<i class="fa-solid fa-circle-notch fa-spin text-pink-brand"></i>',
                        emptyTable: 'Belum ada pelanggan.',
                        zeroRecords: 'Pelanggan tidak ditemukan',
                        info: 'Menampilkan _START_-_END_ dari _TOTAL_ pelanggan',
                        infoEmpty: 'Menampilkan 0 pelanggan',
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

            function toggleHtml(row) {
                if (row.status !== 'registered') return '<span class="text-muted">-</span>';
                const disabled = canEdit ? '' : 'disabled';
                return `<div class="form-check form-switch d-flex justify-content-center m-0">
                            <input class="form-check-input" type="checkbox" ${row.is_active ? 'checked' : ''} ${disabled}
                                onchange="toggleActive(${row.id}, this)">
                        </div>`;
            }

            function rupiah(v) {
                return 'Rp ' + Number(v || 0).toLocaleString('id-ID');
            }

            let profileCandidates = [];

            function rowDetail(i) {
                const r = customerTable.rows({page: 'current'}).data().toArray()[i];
                openProfile(r.id !== null ? {customer_id: r.id} : {email: r.email || '', phone: r.phone || ''});
            }

            function detailBtn(i) {
                return `<button type="button" class="icon-action text-secondary" title="Detail"
                    onclick="rowDetail(${i})"><i class="fa-solid fa-eye"></i></button>`;
            }

            // Badge status transaksi: hijau = selesai/lunas, kuning = menunggu, merah = gagal, biru = proses.
            function trxPill(text) {
                const t = String(text || '').toLowerCase();
                let cls = 'empty';
                if (/(success|sukses|paid|lunas|settle|manual|selesai|done)/.test(t)) cls = 'available';
                else if (/(fail|gagal|reject|tolak|cancel|batal|expire|error)/.test(t)) cls = 'failed';
                else if (/(pending|wait|unpaid|menunggu|draft)/.test(t)) cls = 'waiting';
                else if (/(process|proses)/.test(t)) cls = 'processing';
                return `<span class="stage-pill ${cls}">${esc(text || '-')}</span>`;
            }

            // Detail: ringkasan, kandidat identitas yang berbagi kontak, dan riwayat transaksi.
            function openProfile(params) {
                $.getJSON(routes.index + '/profile', params).done(res => {
                    const p = res.data;
                    profileCandidates = p.candidates;
                    const display = p.name || p.email || 'Identitas';
                    const initial = esc(String(display).trim().charAt(0).toUpperCase() || '?');
                    const cands = p.candidates.map((c, i) => {
                        let act = '';
                        if (canEdit && p.status === 'registered' && c.status === 'guest') {
                            act = `<button class="btn btn-sm btn-ios-pink-shadow" onclick="linkGuest(${p.id}, ${i})">Tautkan ke akun ini</button>`;
                        } else if (canEdit && p.status === 'registered' && c.id !== null) {
                            act = `<button class="btn btn-sm btn-ios-secondary" onclick="mergeInto(${p.id}, ${c.id})">Gabungkan ke akun ini</button>`;
                        }
                        const [kc, kl] = kindLabels[c.status] || ['empty', esc(c.status)];
                        return `<div class="cp-item">
                            <div class="cp-item-top">
                                <span class="cp-item-title">${esc(c.name) || '-'}</span>
                                <span class="stage-pill ${kc}">${kl}</span>
                            </div>
                            <div class="cp-item-sub">${esc(c.email) || '-'}<br>${esc(c.phone) || '-'}</div>
                            <div class="cp-item-meta">Kontak sama: <b>${esc(c.shared.join(' & '))}</b> &middot; ${c.transactions_count} transaksi</div>
                            ${act ? `<div class="cp-item-act">${act}</div>` : ''}
                        </div>`;
                    }).join('') || '<div class="cp-empty">Tidak ada kandidat.</div>';
                    const trx = p.transactions.map(t => `<div class="cp-trx">
                            <div>
                                <span class="cp-trx-ref">${esc(t.reference)}</span>
                                <span class="cp-trx-date">${esc(t.created_at) || '-'}</span>
                            </div>
                            <div class="cp-trx-pills">${trxPill(t.status)}${trxPill(t.payment_status)}</div>
                            <div class="cp-trx-price">${rupiah(t.sell_price)}</div>
                        </div>`).join('') || '<div class="cp-empty">Belum ada transaksi.</div>';

                    const [kcls, klabel] = kindLabels[p.status] || ['empty', esc(p.status)];
                    const badges = `<span class="stage-pill ${kcls}">${klabel}</span>` +
                        (p.needs_review ? ' <span class="stage-pill waiting">Perlu Ditinjau</span>' : '') +
                        (p.status === 'registered' && p.is_active !== undefined ? ' ' + statusPill(p.is_active) : '');

                    Swal.fire({
                        ...iosConfig,
                        customClass: {...iosConfig.customClass, popup: 'ios-alert-popup cp-popup'},
                        width: 'min(960px, 94vw)',
                        showConfirmButton: false,
                        showCloseButton: true,
                        html: `<div class="cp-wrap">
                            <div class="cp-head">
                                <div class="cp-avatar">${initial}</div>
                                <div>
                                    <div class="cp-name">${esc(display)}</div>
                                    <div class="cp-badges">${badges}</div>
                                </div>
                            </div>
                            <div class="cp-stats">
                                <div class="cp-stat"><span>Transaksi</span><b>${p.transactions_count}</b></div>
                                <div class="cp-stat"><span>Lunas</span><b>${p.paid_count}</b></div>
                                <div class="cp-stat cp-stat-wide"><span>Total Bayar</span><b>${rupiah(p.paid_total)}</b></div>
                            </div>
                            <div class="cp-cols">
                                <section class="cp-card">
                                    <h6><i class="fa-solid fa-address-card"></i> Kontak &amp; Identitas</h6>
                                    <dl class="cp-dl">
                                        <dt>Nama</dt><dd>${esc(p.name) || '-'}</dd>
                                        <dt>Email</dt><dd>${esc(p.email) || '-'}</dd>
                                        <dt>WhatsApp</dt><dd>${esc(p.phone) || '-'}</dd>
                                        <dt>Jenis</dt><dd>${badges}</dd>
                                    </dl>
                                </section>
                                <section class="cp-card">
                                    <h6><i class="fa-solid fa-link"></i> Kandidat identitas sama <small>(belum terverifikasi)</small></h6>
                                    <div class="cp-list">${cands}</div>
                                </section>
                            </div>
                            <section class="cp-card">
                                <h6><i class="fa-solid fa-receipt"></i> Riwayat transaksi</h6>
                                <div class="cp-list cp-trx-list">${trx}</div>
                            </section>
                        </div>`,
                    });
                }).fail(swalError);
            }

            function postAction(url, data) {
                $.ajax({
                    url,
                    type: 'POST',
                    data: Object.assign({_token: csrfToken}, data),
                    success: res => {
                        Swal.close();
                        if (typeof toastSuccess === 'function') toastSuccess(res.message);
                        reloadTable();
                    },
                    error: swalError
                });
            }

            function linkGuest(id, idx) {
                const c = profileCandidates[idx];
                confirmAction({
                    title: 'Tautkan riwayat tamu?',
                    text: 'Hanya lakukan jika Anda yakin pemilik kontak ini adalah pemilik akun. Transaksi tidak dihapus.',
                    confirmText: 'Ya, Tautkan'
                }, () => postAction(`${routes.item}/${id}/link-guest`, {email: c.email || '', phone: c.phone || ''}));
            }

            function mergeInto(id, sourceId) {
                confirmAction({
                    title: 'Gabungkan akun?',
                    text: 'Semua transaksi akun sumber dipindah ke akun ini; akun sumber di-soft-delete (bisa dipulihkan).',
                    confirmText: 'Ya, Gabungkan'
                }, () => postAction(`${routes.item}/${id}/merge`, {source_id: sourceId}));
            }

            function actionsHtml(row, i) {
                if (row.status !== 'registered') return detailBtn(i);
                const edit = canEdit ?
                    `<button type="button" class="icon-action text-primary" title="Ubah"
                        onclick="openCustomerForm(${row.id})"><i class="fa-solid fa-pen"></i></button>` : '';

                const remove = canDelete ?
                    `<button type="button" class="icon-action text-danger" title="Hapus"
                        onclick="deleteCustomer(${row.id})"><i class="fa-solid fa-trash"></i></button>` : '';

                return `${detailBtn(i)}${edit}${remove}`;
            }

            function renderMobileCards(api) {
                const container = $('#cardListContainer').empty();
                const data = api.rows({
                    page: 'current'
                }).data();

                if (data.length === 0) {
                    container.append(
                        '<div class="col-12 text-center py-5 text-muted">Pelanggan tidak ditemukan</div>');
                    $('#mobilePager').empty();
                    return;
                }

                data.each(function(r, i) {
                    container.append(`
                        <div class="col-12">
                            <div class="card mobile-task-card">
                                <div class="card-body p-3">
                                    <div class="d-flex align-items-center justify-content-between mb-2 pb-2 border-bottom">
                                        <div style="min-width:0;">
                                            <div class="fw-semibold text-truncate" style="font-size:13px;">${esc(r.name)}</div>
                                            <div class="service-code text-pink-brand">${esc(r.username)}</div>
                                        </div>
                                        <div class="text-end">${kindPills(r)}${r.status === 'registered' ? '<div class="mt-1">' + statusPill(r.is_active) + '</div>' : ''}</div>
                                    </div>
                                    <div class="mtc-row"><span class="mtc-key">Email</span><span class="mtc-val">${esc(r.email)}</span></div>
                                    <div class="mtc-row"><span class="mtc-key">WhatsApp</span><span class="mtc-val">${esc(r.phone)}</span></div>
                                    <div class="mtc-row"><span class="mtc-key">Transaksi</span><span class="mtc-val">${r.transactions_count}</span></div>
                                    <div class="mtc-row"><span class="mtc-key">Total Bayar</span><span class="mtc-val">${rupiah(r.paid_total)}</span></div>
                                    <div class="mtc-actions">
                                        <button type="button" class="btn btn-ios-secondary" onclick="rowDetail(${i})"><i class="fa-solid fa-eye me-1"></i> Detail</button>
                                        ${canEdit && r.status === 'registered' ? `<button type="button" class="btn btn-ios-pink-shadow" onclick="openCustomerForm(${r.id})">
                                                        <i class="fa-solid fa-pen me-1"></i> Ubah
                                                     </button>` : ''}
                                        ${canDelete && r.status === 'registered' ? `<button type="button" class="btn btn-ios-secondary" onclick="deleteCustomer(${r.id})">
                                                        <i class="fa-solid fa-trash me-1"></i> Hapus
                                                       </button>` : ''}
                                    </div>
                                </div>
                            </div>
                        </div>`);
                });

                const info = api.page.info();
                $('#mobilePager').html(`
                    <button type="button" class="btn btn-ios-secondary px-3" ${info.page === 0 ? 'disabled' : ''}
                        onclick="customerTable.page('previous').draw('page')">
                        <i class="fa-solid fa-chevron-left"></i>
                    </button>
                    <span class="text-muted small">Halaman ${info.page + 1} dari ${Math.max(info.pages, 1)}</span>
                    <button type="button" class="btn btn-ios-secondary px-3" ${info.page + 1 >= info.pages ? 'disabled' : ''}
                        onclick="customerTable.page('next').draw('page')">
                        <i class="fa-solid fa-chevron-right"></i>
                    </button>`);
            }

            function rowById(id) {
                return customerTable.rows().data().toArray().find(r => r.id === id);
            }

            function toggleActive(id, el) {
                const checkbox = $(el).prop('disabled', true);

                $.ajax({
                    url: `${routes.item}/${id}/toggle`,
                    type: 'PATCH',
                    data: {
                        _token: csrfToken
                    },
                    success: function(res) {
                        checkbox.prop('disabled', false).prop('checked', res.is_active);
                        if (typeof toastSuccess === 'function') toastSuccess(res.message);
                    },
                    error: function(xhr) {
                        checkbox.prop('disabled', false).prop('checked', !checkbox.prop('checked'));
                        swalError(xhr);
                    }
                });
            }

            function deleteCustomer(id) {
                const row = rowById(id);

                confirmAction({
                    title: 'Hapus Pelanggan?',
                    text: `Akun "${row ? row.name : ''}" akan dinonaktifkan permanen. Riwayat transaksinya tetap tersimpan.`,
                    confirmText: 'Ya, Hapus'
                }, () => {
                    $.ajax({
                        url: `${routes.item}/${id}`,
                        type: 'DELETE',
                        data: {
                            _token: csrfToken
                        },
                        success: function(res) {
                            if (typeof toastSuccess === 'function') toastSuccess(res.message);
                            reloadTable();
                        },
                        error: swalError
                    });
                });
            }

            function openCustomerForm(id = null) {
                editingId = id;

                const row = id ? rowById(id) : null;

                $('#custModalTitle').text(id ? 'Ubah Pelanggan' : 'Tambah Pelanggan');
                $('#custName').val(row ? row.name : '');
                $('#custUsername').val(row ? row.username : '');
                $('#custEmail').val(row ? row.email : '');
                $('#custPhone').val(row ? row.phone : '');
                $('#custPassword').val('');
                $('#custIsActive').prop('checked', row ? row.is_active : true);
                $('#custPasswordHint').text(id ?
                    'Kosongkan bila tidak ingin mengubah kata sandi.' :
                    'Minimal 8 karakter.');

                $('#custStatsWrap').toggleClass('d-none', !id);
                if (row) {
                    $('#custStatsCount').text(row.transactions_count);
                    $('#custStatsLogin').text(row.last_login_at || 'Belum pernah');
                }

                $('#customerModal').modal('show');
            }

            function saveCustomer() {
                const payload = {
                    _token: csrfToken,
                    name: $('#custName').val().trim(),
                    username: $('#custUsername').val().trim(),
                    email: $('#custEmail').val().trim(),
                    phone: $('#custPhone').val().trim(),
                    is_active: $('#custIsActive').is(':checked') ? 1 : 0,
                };

                const password = $('#custPassword').val();
                if (password) payload.password = password;
                if (editingId) payload._method = 'PUT';

                const btn = $('#btnSaveCustomer').prop('disabled', true);

                $.ajax({
                    url: editingId ? `${routes.item}/${editingId}` : routes.store,
                    type: 'POST',
                    data: payload,
                    success: function(res) {
                        $('#customerModal').modal('hide');
                        if (typeof toastSuccess === 'function') toastSuccess(res.message);
                        reloadTable(!!editingId);
                    },
                    error: swalError,
                    complete: () => btn.prop('disabled', false)
                });
            }

            $(document).ready(function() {
                initTable();

                let searchTimer;
                $('#filterSearch').on('keyup', function() {
                    clearTimeout(searchTimer);
                    searchTimer = setTimeout(() => reloadTable(false), 400);
                });

                $('#filterActive, #filterStatus').on('change', () => reloadTable(false));

                $('#btnResetFilter').on('click', function() {
                    $('#filterSearch').val('');
                    $('#filterActive').val('');
                    $('#filterStatus').val('');
                    reloadTable(false);
                });

                $('#btnSaveCustomer').on('click', saveCustomer);

                $(document).on('hidden.bs.modal', '.modal-ios', function() {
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
    @endpush

</x-app-layout>
