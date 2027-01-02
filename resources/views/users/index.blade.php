@section('title', 'Pengguna Admin')
<x-app-layout>

    @include('produksi.partials.stage-page-styles')
    @include('produksi.partials.stage-modal-styles')

    @php
        $userPerms = DB::table('role_permissions')
            ->join('modules', 'role_permissions.module_id', '=', 'modules.id')
            ->where('role_id', auth()->user()->role_id)
            ->where('modules.slug', 'users')
            ->first();
    @endphp

    <div class="container-fluid">
        <div class="header-box d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4">
            <div>
                <h5 class="mb-0 fw-bold">Pengguna Admin</h5>
                <span class="text-muted small">Daftar pengguna sistem beserta role &amp; hak aksesnya</span>
            </div>
            <div class="d-flex flex-column flex-sm-row gap-2 mt-3 mt-md-0 btn-group-wrapper">
                @if ($userPerms->can_create ?? false)
                    <button type="button" class="btn btn-ios-pink-shadow shadow-sm px-3" style="border-radius:10px;"
                        data-action="add-user">
                        <i class="fa-solid fa-plus me-2"></i> Tambah User
                    </button>
                @endif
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
                                    <input type="text" id="keywordSearch" class="form-control border-start-0"
                                        placeholder="Nama atau email...">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold text-secondary">Role</label>
                                <select id="roleFilter" class="form-select ios-input">
                                    <option value="">- Semua Role -</option>
                                    @foreach ($roles as $role)
                                        <option value="{{ $role->name }}">{{ $role->name }}</option>
                                    @endforeach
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
                    <span class="stats-label">Total User</span>
                    <span class="stats-value"><span id="totalVisible">0</span> <small>akun</small></span>
                </div>
            </div>
        </div>

        {{-- ================= DESKTOP TABLE ================= --}}
        <div class="card border-0 shadow-sm d-none d-md-block" style="border-radius:12px;">
            <div class="card-body p-0">
                <div class="app-datatable-default overflow-auto p-3">
                    <table id="userTable" class="display app-data-table default-data-table stage-table w-100">
                        <thead>
                            <tr>
                                <th class="text-center" style="width:4%;">No</th>
                                <th>Nama</th>
                                <th>Email</th>
                                <th class="text-center">Telepon</th>
                                <th class="text-center">Role</th>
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

    @include('users.modals')

    @push('js')
        <script nonce="{{ request()->attributes->get('csp_nonce') }}">
            const userPerms = {
                canCreate: {{ $userPerms->can_create ?? false ? 'true' : 'false' }},
                canEdit: {{ $userPerms->can_edit ?? false ? 'true' : 'false' }},
                canDelete: {{ $userPerms->can_delete ?? false ? 'true' : 'false' }},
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

            let userTable;

            $(function() {
                const dataSet = {!! json_encode(
                    $users->map(
                        fn($u) => [
                            'id'         => $u->id,
                            'name'       => $u->name,
                            'email'      => $u->email,
                            'phone'      => $u->phone ?? '-',
                            'role_id'    => $u->role_id,
                            'role_name'  => $u->role ? $u->role->name : '-',
                            'created_at' => $u->created_at->format('d/m/Y'),
                            'raw_data'   => $u->toArray(),
                        ],
                    ),
                    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP,
                ) !!};

                userTable = $('#userTable').DataTable({
                    data: dataSet,
                    columns: [{
                            data: null,
                            className: 'text-center',
                            render: (d, t, r, m) => m.row + 1
                        },
                        {
                            data: 'name',
                            className: 'fw-bold',
                            render: (d, type) => type === 'display' ? esc(d) : d
                        },
                        {
                            data: 'email',
                            render: (d, type) => type === 'display' ? esc(d) : d
                        },
                        {
                            data: 'phone',
                            className: 'text-center',
                            render: (d, type) => type === 'display' ? esc(d) : d
                        },
                        {
                            data: 'role_name',
                            className: 'text-center',
                            render: (d) => `<span class="chip blue">${esc(d)}</span>`
                        },
                        {
                            data: 'created_at',
                            className: 'text-center'
                        },
                        {
                            data: null,
                            className: 'text-center',
                            render: (data, type, row) => actionsHtml(row)
                        }
                    ],
                    order: [],
                    dom: 'lrtip',
                    language: {
                        emptyTable: 'Belum ada user. Klik "Tambah User" untuk mulai.',
                        zeroRecords: 'User tidak ditemukan',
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

                // Delegated handlers: data baris tidak pernah disisipkan ke atribut JavaScript inline.
                $(document).on('click', '[data-user-edit]', function() {
                    const id = Number(this.dataset.userEdit);
                    const row = dataSet.find(u => Number(u.id) === id);
                    if (row) editUser(row);
                });
                $(document).on('click', '[data-user-delete]', function() {
                    deleteUser(Number(this.dataset.userDelete), this.dataset.userName);
                });

                function actionsHtml(row) {
                    let html = '<div class="d-flex justify-content-center align-items-center gap-1">';
                    if (userPerms.canEdit) {
                        html += `<button type="button" class="icon-action text-primary" title="Ubah" data-user-edit="${esc(row.id)}"><i class="fa-solid fa-pen-to-square"></i></button>`;
                    }
                    if (userPerms.canDelete) {
                        html += `<button type="button" class="icon-action text-danger" title="Hapus" data-user-delete="${esc(row.id)}" data-user-name="${esc(row.name)}"><i class="fa-solid fa-trash"></i></button>`;
                    }
                    return html + '</div>';
                }

                function renderMobileCards(data) {
                    const container = $('#cardListContainer').empty();
                    if (data.length === 0) {
                        container.append('<div class="col-12 text-center py-5 text-muted">Belum ada user</div>');
                        return;
                    }
                    data.each(function(r) {
                        let actions = '';
                        if (userPerms.canEdit) {
                            actions += `<button type="button" class="btn btn-ios-secondary" data-user-edit="${esc(r.id)}">
                                            <i class="fa-solid fa-pen-to-square me-1"></i> Ubah</button>`;
                        }
                        if (userPerms.canDelete) {
                            actions += `<button type="button" class="btn btn-ios-danger btn-icon" data-user-delete="${esc(r.id)}" data-user-name="${esc(r.name)}">
                                            <i class="fa-solid fa-trash"></i></button>`;
                        }
                        container.append(`
                            <div class="col-12">
                                <div class="card mobile-task-card">
                                    <div class="card-body p-3">
                                        <div class="d-flex align-items-center justify-content-between mb-2 pb-2 border-bottom">
                                            <span class="fw-bold text-pink-brand" style="font-size:14px;">${esc(r.name)}</span>
                                            <span class="chip blue">${esc(r.role_name)}</span>
                                        </div>
                                        <div class="mtc-row"><span class="mtc-key">Email</span><span class="mtc-val">${esc(r.email)}</span></div>
                                        <div class="mtc-row"><span class="mtc-key">Telepon</span><span class="mtc-val">${esc(r.phone)}</span></div>
                                        <div class="mtc-row"><span class="mtc-key">Dibuat</span><span class="mtc-val">${esc(r.created_at)}</span></div>
                                        ${actions ? `<div class="mtc-actions">${actions}</div>` : ''}
                                    </div>
                                </div>
                            </div>`);
                    });
                }

                @if (session('success'))
                    toastSuccess("{{ session('success') }}");
                @endif

                @if (session('error'))
                    Swal.fire({
                        ...iosConfig,
                        icon: 'error',
                        iconColor: '#ff3b30',
                        title: 'Gagal',
                        text: "{{ session('error') }}",
                        confirmButtonText: 'Oke'
                    });
                @endif

                @if ($errors->any())
                    Swal.fire({
                        ...iosConfig,
                        icon: 'error',
                        iconColor: '#ff3b30',
                        title: 'Validasi Gagal',
                        html: {!! json_encode(implode('<br>', array_map('e', $errors->all())), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!},
                        confirmButtonText: 'Perbaiki'
                    });
                @endif

                let searchTimer;
                $('#keywordSearch').on('keyup', function() {
                    clearTimeout(searchTimer);
                    searchTimer = setTimeout(() => userTable.search($('#keywordSearch').val()).draw(), 300);
                });

                $('#roleFilter').on('change', function() {
                    userTable.column(4).search(this.value).draw();
                });

                $('#btnResetFilter').on('click', function() {
                    $('#keywordSearch').val('');
                    $('#roleFilter').val('');
                    userTable.search('').column(4).search('').draw();
                });
            });

            function addUser() {
                if (!userPerms.canCreate) {
                    Swal.fire({
                        ...iosConfig,
                        icon: 'error',
                        title: 'Akses Ditolak',
                        text: 'Anda tidak memiliki izin menambah user.'
                    });
                    return;
                }

                $('#modalTitle').text('Tambah User Baru');
                $('#userForm').attr('action', "{{ route('users.store') }}");
                $('#methodPlaceholder').html('');
                $('#userForm')[0].reset();
                $('#in_password').prop('required', true);
                $('#userModal').modal('show');
            }

            function editUser(user) {
                if (!userPerms.canEdit) {
                    Swal.fire({
                        ...iosConfig,
                        icon: 'error',
                        title: 'Akses Ditolak',
                        text: 'Anda tidak memiliki izin mengubah user.'
                    });
                    return;
                }

                $('#modalTitle').text('Edit User');
                $('#userForm').attr('action', `{{ url('/admin/users') }}/${user.id}`);
                $('#methodPlaceholder').html('@method("PUT")');

                $('#in_name').val(user.name || '');
                $('#in_email').val(user.email || '');
                $('#in_phone').val(user.phone || '');

                $('#in_password').val('').prop('required', false);
                $('#in_password_confirmation').val('');

                const roleIdToSelect = user.role_id ? String(user.role_id) : "";
                $('#user_role').val(roleIdToSelect).trigger('change');

                if ($('#user_role').val() === "" && roleIdToSelect !== "") {
                    $('#user_role option').each(function() {
                        if ($(this).val() == roleIdToSelect) {
                            $(this).prop('selected', true);
                        }
                    });
                }

                $('#userModal').modal('show');
            }

            function deleteUser(id, nama) {
                if (!userPerms.canDelete) {
                    Swal.fire({
                        ...iosConfig,
                        icon: 'error',
                        title: 'Akses Ditolak',
                        text: 'Anda tidak memiliki izin menghapus user.'
                    });
                    return;
                }

                confirmAction({
                    title: 'Hapus User?',
                    text: `${nama} akan dihapus secara permanen.`,
                    isDanger: true,
                    confirmText: 'Ya, Hapus',
                    cancelText: 'Batal'
                }, () => {
                    showLoadingIos('Menghapus data...');
                    submitActionForm(`{{ url('/admin/users') }}/${id}`, 'DELETE', {
                        _token: "{{ csrf_token() }}"
                    });
                });
            }

            $(document).on('click', '[data-action="add-user"]', () => addUser());
        </script>
    @endpush
</x-app-layout>
