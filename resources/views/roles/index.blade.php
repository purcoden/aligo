@section('title', 'Hak Akses')
<x-app-layout>

    @include('produksi.partials.stage-page-styles')
    @include('produksi.partials.stage-modal-styles')

    @php
        $rolePerms = DB::table('role_permissions')
            ->join('modules', 'role_permissions.module_id', '=', 'modules.id')
            ->where('role_id', auth()->user()->role_id)
            ->where('modules.slug', 'roles')
            ->first();
    @endphp

    <div class="container-fluid">
        <div class="header-box d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4">
            <div>
                <h5 class="mb-0 fw-bold">Hak Akses</h5>
                <span class="text-muted small">Atur role beserta hak akses tiap modul sistem</span>
            </div>
            <div class="d-flex flex-column flex-sm-row gap-2 mt-3 mt-md-0 btn-group-wrapper">
                <button type="button" id="btnDeleteSelected" class="btn btn-ios-danger d-none align-items-center shadow-sm px-3"
                    style="border-radius:10px;" data-action="bulk-delete">
                    <i class="fa-solid fa-trash-can me-2"></i>
                    <span class="text-nowrap">Hapus (<span id="selectedCount">0</span>)</span>
                </button>
                <button type="button" class="btn btn-ios-pink-shadow shadow-sm px-3" style="border-radius:10px;"
                    data-action="add-role">
                    <i class="fa-solid fa-plus me-2"></i> Tambah Role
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
                                    <input type="text" id="roleSearch" class="form-control border-start-0"
                                        placeholder="Nama role...">
                                </div>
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
                <div class="stats-icon"><i class="fa-solid fa-user-shield"></i></div>
                <div class="d-flex flex-column">
                    <span class="stats-label">Total Role</span>
                    <span class="stats-value"><span id="totalVisible">0</span> <small>role</small></span>
                </div>
            </div>
        </div>

        {{-- ================= DESKTOP TABLE ================= --}}
        <div class="card border-0 shadow-sm d-none d-md-block" style="border-radius:12px;">
            <div class="card-body p-0">
                <div class="app-datatable-default overflow-auto p-3">
                    <table id="roleTable" class="display app-data-table default-data-table stage-table w-100">
                        <thead>
                            <tr>
                                <th style="width:2%;"><input type="checkbox" class="form-check-input" id="selectAllRows"></th>
                                <th class="text-center" style="width:5%;">No</th>
                                <th>Nama Role</th>
                                <th class="text-center">Total User</th>
                                <th class="text-center">Dibuat</th>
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
    {{-- MODAL FORM ROLE                                              --}}
    {{-- ============================================================ --}}
    <div class="modal fade modal-ios" id="roleModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <form id="roleForm" method="POST">
                    @csrf
                    <div id="roleMethodPlaceholder"></div>

                    <div class="modal-header">
                        <h6 class="modal-title w-100 text-center" id="roleModalTitle">Manajemen Role</h6>
                        <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>

                    <div class="modal-body">
                        <div class="form-card">
                            <label class="field-label">Nama Role</label>
                            <input type="text" name="name" id="in_role_name" class="form-control"
                                placeholder="misal: admin gudang" required>
                        </div>

                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <label class="field-label mb-0">Hak Akses Modul</label>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="checkAllGlobal">
                                <label class="form-check-label text-primary small" for="checkAllGlobal">Pilih Semua</label>
                            </div>
                        </div>

                        <div class="form-card p-0" style="overflow:hidden;">
                            <div class="table-responsive" style="max-height: 280px;">
                                <table class="table table-sm table-hover align-middle mb-0" id="permissionTable">
                                    <thead class="bg-light">
                                        <tr style="font-size: 11px; text-transform: uppercase; color: #6e6e73;">
                                            <th class="ps-3 py-2">Modul</th>
                                            <th class="text-center">Read</th>
                                            <th class="text-center">Write</th>
                                            <th class="text-center">Edit</th>
                                            <th class="text-center">Delete</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($modules as $module)
                                            <tr>
                                                <td class="ps-3 fw-medium" style="font-size: 14px;">{{ $module->name }}</td>
                                                <td class="text-center">
                                                    <input type="checkbox" name="permissions[{{ $module->id }}][view]"
                                                        class="form-check-input check-item perm-check-{{ $module->id }}-view"
                                                        value="1">
                                                </td>
                                                <td class="text-center">
                                                    <input type="checkbox" name="permissions[{{ $module->id }}][create]"
                                                        class="form-check-input check-item perm-check-{{ $module->id }}-create"
                                                        value="1">
                                                </td>
                                                <td class="text-center">
                                                    <input type="checkbox" name="permissions[{{ $module->id }}][edit]"
                                                        class="form-check-input check-item perm-check-{{ $module->id }}-edit"
                                                        value="1">
                                                </td>
                                                <td class="text-center">
                                                    <input type="checkbox" name="permissions[{{ $module->id }}][delete]"
                                                        class="form-check-input check-item perm-check-{{ $module->id }}-delete"
                                                        value="1">
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <div class="modal-footer">
                        <button type="button" class="btn btn-ios-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-ios-pink-shadow">
                            <i class="fa-solid fa-floppy-disk me-1"></i> Simpan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    @push('js')
        <script nonce="{{ request()->attributes->get('csp_nonce') }}">
            const rolePerms = {
                canCreate: {{ $rolePerms->can_create ?? false ? 'true' : 'false' }},
                canEdit: {{ $rolePerms->can_edit ?? false ? 'true' : 'false' }},
                canDelete: {{ $rolePerms->can_delete ?? false ? 'true' : 'false' }},
            };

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

            let roleTable;

            $(function() {
                const dataSet = {!! json_encode(
                    $roles->map(
                        fn($r) => [
                            'id' => $r->id,
                            'name' => $r->name,
                            'users_count' => $r->users_count ?? 0,
                            'created_at' => $r->created_at ? $r->created_at->format('d/m/Y') : '-',
                        ],
                    ),
                    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP,
                ) !!};

                roleTable = $('#roleTable').DataTable({
                    data: dataSet,
                    columns: [{
                            data: 'id',
                            orderable: false,
                            render: (id) => `<input type="checkbox" class="form-check-input row-checkbox" value="${id}">`
                        },
                        {
                            data: null,
                            className: 'text-center',
                            orderable: false,
                            render: (d, t, r, m) => m.row + 1
                        },
                        {
                            data: 'name',
                            className: 'fw-bold',
                            render: (d, type) => type === 'display' ? esc(d) : d
                        },
                        {
                            data: 'users_count',
                            className: 'text-center',
                            render: (data) => `<span class="chip blue">${data ?? 0} user</span>`
                        },
                        {
                            data: 'created_at',
                            className: 'text-center'
                        },
                        {
                            data: null,
                            orderable: false,
                            className: 'text-center',
                            render: (r) => actionsHtml(r)
                        }
                    ],
                    order: [],
                    dom: 'lrtip',
                    language: {
                        emptyTable: 'Belum ada role. Klik "Tambah Role" untuk mulai.',
                        zeroRecords: 'Role tidak ditemukan',
                        info: 'Menampilkan _START_-_END_ dari _TOTAL_ data',
                        infoEmpty: 'Menampilkan 0 data',
                        lengthMenu: 'Tampilkan _MENU_ data',
                        paginate: {
                            previous: '<i class="fa-solid fa-chevron-left"></i>',
                            next: '<i class="fa-solid fa-chevron-right"></i>'
                        }
                    },
                    drawCallback: function() {
                        $('#totalVisible').text(this.api().rows({
                            filter: 'applied'
                        }).data().length.toLocaleString('id-ID'));
                        renderMobileCards(this.api().rows({
                            filter: 'applied'
                        }).data());
                    }
                });

                function actionsHtml(r) {
                    let html = '<div class="d-flex justify-content-center align-items-center gap-1">';
                    if (rolePerms.canEdit) {
                        html += `<button type="button" class="icon-action text-primary" title="Ubah" data-action="edit-role" data-id="${r.id}"><i class="fa-solid fa-pen-to-square"></i></button>`;
                    }
                    if (rolePerms.canDelete) {
                        html += `<button type="button" class="icon-action text-danger" title="Hapus" data-role-id="${esc(r.id)}" data-role-name="${esc(r.name)}"><i class="fa-solid fa-trash js-role-delete-icon"></i></button>`;
                    }
                    return html + '</div>';
                }

                function renderMobileCards(data) {
                    const container = $('#cardListContainer').empty();
                    if (data.length === 0) {
                        container.append('<div class="col-12 text-center py-5 text-muted">Belum ada role</div>');
                        return;
                    }
                    data.each(function(r) {
                        let actions = '';
                        if (rolePerms.canEdit) {
                            actions += `<button type="button" class="btn btn-ios-secondary" data-action="edit-role" data-id="${r.id}">
                                            <i class="fa-solid fa-pen-to-square me-1"></i> Ubah</button>`;
                        }
                        if (rolePerms.canDelete) {
                            actions += `<button type="button" class="btn btn-ios-danger btn-icon" data-role-id="${esc(r.id)}" data-role-name="${esc(r.name)}">
                                            <i class="fa-solid fa-trash"></i></button>`;
                        }
                        container.append(`
                            <div class="col-12">
                                <div class="card mobile-task-card">
                                    <div class="card-body p-3">
                                        <div class="d-flex align-items-center justify-content-between mb-2 pb-2 border-bottom">
                                            <span class="fw-bold text-pink-brand" style="font-size:14px;">${esc(r.name)}</span>
                                            <span class="chip blue">${r.users_count ?? 0} user</span>
                                        </div>
                                        <div class="mtc-row"><span class="mtc-key">Dibuat</span><span class="mtc-val">${esc(r.created_at)}</span></div>
                                        ${actions ? `<div class="mtc-actions">${actions}</div>` : ''}
                                    </div>
                                </div>
                            </div>`);
                    });
                }

                // Delegated handler: nama role tidak pernah disisipkan ke atribut JavaScript inline.
                $(document).on('click', '[data-role-id][data-role-name]', function() {
                    confirmDeleteRole(Number(this.dataset.roleId), this.dataset.roleName);
                });
                $(document).on('click', '[data-action="bulk-delete"]', () => bulkDelete());
                $(document).on('click', '[data-action="add-role"]', () => addRole());
                $(document).on('click', '[data-action="edit-role"]', function() {
                    editRole(Number(this.dataset.id));
                });

                $('#selectAllRows').on('click', function() {
                    $('.row-checkbox').prop('checked', this.checked);
                    updateBulkBtn();
                });
                $('#roleTable tbody').on('change', '.row-checkbox', updateBulkBtn);

                function updateBulkBtn() {
                    const count = $('.row-checkbox:checked').length;
                    $('#btnDeleteSelected').toggleClass('d-none', count === 0).find('#selectedCount').text(count);
                }

                $('#checkAllGlobal').on('change', function() {
                    $('#roleModal .check-item').prop('checked', this.checked);
                });

                let searchTimer;
                $('#roleSearch').on('keyup', function() {
                    clearTimeout(searchTimer);
                    searchTimer = setTimeout(() => roleTable.search($('#roleSearch').val()).draw(), 300);
                });

                $('#btnResetFilter').on('click', function() {
                    $('#roleSearch').val('');
                    roleTable.search('').draw();
                });

                @if (session('success'))
                    toastSuccess("{{ session('success') }}");
                @endif
            });

            /* --- FUNGSI GLOBAL --- */
            function addRole() {
                if (!rolePerms.canCreate) {
                    Swal.fire({
                        ...iosConfig,
                        icon: 'error',
                        title: 'Akses Ditolak',
                        text: 'Anda tidak memiliki izin menambah role.'
                    });
                    return;
                }

                $('#roleForm')[0].reset();
                $('#roleMethodPlaceholder').html('');
                $('#roleModalTitle').text('Tambah Role Baru');
                $('#roleForm').attr('action', "{{ route('roles.store') }}");
                $('#roleModal').modal('show');
            }

            function editRole(id) {
                showLoadingIos();
                $.get(`{{ url('/admin/roles') }}/${id}/edit_json`, function(data) {
                    Swal.close();
                    $('#roleForm')[0].reset();
                    $('#roleMethodPlaceholder').html('@method('PUT')');
                    $('#roleModalTitle').text('Edit Role: ' + data.role.name);
                    $('#roleForm').attr('action', `{{ url('/admin/roles') }}/${id}`);
                    $('#in_role_name').val(data.role.name);

                    $('.check-item').prop('checked', false);
                    data.permissions.forEach(p => {
                        if (p.can_view == 1) $(`.perm-check-${p.module_id}-view`).prop('checked', true);
                        if (p.can_create == 1) $(`.perm-check-${p.module_id}-create`).prop('checked', true);
                        if (p.can_edit == 1) $(`.perm-check-${p.module_id}-edit`).prop('checked', true);
                        if (p.can_delete == 1) $(`.perm-check-${p.module_id}-delete`).prop('checked', true);
                    });

                    $('#roleModal').modal('show');
                }).fail(function(xhr) {
                    Swal.fire({
                        ...iosConfig,
                        icon: 'error',
                        title: 'Akses Ditolak',
                        text: 'Anda tidak memiliki izin untuk mengedit role ini (Error: ' + xhr.status + ')',
                        confirmButtonText: 'OK'
                    });
                });
            }

            function confirmDeleteRole(id, nama) {
                if (!rolePerms.canDelete) {
                    Swal.fire({
                        ...iosConfig,
                        icon: 'error',
                        title: 'Akses Ditolak',
                        text: 'Anda tidak memiliki izin menghapus role.'
                    });
                    return;
                }

                confirmAction({
                    title: 'Hapus Role?',
                    text: `${nama} akan dihapus permanen.`,
                    isDanger: true,
                    confirmText: 'Ya, Hapus'
                }, () => {
                    executeDelete(`{{ url('/admin/roles') }}/${id}`, {
                        _token: "{{ csrf_token() }}",
                        _method: 'DELETE'
                    });
                });
            }

            function bulkDelete() {
                if (!rolePerms.canDelete) {
                    Swal.fire({
                        ...iosConfig,
                        icon: 'error',
                        title: 'Akses Ditolak',
                        text: 'Anda tidak memiliki izin untuk menghapus data.'
                    });
                    return;
                }

                const selectedIds = $('.row-checkbox:checked').map(function() {
                    return $(this).val();
                }).get();

                if (selectedIds.length === 0) {
                    Swal.fire({
                        ...iosConfig,
                        icon: 'warning',
                        title: 'Pilih Data',
                        text: 'Silakan pilih minimal satu role.'
                    });
                    return;
                }

                confirmAction({
                    title: 'Hapus Terpilih?',
                    text: `Anda akan menghapus ${selectedIds.length} role sekaligus secara permanen.`,
                    isDanger: true,
                    confirmText: 'Ya, Hapus'
                }, () => {
                    executeDelete("{{ route('roles.bulk_destroy') }}", {
                        _token: "{{ csrf_token() }}",
                        _method: 'DELETE',
                        ids: selectedIds.join(',')
                    });
                });
            }

            function executeDelete(url, data) {
                showLoadingIos();
                let f = document.createElement('form');
                f.action = url;
                f.method = 'POST';
                for (let key in data) {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = key;
                    input.value = data[key];
                    f.appendChild(input);
                }
                document.body.appendChild(f);
                f.submit();
            }
        </script>
    @endpush
</x-app-layout>
