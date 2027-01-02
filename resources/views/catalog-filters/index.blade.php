@section('title', 'Filter Katalog')
<x-app-layout>

    @include('vipayment.partials.table-styles')
    @include('vipayment.partials.modal-styles')

    @php
        $perms = DB::table('role_permissions')
            ->join('modules', 'role_permissions.module_id', '=', 'modules.id')
            ->where('role_id', auth()->user()->role_id)
            ->where('modules.slug', 'catalog-filters')
            ->first();
    @endphp

    <div class="container-fluid">
        <div class="header-box d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4">
            <div>
                <h5 class="mb-0 fw-bold">Filter Katalog</h5>
                <span class="text-muted small">
                    Tab kategori di beranda storefront. GAME, STREAMING, VOUCHER, dan Lainnya adalah bawaan sistem
                    (tidak bisa dihapus) — buat filter tambahan sesuai kebutuhan.
                </span>
            </div>
            <div class="d-flex flex-column flex-sm-row gap-2 mt-3 mt-md-0 btn-group-wrapper">
                @if ($perms->can_create ?? false)
                    <button type="button" class="btn btn-ios-pink-shadow shadow-sm px-3" style="border-radius:10px;"
                        data-action="open-filter-form">
                        <i class="fa-solid fa-plus me-2"></i> Tambah Filter
                    </button>
                @endif
                <button type="button" class="btn btn-ios-secondary shadow-sm px-3" style="border-radius:10px;"
                    data-action="reload-table">
                    <i class="fa-solid fa-rotate me-2"></i> Muat Ulang
                </button>
            </div>
        </div>

        {{-- ================= DESKTOP TABLE ================= --}}
        <div class="card border-0 shadow-sm d-none d-md-block" style="border-radius:12px;">
            <div class="card-body p-0">
                <div class="app-datatable-default overflow-auto p-3">
                    <table id="filterTable" class="display app-data-table default-data-table service-table w-100">
                        <thead>
                            <tr>
                                <th class="text-center" style="width:4%;">No</th>
                                <th>Nama Filter</th>
                                <th class="text-center">Kategori Terpasang</th>
                                <th class="text-center">Urutan</th>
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

    @include('catalog-filters.partials.modals')

    @push('js')
        <script nonce="{{ request()->attributes->get('csp_nonce') }}">
            const csrfToken = "{{ csrf_token() }}";
            const routes = {
                index: "{{ route('catalog-filters.index') }}",
                store: "{{ route('catalog-filters.store') }}",
                item: "{{ url('/admin/catalog-filters') }}",
            };
            const canEdit = {{ $perms->can_edit ?? false ? 'true' : 'false' }};
            const canDelete = {{ $perms->can_delete ?? false ? 'true' : 'false' }};

            let filterTable;
            let editingId = null;
            let rowCount = 0;

            function esc(v) {
                if (v === null || v === undefined) return '';
                return String(v).replace(/[&<>"']/g, m => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[m]));
            }

            function statusPill(active) {
                return active ? '<span class="stage-pill available">Active</span>' : '<span class="stage-pill empty">Inactive</span>';
            }

            function swalError(xhr) {
                const errors = xhr.responseJSON?.errors;
                const firstError = errors ? Object.values(errors)[0]?.[0] : null;
                Swal.fire({ ...iosConfig, icon: 'error', title: 'Gagal', text: firstError || xhr.responseJSON?.message || 'Terjadi kesalahan.' });
            }

            function reloadTable(keepPage = true) {
                filterTable.ajax.reload(null, !keepPage);
            }

            function orderHtml(row) {
                const disabled = canEdit ? '' : 'disabled';
                return `<div class="order-control">
                        <button type="button" class="btn-order" title="Naikkan" ${disabled} data-action="move-filter" data-id="${row.id}" data-dir="up"><i class="fa-solid fa-chevron-up"></i></button>
                        <span class="order-value">${row.sort_order}</span>
                        <button type="button" class="btn-order" title="Turunkan" ${disabled} data-action="move-filter" data-id="${row.id}" data-dir="down"><i class="fa-solid fa-chevron-down"></i></button>
                    </div>`;
            }

            function toggleHtml(row) {
                // Fallback "Lainnya" sengaja tidak boleh dinonaktifkan — lihat
                // CatalogFilterController::toggle(). Switch dikunci di sini juga
                // supaya admin tidak menunggu request gagal untuk tahu.
                const disabled = (canEdit && !row.is_fallback) ? '' : 'disabled';
                return `<div class="form-check form-switch d-flex justify-content-center m-0">
                        <input class="form-check-input" type="checkbox" ${row.is_active ? 'checked' : ''} ${disabled} data-change-action="toggle-active" data-id="${row.id}">
                    </div>`;
            }

            function nameHtml(row) {
                const badge = row.is_system
                    ? ' <span class="badge rounded-pill text-bg-light border ms-1" style="font-size:10px;">Sistem</span>'
                    : '';
                return `${esc(row.label)}${badge}`;
            }

            function actionsHtml(row) {
                const edit = canEdit ? `<button type="button" class="icon-action text-primary" title="Ubah" data-action="open-filter-form" data-id="${row.id}"><i class="fa-solid fa-pen"></i></button>` : '';
                const remove = (canDelete && !row.is_system)
                    ? `<button type="button" class="icon-action text-danger" title="Hapus" data-action="delete-filter" data-id="${row.id}"><i class="fa-solid fa-trash"></i></button>`
                    : '';
                return `${edit}${remove}`;
            }

            function initTable() {
                filterTable = $('#filterTable').DataTable({
                    serverSide: true,
                    processing: true,
                    searching: false,
                    ordering: false,
                    dom: 'lrtip',
                    pageLength: 50,
                    ajax: {
                        url: routes.index,
                        type: 'GET',
                        headers: { 'Accept': 'application/json' },
                        dataSrc: function (json) {
                            rowCount = json.recordsTotal;
                            return json.data;
                        },
                        error: function () {
                            Swal.fire({ ...iosConfig, icon: 'error', title: 'Gagal', text: 'Gagal memuat daftar filter.' });
                        }
                    },
                    columns: [
                        { data: null, className: 'text-center', render: (d, t, r, m) => (m.settings._iDisplayStart || 0) + m.row + 1 },
                        { data: 'label', render: (d, t, row) => nameHtml(row) },
                        { data: 'categories_count', className: 'text-center' },
                        { data: null, className: 'text-center', render: (d, t, row) => orderHtml(row) },
                        { data: 'is_active', className: 'text-center', render: (d, t, row) => toggleHtml(row) },
                        { data: null, className: 'text-center', render: (d, t, row) => actionsHtml(row) },
                    ],
                    language: {
                        processing: '<i class="fa-solid fa-circle-notch fa-spin text-pink-brand"></i>',
                        emptyTable: 'Belum ada filter katalog.',
                        zeroRecords: 'Filter tidak ditemukan',
                        info: 'Menampilkan _START_-_END_ dari _TOTAL_ filter',
                        infoEmpty: 'Menampilkan 0 filter',
                        lengthMenu: 'Tampilkan _MENU_ per halaman',
                        paginate: {
                            previous: '<i class="fa-solid fa-chevron-left"></i>',
                            next: '<i class="fa-solid fa-chevron-right"></i>'
                        }
                    },
                    drawCallback: function () { renderMobileCards(this.api()); }
                });
            }

            function renderMobileCards(api) {
                const container = $('#cardListContainer').empty();
                const data = api.rows({ page: 'current' }).data();

                if (data.length === 0) {
                    container.append('<div class="col-12 text-center py-5 text-muted">Filter tidak ditemukan</div>');
                    $('#mobilePager').empty();
                    return;
                }

                data.each(function (r) {
                    container.append(`
                    <div class="col-12">
                        <div class="card mobile-task-card">
                            <div class="card-body p-3">
                                <div class="d-flex align-items-center justify-content-between mb-2 pb-2 border-bottom">
                                    <span class="fw-semibold" style="font-size:13px;">${nameHtml(r)}</span>
                                    ${statusPill(r.is_active)}
                                </div>
                                <div class="mtc-row"><span class="mtc-key">Kategori Terpasang</span><span class="mtc-val">${r.categories_count}</span></div>
                                <div class="mtc-row align-items-center"><span class="mtc-key">Urutan</span><span>${orderHtml(r)}</span></div>
                                <div class="mtc-row align-items-center"><span class="mtc-key">Status</span><span>${toggleHtml(r)}</span></div>
                                <div class="mtc-actions">
                                    ${canEdit ? `<button type="button" class="btn btn-ios-pink-shadow" data-action="open-filter-form" data-id="${r.id}"><i class="fa-solid fa-pen me-1"></i> Ubah</button>` : ''}
                                    ${(canDelete && !r.is_system) ? `<button type="button" class="btn btn-ios-secondary text-danger" data-action="delete-filter" data-id="${r.id}"><i class="fa-solid fa-trash me-1"></i> Hapus</button>` : ''}
                                </div>
                            </div>
                        </div>
                    </div>`);
                });

                const info = api.page.info();
                $('#mobilePager').html(`
                <button type="button" class="btn btn-ios-secondary px-3" ${info.page === 0 ? 'disabled' : ''} data-action="filter-page" data-page="previous"><i class="fa-solid fa-chevron-left"></i></button>
                <span class="text-muted small">Halaman ${info.page + 1} dari ${Math.max(info.pages, 1)}</span>
                <button type="button" class="btn btn-ios-secondary px-3" ${info.page + 1 >= info.pages ? 'disabled' : ''} data-action="filter-page" data-page="next"><i class="fa-solid fa-chevron-right"></i></button>`);
            }

            $(document).on('click', '[data-action="open-filter-form"]', function() {
                openFilterForm(this.dataset.id ? Number(this.dataset.id) : undefined);
            });
            $(document).on('click', '[data-action="reload-table"]', () => reloadTable());
            $(document).on('click', '[data-action="move-filter"]', function() {
                moveFilter(Number(this.dataset.id), this.dataset.dir);
            });
            $(document).on('click', '[data-action="delete-filter"]', function() {
                deleteFilter(Number(this.dataset.id));
            });
            $(document).on('click', '[data-action="filter-page"]', function() {
                if (filterTable) filterTable.page(this.dataset.page).draw('page');
            });
            $(document).on('change', '[data-change-action="toggle-active"]', function() {
                toggleActive(Number(this.dataset.id), this);
            });

            function rowById(id) {
                return filterTable.rows().data().toArray().find(r => r.id === id);
            }

            function toggleActive(id, el) {
                const checkbox = $(el).prop('disabled', true);

                $.ajax({
                    url: `${routes.item}/${id}/toggle`,
                    type: 'PATCH',
                    data: { _token: csrfToken },
                    success: function (res) {
                        checkbox.prop('disabled', false).prop('checked', res.is_active);
                    },
                    error: function (xhr) {
                        checkbox.prop('disabled', false).prop('checked', !checkbox.prop('checked'));
                        swalError(xhr);
                    },
                    complete: function () { reloadTable(); }
                });
            }

            function moveFilter(id, direction) {
                $.ajax({
                    url: `${routes.item}/${id}/move`,
                    type: 'PATCH',
                    data: { _token: csrfToken, direction },
                    success: function () { reloadTable(); },
                    error: swalError
                });
            }

            function deleteFilter(id) {
                const row = rowById(id);
                confirmAction({
                    title: 'Hapus Filter?',
                    text: `Filter "${row ? row.label : ''}" akan dihapus. Kategori yang memakainya otomatis dipindah ke tab "Lainnya".`,
                    confirmText: 'Ya, Hapus'
                }, () => {
                    $.ajax({
                        url: `${routes.item}/${id}`,
                        type: 'DELETE',
                        data: { _token: csrfToken },
                        success: function (res) {
                            if (typeof toastSuccess === 'function') toastSuccess(res.message);
                            reloadTable();
                        },
                        error: swalError
                    });
                });
            }

            function openFilterForm(id = null) {
                editingId = id;
                const row = id ? rowById(id) : null;

                $('#filterModalTitle').text(id ? 'Ubah Filter' : 'Tambah Filter');
                $('#cfLabel').val(row ? row.label : '');
                $('#cfSortOrder').val(row ? row.sort_order : rowCount + 1);
                $('#cfIsActive').prop('checked', row ? row.is_active : true);
                $('#cfSystemHint').toggle(!!(row && row.is_system));

                $('#filterModal').modal('show');
            }

            function saveFilter() {
                const payload = {
                    _token: csrfToken,
                    label: $('#cfLabel').val().trim(),
                    sort_order: $('#cfSortOrder').val() || '',
                    is_active: $('#cfIsActive').is(':checked') ? 1 : 0,
                };

                if (!payload.label) {
                    Swal.fire({ ...iosConfig, icon: 'error', title: 'Gagal', text: 'Nama filter wajib diisi.' });
                    return;
                }

                if (editingId) payload._method = 'PUT';

                const btn = $('#btnSaveFilter').prop('disabled', true);

                $.ajax({
                    url: editingId ? `${routes.item}/${editingId}` : routes.store,
                    type: 'POST',
                    data: payload,
                    success: function (res) {
                        $('#filterModal').modal('hide');
                        if (typeof toastSuccess === 'function') toastSuccess(res.message);
                        reloadTable(!!editingId);
                    },
                    error: swalError,
                    complete: () => btn.prop('disabled', false)
                });
            }

            $(document).ready(function () {
                initTable();
                $('#btnSaveFilter').on('click', saveFilter);

                $(document).on('hidden.bs.modal', '.modal-ios', function () {
                    if ($('.modal.show').length === 0) {
                        $('body').removeClass('modal-open').css({ 'overflow': '', 'padding-right': '' });
                        $('.modal-backdrop').remove();
                    }
                });
            });
        </script>
    @endpush

</x-app-layout>
