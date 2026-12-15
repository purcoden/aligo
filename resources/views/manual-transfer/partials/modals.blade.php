{{-- Modal tambah/ubah rekening transfer manual. Mengikuti bahasa visual modal modul Banner. --}}
<div class="modal fade modal-ios" id="accountModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width:480px;">
        <div class="modal-content">

            <div class="modal-header">
                <h6 class="modal-title" id="accountModalTitle">Tambah Rekening</h6>
                <span class="modal-subtitle">Rekening tujuan transfer manual</span>
                <button type="button" class="btn-close-ios" data-bs-dismiss="modal" aria-label="Tutup">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <div class="modal-body">
                <div class="ios-note">
                    <i class="fa-solid fa-circle-info me-1"></i>
                    Rekening yang aktif akan ditawarkan ke pelanggan saat memilih metode Transfer Manual (gratis,
                    tanpa biaya layanan). Urutan tampil ditentukan prioritas.
                </div>

                <div class="ios-group-title">Informasi Bank</div>
                <div class="ios-group">
                    <div class="ios-item">
                        <label for="maBankCode">Logo Bank</label>
                        <select id="maBankCode" class="form-select">
                            <option value="bca">BCA</option>
                            <option value="blu">blu by BCA Digital</option>
                            <option value="bni">BNI</option>
                            <option value="bri">BRI</option>
                            <option value="mandiri">Mandiri</option>
                            <option value="permata">Permata</option>
                            <option value="cimb">CIMB Niaga</option>
                            <option value="bsi">BSI</option>
                            <option value="danamon">Danamon</option>
                            <option value="btn">BTN</option>
                            <option value="ocbc">OCBC</option>
                            <option value="seabank">SeaBank</option>
                            <option value="jago">Bank Jago</option>
                            <option value="other">Lainnya</option>
                        </select>
                        <span class="ios-hint">Menentukan ikon yang tampil ke pelanggan, bukan nama bank.</span>
                    </div>
                    <div class="ios-item">
                        <label for="maBankName">Nama Bank (tampil ke pelanggan)</label>
                        <input type="text" id="maBankName" class="form-control" maxlength="60"
                            placeholder="Bank Central Asia (BCA)">
                    </div>
                    <div class="ios-item">
                        <label for="maAccountNumber">Nomor Rekening</label>
                        <input type="text" id="maAccountNumber" class="form-control" maxlength="40"
                            placeholder="1234567890">
                    </div>
                    <div class="ios-item">
                        <label for="maAccountHolder">Atas Nama</label>
                        <input type="text" id="maAccountHolder" class="form-control" maxlength="120"
                            placeholder="PT ALIGO Digital Indonesia">
                    </div>
                    <div class="ios-item">
                        <label for="maNote">Catatan (opsional)</label>
                        <input type="text" id="maNote" class="form-control" maxlength="190"
                            placeholder="Mis. hanya transfer sesama bank">
                    </div>
                </div>

                <div class="ios-group-title">Penempatan</div>
                <div class="ios-group">
                    <div class="ios-item">
                        <label for="maPriority">Prioritas</label>
                        <input type="number" id="maPriority" class="form-control" min="1" max="9999" value="1">
                        <span class="ios-hint">Angka lebih kecil tampil lebih dulu.</span>
                    </div>
                    <div class="ios-row">
                        <span class="label">Status</span>
                        <label class="ios-switch m-0">
                            <input type="checkbox" id="maIsActive" checked>
                            <span></span>
                        </label>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-ios-cancel" data-bs-dismiss="modal">Batal</button>
                <button type="button" class="btn btn-ios-confirm" id="btnSaveAccount">
                    <i class="fa-solid fa-floppy-disk me-1"></i> Simpan
                </button>
            </div>

        </div>
    </div>
</div>
