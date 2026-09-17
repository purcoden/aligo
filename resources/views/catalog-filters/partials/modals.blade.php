{{-- Modal tambah/ubah filter katalog. Mengikuti bahasa visual modal modul lain. --}}
<div class="modal fade modal-ios" id="filterModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width:440px;">
        <div class="modal-content">

            <div class="modal-header">
                <h6 class="modal-title" id="filterModalTitle">Tambah Filter</h6>
                <span class="modal-subtitle">Tab kategori di beranda storefront</span>
                <button type="button" class="btn-close-ios" data-bs-dismiss="modal" aria-label="Tutup">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <div class="modal-body">
                <div class="ios-note">
                    <i class="fa-solid fa-circle-info me-1"></i>
                    Filter yang aktif tampil sebagai tab di beranda. Kategori yang belum di-assign ke filter mana
                    pun otomatis masuk tab "Lainnya".
                </div>

                <div class="ios-group-title">Identitas</div>
                <div class="ios-group">
                    <div class="ios-item">
                        <label for="cfLabel">Nama Filter</label>
                        <input type="text" id="cfLabel" class="form-control" maxlength="120"
                            placeholder="Mis. Sosial Media">
                        <span class="ios-hint" id="cfSystemHint" style="display:none;">
                            Filter bawaan sistem — nama boleh diubah, tapi tidak bisa dihapus.
                        </span>
                    </div>
                </div>

                <div class="ios-group-title">Tampilan</div>
                <div class="ios-group">
                    <div class="ios-item">
                        <label for="cfSortOrder">Urutan</label>
                        <input type="number" id="cfSortOrder" class="form-control" min="1" max="9999" value="1">
                        <span class="ios-hint">Angka kecil tampil lebih dulu sebagai tab. Bisa juga digeser lewat tombol panah di tabel.</span>
                    </div>
                    <div class="ios-row">
                        <span class="label">Status</span>
                        <label class="ios-switch m-0">
                            <input type="checkbox" id="cfIsActive" checked>
                            <span></span>
                        </label>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-ios-cancel" data-bs-dismiss="modal">Batal</button>
                <button type="button" class="btn btn-ios-confirm" id="btnSaveFilter">
                    <i class="fa-solid fa-floppy-disk me-1"></i> Simpan
                </button>
            </div>

        </div>
    </div>
</div>
