{{--
    Modal "Detail Tugas" (ikon mata) untuk tahap Printing / Press / QC & Packing /
    Delivery. Isinya seragam dengan tahap Design/SPK/Fabric Prep.

    Tombol Mulai memanggil endpoint start (mencatat waktu mulai) lalu membuka
    popup input milik masing-masing tahap lewat fungsi openStageModal(id) yang
    WAJIB didefinisikan di file modals tiap tahap.

    Di sini juga ada dua komponen yang dipakai bersama:
      - Kotak Scan QR Code SPK (kamera, tanpa input manual)
      - Pemilih Divisi -> Nama Operator (data dari tabel team_members)
--}}

@include('produksi.partials.qr-scanner')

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

@push('js')
    <script>
        // ============================================================
        // STATE BERSAMA
        // ============================================================
        let activeTaskId = null;
        let activeTaskLabel = '';
        let allOperators = []; // daftar anggota tim dari tabel team_members

        // ============================================================
        // MODAL DETAIL TUGAS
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

        /** Baris design: nama + panjang order, plus progres tahap bila tersedia. */
        function designRowHtml(it) {
            const metas = [];
            if (it.printed_length !== undefined && it.printed_length !== null)
                metas.push(`Print ${Number(it.printed_length).toLocaleString('id-ID')}`);
            if (it.pressed_length !== undefined && it.pressed_length !== null)
                metas.push(`Press ${Number(it.pressed_length).toLocaleString('id-ID')}`);
            if (it.result_length !== undefined && it.result_length !== null)
                metas.push(`Hasil ${Number(it.result_length).toLocaleString('id-ID')}`);

            return `
                <div class="item-row-mini">
                    <span class="item-name" title="${esc(it.design_name)}">
                        ${esc(it.design_name) || '-'}
                        ${metas.length ? `<span class="text-muted d-block" style="font-size:11px;">${esc(metas.join(' · '))}</span>` : ''}
                    </span>
                    <span class="item-length">${formatLength(it.length, it.unit_name)}</span>
                </div>`;
        }

        function renderDetail(res) {
            const t = res.task;
            const log = res.log;
            activeTaskLabel = `${t.queue_no ?? ''}`;

            $('#detailModalTitle').html(
                `Tugas ${esc(activeTaskLabel)} ${t.priority > 0 ? urgentBadge() : ''}`);

            const designsHtml = (res.designs || []).map(designRowHtml).join('') ||
                '<div class="text-muted small px-1">Belum ada item design.</div>';

            const historyHtml = (res.histories || []).map(h => `
                <div class="detail-row">
                    <span class="label">${h.created_at ? formatDateTime(h.created_at) : '-'}</span>
                    <span class="value">${esc(h.from_status) || '-'} &rarr; ${esc(h.to_status) || '-'}
                        <span class="text-muted fw-normal">(${esc(h.user?.name) || 'system'})</span></span>
                </div>`).join('') || '<div class="text-muted small px-1">Belum ada riwayat.</div>';

            const progresHtml = !log ?
                `<div class="timeline-note text-muted">Tahap ${esc(stageLabels.title)} belum dimulai. Klik <b>Mulai</b> untuk mencatat waktu mulai.</div>` :
                `<div class="detail-row"><span class="label">Status Tahap</span><span class="value">${log.status === 'DONE' ? 'Selesai' : 'Sedang Dikerjakan'}</span></div>
                 <div class="detail-row"><span class="label">Waktu Mulai</span><span class="value">${log.started_at ? formatDateTime(log.started_at) : '-'}</span></div>
                 <div class="detail-row"><span class="label">Waktu Selesai</span><span class="value">${log.finished_at ? formatDateTime(log.finished_at) : '-'}</span></div>
                 <div class="detail-row"><span class="label">${esc(stageLabels.operator)}</span><span class="value">${esc(log.operator_name) || '-'}</span></div>`;

            // Tab tambahan khas tiap tahap (daftar batch / record / pengiriman).
            const extra = (typeof stageExtraTab === 'function') ? stageExtraTab(res) : null;

            $('#detailModalBody').html(`
                <ul class="nav nav-pills mb-3">
                    <li class="nav-item"><a class="nav-link active" data-bs-toggle="pill" href="#tabInfo">Info</a></li>
                    <li class="nav-item"><a class="nav-link" data-bs-toggle="pill" href="#tabItems">Design</a></li>
                    ${extra ? `<li class="nav-item"><a class="nav-link" data-bs-toggle="pill" href="#tabExtra">${esc(extra.label)}</a></li>` : ''}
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
                    <div class="tab-pane fade" id="tabItems">${designsHtml}</div>
                    ${extra ? `<div class="tab-pane fade" id="tabExtra">${extra.html}</div>` : ''}
                    <div class="tab-pane fade" id="tabProgres">${progresHtml}</div>
                    <div class="tab-pane fade" id="tabHistory">${historyHtml}</div>
                </div>`);

            let footer = '<button type="button" class="btn btn-ios-secondary" data-bs-dismiss="modal">Tutup</button>';

            if (canEdit) {
                const sudahMulai = !!(log && log.status === 'PROGRESS');
                footer += `<button type="button" class="btn btn-ios-pink-shadow" onclick="mulaiTahap(${t.id}, ${sudahMulai})">
                                <i class="fa-solid fa-${sudahMulai ? 'arrow-right' : 'play'} me-1"></i> ${sudahMulai ? 'Lanjutkan' : 'Mulai'}
                           </button>`;
            }

            $('#detailModalFooter').html(footer);
        }

        // ============================================================
        // MULAI -> catat waktu mulai, lalu buka popup input tahap
        // ============================================================
        function mulaiTahap(id, sudahMulai) {
            // Sudah pernah dimulai: langsung buka popup, waktu mulai TIDAK
            // di-reset (dijaga juga di sisi server).
            if (sudahMulai) {
                openStageModal(id);
                return;
            }

            Swal.fire({
                ...iosConfig,
                icon: 'question',
                title: `Mulai Tahap ${stageLabels.title}?`,
                text: 'Waktu mulai akan dicatat dan tidak bisa diubah.',
                showCancelButton: true,
                confirmButtonText: 'Ya, saya yakin',
                cancelButtonText: 'Batal'
            }).then((result) => {
                if (!result.isConfirmed) return;

                showLoadingIos('Memulai...');

                $.ajax({
                    url: `${routes.base}/${id}/start`,
                    type: 'POST',
                    data: {
                        _token: csrfToken
                    },
                    success: function() {
                        Swal.close();
                        openStageModal(id);
                    },
                    error: (xhr) => swalError(xhr)
                });
            });
        }

        // ============================================================
        // SCAN QR CODE SPK — kamera, tanpa input manual
        // Setelah cocok, sisa form (Nama Design dst) baru ditampilkan.
        // ============================================================
        let spkScanVerified = false;

        function resetScanState() {
            if (typeof stopScanner === 'function') stopScanner();

            spkScanVerified = false;
            $('#scanInput').val('');
            $('#scanStatus').removeClass('ok bad').hide().text('');
            $('#afterScan').hide();
        }

        /**
         * Blok HTML kotak scan QR SPK.
         *
         * Preview kamera (#qr-reader) sengaja diletakkan di paling atas body
         * modal — sama seperti halaman Kain Keluar — dan dipakai bersama oleh
         * semua tombol scan pada tahap ini.
         */
        function scanBoxHtml() {
            return `
                <div id="qr-reader"></div>

                <div class="form-card">
                    <label class="field-label">Scan QR Code SPK</label>
                    <div class="scan-box">
                        <input type="text" class="form-control" id="scanInput" readonly
                               placeholder="Belum discan">
                        <button type="button" class="btn-camera" onclick="startScanner('spk')">
                            <i class="fa-solid fa-camera me-1"></i> Scan
                        </button>
                    </div>
                    <div class="scan-status" id="scanStatus"></div>
                    <span class="field-hint">Tekan Scan, arahkan kamera ke QR Code pada lembar SPK.</span>
                </div>`;
        }

        /** Cocokkan hasil scan dengan tugas yang sedang dibuka. */
        function verifyScanCode(code) {
            showLoadingIos('Memverifikasi SPK...');

            $.ajax({
                url: `${routes.base}/${activeTaskId}/scan`,
                type: 'POST',
                data: {
                    _token: csrfToken,
                    code: code
                },
                success: function(res) {
                    Swal.close();
                    spkScanVerified = true;

                    // Tampilkan nomor SPK yang sah, bukan token QR mentah.
                    $('#scanInput').val(res.spk_no || res.queue_no || code);

                    $('#scanStatus').removeClass('bad').addClass('ok')
                        .html(`<i class="fa-solid fa-circle-check me-1"></i> ${esc(res.message)}`)
                        .show();

                    // Sisa form (Nama Design dan seterusnya) baru muncul di sini.
                    $('#afterScan').slideDown(180);
                },
                error: function(xhr) {
                    Swal.close();
                    spkScanVerified = false;
                    $('#afterScan').slideUp(150);
                    $('#scanStatus').removeClass('ok').addClass('bad')
                        .html(
                            `<i class="fa-solid fa-circle-xmark me-1"></i> ${esc(xhr.responseJSON?.message || 'QR tidak cocok dengan SPK ini.')}`
                        )
                        .show();
                }
            });
        }

        // ============================================================
        // PEMILIH DESIGN (multi / tunggal)
        // ============================================================
        /**
         * @param {Array}  designs
         * @param {String} name      nama input (checkbox: designChk, radio: designRadio)
         * @param {Object} opts      { multiple: true, doneStatus: 'SELESAI' }
         */
        function designPickerHtml(designs, name, opts = {}) {
            const multiple = opts.multiple !== false;
            const type = multiple ? 'checkbox' : 'radio';

            if (!designs || !designs.length) {
                return '<div class="empty-note">Tidak ada design pada SPK ini.</div>';
            }

            const rows = designs.map(d => {
                const done = opts.doneStatus && d.status === opts.doneStatus;
                return `
                    <label class="design-opt ${done ? 'is-done' : ''}">
                        <input type="${type}" name="${name}" value="${d.id}" ${done ? 'disabled' : ''}
                               onchange="if (typeof onDesignPicked === 'function') onDesignPicked()">
                        <span class="d-name">${esc(d.design_name) || '(tanpa nama)'}</span>
                        <span class="d-meta">${formatLength(d.length, d.unit_name)}</span>
                    </label>`;
            }).join('');

            const toolbar = multiple ? `
                <div class="picker-toolbar">
                    <span class="field-label mb-0">Nama Design</span>
                    <span>
                        <button type="button" class="link-mini" onclick="toggleAllDesigns('${name}', true)">Pilih semua</button>
                        <span class="text-muted mx-1">|</span>
                        <button type="button" class="link-mini" onclick="toggleAllDesigns('${name}', false)">Kosongkan</button>
                    </span>
                </div>` : '<span class="field-label">Nama Design</span>';

            return toolbar + `<div class="design-picker">${rows}</div>`;
        }

        function toggleAllDesigns(name, checked) {
            $(`input[name="${name}"]`).not(':disabled').prop('checked', checked).first().trigger('change');
        }

        function selectedDesignIds(name) {
            return $(`input[name="${name}"]:checked`).map((i, el) => Number(el.value)).get();
        }

        // ============================================================
        // PEMILIH DIVISI -> NAMA OPERATOR
        // Nama operator diambil dari tabel team_members, BUKAN dari user
        // yang sedang login. Daftar operator baru muncul setelah divisi
        // dipilih supaya tidak salah pilih orang lintas divisi.
        // ============================================================
        function setOperators(operators) {
            allOperators = operators || [];
        }

        /** Daftar divisi unik dari data team_members. */
        function divisiList() {
            const set = new Set();
            allOperators.forEach(o => {
                if (o.divisi) set.add(String(o.divisi));
            });
            return Array.from(set).sort((a, b) => a.localeCompare(b, 'id'));
        }

        /**
         * @param {Object} opts { label, divisiId, operatorId, multiple }
         */
        function operatorPickerHtml(opts = {}) {
            const label = opts.label || 'Nama Operator';
            const divisiId = opts.divisiId || 'divisiSel';
            const operatorId = opts.operatorId || 'operatorSel';
            const multiple = !!opts.multiple;

            const divisiOpts = divisiList()
                .map(d => `<option value="${esc(d)}">${esc(d)}</option>`)
                .join('');

            const hint = multiple ?
                'Bisa pilih lebih dari satu — tahan Ctrl (Windows) / Cmd (Mac), atau tap beberapa nama di HP.' :
                'Pilih divisi dulu, daftar nama akan menyesuaikan.';

            return `
                <div class="mt-3">
                    <label class="field-label">Divisi</label>
                    <select class="form-select" id="${divisiId}"
                            onchange="onDivisiChange('${divisiId}', '${operatorId}', ${multiple})">
                        <option value="">- Pilih Divisi -</option>
                        ${divisiOpts}
                    </select>
                </div>

                <div class="mt-3">
                    <label class="field-label">${esc(label)}</label>
                    <select class="form-select" id="${operatorId}" ${multiple ? 'multiple size="5"' : ''} disabled>
                        <option value="">- Pilih divisi terlebih dahulu -</option>
                    </select>
                    <span class="field-hint">${hint}</span>
                </div>`;
        }

        /** Isi ulang dropdown operator sesuai divisi yang dipilih. */
        function onDivisiChange(divisiId, operatorId, multiple) {
            const divisi = $(`#${divisiId}`).val();
            const target = $(`#${operatorId}`);

            if (!divisi) {
                target.prop('disabled', true)
                    .html('<option value="">- Pilih divisi terlebih dahulu -</option>');
                return;
            }

            const rows = allOperators.filter(o => String(o.divisi) === String(divisi));

            if (!rows.length) {
                target.prop('disabled', true)
                    .html('<option value="">- Belum ada anggota pada divisi ini -</option>');
                return;
            }

            const opts = rows.map(o => `<option value="${o.id}">${esc(o.name)}</option>`).join('');

            target.prop('disabled', false)
                .html((multiple ? '' : '<option value="">- Pilih Nama -</option>') + opts);
        }
    </script>
@endpush
