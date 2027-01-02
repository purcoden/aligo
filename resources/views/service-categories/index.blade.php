@section('title', 'Kategori Layanan ' . $meta['label'])
<x-app-layout>

    @include('vipayment.partials.table-styles')
    @include('vipayment.partials.modal-styles')
    @include('partials.media-field-styles')

    @php
        $perms = DB::table('role_permissions')
            ->join('modules', 'role_permissions.module_id', '=', 'modules.id')
            ->where('role_id', auth()->user()->role_id)
            ->where('modules.slug', 'service-categories')
            ->first();
    @endphp

    <div class="container-fluid">
        <div class="header-box d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4">
            <div>
                <h5 class="mb-0 fw-bold">Kategori Layanan {{ $meta['label'] }}</h5>
                <span class="text-muted small">
                    Pengelompokan katalog berdasarkan {{ strtolower($meta['category_label']) }}

                </span>
            </div>
            <div class="d-flex flex-column flex-sm-row gap-2 mt-3 mt-md-0 btn-group-wrapper">
                @if ($perms->can_create ?? false)
                    <button type="button" class="btn btn-ios-secondary shadow-sm px-3" style="border-radius:10px;"
                        data-action="generate-categories">
                        <i class="fa-solid fa-wand-magic-sparkles me-2"></i> Tarik dari Layanan
                    </button>
                    <button type="button" class="btn btn-ios-pink-shadow shadow-sm px-3" style="border-radius:10px;"
                        data-action="open-category-form">
                        <i class="fa-solid fa-plus me-2"></i> Tambah Kategori
                    </button>
                @endif
                <button type="button" class="btn btn-ios-secondary shadow-sm px-3" style="border-radius:10px;"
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
                            <div class="col-md-4">
                                <label class="form-label small fw-bold text-secondary">Cari</label>
                                <div class="input-group ios-input-group">
                                    <span class="input-group-text bg-transparent border-end-0"><i
                                            class="fa-solid fa-magnifying-glass text-muted"></i></span>
                                    <input type="text" id="filterSearch" class="form-control border-start-0"
                                        placeholder="Nama kategori...">
                                </div>
                            </div>
                            <div class="col-md-3">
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
                            <div class="col-md-3">
                                <label class="form-label small fw-bold text-secondary">Gambar</label>
                                <select id="filterImage" class="form-select ios-input">
                                    <option value="">- Semua -</option>
                                    <option value="with">Sudah ada gambar</option>
                                    <option value="without">Belum ada gambar</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small fw-bold text-secondary">Status</label>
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
                    <span class="stats-label">Kategori Terfilter</span>
                    <span class="stats-value"><span id="totalVisible">0</span> <small>kategori</small></span>
                </div>
            </div>
        </div>

        {{-- ================= DESKTOP TABLE ================= --}}
        <div class="card border-0 shadow-sm d-none d-md-block" style="border-radius:12px;">
            <div class="card-body p-0">
                <div class="app-datatable-default overflow-auto p-3">
                    <table id="categoryTable" class="display app-data-table default-data-table service-table w-100">
                        <thead>
                            <tr>
                                <th class="text-center" style="width:4%;">No</th>
                                <th class="text-center">Gambar</th>
                                <th>Nama Kategori</th>
                                <th class="text-center">Layanan Tertaut</th>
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

    @include('service-categories.partials.modals')

    @push('js')
        @include('partials.media-field-script')

        <script nonce="{{ request()->attributes->get('csp_nonce') }}">
            const csrfToken = "{{ csrf_token() }}";
            const routes = {
                index: "{{ route('service-categories.index', $kind) }}",
                store: "{{ route('service-categories.store', $kind) }}",
                generate: "{{ route('service-categories.generate', $kind) }}",
                item: "{{ route('service-categories.item-base') }}",
                services: "{{ route('services.index', $kind) }}",
            };

            const mediaSpec = {
                ratios: @json($spec['ratios']),
                maxKb: {{ $spec['max_kb'] }},
            };

            const kindLabel = @json($meta['label']);

            const canEdit = {{ $perms->can_edit ?? false ? 'true' : 'false' }};
            const canDelete = {{ $perms->can_delete ?? false ? 'true' : 'false' }};

            let categoryTable;
            let mediaField;
            let editingId = null;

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

            function statusPill(active) {
                return active ?
                    '<span class="stage-pill available">Aktif</span>' :
                    '<span class="stage-pill empty">Nonaktif</span>';
            }

            function currentFilters() {
                return {
                    q: $('#filterSearch').val(),
                    country: $('#filterCountry').val(),
                    image: $('#filterImage').val(),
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
                categoryTable.ajax.reload(null, !keepPage);
            }

            // ============================================================
            // DATATABLE
            // ============================================================
            function initTable() {
                categoryTable = $('#categoryTable').DataTable({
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
                                text: 'Gagal memuat daftar kategori.'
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
                            data: null,
                            className: 'text-center',
                            orderable: false,
                            render: (d, t, row) => thumbHtml(row)
                        },
                        {
                            data: 'label',
                            className: 'col-name fw-semibold',
                            render: (d, t, row) => esc(d) + (row.is_international
                                ? ` <span class="badge bg-info-subtle text-info-emphasis ms-1" style="font-size:10px;">${esc(row.country_code)}</span>`
                                : '')
                        },
                        {
                            data: null,
                            className: 'text-center',
                            orderable: false,
                            render: (d, t, row) => servicesLink(row)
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
                        emptyTable: 'Belum ada kategori. Gunakan tombol "Tarik dari Layanan".',
                        zeroRecords: 'Kategori tidak ditemukan',
                        info: 'Menampilkan _START_-_END_ dari _TOTAL_ kategori',
                        infoEmpty: 'Menampilkan 0 kategori',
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

            function thumbHtml(row) {
                return row.thumb ?
                    `<img src="${esc(row.thumb)}" class="row-thumb portrait m-auto" alt="${esc(row.label)}" loading="lazy">` :
                    '<span class="thumb-empty row-thumb portrait m-auto"><i class="fa-regular fa-image"></i></span>';
            }

            function servicesLink(row) {
                if (!row.services_count) return '<span class="text-muted">0</span>';

                return `<a href="${routes.services}?category_id=${encodeURIComponent(row.id)}"
                           class="margin-tag text-decoration-none">${row.services_count}</a>`;
            }

            function toggleHtml(row) {
                const disabled = canEdit ? '' : 'disabled';
                return `<div class="form-check form-switch d-flex justify-content-center m-0">
                            <input class="form-check-input" type="checkbox" ${row.is_active ? 'checked' : ''} ${disabled}
                                data-change-action="toggle-active" data-id="${row.id}">
                        </div>`;
            }

            function actionsHtml(row) {
                const edit = canEdit ?
                    `<button type="button" class="icon-action text-primary" title="Ubah"
                        data-action="open-category-form" data-id="${row.id}"><i class="fa-solid fa-pen"></i></button>` : '';

                const remove = canDelete ?
                    `<button type="button" class="icon-action text-danger" title="Hapus"
                        data-action="delete-category" data-id="${row.id}"><i class="fa-solid fa-trash"></i></button>` : '';

                return `${edit}${remove}` || '<span class="text-muted">-</span>';
            }

            // ============================================================
            // MOBILE CARDS
            // ============================================================
            function renderMobileCards(api) {
                const container = $('#cardListContainer').empty();
                const data = api.rows({
                    page: 'current'
                }).data();

                if (data.length === 0) {
                    container.append('<div class="col-12 text-center py-5 text-muted">Kategori tidak ditemukan</div>');
                    $('#mobilePager').empty();
                    return;
                }

                data.each(function(r) {
                    container.append(`
                        <div class="col-12">
                            <div class="card mobile-task-card">
                                <div class="card-body p-3">
                                    <div class="d-flex align-items-center gap-3 mb-2 pb-2 border-bottom">
                                        ${thumbHtml(r)}
                                        <div class="flex-grow-1" style="min-width:0;">
                                            <div class="fw-semibold text-truncate" style="font-size:13px;">${esc(r.label)}</div>
                                            <div class="service-code text-pink-brand text-truncate">${esc(r.name)}</div>
                                        </div>
                                        ${statusPill(r.is_active)}
                                    </div>
                                    <div class="mtc-row"><span class="mtc-key">Layanan</span><span class="mtc-val">${r.services_count}</span></div>
                                    <div class="mtc-row"><span class="mtc-key">Urutan</span><span class="mtc-val">${r.sort_order}</span></div>
                                    <div class="mtc-row align-items-center"><span class="mtc-key">Aktif</span><span>${toggleHtml(r)}</span></div>
                                    <div class="mtc-actions">
                                        ${canEdit ? `<button type="button" class="btn btn-ios-pink-shadow" data-action="open-category-form" data-id="${r.id}">
                                                                                                <i class="fa-solid fa-pen me-1"></i> Ubah
                                                                                             </button>` : ''}
                                        ${canDelete ? `<button type="button" class="btn btn-ios-secondary" data-action="delete-category" data-id="${r.id}">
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
                        data-action="category-page" data-page="previous">
                        <i class="fa-solid fa-chevron-left"></i>
                    </button>
                    <span class="text-muted small">Halaman ${info.page + 1} dari ${Math.max(info.pages, 1)}</span>
                    <button type="button" class="btn btn-ios-secondary px-3" ${info.page + 1 >= info.pages ? 'disabled' : ''}
                        data-action="category-page" data-page="next">
                        <i class="fa-solid fa-chevron-right"></i>
                    </button>`);
            }

            $(document).on('click', '[data-action="generate-categories"]', () => generateCategories());
            $(document).on('click', '[data-action="open-category-form"]', function() {
                openCategoryForm(this.dataset.id ? Number(this.dataset.id) : undefined);
            });
            $(document).on('click', '[data-action="reload-table"]', () => reloadTable());
            $(document).on('click', '[data-action="delete-category"]', function() {
                deleteCategory(Number(this.dataset.id));
            });
            $(document).on('click', '[data-action="category-page"]', function() {
                if (categoryTable) categoryTable.page(this.dataset.page).draw('page');
            });
            $(document).on('change', '[data-change-action="toggle-active"]', function() {
                toggleActive(Number(this.dataset.id), this);
            });

            // ============================================================
            // AKSI
            // ============================================================
            function rowById(id) {
                return categoryTable.rows().data().toArray().find(r => r.id === id);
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

            function deleteCategory(id) {
                const row = rowById(id);

                confirmAction({
                    title: 'Hapus Kategori?',
                    text: `Kategori "${row ? row.label : ''}" beserta gambarnya akan dihapus. Layanan di dalamnya tidak ikut terhapus, hanya kehilangan tautan kategori.`,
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

            function generateCategories() {
                confirmAction({
                    title: 'Tarik Kategori?',
                    text: `Kategori akan dibuat dari katalog ${kindLabel} yang sudah tersinkron. Kategori yang sudah ada tidak akan tertimpa.`,
                    confirmText: 'Ya, Tarik'
                }, () => {
                    showLoadingIos('Menyusun kategori...');

                    $.ajax({
                        url: routes.generate,
                        type: 'POST',
                        data: {
                            _token: csrfToken
                        },
                        timeout: 120000,
                        success: function(res) {
                            Swal.close();
                            Swal.fire({
                                ...iosConfig,
                                icon: 'success',
                                title: 'Selesai',
                                text: res.message
                            }).then(() => window.location.reload());
                        },
                        error: function(xhr) {
                            Swal.close();
                            swalError(xhr);
                        }
                    });
                });
            }

            // ============================================================
            // FORM
            // ============================================================
            function openCategoryForm(id = null) {
                editingId = id;

                const row = id ? rowById(id) : null;

                $('#catModalTitle').text(id ? 'Ubah Kategori' : 'Tambah Kategori');

                // Nama provider adalah kunci pencocokan, jadi hanya bisa diisi saat dibuat.
                $('#catNameItem').toggleClass('d-none', !!id);
                $('#catNameRow').toggleClass('d-none', !id);
                $('#catCountRow').toggleClass('d-none', !id);

                $('#catName').val(row ? row.name : '');
                $('#catNameValue').text(row ? row.name : '-');
                $('#catCountValue').text(row ? row.services_count : 0);
                $('#catLabel').val(row ? row.label : '');
                $('#catSortOrder').val(row ? row.sort_order : 0);
                $('#catCatalogFilter').val(row ? (row.catalog_filter_id ?? '') : '');
                $('#catIsActive').prop('checked', row ? row.is_active : true);

                mediaField.reset(row ? row.image : null);

                $('#categoryModal').modal('show');
            }

            function saveCategory() {
                const form = new FormData();
                form.append('_token', csrfToken);
                form.append('label', $('#catLabel').val().trim());
                form.append('sort_order', $('#catSortOrder').val() || 0);
                form.append('catalog_filter_id', $('#catCatalogFilter').val() || '');
                form.append('is_active', $('#catIsActive').is(':checked') ? 1 : 0);

                if (!editingId) {
                    const name = $('#catName').val().trim();

                    if (!name) {
                        Swal.fire({
                            ...iosConfig,
                            icon: 'error',
                            title: 'Gagal',
                            text: 'Nama kategori provider wajib diisi.'
                        });
                        return;
                    }

                    form.append('name', name);
                } else {
                    form.append('_method', 'PUT');
                    if (mediaField.isRemoved()) form.append('remove_image', 1);
                }

                const file = mediaField.file();
                if (file) form.append('image', file);

                const btn = $('#btnSaveCategory').prop('disabled', true);

                $.ajax({
                    url: editingId ? `${routes.item}/${editingId}` : routes.store,
                    type: 'POST',
                    data: form,
                    processData: false,
                    contentType: false,
                    success: function(res) {
                        $('#categoryModal').modal('hide');
                        if (typeof toastSuccess === 'function') toastSuccess(res.message);
                        reloadTable(!!editingId);
                    },
                    error: swalError,
                    complete: () => btn.prop('disabled', false)
                });
            }

            // ============================================================
            // INIT
            // ============================================================
            $(document).ready(function() {
                initTable();
                mediaField = MediaField('#categoryMedia', mediaSpec);

                let searchTimer;
                $('#filterSearch').on('keyup', function() {
                    clearTimeout(searchTimer);
                    searchTimer = setTimeout(() => reloadTable(false), 400);
                });

                $('#filterCountry, #filterImage, #filterActive').on('change', () => reloadTable(false));

                $('#btnResetFilter').on('click', function() {
                    $('#filterSearch').val('');
                    $('#filterCountry, #filterImage, #filterActive').val('');
                    reloadTable(false);
                });

                $('#btnSaveCategory').on('click', saveCategory);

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
