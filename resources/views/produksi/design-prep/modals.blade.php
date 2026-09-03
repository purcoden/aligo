@include('produksi.partials.stage-modal-styles')
@include('produksi.partials.operator-prompt')
{{-- ============================================================ --}}
{{-- MODAL 1: DETAIL TUGAS  (Tutup / Batalkan / Mulai)            --}}
{{-- ============================================================ --}}
<div class="modal fade modal-ios" id="detailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title w-100 text-center" id="detailModalTitle">Detail Tugas</h6>
                <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body" id="detailModalBody">
                <div class="text-center text-secondary py-5">Memuat data...</div>
            </div>
            <div class="modal-footer" id="detailModalFooter"></div>
        </div>
    </div>
</div>

{{-- ============================================================ --}}
{{-- MODAL 2: INPUT CHECKLIST DESIGN PREP                         --}}
{{-- ============================================================ --}}
<div class="modal fade modal-ios" id="checklistModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title w-100 text-center" id="checklistModalTitle">Proses Design Prep</h6>
                <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal"
                    aria-label="Tutup"></button>
            </div>
            <div class="modal-body" id="checklistModalBody">
                <div class="text-center text-secondary py-5">Memuat data...</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-ios-secondary" data-bs-dismiss="modal">Tutup</button>
                <button type="button" class="btn btn-ios-secondary" onclick="saveChecklist()">
                    <i class="fa-solid fa-floppy-disk me-1"></i> Simpan
                </button>
                <button type="button" class="btn btn-ios-success" id="btnFinishStage" onclick="finishStage()" disabled>
                    <i class="fa-solid fa-check me-1"></i> Selesai
                </button>
            </div>
        </div>
    </div>
</div>

@push('js')
    <script>
        // Definisi checklist tahap ini (dari config produksi).
        const checklistDef = @json($checklist);
        const driveFolderUrl = @json(config('produksi.drive_folder_url'));

        // ============================================================
        // STATE
        // ============================================================
        let activeTaskId = null;
        let activeTaskLabel = '';

        // ============================================================
        // MODAL 1 — DETAIL TUGAS
        // ============================================================
        function openDetail(id) {
            activeTaskId = id;
            $('#detailModal').modal('show');
            $('#detailModalBody').html('<div class="text-center text-muted py-5">Memuat data...</div>');
            $('#detailModalFooter').empty();

            $.ajax({
                url: `${routes.base}/${id}`,
                type: 'GET',
                success: (res) => renderDetail(res),
                error: () => $('#detailModalBody').html(
                    '<div class="text-center text-danger py-5">Gagal memuat detail tugas.</div>')
            });
        }

        function renderDetail(res) {
            const t = res.task;
            const log = res.log;
            activeTaskLabel = `${t.queue_no ?? ''}`;

            $('#detailModalTitle').html(
                `Tugas ${esc(activeTaskLabel)} ${t.priority > 0 ? urgentBadge() : ''}`);

            const itemsHtml = (res.items || []).map(it => `
                <div class="item-row-mini">
                    <span class="item-name" title="${esc(it.design_name)}">${esc(it.design_name) || '-'}</span>
                    <span class="item-length">${formatLength(it.length, it.unit_name)}</span>
                </div>`).join('') || '<div class="text-muted small px-1">Belum ada item design.</div>';

            const historyHtml = (res.histories || []).map(h => `
                <div class="detail-row">
                    <span class="label">${h.created_at ? formatDateTime(h.created_at) : '-'}</span>
                    <span class="value">${esc(h.from_status) || '-'} &rarr; ${esc(h.to_status) || '-'}
                        <span class="text-muted fw-normal">(${esc(h.user?.name) || 'system'})</span></span>
                </div>`).join('') || '<div class="text-muted small px-1">Belum ada riwayat.</div>';

            const progresHtml = !log ?
                '<div class="timeline-note text-muted">Tahap Design Prep belum dimulai. Klik <b>Mulai</b> untuk mencatat waktu mulai.</div>' :
                `<div class="detail-row"><span class="label">Status Tahap</span><span class="value">${log.status === 'DONE' ? 'Selesai' : 'Sedang Dikerjakan'}</span></div>
                 <div class="detail-row"><span class="label">Waktu Mulai</span><span class="value">${log.started_at ? formatDateTime(log.started_at) : '-'}</span></div>
                 <div class="detail-row"><span class="label">Waktu Selesai</span><span class="value">${log.finished_at ? formatDateTime(log.finished_at) : '-'}</span></div>
                 <div class="detail-row"><span class="label">Nama Operator Design</span><span class="value">${esc(log.operator_name) || '-'}</span></div>`;

            $('#detailModalBody').html(`
                <ul class="nav nav-pills mb-3">
                    <li class="nav-item"><a class="nav-link active" data-bs-toggle="pill" href="#tabInfo">Info</a></li>
                    <li class="nav-item"><a class="nav-link" data-bs-toggle="pill" href="#tabItems">Item Design</a></li>
                    <li class="nav-item"><a class="nav-link" data-bs-toggle="pill" href="#tabProgres">Progres</a></li>
                    <li class="nav-item"><a class="nav-link" data-bs-toggle="pill" href="#tabHistory">Riwayat</a></li>
                </ul>
                <div class="tab-content">
                    <div class="tab-pane fade show active" id="tabInfo">
                        <div class="detail-row"><span class="label">No Antrian</span><span class="value">${esc(t.queue_no) || '-'}</span></div>
                        <div class="detail-row"><span class="label">No SPK</span><span class="value">${esc(t.spk_no) || '-'}</span></div>
                        <div class="detail-row"><span class="label">Customer</span><span class="value">${esc(t.customer_name) || '-'}</span></div>
                        <div class="detail-row"><span class="label">Perusahaan</span><span class="value">${esc(t.company_name) || '-'}</span></div>
                        <div class="detail-row"><span class="label">Total Panjang</span><span class="value">${formatLength(t.total_length, t.unit)}</span></div>
                        <div class="detail-row"><span class="label">Tanggal Order</span><span class="value">${formatDate(t.order_date)}</span></div>
                        <div class="detail-row"><span class="label">Dateline</span><span class="value">${formatDate(t.due_date)}</span></div>
                        <div class="detail-row"><span class="label">Prioritas</span><span class="value">${t.priority > 0 ? urgentBadge() : '<span class="text-muted">Normal</span>'}</span></div>
                        <div class="detail-row"><span class="label">Catatan</span><span class="value">${esc(t.notes) || '-'}</span></div>
                    </div>
                    <div class="tab-pane fade" id="tabItems">${itemsHtml}</div>
                    <div class="tab-pane fade" id="tabProgres">${progresHtml}</div>
                    <div class="tab-pane fade" id="tabHistory">${historyHtml}</div>
                </div>`);

            // Footer: Tutup, Batalkan, Mulai. (Tandai Urgent HANYA di Tugas Baru / Monitoring)
            let footer = '<button type="button" class="btn btn-ios-secondary" data-bs-dismiss="modal">Tutup</button>';

            if (canEdit) {
                const sudahMulai = !!(log && log.status === 'PROGRESS');

                footer += `<button type="button" class="btn btn-ios-danger" onclick="batalkanTugas(${t.id})">
                                <i class="fa-solid fa-ban me-1"></i> Batalkan
                           </button>`;

                footer += `<button type="button" class="btn btn-ios-pink-shadow" onclick="mulaiTahap(${t.id}, ${sudahMulai})">
                                <i class="fa-solid fa-${sudahMulai ? 'arrow-right' : 'play'} me-1"></i> ${sudahMulai ? 'Lanjutkan' : 'Mulai'}
                           </button>`;
            }

            $('#detailModalFooter').html(footer);
        }

        function batalkanTugas(id) {
            Swal.fire({
                ...iosConfig,
                icon: 'warning',
                title: 'Batalkan Tugas?',
                input: 'text',
                inputLabel: 'Alasan pembatalan',
                inputPlaceholder: 'Contoh: file design ditarik customer',
                inputAttributes: {
                    maxlength: 255
                },
                showCancelButton: true,
                confirmButtonText: 'Ya, Batalkan',
                cancelButtonText: 'Kembali',
                inputValidator: (v) => (!v || !v.trim()) ? 'Alasan wajib diisi.' : undefined
            }).then((result) => {
                if (!result.isConfirmed) return;

                $.ajax({
                    url: `${routes.base}/${id}/cancel`,
                    type: 'POST',
                    data: {
                        _token: csrfToken,
                        reason: result.value
                    },
                    success: function(res) {
                        Swal.fire({
                            ...iosConfig,
                            icon: 'success',
                            title: 'Dibatalkan',
                            text: res.message,
                            timer: 1500,
                            showConfirmButton: false
                        }).then(() => {
                            $('#detailModal').modal('hide');
                            loadList();
                        });
                    },
                    error: (xhr) => swalError(xhr)
                });
            });
        }

        // ============================================================
        // MULAI  ->  simpan waktu mulai, lalu buka modal input
        // Dipanggil dari kolom Aksi datatable, kartu mobile, & modal detail.
        // ============================================================
        function mulaiTahap(id, sudahMulai) {
            // Sudah pernah dimulai: langsung buka modal input, waktu mulai
            // TIDAK di-reset (dijaga juga di sisi server).
            if (sudahMulai) {
                openChecklist(id);
                return;
            }

            // Nama yang dicatat adalah operator yang DIPILIH, bukan user login.
            pilihOperator(
                'Mulai Tahap Design Prep?',
                'Waktu mulai akan dicatat atas nama operator yang dipilih dan tidak bisa diubah.',
                function(operator) {
                    showLoadingIos('Memulai...');

                    $.ajax({
                        url: `${routes.base}/${id}/start`,
                        type: 'POST',
                        data: {
                            _token: csrfToken,
                            operator_id: operator.id
                        },
                        success: function() {
                            Swal.close();
                            openChecklist(id);
                        },
                        error: (xhr) => swalError(xhr)
                    });
                }
            );
        }

        // ============================================================
        // MODAL 2 — INPUT CHECKLIST
        // ============================================================
        function openChecklist(id) {
            activeTaskId = id;
            $('#detailModal').modal('hide');
            $('#checklistModal').modal('show');
            $('#checklistModalBody').html('<div class="text-center text-muted py-5">Memuat data...</div>');
            $('#btnFinishStage').prop('disabled', true);

            $.ajax({
                url: `${routes.base}/${id}`,
                type: 'GET',
                success: (res) => renderChecklist(res),
                error: () => $('#checklistModalBody').html(
                    '<div class="text-center text-danger py-5">Gagal memuat data tahap.</div>')
            });
        }

        function renderChecklist(res) {
            const t = res.task;
            const log = res.log;
            activeTaskLabel = `${t.queue_no ?? ''} — ${t.spk_no ?? ''}`;
            $('#checklistModalTitle').text(`Design Prep ${activeTaskLabel}`);

            if (!log) {
                $('#checklistModalBody').html(
                    '<div class="text-center text-danger py-5">Tahap belum dimulai.</div>');
                return;
            }

            const checksByKey = {};
            (log.checks || []).forEach(c => checksByKey[c.check_key] = c);

            const banner = `
                <div class="stage-banner">
                    <div><b>${esc(t.customer_name) || '-'}</b> &middot; ${formatLength(t.total_length, t.unit)}</div>
                    <div class="mt-1">Waktu mulai: <b>${log.started_at ? formatDateTime(log.started_at) : '-'}</b></div>
                    <div>Operator Design: <b>${esc(log.operator_name) || '-'}</b></div>
                </div>`;

            const itemsHtml = (checklistDef || []).map(def => {
                const c = checksByKey[def.key] || {};
                const checked = !!c.is_checked;

                // Field link hanya untuk checklist yang requires_value = true.
                const valueArea = def.requires_value ? `
                    <div class="chk-value-area" id="area_${def.key}" style="${checked ? 'display:none;' : ''}">
                        <label class="form-label small fw-semibold text-secondary mb-1">Link URL Preview Gambar</label>
                        <input type="url" class="form-control" id="val_${def.key}"
                               placeholder="https://drive.google.com/..." maxlength="500"
                               value="${esc(c.value)}">
                        <span class="drive-hint">
                            <i class="fa-solid fa-shield-halved me-1"></i>
                            Hanya link https dari Google Drive yang diterima.
                        </span>
                        <div class="d-flex gap-2 mt-2">
                            <a href="${esc(driveFolderUrl)}" target="_blank" rel="noopener noreferrer"
                               class="btn btn-ios-secondary flex-fill">
                                <i class="fa-brands fa-google-drive me-1"></i> Simpan ke Drive
                            </a>
                            <button type="button" class="btn btn-ios-pink-shadow flex-fill"
                                    onclick="submitCheck('${def.key}', true)">
                                <i class="fa-solid fa-link me-1"></i> Simpan &amp; Centang
                            </button>
                        </div>
                    </div>` : '';

                const savedLink = (def.requires_value && c.value) ? `
                    <a class="chk-saved-link" href="${esc(c.value)}" target="_blank" rel="noopener noreferrer"
                       id="link_${def.key}" style="${checked ? '' : 'display:none;'}">
                        <i class="fa-solid fa-up-right-from-square mt-1"></i> ${esc(c.value)}
                    </a>` : '';

                return `
                <div class="chk-item" data-key="${def.key}">
                    <div class="chk-head">
                        <div class="chk-text">
                            <div class="chk-label">${esc(def.label)}</div>
                            ${def.help ? `<div class="chk-help">${esc(def.help)}</div>` : ''}
                            <div class="chk-done-meta" id="meta_${def.key}" style="${checked ? '' : 'display:none;'}">
                                <i class="fa-solid fa-circle-check me-1"></i>
                                Dicentang ${c.checked_at ? formatDateTime(c.checked_at) : ''}
                            </div>
                            ${savedLink}
                        </div>
                        <label class="ios-switch">
                            <input type="checkbox" id="chk_${def.key}" ${checked ? 'checked' : ''}
                                   onchange="onToggleCheck('${def.key}', ${def.requires_value ? 'true' : 'false'}, this)">
                            <span class="slider"></span>
                        </label>
                    </div>
                    ${valueArea}
                </div>`;
            }).join('');

            $('#checklistModalBody').html(banner + '<div class="chk-group">' + itemsHtml + '</div>');
            refreshFinishButton();
        }

        /**
         * Saat switch digeser. Centang TIDAK langsung berlaku:
         *  - checkbox biasa  -> SweetAlert "Anda yakin?", baru tercentang
         *  - checkbox berlink -> buka field URL dulu, baru tercentang setelah tersimpan
         */
        function onToggleCheck(key, requiresValue, el) {
            const willCheck = el.checked;

            // Batal centang: langsung simpan.
            if (!willCheck) {
                submitCheck(key, false);
                return;
            }

            if (requiresValue) {
                el.checked = false; // tahan dulu
                $(`#area_${key}`).slideDown(150);
                $(`#val_${key}`).trigger('focus');
                return;
            }

            el.checked = false; // tahan dulu
            const label = $(`#chk_${key}`).closest('.chk-item').find('.chk-label').text();

            Swal.fire({
                ...iosConfig,
                icon: 'question',
                title: 'Anda yakin?',
                text: label,
                showCancelButton: true,
                confirmButtonText: 'Ya, saya yakin',
                cancelButtonText: 'Batal'
            }).then((result) => {
                if (result.isConfirmed) submitCheck(key, true);
            });
        }

        /** Kirim satu checklist ke server. */
        function submitCheck(key, checked) {
            showLoadingIos('Menyimpan...');

            const def = (checklistDef || []).find(d => d.key === key) || {};
            const requiresValue = !!def.requires_value;
            const value = requiresValue ? ($(`#val_${key}`).val() || '').trim() : null;

            if (checked && requiresValue && !value) {
                Swal.fire({
                    ...iosConfig,
                    icon: 'warning',
                    title: 'Link Belum Diisi',
                    text: 'Isi dulu link Google Drive preview gambar.'
                });
                return;
            }

            $.ajax({
                url: `${routes.base}/${activeTaskId}/check`,
                type: 'POST',
                data: {
                    _token: csrfToken,
                    check_key: key,
                    checked: checked ? 1 : 0,
                    value: value
                },
                success: function(res) {
                    Swal.close();

                    const c = res.check;

                    $(`#chk_${key}`).prop('checked', !!c.is_checked);
                    $(`#meta_${key}`).toggle(!!c.is_checked).html(
                        `<i class="fa-solid fa-circle-check me-1"></i> Dicentang ${c.checked_at ? formatDateTime(c.checked_at) : ''}`
                    );

                    if (requiresValue) {
                        c.is_checked ? $(`#area_${key}`).slideUp(150) : $(`#area_${key}`).slideDown(150);

                        if (c.value) {
                            if ($(`#link_${key}`).length) {
                                $(`#link_${key}`)
                                    .attr('href', c.value)
                                    .html(
                                        `<i class="fa-solid fa-up-right-from-square mt-1"></i> ${esc(c.value)}`)
                                    .toggle(!!c.is_checked);
                            } else {
                                $(`#meta_${key}`).after(
                                    `<a class="chk-saved-link" id="link_${key}" href="${esc(c.value)}" target="_blank" rel="noopener noreferrer">
                                        <i class="fa-solid fa-up-right-from-square mt-1"></i> ${esc(c.value)}</a>`
                                );
                            }
                        }
                    }

                    refreshFinishButton(res.can_finish);
                    if (c.is_checked) toastMini('Tersimpan');
                },
                error: function(xhr) {
                    Swal.close();
                    $(`#chk_${key}`).prop('checked', false);
                    swalError(xhr);
                }
            });
        }

        /** Tombol Selesai aktif HANYA jika semua checklist tercentang. */
        function refreshFinishButton(canFinishFromServer) {
            let ok = canFinishFromServer;

            if (ok === undefined) {
                ok = (checklistDef || []).every(d => $(`#chk_${d.key}`).is(':checked'));
            }

            $('#btnFinishStage').prop('disabled', !ok);
        }

        // ============================================================
        // SIMPAN — progres tersimpan, waktu selesai TIDAK diisi,
        //          status tugas TIDAK berubah.
        // ============================================================
        function saveChecklist() {
            const checks = (checklistDef || []).map(d => ({
                check_key: d.key,
                checked: $(`#chk_${d.key}`).is(':checked') ? 1 : 0,
                value: d.requires_value ? ($(`#val_${d.key}`).val() || '').trim() : null
            }));

            $.ajax({
                url: `${routes.base}/${activeTaskId}/save`,
                type: 'POST',
                data: {
                    _token: csrfToken,
                    checks: checks
                },
                success: function(res) {
                    refreshFinishButton(res.can_finish);
                    Swal.fire({
                        ...iosConfig,
                        icon: 'success',
                        title: 'Tersimpan',
                        text: res.can_finish ?
                            'Checklist sudah lengkap. Klik Selesai untuk menutup tahap ini.' : res
                            .message,
                        timer: 2200,
                        showConfirmButton: false
                    }).then(loadList);
                },
                error: (xhr) => swalError(xhr)
            });
        }

        // ============================================================
        // SELESAI — simpan waktu selesai + status jadi SPK Prep
        // ============================================================
        function finishStage() {
            Swal.fire({
                ...iosConfig,
                icon: 'question',
                title: 'Selesaikan Design Prep?',
                text: 'Waktu selesai akan dicatat dan status tugas berubah menjadi SPK Prep.',
                showCancelButton: true,
                confirmButtonText: 'Ya, saya yakin',
                cancelButtonText: 'Batal'
            }).then((result) => {
                if (!result.isConfirmed) return;

                showLoadingIos('Menyimpan...');

                $.ajax({
                    url: `${routes.base}/${activeTaskId}/finish`,
                    type: 'POST',
                    data: {
                        _token: csrfToken
                    },
                    success: function(res) {
                        Swal.fire({
                            ...iosConfig,
                            icon: 'success',
                            title: 'Tahap Selesai',
                            text: res.message,
                            timer: 1800,
                            showConfirmButton: false
                        }).then(() => {
                            $('#checklistModal').modal('hide');
                            loadList();
                        });
                    },
                    error: (xhr) => swalError(xhr)
                });
            });
        }

    </script>
@endpush
