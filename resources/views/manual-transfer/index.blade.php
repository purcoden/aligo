@section('title', 'Transfer Manual')
<x-app-layout>

    @include('vipayment.partials.table-styles')
    @include('vipayment.partials.modal-styles')

    @php
        $perms = DB::table('role_permissions')
            ->join('modules', 'role_permissions.module_id', '=', 'modules.id')
            ->where('role_id', auth()->user()->role_id)
            ->where('modules.slug', 'manual-transfer')
            ->first();

        $bankLabels = [
            'bca' => 'BCA',
            'bni' => 'BNI',
            'bri' => 'BRI',
            'mandiri' => 'Mandiri',
            'permata' => 'Permata',
            'cimb' => 'CIMB Niaga',
            'bsi' => 'BSI',
            'danamon' => 'Danamon',
            'btn' => 'BTN',
            'ocbc' => 'OCBC',
            'other' => 'Lainnya',
        ];
    @endphp


    <div class="container-fluid">
        <div class="header-box d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4">
            <div>
                <h5 class="mb-0 fw-bold">Transfer Manual</h5>
                <span class="text-muted small">
                    Rekening tujuan yang ditawarkan ke pelanggan sebagai metode transfer manual (gratis, tanpa biaya
                    layanan)
                </span>
            </div>
            <div class="d-flex flex-column flex-sm-row gap-2 mt-3 mt-md-0 btn-group-wrapper">
                @if ($perms->can_create ?? false)
                    <button type="button" class="btn btn-ios-pink-shadow shadow-sm px-3" style="border-radius:10px;"
                        onclick="openAccountForm()">
                        <i class="fa-solid fa-plus me-2"></i> Tambah Rekening
                    </button>
                @endif
                <button type="button" class="btn btn-ios-secondary shadow-sm px-3" style="border-radius:10px;"
                    onclick="reloadTable()">
                    <i class="fa-solid fa-rotate me-2"></i> Muat Ulang
                </button>
            </div>
        </div>

        {{-- ================= DESKTOP TABLE ================= --}}
        <div class="card border-0 shadow-sm d-none d-md-block" style="border-radius:12px;">
            <div class="card-body p-0">
                <div class="app-datatable-default overflow-auto p-3">
                    <table id="accountTable" class="display app-data-table default-data-table service-table w-100">
                        <thead>
                            <tr>
                                <th class="text-center" style="width:4%;">No</th>
                                <th>Bank</th>
                                <th>No. Rekening</th>
                                <th>Atas Nama</th>
                                <th class="text-center">Prioritas</th>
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

    @include('manual-transfer.partials.modals')

    @push('js')
        <script>
            // Tambahkan di bagian atas blok <script> pada index.blade.php
            if (typeof showLoading !== 'function') {
                window.showLoading = function(title = 'Memproses...') {
                    if (typeof Swal !== 'undefined') {
                        Swal.fire({
                            ...(typeof iosConfig !== 'undefined' ? iosConfig : {}),
                            title: title || 'Mohon tunggu...',
                            allowOutsideClick: false,
                            allowEscapeKey: false,
                            showConfirmButton: false,
                            didOpen: () => {
                                Swal.showLoading();
                            }
                        });
                    }
                };
            }

            if (typeof hideLoading !== 'function') {
                window.hideLoading = function() {
                    if (typeof Swal !== 'undefined' && Swal.isVisible()) {
                        Swal.close();
                    }
                };
            }
            const csrfToken = "{{ csrf_token() }}";
            const routes = {
                index: "{{ route('manual-transfer.index') }}",
                store: "{{ route('manual-transfer.store') }}",
                item: "{{ url('/admin/manual-transfer') }}",
            };
            const bankLabels = @json($bankLabels);
            const canEdit = {{ $perms->can_edit ?? false ? 'true' : 'false' }};
            const canDelete = {{ $perms->can_delete ?? false ? 'true' : 'false' }};

            let accountTable;
            let editingId = null;
            let rowCount = 0;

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
                return active ? '<span class="stage-pill available">Active</span>' :
                    '<span class="stage-pill empty">Inactive</span>';
            }

            function swalError(xhr) {
                hideLoading();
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
                accountTable.ajax.reload(null, !keepPage);
            }

            function orderHtml(row) {
                const disabled = canEdit ? '' : 'disabled';
                return `<div class="order-control">
                        <button type="button" class="btn-order" title="Naikkan" ${disabled} onclick="moveAccount(${row.id}, 'up')"><i class="fa-solid fa-chevron-up"></i></button>
                        <span class="order-value">${row.priority}</span>
                        <button type="button" class="btn-order" title="Turunkan" ${disabled} onclick="moveAccount(${row.id}, 'down')"><i class="fa-solid fa-chevron-down"></i></button>
                    </div>`;
            }

            function toggleHtml(row) {
                const disabled = canEdit ? '' : 'disabled';
                return `<div class="form-check form-switch d-flex justify-content-center m-0">
                        <input class="form-check-input" type="checkbox" ${row.is_active ? 'checked' : ''} ${disabled} onchange="toggleActive(${row.id}, this)">
                    </div>`;
            }

            function actionsHtml(row) {
                const edit = canEdit ?
                    `<button type="button" class="icon-action text-primary" title="Ubah" onclick="openAccountForm(${row.id})"><i class="fa-solid fa-pen"></i></button>` :
                    '';
                const remove = canDelete ?
                    `<button type="button" class="icon-action text-danger" title="Hapus" onclick="deleteAccount(${row.id})"><i class="fa-solid fa-trash"></i></button>` :
                    '';
                return `${edit}${remove}`;
            }

            function initTable() {
                accountTable = $('#accountTable').DataTable({
                    serverSide: true,
                    processing: true,
                    searching: false,
                    ordering: false,
                    dom: 'lrtip',
                    pageLength: 25,
                    ajax: {
                        url: routes.index,
                        type: 'GET',
                        headers: {
                            'Accept': 'application/json'
                        },
                        dataSrc: function(json) {
                            rowCount = json.recordsTotal;
                            return json.data;
                        },
                        error: function() {
                            Swal.fire({
                                ...iosConfig,
                                icon: 'error',
                                title: 'Gagal',
                                text: 'Gagal memuat daftar rekening.'
                            });
                        }
                    },
                    columns: [{
                            data: null,
                            className: 'text-center',
                            render: (d, t, r, m) => (m.settings._iDisplayStart || 0) + m.row + 1
                        },
                        {
                            data: 'bank_name',
                            render: (d, t, row) =>
                                `<img src="${esc(row.logo)}" style="width:28px;height:28px;object-fit:contain;border-radius:6px;background:#fff;padding:2px;margin-right:8px;vertical-align:middle;"> ${esc(d)}`
                        },
                        {
                            data: 'account_number',
                            render: (d) => `<span class="font-monospace">${esc(d)}</span>`
                        },
                        {
                            data: 'account_holder',
                            render: (d) => esc(d)
                        },
                        {
                            data: null,
                            className: 'text-center',
                            render: (d, t, row) => orderHtml(row)
                        },
                        {
                            data: 'is_active',
                            className: 'text-center',
                            render: (d, t, row) => toggleHtml(row)
                        },
                        {
                            data: null,
                            className: 'text-center',
                            render: (d, t, row) => actionsHtml(row)
                        },
                    ],
                    language: {
                        processing: '<i class="fa-solid fa-circle-notch fa-spin text-pink-brand"></i>',
                        emptyTable: 'Belum ada rekening transfer manual.',
                        zeroRecords: 'Rekening tidak ditemukan',
                        info: 'Menampilkan _START_-_END_ dari _TOTAL_ rekening',
                        infoEmpty: 'Menampilkan 0 rekening',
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

            function renderMobileCards(api) {
                const container = $('#cardListContainer').empty();
                const data = api.rows({
                    page: 'current'
                }).data();

                if (data.length === 0) {
                    container.append('<div class="col-12 text-center py-5 text-muted">Rekening tidak ditemukan</div>');
                    $('#mobilePager').empty();
                    return;
                }

                data.each(function(r) {
                    container.append(`
                    <div class="col-12">
                        <div class="card mobile-task-card">
                            <div class="card-body p-3">
                                <div class="d-flex align-items-center justify-content-between mb-2 pb-2 border-bottom">
                                    <span class="fw-semibold" style="font-size:13px;">${esc(r.bank_name)}</span>
                                    ${statusPill(r.is_active)}
                                </div>
                                <div class="mtc-row"><span class="mtc-key">No. Rekening</span><span class="mtc-val font-monospace">${esc(r.account_number)}</span></div>
                                <div class="mtc-row"><span class="mtc-key">Atas Nama</span><span class="mtc-val">${esc(r.account_holder)}</span></div>
                                <div class="mtc-row align-items-center"><span class="mtc-key">Prioritas</span><span>${orderHtml(r)}</span></div>
                                <div class="mtc-row align-items-center"><span class="mtc-key">Status</span><span>${toggleHtml(r)}</span></div>
                                <div class="mtc-actions">
                                    ${canEdit ? `<button type="button" class="btn btn-ios-pink-shadow" onclick="openAccountForm(${r.id})"><i class="fa-solid fa-pen me-1"></i> Ubah</button>` : ''}
                                </div>
                            </div>
                        </div>
                    </div>`);
                });

                const info = api.page.info();
                $('#mobilePager').html(
                    `
                <button type="button" class="btn btn-ios-secondary px-3" ${info.page === 0 ? 'disabled' : ''} onclick="accountTable.page('previous').draw('page')"><i class="fa-solid fa-chevron-left"></i></button>
                <span class="text-muted small">Halaman ${info.page + 1} dari ${Math.max(info.pages, 1)}</span>
                <button type="button" class="btn btn-ios-secondary px-3" ${info.page + 1 >= info.pages ? 'disabled' : ''} onclick="accountTable.page('next').draw('page')"><i class="fa-solid fa-chevron-right"></i></button>`
                );
            }

            function rowById(id) {
                return accountTable.rows().data().toArray().find(r => r.id === id);
            }

            function toggleActive(id, el) {
                const checkbox = $(el).prop('disabled', true);
                showLoading('');
                $.ajax({
                    url: `${routes.item}/${id}/toggle`,
                    type: 'PATCH',
                    data: {
                        _token: csrfToken
                    },
                    success: function(res) {
                        checkbox.prop('disabled', false).prop('checked', res.is_active);
                        if (typeof toastSuccess === 'function') toastSuccess(res.message);
                        reloadTable();
                    },
                    error: function(xhr) {
                        checkbox.prop('disabled', false).prop('checked', !checkbox.prop('checked'));
                        swalError(xhr);
                    },
                    complete: function() {
                        hideLoading();
                    }
                });
            }

            function moveAccount(id, direction) {
                showLoading('');
                $.ajax({
                    url: `${routes.item}/${id}/move`,
                    type: 'PATCH',
                    data: {
                        _token: csrfToken,
                        direction
                    },
                    success: function(res) {
                        if (typeof toastSuccess === 'function') toastSuccess(res.message);
                        reloadTable();
                    },
                    error: swalError,
                    complete: function() {
                        hideLoading();
                    }
                });
            }

            function deleteAccount(id) {
                const row = rowById(id);
                confirmAction({
                    title: 'Hapus Rekening?',
                    text: `Rekening "${row ? row.bank_name : ''}" akan dihapus. Transaksi lama yang pernah memakainya tetap tersimpan riwayatnya.`,
                    confirmText: 'Ya, Hapus'
                }, () => {
                    showLoading('');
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
                        error: swalError,
                        complete: function() {
                            hideLoading();
                        }
                    });
                });
            }

            function openAccountForm(id = null) {
                editingId = id;
                const row = id ? rowById(id) : null;

                $('#accountModalTitle').text(id ? 'Ubah Rekening' : 'Tambah Rekening');
                $('#maBankCode').val(row ? row.bank_code : 'bca');
                $('#maBankName').val(row ? row.bank_name : '');
                $('#maAccountNumber').val(row ? row.account_number : '');
                $('#maAccountHolder').val(row ? row.account_holder : '');
                $('#maNote').val(row ? row.note : '');
                $('#maPriority').val(row ? row.priority : rowCount + 1);
                $('#maIsActive').prop('checked', row ? row.is_active : true);
                $('#accountModal').modal('show');
            }

            function saveAccount() {
                const payload = {
                    _token: csrfToken,
                    bank_code: $('#maBankCode').val(),
                    bank_name: $('#maBankName').val().trim(),
                    account_number: $('#maAccountNumber').val().trim(),
                    account_holder: $('#maAccountHolder').val().trim(),
                    note: $('#maNote').val().trim(),
                    priority: $('#maPriority').val() || '',
                    is_active: $('#maIsActive').is(':checked') ? 1 : 0,
                };

                if (editingId) payload._method = 'PUT';

                const btn = $('#btnSaveAccount').prop('disabled', true);
                showLoading('');

                $.ajax({
                    url: editingId ? `${routes.item}/${editingId}` : routes.store,
                    type: 'POST',
                    data: payload,
                    success: function(res) {
                        $('#accountModal').modal('hide');
                        if (typeof toastSuccess === 'function') toastSuccess(res.message);
                        reloadTable(!!editingId);
                    },
                    error: swalError,
                    complete: function() {
                        btn.prop('disabled', false);
                        hideLoading();
                    }
                });
            }

            $(document).ready(function() {
                initTable();
                $('#btnSaveAccount').on('click', saveAccount);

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
