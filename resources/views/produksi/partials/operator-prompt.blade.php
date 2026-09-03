{{--
    Pemilih "Divisi -> Nama Operator" untuk tahap berbasis checklist
    (Design Prep / SPK Prep / Fabric Prep).

    Muncul saat tombol Mulai ditekan. Nama yang tercatat pada kolom
    Waktu Mulai adalah anggota tim yang DIPILIH di sini, bukan user yang
    sedang login — admin sering menginputkan pekerjaan orang lain.

    Tampilannya mengikuti modal iOS yang dipakai tahap lain: header putih
    dengan judul di tengah, badan abu-abu berisi kartu putih, dan tombol
    memenuhi lebar di footer.

    Membutuhkan variabel $operators dari controller (sudah dikirim oleh
    ChecklistStageController::index()).
--}}

<style>
    /* ================================================= */
    /* DIALOG PILIH OPERATOR — mengikuti gaya .modal-ios */
    /* ================================================= */
    .op-swal {
        border-radius: 20px !important;
        padding: 0 !important;
        overflow: hidden;
        width: 100% !important;
        max-width: 440px;
        background: #f2f2f7 !important;
        box-shadow: 0 20px 40px rgba(0, 0, 0, .15) !important;
        font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
    }

    .op-swal .swal2-html-container {
        margin: 0 !important;
        padding: 0 !important;
        text-align: left !important;
        overflow: visible !important;
        font-size: 14px;
    }

    /* Judul & ikon bawaan SweetAlert dimatikan, diganti header sendiri */
    .op-swal .swal2-title,
    .op-swal .swal2-icon {
        display: none !important;
    }

    /* ---------- Header ---------- */
    .op-head {
        position: relative;
        background: rgba(255, 255, 255, .85);
        backdrop-filter: blur(20px);
        -webkit-backdrop-filter: blur(20px);
        border-bottom: .55px solid rgba(60, 60, 67, .15);
        padding: 14px 46px;
        text-align: center;
    }

    .op-head h6 {
        font-size: 16px;
        font-weight: 600;
        color: #000;
        letter-spacing: -.3px;
        margin: 0;
        line-height: 1.3;
    }

    /* Tombol X bawaan SweetAlert diposisikan seperti modal iOS */
    .op-swal .swal2-close {
        position: absolute;
        top: 12px;
        right: 14px;
        width: 30px;
        height: 30px;
        border-radius: 50%;
        background: #e5e5ea !important;
        color: #8e8e93 !important;
        font-size: 20px;
        line-height: 1;
        box-shadow: none !important;
        transition: all .2s ease;
        z-index: 3;
    }

    .op-swal .swal2-close:hover {
        background: #d1d1d6 !important;
        color: #3a3a3c !important;
    }

    /* ---------- Badan ---------- */
    .op-body {
        padding: 16px;
        background: #f2f2f7;
    }

    .op-note {
        font-size: 12.5px;
        color: #3c3c43;
        line-height: 1.45;
        background: linear-gradient(135deg, rgba(230, 46, 142, .1), rgba(0, 122, 255, .08));
        border-radius: 12px;
        padding: 12px 14px;
        margin-bottom: 14px;
    }

    .op-group-title {
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .5px;
        color: #8e8e93;
        padding: 0 4px 6px;
    }

    .op-group {
        background: #fff;
        border-radius: 12px;
        overflow: hidden;
    }

    .op-item {
        padding: 13px 14px;
        border-bottom: .55px solid #efeff4;
    }

    .op-item:last-child {
        border-bottom: none;
    }

    .op-item label {
        display: flex;
        align-items: center;
        font-size: 11.5px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .4px;
        color: #8e8e93;
        margin-bottom: 6px;
    }

    .op-item select {
        width: 100%;
        border: .55px solid rgba(60, 60, 67, .2);
        border-radius: 10px;
        background-color: #fff;
        padding: 10px 32px 10px 12px;
        font-size: 14px;
        color: #1c1c1e;
        appearance: none;
        -webkit-appearance: none;
        background-image: url("data:image/svg+xml;charset=UTF-8,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16' fill='%238e8e93'%3e%3cpath d='M4.5 6.5 8 10l3.5-3.5z'/%3e%3c/svg%3e");
        background-repeat: no-repeat;
        background-position: right 10px center;
        background-size: 18px;
        transition: all .2s ease;
    }

    .op-item select:focus {
        outline: none;
        border-color: #E62E8E;
        box-shadow: 0 0 0 3px rgba(230, 46, 142, .15);
    }

    .op-item select:disabled {
        background-color: #f2f2f7;
        color: #b0b0b5;
    }

    .op-hint {
        display: block;
        font-size: 11.5px;
        color: #8e8e93;
        margin-top: 6px;
    }

    .op-hint.ok {
        color: #248a3d;
        font-weight: 600;
    }

    /* Penanda langkah 1 -> 2 */
    .op-step {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 17px;
        height: 17px;
        border-radius: 50%;
        background: #e5e5ea;
        color: #8e8e93;
        font-size: 10px;
        font-weight: 700;
        margin-right: 6px;
        flex: 0 0 auto;
    }

    .op-step.done {
        background: #34c759;
        color: #fff;
    }

    /* ---------- Footer ---------- */
    .op-swal .swal2-actions {
        margin: 0 !important;
        padding: 12px 16px !important;
        background: rgba(255, 255, 255, .85);
        backdrop-filter: blur(20px);
        -webkit-backdrop-filter: blur(20px);
        border-top: .55px solid rgba(60, 60, 67, .15);
        width: 100%;
        display: flex;
        gap: 10px;
    }

    .op-swal .swal2-actions button {
        flex: 1;
        margin: 0 !important;
        border-radius: 10px !important;
        font-size: 14px !important;
        font-weight: 500 !important;
        padding: 10px 16px !important;
        letter-spacing: -.2px;
        box-shadow: none !important;
        border: none !important;
        transition: all .2s ease;
    }

    .op-btn-cancel {
        background-color: #e5e5ea !important;
        color: #007aff !important;
    }

    .op-btn-cancel:hover {
        background-color: #d1d1d6 !important;
    }

    .op-btn-confirm {
        background-color: #E62E8E !important;
        color: #fff !important;
    }

    .op-btn-confirm:hover {
        background-color: #c81f77 !important;
    }

    .op-swal .swal2-validation-message {
        border-radius: 10px;
        margin: 0 16px 12px;
        padding: 9px 12px;
        font-size: 12.5px;
        background: rgba(255, 59, 48, .1);
        color: #ff3b30;
    }

    .op-swal .swal2-validation-message::before {
        display: none;
    }
</style>

@push('js')
    <script>
        const operatorList = @json($operators);

        /** Daftar divisi unik dari tabel team_members. */
        function prepDivisiList() {
            const set = new Set();
            (operatorList || []).forEach(o => {
                if (o.divisi) set.add(String(o.divisi));
            });
            return Array.from(set).sort((a, b) => a.localeCompare(b, 'id'));
        }

        /**
         * Dialog pilih Divisi + Nama Operator.
         *
         * @param {String}   title
         * @param {String}   text
         * @param {Function} onPick  dipanggil dengan { id, name, divisi }
         */
        function pilihOperator(title, text, onPick) {
            const divisiOpts = prepDivisiList()
                .map(d => `<option value="${esc(d)}">${esc(d)}</option>`)
                .join('');

            Swal.fire({
                ...iosConfig,
                html: `
                    <div class="op-head">
                        <h6>${esc(title)}</h6>
                    </div>

                    <div class="op-body">
                        <div class="op-note">
                            <i class="fa-solid fa-circle-info me-1"></i> ${esc(text)}
                        </div>

                        <div class="op-group-title">Petugas Pelaksana</div>
                        <div class="op-group">
                            <div class="op-item">
                                <label><span class="op-step" id="opStep1">1</span> Divisi</label>
                                <select id="swalDivisi">
                                    <option value="">- Pilih Divisi -</option>
                                    ${divisiOpts}
                                </select>
                            </div>

                            <div class="op-item">
                                <label><span class="op-step" id="opStep2">2</span> Nama Operator</label>
                                <select id="swalOperator" disabled>
                                    <option value="">- Pilih divisi terlebih dahulu -</option>
                                </select>
                                <span class="op-hint" id="opHint">Daftar nama menyesuaikan divisi yang dipilih.</span>
                            </div>
                        </div>
                    </div>`,
                width: 440,
                padding: 0,
                showCloseButton: true,
                showCancelButton: true,
                confirmButtonText: '<i class="fa-solid fa-play me-1"></i> Mulai',
                cancelButtonText: 'Tutup',
                reverseButtons: true,
                buttonsStyling: false,
                customClass: {
                    popup: 'op-swal',
                    confirmButton: 'op-btn-confirm',
                    cancelButton: 'op-btn-cancel',
                },
                didOpen: () => {
                    const divisiEl = document.getElementById('swalDivisi');
                    const opEl = document.getElementById('swalOperator');
                    const hintEl = document.getElementById('opHint');
                    const step1 = document.getElementById('opStep1');
                    const step2 = document.getElementById('opStep2');

                    divisiEl.focus();

                    divisiEl.addEventListener('change', function() {
                        const divisi = this.value;

                        step1.classList.toggle('done', !!divisi);
                        step1.innerHTML = divisi ? '<i class="fa-solid fa-check"></i>' : '1';
                        step2.classList.remove('done');
                        step2.innerHTML = '2';

                        if (!divisi) {
                            opEl.disabled = true;
                            opEl.innerHTML =
                                '<option value="">- Pilih divisi terlebih dahulu -</option>';
                            hintEl.className = 'op-hint';
                            hintEl.textContent = 'Daftar nama menyesuaikan divisi yang dipilih.';
                            return;
                        }

                        const rows = (operatorList || [])
                            .filter(o => String(o.divisi) === String(divisi));

                        if (!rows.length) {
                            opEl.disabled = true;
                            opEl.innerHTML = '<option value="">- Belum ada anggota -</option>';
                            hintEl.className = 'op-hint';
                            hintEl.textContent = `Belum ada anggota tim pada divisi ${divisi}.`;
                            return;
                        }

                        opEl.disabled = false;
                        opEl.innerHTML = '<option value="">- Pilih Nama -</option>' +
                            rows.map(o => `<option value="${o.id}">${esc(o.name)}</option>`).join('');

                        hintEl.className = 'op-hint';
                        hintEl.textContent = `${rows.length} nama tersedia pada divisi ini.`;
                        opEl.focus();
                    });

                    opEl.addEventListener('change', function() {
                        const dipilih = !!this.value;

                        step2.classList.toggle('done', dipilih);
                        step2.innerHTML = dipilih ? '<i class="fa-solid fa-check"></i>' : '2';

                        if (dipilih) {
                            hintEl.className = 'op-hint ok';
                            hintEl.textContent = 'Siap dimulai.';
                        }
                    });
                },
                preConfirm: () => {
                    const divisi = document.getElementById('swalDivisi').value;
                    const id = document.getElementById('swalOperator').value;

                    if (!divisi) {
                        Swal.showValidationMessage('Pilih divisi terlebih dahulu.');
                        return false;
                    }

                    if (!id) {
                        Swal.showValidationMessage('Pilih nama operator.');
                        return false;
                    }

                    const picked = (operatorList || []).find(o => String(o.id) === String(id));

                    return {
                        id: Number(id),
                        name: picked?.name || '',
                        divisi: divisi,
                    };
                }
            }).then((result) => {
                if (result.isConfirmed && typeof onPick === 'function') onPick(result.value);
            });
        }
    </script>
@endpush
