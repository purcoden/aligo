@section('title', 'Informasi & Berita')
<x-app-layout>

    @include('vipayment.partials.table-styles')
    @include('vipayment.partials.modal-styles')
    @include('partials.media-field-styles')

    @php
        $perms = DB::table('role_permissions')
            ->join('modules', 'role_permissions.module_id', '=', 'modules.id')
            ->where('role_id', auth()->user()->role_id)
            ->where('modules.slug', 'articles')
            ->first();
    @endphp

    <div class="container-fluid">
        <div class="header-box d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4">
            <div>
                <h5 class="mb-0 fw-bold">Informasi & Berita</h5>
                <span class="text-muted small">
                    Artikel yang tampil di halaman "Informasi & Berita" storefront — urutan tampil mengikuti prioritas
                </span>
            </div>
            <div class="d-flex flex-column flex-sm-row gap-2 mt-3 mt-md-0 btn-group-wrapper">
                @if ($perms->can_create ?? false)
                    <button type="button" class="btn btn-ios-pink-shadow shadow-sm px-3" style="border-radius:10px;"
                        data-action="open-article-form">
                        <i class="fa-solid fa-plus me-2"></i> Tambah Artikel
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
                            <div class="col-md-8">
                                <label class="form-label small fw-bold text-secondary">Cari</label>
                                <div class="input-group ios-input-group">
                                    <span class="input-group-text bg-transparent border-end-0"><i
                                            class="fa-solid fa-magnifying-glass text-muted"></i></span>
                                    <input type="text" id="filterSearch" class="form-control border-start-0"
                                        placeholder="Judul artikel atau kategori...">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold text-secondary">Status</label>
                                <select id="filterActive" class="form-select ios-input">
                                    <option value="">- Semua Status -</option>
                                    <option value="1">Active</option>
                                    <option value="0">Inactive</option>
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
                <div class="stats-icon"><i class="fa-solid fa-newspaper"></i></div>
                <div class="d-flex flex-column">
                    <span class="stats-label">Artikel Terfilter</span>
                    <span class="stats-value"><span id="totalVisible">0</span> <small>artikel</small></span>
                </div>
            </div>
        </div>

        {{-- ================= DESKTOP TABLE ================= --}}
        <div class="card border-0 shadow-sm d-none d-md-block" style="border-radius:12px;">
            <div class="card-body p-0">
                <div class="app-datatable-default overflow-auto p-3">
                    <table id="articleTable" class="display app-data-table default-data-table service-table w-100">
                        <thead>
                            <tr>
                                <th class="text-center" style="width:4%;">No</th>
                                <th class="text-center">Gambar</th>
                                <th>Judul</th>
                                <th>Kategori</th>
                                <th>Terbit</th>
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

    @include('articles.partials.modals')

    @push('js')
        @include('partials.media-field-script')

        <script nonce="{{ request()->attributes->get('csp_nonce') }}">
            const csrfToken = "{{ csrf_token() }}";
            const routes = {
                index: "{{ route('articles.index') }}",
                store: "{{ route('articles.store') }}",
                item: "{{ url('/admin/articles') }}",
            };

            const mediaSpec = {
                width: {{ $spec['width'] }},
                height: {{ $spec['height'] }},
                maxKb: {{ $spec['max_kb'] }},
            };

            const ogMediaSpec = {
                width: {{ $ogSpec['width'] }},
                height: {{ $ogSpec['height'] }},
                maxKb: {{ $ogSpec['max_kb'] }},
            };

            const canEdit = {{ $perms->can_edit ?? false ? 'true' : 'false' }};
            const canDelete = {{ $perms->can_delete ?? false ? 'true' : 'false' }};

            let articleTable;
            let mediaField;
            let ogMediaField;
            let editingId = null;
            let rowCount = 0;

            // ============================================================
            // SAFE LOADING SYSTEM
            // ============================================================
            function showLoading(msg = '') {
                if (typeof iosShowLoading === 'function') {
                    iosShowLoading(msg);
                } else if (typeof showIosLoading === 'function') {
                    showIosLoading(msg);
                } else if (typeof iosLoading === 'function') {
                    iosLoading(true, msg);
                } else if (typeof Swal !== 'undefined' && Swal.isVisible && Swal.isVisible()) {
                    Swal.showLoading();
                }
            }

            function hideLoading() {
                if (typeof iosHideLoading === 'function') {
                    iosHideLoading();
                } else if (typeof hideIosLoading === 'function') {
                    hideIosLoading();
                } else if (typeof iosLoading === 'function') {
                    iosLoading(false);
                } else if (typeof Swal !== 'undefined') {
                    Swal.close();
                }
            }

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
                    '<span class="stage-pill available">Active</span>' :
                    '<span class="stage-pill empty">Inactive</span>';
            }

            function currentFilters() {
                return {
                    q: $('#filterSearch').val(),
                    active: $('#filterActive').val(),
                };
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
                articleTable.ajax.reload(null, !keepPage);
            }

            // ============================================================
            // DATATABLE
            // ============================================================
            function initTable() {
                articleTable = $('#articleTable').DataTable({
                    serverSide: true,
                    processing: true,
                    searching: false,
                    ordering: false,
                    dom: 'lrtip',
                    pageLength: 25,
                    lengthMenu: [25, 50, 100],
                    ajax: {
                        url: routes.index,
                        type: 'GET',
                        headers: {
                            'Accept': 'application/json'
                        },
                        data: d => Object.assign(d, currentFilters()),
                        dataSrc: function(json) {
                            rowCount = json.recordsTotal;
                            $('#totalVisible').text(Number(json.recordsFiltered).toLocaleString('id-ID'));
                            return json.data;
                        },
                        error: function() {
                            Swal.fire({
                                ...iosConfig,
                                icon: 'error',
                                title: 'Gagal',
                                text: 'Gagal memuat daftar artikel.'
                            });
                        }
                    },
                    columns: [{
                            data: null,
                            className: 'text-center',
                            render: (d, t, r, m) => (m.settings._iDisplayStart || 0) + m.row + 1
                        },
                        {
                            data: null,
                            className: 'text-center',
                            render: (d, t, row) => thumbHtml(row)
                        },
                        {
                            data: 'title',
                            className: 'col-name fw-semibold',
                            render: (d) => esc(d)
                        },
                        {
                            data: 'category',
                            render: (d) => `<span class="badge bg-light text-dark border">${esc(d)}</span>`
                        },
                        {
                            data: 'published_at',
                            render: (d) => d ? esc(d) : '-'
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
                        emptyTable: 'Belum ada artikel. Tambahkan artikel pertama Anda.',
                        zeroRecords: 'Artikel tidak ditemukan',
                        info: 'Menampilkan _START_-_END_ dari _TOTAL_ artikel',
                        infoEmpty: 'Menampilkan 0 artikel',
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
                    `<img src="${esc(row.thumb)}" class="row-thumb banner" alt="${esc(row.title)}" loading="lazy" role="button" data-action="preview-article" data-id="${row.id}">` :
                    '<span class="thumb-empty row-thumb banner"><i class="fa-regular fa-image"></i></span>';
            }

            function orderHtml(row) {
                const disabled = canEdit ? '' : 'disabled';
                return `<div class="order-control">
                        <button type="button" class="btn-order" title="Naikkan" ${disabled} data-action="move-article" data-id="${row.id}" data-dir="up"><i class="fa-solid fa-chevron-up"></i></button>
                        <span class="order-value">${row.priority}</span>
                        <button type="button" class="btn-order" title="Turunkan" ${disabled} data-action="move-article" data-id="${row.id}" data-dir="down"><i class="fa-solid fa-chevron-down"></i></button>
                    </div>`;
            }

            function toggleHtml(row) {
                const disabled = canEdit ? '' : 'disabled';
                return `<div class="form-check form-switch d-flex justify-content-center m-0">
                        <input class="form-check-input" type="checkbox" ${row.is_active ? 'checked' : ''} ${disabled} data-change-action="toggle-active" data-id="${row.id}">
                    </div>`;
            }

            function actionsHtml(row) {
                const view = row.detail_url ?
                    `<a href="${esc(row.detail_url)}" target="_blank" rel="noopener noreferrer" class="icon-action text-secondary" title="Lihat di Storefront" aria-label="Lihat di Storefront"><i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i></a>` :
                    '';
                const edit = canEdit ?
                    `<button type="button" class="icon-action text-primary" title="Ubah" data-action="open-article-form" data-id="${row.id}"><i class="fa-solid fa-pen"></i></button>` :
                    '';
                const remove = canDelete ?
                    `<button type="button" class="icon-action text-danger" title="Hapus" data-action="delete-article" data-id="${row.id}"><i class="fa-solid fa-trash"></i></button>` :
                    '';

                return `<button type="button" class="icon-action text-secondary" title="Pratinjau" data-action="preview-article" data-id="${row.id}"><i class="fa-solid fa-eye"></i></button>${view}${edit}${remove}`;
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
                    container.append('<div class="col-12 text-center py-5 text-muted">Artikel tidak ditemukan</div>');
                    $('#mobilePager').empty();
                    return;
                }

                data.each(function(r) {
                    container.append(`
                    <div class="col-12">
                        <div class="card mobile-task-card">
                            <div class="card-body p-3">
                                <div class="d-flex align-items-center justify-content-between mb-2 pb-2 border-bottom">
                                    <span class="fw-semibold" style="font-size:13px;">${esc(r.title)}</span>
                                    ${statusPill(r.is_active)}
                                </div>
                                ${r.thumb ? `<img src="${esc(r.thumb)}" class="w-100 mb-2" style="border-radius:10px;" alt="${esc(r.title)}" loading="lazy">` : ''}
                                <div class="mtc-row"><span class="mtc-key">Kategori</span><span class="mtc-val">${esc(r.category)}</span></div>
                                <div class="mtc-row"><span class="mtc-key">Terbit</span><span class="mtc-val">${r.published_at ? esc(r.published_at) : '-'}</span></div>
                                <div class="mtc-row align-items-center"><span class="mtc-key">Prioritas</span><span>${orderHtml(r)}</span></div>
                                <div class="mtc-row align-items-center"><span class="mtc-key">Status</span><span>${toggleHtml(r)}</span></div>
                                <div class="mtc-actions">
                                    <button type="button" class="btn btn-ios-secondary" data-action="preview-article" data-id="${r.id}"><i class="fa-solid fa-eye me-1"></i> Pratinjau</button>
                                    ${canEdit ? `<button type="button" class="btn btn-ios-pink-shadow" data-action="open-article-form" data-id="${r.id}"><i class="fa-solid fa-pen me-1"></i> Ubah</button>` : ''}
                                </div>
                            </div>
                        </div>
                    </div>`);
                });

                const info = api.page.info();
                $('#mobilePager').html(
                    `
                <button type="button" class="btn btn-ios-secondary px-3" ${info.page === 0 ? 'disabled' : ''} data-action="article-page" data-page="previous"><i class="fa-solid fa-chevron-left"></i></button>
                <span class="text-muted small">Halaman ${info.page + 1} dari ${Math.max(info.pages, 1)}</span>
                <button type="button" class="btn btn-ios-secondary px-3" ${info.page + 1 >= info.pages ? 'disabled' : ''} data-action="article-page" data-page="next"><i class="fa-solid fa-chevron-right"></i></button>`
                    );
            }

            $(document).on('click', '[data-action="open-article-form"]', function() {
                openArticleForm(this.dataset.id ? Number(this.dataset.id) : undefined);
            });
            $(document).on('click', '[data-action="reload-table"]', () => reloadTable());
            $(document).on('click', '[data-action="preview-article"]', function() {
                previewArticle(Number(this.dataset.id));
            });
            $(document).on('click', '[data-action="move-article"]', function() {
                moveArticle(Number(this.dataset.id), this.dataset.dir);
            });
            $(document).on('click', '[data-action="delete-article"]', function() {
                deleteArticle(Number(this.dataset.id));
            });
            $(document).on('click', '[data-action="article-page"]', function() {
                if (articleTable) articleTable.page(this.dataset.page).draw('page');
            });
            $(document).on('change', '[data-change-action="toggle-active"]', function() {
                toggleActive(Number(this.dataset.id), this);
            });

            // ============================================================
            // AKSI BARIS
            // ============================================================
            function rowById(id) {
                return articleTable.rows().data().toArray().find(r => r.id === id);
            }

            function previewArticle(id) {
                const row = rowById(id);
                if (!row || !row.image) return;

                $('#atPreviewTitle').text(row.title);
                $('#atPreviewImage').attr('src', row.image);
                $('#articlePreviewModal').modal('show');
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

            function moveArticle(id, direction) {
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

            function deleteArticle(id) {
                const row = rowById(id);

                confirmAction({
                    title: 'Hapus Artikel?',
                    text: `Artikel "${row ? row.title : ''}" beserta gambarnya akan dihapus permanen.`,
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

            // ============================================================
            // FORM & SAVE
            // ============================================================
            function openArticleForm(id = null) {
                editingId = id;

                if (!id) {
                    $('#articleModalTitle').text('Tambah Artikel');
                    $('#atTitle').val('');
                    $('#atCategory').val('');
                    $('#atExcerpt').val('');
                    $('#atBody').val('');
                    updateBodyWordCount();
                    $('#atMetaTitle').val('');
                    $('#atMetaDescription').val('');
                    $('#atPublishedAt').val(new Date().toISOString().slice(0, 10));
                    $('#atPriority').val(rowCount + 1);
                    $('#atIsActive').prop('checked', true);
                    $('#atPriorityHint').text('Kosongkan bila ingin artikel diletakkan di urutan terakhir.');
                    mediaField.reset(null);
                    ogMediaField.reset(null);
                    $('#articleModal').modal('show');
                    return;
                }

                // Data lengkap (body, meta) tidak ikut di payload datatable —
                // ditarik terpisah lewat GET /admin/articles/{id} supaya
                // payload listing tetap ringan untuk daftar yang panjang.
                showLoading('Memuat data artikel...');

                $.ajax({
                    url: `${routes.item}/${id}`,
                    type: 'GET',
                    success: function(res) {
                        const row = res.data;
                        $('#articleModalTitle').text('Ubah Artikel');
                        $('#atTitle').val(row.title);
                        $('#atCategory').val(row.category);
                        $('#atExcerpt').val(row.excerpt);
                        $('#atBody').val(row.body);
                        updateBodyWordCount();
                        $('#atMetaTitle').val(row.meta_title || '');
                        $('#atMetaDescription').val(row.meta_description || '');
                        $('#atPublishedAt').val(row.published_at || '');
                        $('#atPriority').val(row.priority);
                        $('#atIsActive').prop('checked', row.is_active);
                        $('#atPriorityHint').text('Mengubah angka ini akan menggeser artikel lain.');
                        mediaField.reset(row.image);
                        ogMediaField.reset(row.og_image);
                        $('#articleModal').modal('show');
                    },
                    error: swalError,
                    complete: function() {
                        hideLoading();
                    }
                });
            }

            function saveArticle() {
                let file = null;
                if (typeof mediaField.file === 'function') file = mediaField.file();
                if (!file && typeof mediaField.getFile === 'function') file = mediaField.getFile();

                if (!editingId && !file) {
                    if (typeof mediaField.showError === 'function') {
                        mediaField.showError('Gambar utama wajib diunggah.');
                    } else {
                        Swal.fire({
                            ...iosConfig,
                            icon: 'warning',
                            title: 'Perhatian',
                            text: 'Gambar utama wajib diunggah.'
                        });
                    }
                    return;
                }

                let ogFile = null;
                if (typeof ogMediaField.file === 'function') ogFile = ogMediaField.file();
                if (!ogFile && typeof ogMediaField.getFile === 'function') ogFile = ogMediaField.getFile();

                const form = new FormData();
                form.append('_token', csrfToken);
                form.append('title', $('#atTitle').val().trim());
                form.append('category', $('#atCategory').val().trim());
                form.append('excerpt', $('#atExcerpt').val().trim());
                form.append('body', $('#atBody').val());
                form.append('meta_title', $('#atMetaTitle').val().trim());
                form.append('meta_description', $('#atMetaDescription').val().trim());
                form.append('published_at', $('#atPublishedAt').val());
                form.append('priority', $('#atPriority').val() || '');
                form.append('is_active', $('#atIsActive').is(':checked') ? 1 : 0);

                if (file) form.append('image', file);
                if (ogFile) form.append('og_image', ogFile);

                if (editingId) {
                    form.append('_method', 'PUT');
                }

                const btn = $('#btnSaveArticle').prop('disabled', true);
                showLoading('');

                $.ajax({
                    url: editingId ? `${routes.item}/${editingId}` : routes.store,
                    type: 'POST',
                    data: form,
                    processData: false,
                    contentType: false,
                    success: function(res) {
                        $('#articleModal').modal('hide');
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

            // ============================================================
            // INIT
            // ============================================================
            $(document).ready(function() {
                initTable();
                mediaField = MediaField('#articleMedia', mediaSpec);
                ogMediaField = MediaField('#articleOgMedia', ogMediaSpec);

                let searchTimer;
                $('#filterSearch').on('keyup', function() {
                    clearTimeout(searchTimer);
                    searchTimer = setTimeout(() => reloadTable(false), 400);
                });

                $('#filterActive').on('change', () => reloadTable(false));

                $('#btnResetFilter').on('click', function() {
                    $('#filterSearch').val('');
                    $('#filterActive').val('');
                    reloadTable(false);
                });

                const MAX_BODY_WORDS = 2000;
                function countBodyWords(html) {
                    const plain = String(html || '').replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim();
                    return plain ? plain.split(' ').length : 0;
                }
                function updateBodyWordCount() {
                    const el = $('#atBodyWordCount');
                    if (!el.length) return;
                    const count = countBodyWords($('#atBody').val());
                    el.text(`${count.toLocaleString('id-ID')} / 2.000 kata`);
                    el.toggleClass('text-danger', count > MAX_BODY_WORDS).toggleClass('text-muted', count <= MAX_BODY_WORDS);
                }
                window.updateBodyWordCount = updateBodyWordCount;
                $('#atBody').on('input', updateBodyWordCount);

                $('#btnSaveArticle').on('click', function () {
                    const words = countBodyWords($('#atBody').val());
                    if (words > MAX_BODY_WORDS) {
                        Swal.fire({
                            icon: 'warning',
                            title: 'Artikel Terlalu Panjang',
                            text: `Isi artikel maksimal 2.000 kata (saat ini ${words.toLocaleString('id-ID')} kata).`,
                        });
                        return;
                    }
                    saveArticle();
                });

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
