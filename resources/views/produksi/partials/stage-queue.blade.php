{{--
    Partial antrian tahap produksi (Printing / Press / QC & Packing / Delivery).

    Tampilan dibuat identik dengan tahap Design/SPK/Fabric Prep: header, filter
    accordion, badge jumlah antrian, DataTable versi desktop, dan kartu untuk
    versi mobile.

    Variabel yang wajib dikirim pemanggil:
      $title, $subtitle, $moduleSlug, $indexRoute, $baseUrl,
      $tableId, $operatorLabel, $statsIcon, $statsLabel, $companies

    Opsional:
      $monitoringUrl  -> tombol "Monitoring" di header
      $countField     -> nama field jumlah (mis. 'printing_batches_count')
      $countLabel     -> judul kolom jumlah (mis. 'Batch')
      $dateLabel      -> judul kolom tanggal (default 'Dateline')
      $showProgress   -> true untuk menampilkan kolom Progres checklist
                         (dipakai tahap Design/SPK/Fabric Prep)
      $allowDelete    -> true untuk menampilkan tombol hapus tugas
      $driveUrl       -> tampilkan tombol "Buka Drive" di header
--}}

@php
    $monitoringUrl = $monitoringUrl ?? null;
    $countField = $countField ?? null;
    $countLabel = $countLabel ?? 'Batch';
    $dateLabel = $dateLabel ?? 'Dateline';
    $showProgress = $showProgress ?? false;
    $allowDelete = $allowDelete ?? false;
    $driveUrl = $driveUrl ?? null;

    $perms = DB::table('role_permissions')
        ->join('modules', 'role_permissions.module_id', '=', 'modules.id')
        ->where('role_id', auth()->user()->role_id)
        ->where('modules.slug', $moduleSlug)
        ->first();
@endphp

<div class="container-fluid">
    <div class="header-box d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4">
        <div>
            <h5 class="mb-0 fw-bold">{{ $title }}</h5>
            <span class="text-muted small">{{ $subtitle }}</span>
        </div>
        <div class="d-flex flex-column flex-sm-row gap-2 mt-3 mt-md-0 btn-group-wrapper">
            @if ($driveUrl)
                <a href="{{ $driveUrl }}" target="_blank" rel="noopener noreferrer"
                    class="btn btn-ios-secondary shadow-sm px-3 d-flex align-items-center justify-content-center"
                    style="border-radius:10px;">
                    <i class="fa-brands fa-google-drive me-2"></i> Buka Drive
                </a>
            @endif
            @if ($monitoringUrl)
                <a href="{{ $monitoringUrl }}"
                    class="btn btn-ios-secondary shadow-sm px-3 d-flex align-items-center justify-content-center"
                    style="border-radius:10px;">
                    <i class="fa-solid fa-chart-line me-2"></i> Monitoring
                </a>
            @endif
            <button type="button" class="btn btn-ios-pink-shadow shadow-sm px-3" style="border-radius:10px;"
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
                        <div class="col-md-5">
                            <label class="form-label small fw-bold text-secondary">Cari</label>
                            <div class="input-group ios-input-group">
                                <span class="input-group-text bg-transparent border-end-0"><i
                                        class="fa-solid fa-magnifying-glass text-muted"></i></span>
                                <input type="text" id="filterSearch" class="form-control border-start-0"
                                    placeholder="No Antrian, No SPK, Customer...">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-secondary">Perusahaan</label>
                            <select id="filterCompany" class="form-select ios-input">
                                <option value="">- Semua Perusahaan -</option>
                                @foreach ($companies as $c)
                                    <option value="{{ $c->id }}">{{ $c->nama_company }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold text-secondary">Prioritas</label>
                            <select id="filterPriority" class="form-select ios-input">
                                <option value="">- Semua Prioritas -</option>
                                <option value="1">Urgent</option>
                                <option value="0">Normal</option>
                            </select>
                        </div>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-secondary">{{ $dateLabel }}</label>
                            <div class="d-flex align-items-center gap-2">
                                <input type="date" id="filterFrom" class="form-control ios-input">
                                <span class="text-muted small">s/d</span>
                                <input type="date" id="filterTo" class="form-control ios-input">
                            </div>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold text-secondary">Batas Data</label>
                            <select id="filterPerPage" class="form-select ios-input">
                                <option value="25">25</option>
                                <option value="50">50</option>
                                <option value="100">100</option>
                                <option value="500">500</option>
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
            <div class="stats-icon"><i class="fa-solid {{ $statsIcon }}"></i></div>
            <div class="d-flex flex-column">
                <span class="stats-label">{{ $statsLabel }}</span>
                <span class="stats-value"><span id="totalVisible">0</span> <small>SPK</small></span>
            </div>
        </div>
    </div>

    {{-- ================= DESKTOP TABLE ================= --}}
    <div class="card border-0 shadow-sm d-none d-md-block" style="border-radius:12px;">
        <div class="card-body p-0">
            <div class="app-datatable-default overflow-auto p-3">
                <table id="{{ $tableId }}" class="display app-data-table default-data-table stage-table w-100">
                    <thead>
                        <tr>
                            <th class="text-center" style="width:4%;">No</th>
                            <th>No Antrian</th>
                            <th>No SPK</th>
                            <th>Nama Customer</th>
                            <th class="text-end">Panjang</th>
                            <th class="text-center">{{ $dateLabel }}</th>
                            <th class="text-center">Waktu Mulai</th>
                            <th class="text-center">Waktu Selesai</th>
                            <th>{{ $operatorLabel }}</th>
                            @if ($countField)
                                <th class="text-center">{{ $countLabel }}</th>
                            @endif
                            @if ($showProgress)
                                <th class="text-center">Progres</th>
                            @endif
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

@push('js')
    <script>
        const csrfToken = "{{ csrf_token() }}";
        const routes = {
            index: "{{ $indexRoute }}",
            base: "{{ $baseUrl }}",
        };

        const canEdit = {{ $perms->can_edit ?? false ? 'true' : 'false' }};
        const canCreate = {{ $perms->can_create ?? false ? 'true' : 'false' }};
        const canDelete = {{ $perms->can_delete ?? false ? 'true' : 'false' }};

        const stageLabels = {
            operator: @json($operatorLabel),
            countField: @json($countField),
            countLabel: @json($countLabel),
            dateLabel: @json($dateLabel),
            title: @json($title),
            showProgress: @json($showProgress),
            allowDelete: @json($allowDelete),
        };

        let stageTable;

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

        function formatDate(d) {
            if (!d) return '-';
            const p = String(d).split('T')[0].split('-');
            return p.length === 3 ? `${p[2]}/${p[1]}/${p[0]}` : d;
        }

        /** Format pasti "DD/MM/YYYY, HH:mm:ss" — tidak bergantung locale/browser. */
        function formatDateTime(d) {
            if (!d) return '-';
            const dt = new Date(d);
            if (isNaN(dt.getTime())) return '-';
            const pad = (n) => String(n).padStart(2, '0');
            const tanggal = `${pad(dt.getDate())}/${pad(dt.getMonth() + 1)}/${dt.getFullYear()}`;
            const waktu = `${pad(dt.getHours())}:${pad(dt.getMinutes())}:${pad(dt.getSeconds())}`;
            return `${tanggal}, ${waktu}`;
        }

        function formatLength(v, unit) {
            if (v === null || v === undefined || v === '') return '-';
            return Number(v).toLocaleString('id-ID') + (unit ? ' ' + esc(unit) : '');
        }

        function urgentBadge() {
            return '<span class="badge bg-danger ms-1" style="font-size:10px; vertical-align:middle;"><i class="fa-solid fa-triangle-exclamation me-1"></i>Urgent</span>';
        }

        function stagePill(row) {
            if (row.stage_status === 'DONE') return '<span class="stage-pill done">Selesai</span>';
            if (row.stage_status === 'PROGRESS') return '<span class="stage-pill on-progress">Dalam Proses</span>';
            return '<span class="stage-pill belum">Belum Mulai</span>';
        }

        /** Bar progres checklist, hanya dipakai tahap berbasis checklist. */
        function progressBar(row) {
            const total = row.checklist_total || 1;
            const done = row.checked_count || 0;
            const pct = Math.round((done / total) * 100);

            return `<div class="d-flex align-items-center justify-content-center gap-2">
                        <span class="progress-mini"><span style="width:${pct}%"></span></span>
                        <span class="text-muted" style="font-size:11px;">${done}/${total}</span>
                    </div>`;
        }

        function currentFilters() {
            return {
                q: $('#filterSearch').val(),
                company_id: $('#filterCompany').val(),
                priority: $('#filterPriority').val(),
                from: $('#filterFrom').val(),
                to: $('#filterTo').val(),
                per_page: $('#filterPerPage').val(),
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

        function toastMini(text) {
            Swal.fire({
                ...iosConfig,
                icon: 'success',
                title: text,
                timer: 1200,
                showConfirmButton: false
            });
        }

        // ============================================================
        // DATATABLE
        // ============================================================
        function initTable() {
            const columns = [{
                    data: null,
                    className: 'text-center',
                    orderable: false,
                    render: (d, t, r, m) => m.row + 1
                },
                {
                    data: 'queue_no',
                    className: 'fw-bold text-pink-brand',
                    render: (d, t, row) => (esc(d) || '-') + (row.priority > 0 ? urgentBadge() : '')
                },
                {
                    data: 'spk_no',
                    render: (d, t, row) =>
                        `${esc(d) || '-'} <span class="text-muted small">(${row.items_count ?? 0} design)</span>`
                },
                {
                    data: 'customer_name',
                    render: (d) => esc(d) || '-'
                },
                {
                    data: 'total_length',
                    className: 'text-end',
                    render: (d, t, row) => formatLength(d, row.unit)
                },
                {
                    data: 'due_date',
                    className: 'text-center',
                    render: (d) => formatDate(d)
                },
                {
                    data: 'started_at_fmt',
                    className: 'text-center',
                    render: (d) => d ? esc(d) : '<span class="text-muted">-</span>'
                },
                {
                    data: 'finished_at_fmt',
                    className: 'text-center',
                    render: (d) => d ? esc(d) : '<span class="text-muted">-</span>'
                },
                {
                    data: 'operator_name',
                    render: (d) => esc(d) || '<span class="text-muted">-</span>'
                },
            ];

            if (stageLabels.countField) {
                columns.push({
                    data: stageLabels.countField,
                    className: 'text-center',
                    render: (d) => `<span class="chip blue">${Number(d ?? 0)}</span>`
                });
            }

            if (stageLabels.showProgress) {
                columns.push({
                    data: null,
                    className: 'text-center',
                    orderable: false,
                    render: (d, t, row) => progressBar(row)
                });
            }

            columns.push({
                data: null,
                className: 'text-center',
                orderable: false,
                render: (d, t, row) => stagePill(row)
            }, {
                data: null,
                className: 'text-center',
                orderable: false,
                render: (d, t, row) => rowActionsHtml(row)
            });

            stageTable = $('#{{ $tableId }}').DataTable({
                data: [],
                columns: columns,
                order: [],
                dom: 'lrtip',
                language: {
                    emptyTable: 'Tidak ada tugas pada tahap ' + stageLabels.title,
                    zeroRecords: 'Tugas tidak ditemukan',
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

        /** Kolom Aksi: (Hapus) + Detail (mata) + Mulai / Lanjutkan. */
        function rowActionsHtml(row) {
            const sudahMulai = row.stage_status === 'PROGRESS';
            let html = '<div class="d-flex justify-content-center align-items-center gap-1">';

            if (stageLabels.allowDelete && canDelete) {
                html += `<button type="button" class="icon-action text-danger" title="Hapus"
                            onclick="deleteTask(${row.id}, '${esc(row.queue_no)}')"><i class="fa-solid fa-trash"></i></button>`;
            }

            html += `<button type="button" class="icon-action text-primary" title="Detail Tugas"
                        onclick="openDetail(${row.id})"><i class="fa-solid fa-eye"></i></button>`;

            if (canEdit) {
                html += `<button type="button"
                            class="btn-mulai ${sudahMulai ? 'resume' : 'start'}"
                            title="${sudahMulai ? 'Lanjutkan pengerjaan' : 'Mulai tahap ' + stageLabels.title}"
                            onclick="mulaiTahap(${row.id}, ${sudahMulai})">
                            <i class="fa-solid fa-${sudahMulai ? 'arrow-right' : 'play'} me-1"></i>${sudahMulai ? 'Lanjutkan' : 'Mulai'}
                         </button>`;
            }

            return html + '</div>';
        }

        function loadList() {
            $.ajax({
                url: routes.index,
                type: 'GET',
                data: currentFilters(),
                headers: {
                    'Accept': 'application/json'
                },
                success: function(res) {
                    const rows = res.data || [];
                    stageTable.clear().rows.add(rows).draw();
                    $('#totalVisible').text((res.total ?? rows.length).toLocaleString('id-ID'));
                },
                error: function() {
                    stageTable.clear().draw();
                    Swal.fire({
                        ...iosConfig,
                        icon: 'error',
                        title: 'Gagal',
                        text: 'Gagal memuat antrian ' + stageLabels.title + '.'
                    });
                }
            });
        }

        // ============================================================
        // MOBILE CARDS
        // ============================================================
        function renderMobileCards(data) {
            const container = $('#cardListContainer').empty();
            if (data.length === 0) {
                container.append(
                    '<div class="col-12 text-center py-5 text-muted">Tidak ada tugas pada tahap ' +
                    stageLabels.title + '</div>'
                );
                return;
            }

            data.each(function(r) {
                const sudahMulai = r.stage_status === 'PROGRESS';
                let actions = '';

                if (stageLabels.allowDelete && canDelete) {
                    actions += `<button type="button" class="btn btn-ios-danger btn-icon"
                                    onclick="deleteTask(${r.id}, '${esc(r.queue_no)}')"><i class="fa-solid fa-trash"></i></button>`;
                }

                actions += `<button type="button" class="btn btn-ios-secondary" onclick="openDetail(${r.id})">
                                <i class="fa-solid fa-eye me-1"></i> Detail
                            </button>`;

                if (canEdit) {
                    actions += `<button type="button" class="btn btn-ios-pink-shadow"
                                    onclick="mulaiTahap(${r.id}, ${sudahMulai})">
                                    <i class="fa-solid fa-${sudahMulai ? 'arrow-right' : 'play'} me-1"></i>${sudahMulai ? 'Lanjutkan' : 'Mulai'}
                                </button>`;
                }

                const progresRow = stageLabels.showProgress ?
                    `<div class="mtc-row align-items-center"><span class="mtc-key">Progres</span><span>${progressBar(r)}</span></div>` :
                    '';

                const countRow = stageLabels.countField ?
                    `<div class="mtc-row"><span class="mtc-key">${esc(stageLabels.countLabel)}</span><span class="mtc-val">${Number(r[stageLabels.countField] ?? 0)}</span></div>` :
                    '';

                container.append(`
                    <div class="col-12">
                        <div class="card mobile-task-card">
                            <div class="card-body p-3">
                                <div class="d-flex align-items-center justify-content-between mb-2 pb-2 border-bottom">
                                    <span class="fw-bold text-pink-brand" style="font-size:14px;">${esc(r.queue_no) || '-'}${r.priority > 0 ? urgentBadge() : ''}</span>
                                    ${stagePill(r)}
                                </div>
                                <div class="mtc-row"><span class="mtc-key">No SPK</span><span class="mtc-val">${esc(r.spk_no) || '-'}</span></div>
                                <div class="mtc-row"><span class="mtc-key">Nama Customer</span><span class="mtc-val">${esc(r.customer_name) || '-'}</span></div>
                                <div class="mtc-row"><span class="mtc-key">Panjang</span><span class="mtc-val">${formatLength(r.total_length, r.unit)}</span></div>
                                <div class="mtc-row"><span class="mtc-key">${esc(stageLabels.dateLabel)}</span><span class="mtc-val">${formatDate(r.due_date)}</span></div>
                                <div class="mtc-row"><span class="mtc-key">Waktu Mulai</span><span class="mtc-val">${esc(r.started_at_fmt) || '-'}</span></div>
                                <div class="mtc-row"><span class="mtc-key">Waktu Selesai</span><span class="mtc-val">${esc(r.finished_at_fmt) || '-'}</span></div>
                                <div class="mtc-row"><span class="mtc-key">${esc(stageLabels.operator)}</span><span class="mtc-val">${esc(r.operator_name) || '-'}</span></div>
                                ${countRow}
                                ${progresRow}
                                <div class="mtc-actions">${actions}</div>
                            </div>
                        </div>
                    </div>`);
            });
        }

        /** Hapus tugas dari antrian (hanya tahap yang mengizinkan). */
        function deleteTask(id, queueNo) {
            confirmAction({
                title: 'Hapus Tugas?',
                text: `Tugas ${queueNo || ''} akan dihapus dari antrian ${stageLabels.title}.`,
                confirmText: 'Ya, Hapus',
                isDanger: true
            }, () => {
                showLoadingIos('Menghapus...');

                $.ajax({
                    url: `${routes.base}/${id}`,
                    type: 'DELETE',
                    data: {
                        _token: csrfToken
                    },
                    success: function(res) {
                        Swal.close();
                        Swal.fire({
                            ...iosConfig,
                            icon: 'success',
                            title: 'Berhasil',
                            text: res.message,
                            timer: 1500,
                            showConfirmButton: false
                        }).then(loadList);
                    },
                    error: function(xhr) {
                        Swal.close();
                        swalError(xhr);
                    }
                });
            });
        }

        // ============================================================
        // INIT
        // ============================================================
        $(document).ready(function() {
            initTable();
            $('#filterPerPage').val(25);
            loadList();

            let searchTimer;
            $('#filterSearch').on('keyup', function() {
                clearTimeout(searchTimer);
                searchTimer = setTimeout(loadList, 400);
            });

            $('#filterCompany, #filterPriority, #filterFrom, #filterTo, #filterPerPage').on('change', loadList);

            $('#btnResetFilter').on('click', function() {
                $('#filterSearch, #filterFrom, #filterTo').val('');
                $('#filterCompany, #filterPriority').val('');
                $('#filterPerPage').val('25');
                loadList();
            });

            $(document).on('hidden.bs.modal', '.modal-ios', function() {
                // bersihkan kalau ada backdrop nyangkut / body ke-lock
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
