@section('title', 'Master Mesin')
<x-app-layout>

    @include('produksi.partials.stage-page-styles')
    @include('produksi.partials.stage-modal-styles')

    @php
        $perms = DB::table('role_permissions')
            ->join('modules', 'role_permissions.module_id', '=', 'modules.id')
            ->where('role_id', auth()->user()->role_id)
            ->where('modules.slug', 'produksi-mesin')
            ->first();
    @endphp

    <div class="container-fluid">
        <div class="header-box d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4">
            <div>
                <h5 class="mb-0 fw-bold">Master Mesin</h5>
                <span class="text-muted small">Daftar mesin Printing &amp; Press — jadi sumber dropdown pada tahap
                    Printing dan Press</span>
            </div>
            <div class="d-flex flex-column flex-sm-row gap-2 mt-3 mt-md-0 btn-group-wrapper">
                @if ($perms->can_create ?? false)
                    <button type="button" class="btn btn-ios-pink-shadow shadow-sm px-3" style="border-radius:10px;"
                        onclick="openForm()">
                        <i class="fa-solid fa-plus me-2"></i> Tambah Mesin
                    </button>
                @endif
                <button type="button" class="btn btn-ios-secondary shadow-sm px-3" style="border-radius:10px;"
                    onclick="loadList()">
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
                            <div class="col-md-6">
                                <label class="form-label small fw-bold text-secondary">Cari</label>
                                <div class="input-group ios-input-group">
                                    <span class="input-group-text bg-transparent border-end-0"><i
                                            class="fa-solid fa-magnifying-glass text-muted"></i></span>
                                    <input type="text" id="filterSearch" class="form-control border-start-0"
                                        placeholder="Kode atau nama mesin...">
                                </div>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold text-secondary">Tipe</label>
                                <select id="filterType" class="form-select ios-input">
                                    <option value="">- Semua Tipe -</option>
                                    <option value="PRINTING">Printing</option>
                                    <option value="PRESS">Press</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold text-secondary">Status</label>
                                <select id="filterStatus" class="form-select ios-input">
                                    <option value="">- Semua Status -</option>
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
                <div class="stats-icon"><i class="fa-solid fa-gears"></i></div>
                <div class="d-flex flex-column">
                    <span class="stats-label">Total Mesin</span>
                    <span class="stats-value"><span id="totalVisible">0</span> <small>unit</small></span>
                </div>
            </div>
        </div>

        {{-- ================= DESKTOP TABLE ================= --}}
        <div class="card border-0 shadow-sm d-none d-md-block" style="border-radius:12px;">
            <div class="card-body p-0">
                <div class="app-datatable-default overflow-auto p-3">
                    <table id="mesinTable" class="display app-data-table default-data-table stage-table w-100">
                        <thead>
                            <tr>
                                <th class="text-center" style="width:4%;">No</th>
                                <th>Kode</th>
                                <th>Nama Mesin</th>
                                <th class="text-center">Tipe</th>
                                <th>Perusahaan</th>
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
        </div>
    </div>

    {{-- ============================================================ --}}
    {{-- MODAL FORM MESIN                                             --}}
    {{-- ============================================================ --}}
    <div class="modal fade modal-ios" id="mesinModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h6 class="modal-title w-100 text-center" id="mesinModalTitle">Tambah Mesin</h6>
                    <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal"
                        aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <div class="form-card">
                        <label class="field-label">Kode Mesin</label>
                        <input type="text" class="form-control" id="fCode" maxlength="50"
                            placeholder="Contoh: PRT-01">
                        <span class="field-hint">Huruf, angka, strip, dan garis bawah. Harus unik.</span>

                        <div class="mt-3">
                            <label class="field-label">Nama Mesin</label>
                            <input type="text" class="form-control" id="fName" maxlength="100"
                                placeholder="Contoh: Printer Epson F9470 #1">
                        </div>

                        <div class="mt-3">
                            <label class="field-label">Tipe</label>
                            <select class="form-select" id="fType">
                                <option value="PRINTING">Printing</option>
                                <option value="PRESS">Press</option>
                            </select>
                            <span class="field-hint">Menentukan mesin ini muncul di tahap Printing atau Press.</span>
                        </div>

                        <div class="mt-3">
                            <label class="field-label">Perusahaan</label>
                            <select class="form-select" id="fCompany">
                                <option value="">- Semua Perusahaan -</option>
                                @foreach ($companies as $c)
                                    <option value="{{ $c->id }}">{{ $c->nama_company }}</option>
                                @endforeach
                            </select>
                            <span class="field-hint">Kosongkan bila mesin dipakai lintas perusahaan.</span>
                        </div>
                    </div>

                    <div class="chk-group">
                        <div class="chk-item">
                            <div class="chk-head">
                                <div class="chk-text">
                                    <div class="chk-label">Mesin Aktif</div>
                                    <div class="chk-help">Mesin nonaktif tidak muncul di dropdown tahap produksi.</div>
                                </div>
                                <label class="ios-switch">
                                    <input type="checkbox" id="fActive" checked>
                                    <span class="slider"></span>
                                </label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-ios-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-ios-pink-shadow" onclick="simpanMesin()">
                        <i class="fa-solid fa-floppy-disk me-1"></i> Simpan
                    </button>
                </div>
            </div>
        </div>
    </div>

    @push('js')
        <script>
            const csrfToken = "{{ csrf_token() }}";
            const routes = {
                index: "{{ route('produksi.mesin.index') }}",
                base: "{{ url('/produksi/mesin') }}",
            };

            const canCreate = {{ $perms->can_create ?? false ? 'true' : 'false' }};
            const canEdit = {{ $perms->can_edit ?? false ? 'true' : 'false' }};
            const canDelete = {{ $perms->can_delete ?? false ? 'true' : 'false' }};

            let mesinTable;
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

            function typePill(type) {
                return type === 'PRESS' ?
                    '<span class="chip">Press</span>' :
                    '<span class="chip blue">Printing</span>';
            }

            function statusPill(active) {
                return active ?
                    '<span class="stage-pill done">Aktif</span>' :
                    '<span class="stage-pill belum">Nonaktif</span>';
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

            // ============================================================
            // DATATABLE
            // ============================================================
            function initTable() {
                mesinTable = $('#mesinTable').DataTable({
                    data: [],
                    columns: [{
                            data: null,
                            className: 'text-center',
                            orderable: false,
                            render: (d, t, r, m) => m.row + 1
                        },
                        {
                            data: 'code',
                            className: 'fw-bold text-pink-brand',
                            render: (d) => esc(d) || '-'
                        },
                        {
                            data: 'name',
                            render: (d) => esc(d) || '-'
                        },
                        {
                            data: 'type',
                            className: 'text-center',
                            render: (d) => typePill(d)
                        },
                        {
                            data: 'company',
                            render: (d) => d ? esc(d.nama_company) :
                                '<span class="text-muted">Semua Perusahaan</span>'
                        },
                        {
                            data: 'is_active',
                            className: 'text-center',
                            render: (d) => statusPill(d)
                        },
                        {
                            data: null,
                            className: 'text-center',
                            orderable: false,
                            render: (d, t, row) => actionsHtml(row)
                        }
                    ],
                    order: [],
                    dom: 'lrtip',
                    language: {
                        emptyTable: 'Belum ada mesin. Klik "Tambah Mesin" untuk mulai.',
                        zeroRecords: 'Mesin tidak ditemukan',
                        info: 'Menampilkan _START_-_END_ dari _TOTAL_ data',
                        infoEmpty: 'Menampilkan 0 data',
                        lengthMenu: 'Tampilkan _MENU_ data',
                        paginate: {
                            previous: '<i class="fa-solid fa-chevron-left"></i>',
                            next: '<i class="fa-solid fa-chevron-right"></i>'
                        }
                    },
                    drawCallback: function() {
                        renderMobileCards(this.api().rows({
                            filter: 'applied'
                        }).data());
                    }
                });
            }

            function actionsHtml(row) {
                let html = '<div class="d-flex justify-content-center align-items-center gap-1">';

                if (canEdit) {
                    html += `<button type="button" class="icon-action text-primary" title="Ubah"
                                onclick='openForm(${JSON.stringify(row)})'><i class="fa-solid fa-pen-to-square"></i></button>`;
                }

                if (canDelete) {
                    html += `<button type="button" class="icon-action text-danger" title="Hapus"
                                onclick="hapusMesin(${row.id}, '${esc(row.name)}')"><i class="fa-solid fa-trash"></i></button>`;
                }

                return html + '</div>';
            }

            function loadList() {
                $.ajax({
                    url: routes.index,
                    type: 'GET',
                    data: {
                        q: $('#filterSearch').val(),
                        type: $('#filterType').val(),
                        status: $('#filterStatus').val(),
                    },
                    headers: {
                        'Accept': 'application/json'
                    },
                    success: function(res) {
                        const rows = res.data || [];
                        mesinTable.clear().rows.add(rows).draw();
                        $('#totalVisible').text((res.total ?? rows.length).toLocaleString('id-ID'));
                    },
                    error: function() {
                        mesinTable.clear().draw();
                        Swal.fire({
                            ...iosConfig,
                            icon: 'error',
                            title: 'Gagal',
                            text: 'Gagal memuat daftar mesin.'
                        });
                    }
                });
            }

            function renderMobileCards(data) {
                const container = $('#cardListContainer').empty();
                if (data.length === 0) {
                    container.append(
                        '<div class="col-12 text-center py-5 text-muted">Belum ada mesin</div>');
                    return;
                }

                data.each(function(r) {
                    let actions = '';

                    if (canEdit) {
                        actions += `<button type="button" class="btn btn-ios-secondary"
                                        onclick='openForm(${JSON.stringify(r)})'>
                                        <i class="fa-solid fa-pen-to-square me-1"></i> Ubah
                                    </button>`;
                    }

                    if (canDelete) {
                        actions += `<button type="button" class="btn btn-ios-danger btn-icon"
                                        onclick="hapusMesin(${r.id}, '${esc(r.name)}')"><i class="fa-solid fa-trash"></i></button>`;
                    }

                    container.append(`
                        <div class="col-12">
                            <div class="card mobile-task-card">
                                <div class="card-body p-3">
                                    <div class="d-flex align-items-center justify-content-between mb-2 pb-2 border-bottom">
                                        <span class="fw-bold text-pink-brand" style="font-size:14px;">${esc(r.code)}</span>
                                        ${statusPill(r.is_active)}
                                    </div>
                                    <div class="mtc-row"><span class="mtc-key">Nama Mesin</span><span class="mtc-val">${esc(r.name)}</span></div>
                                    <div class="mtc-row align-items-center"><span class="mtc-key">Tipe</span><span>${typePill(r.type)}</span></div>
                                    <div class="mtc-row"><span class="mtc-key">Perusahaan</span><span class="mtc-val">${r.company ? esc(r.company.nama_company) : 'Semua'}</span></div>
                                    ${actions ? `<div class="mtc-actions">${actions}</div>` : ''}
                                </div>
                            </div>
                        </div>`);
                });
            }

            // ============================================================
            // FORM
            // ============================================================
            function openForm(row) {
                editingId = row?.id ?? null;

                $('#mesinModalTitle').text(editingId ? 'Ubah Mesin' : 'Tambah Mesin');
                $('#fCode').val(row?.code || '');
                $('#fName').val(row?.name || '');
                $('#fType').val(row?.type || 'PRINTING');
                $('#fCompany').val(row?.company_id || '');
                $('#fActive').prop('checked', row ? !!row.is_active : true);

                $('#mesinModal').modal('show');
            }

            function simpanMesin() {
                const code = ($('#fCode').val() || '').trim();
                const name = ($('#fName').val() || '').trim();

                if (!code || !name) {
                    Swal.fire({
                        ...iosConfig,
                        icon: 'warning',
                        title: 'Belum Lengkap',
                        text: 'Kode dan nama mesin wajib diisi.'
                    });
                    return;
                }

                const payload = {
                    _token: csrfToken,
                    code: code,
                    name: name,
                    type: $('#fType').val(),
                    company_id: $('#fCompany').val() || null,
                    is_active: $('#fActive').is(':checked') ? 1 : 0,
                };

                if (editingId) payload._method = 'PUT';

                $.ajax({
                    url: editingId ? `${routes.base}/${editingId}` : `${routes.base}`,
                    type: 'POST',
                    data: payload,
                    success: function(res) {
                        $('#mesinModal').modal('hide');
                        Swal.fire({
                            ...iosConfig,
                            icon: 'success',
                            title: 'Berhasil',
                            text: res.message,
                            timer: 1500,
                            showConfirmButton: false
                        }).then(loadList);
                    },
                    error: (xhr) => swalError(xhr)
                });
            }

            function hapusMesin(id, nama) {
                confirmAction({
                    title: 'Hapus Mesin?',
                    text: `${nama} akan dihapus. Kalau mesin sudah pernah dipakai pada batch produksi, mesin hanya akan dinonaktifkan.`,
                    confirmText: 'Ya, Hapus',
                    isDanger: true
                }, () => {
                    $.ajax({
                        url: `${routes.base}/${id}`,
                        type: 'POST',
                        data: {
                            _token: csrfToken,
                            _method: 'DELETE'
                        },
                        success: function(res) {
                            Swal.fire({
                                ...iosConfig,
                                icon: 'success',
                                title: 'Berhasil',
                                text: res.message,
                                timer: 1800,
                                showConfirmButton: false
                            }).then(loadList);
                        },
                        error: (xhr) => swalError(xhr)
                    });
                });
            }

            // ============================================================
            // INIT
            // ============================================================
            $(document).ready(function() {
                initTable();
                loadList();

                let searchTimer;
                $('#filterSearch').on('keyup', function() {
                    clearTimeout(searchTimer);
                    searchTimer = setTimeout(loadList, 400);
                });

                $('#filterType, #filterStatus').on('change', loadList);

                $('#btnResetFilter').on('click', function() {
                    $('#filterSearch').val('');
                    $('#filterType, #filterStatus').val('');
                    loadList();
                });
            });
        </script>
    @endpush
</x-app-layout>
