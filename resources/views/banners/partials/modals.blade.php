{{-- Modal tambah/ubah banner. Mengikuti bahasa visual modal modul Layanan. --}}
<div class="modal fade modal-ios" id="bannerModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width:520px;">
        <div class="modal-content">

            <div class="modal-header">
                <h6 class="modal-title" id="bannerModalTitle">Tambah Banner</h6>
                <span class="modal-subtitle">Banner promosi etalase</span>
                <button type="button" class="btn-close-ios" data-bs-dismiss="modal" aria-label="Tutup">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <div class="modal-body">
                <div class="ios-note">
                    <i class="fa-solid fa-circle-info me-1"></i>
                    Gambar wajib berukuran tepat <strong>{{ $spec['width'] }}px × {{ $spec['height'] }}px</strong>
                    ({{ strtoupper(implode('/', $mimes)) }}, maks {{ round($spec['max_kb'] / 1024, 1) }} MB).
                    Urutan tampil ditentukan prioritas — angka 1 tampil paling depan.
                </div>

                <div class="ios-group-title">Informasi Banner</div>
                <div class="ios-group">
                    <div class="ios-item">
                        <label for="bnTitle">Judul Banner</label>
                        <input type="text" id="bnTitle" class="form-control" maxlength="150"
                            placeholder="Promo Diamond Mobile Legends">
                    </div>
                    <div class="ios-item">
                        <label for="bnLink">Link Tujuan</label>
                        <input type="url" id="bnLink" class="form-control" maxlength="2048"
                            placeholder="https://contoh-domain.id/promo">
                        <span class="ios-hint">Boleh dikosongkan bila banner tidak dapat diklik.</span>
                    </div>
                </div>

                <div class="ios-group-title">Gambar Banner</div>
                <div class="ios-group">
                    <div class="ios-item">
                        <div class="media-field" id="bannerMedia">
                            <input type="file" id="bnImage" accept="image/png,image/jpeg,image/webp">
                            <img class="media-preview" alt="Pratinjau banner"
                                style="aspect-ratio:{{ $spec['width'] }}/{{ $spec['height'] }};">
                            <div class="media-placeholder">
                                <i class="fa-solid fa-cloud-arrow-up"></i>
                                Klik atau seret berkas ke sini
                                <div class="mt-1">{{ $spec['width'] }} × {{ $spec['height'] }} px</div>
                            </div>
                        </div>
                        <div class="media-meta" style="display:none;">
                            <span>{{ $spec['width'] }} × {{ $spec['height'] }} px</span>
                            <button type="button" class="btn btn-link" data-role="clear">Ganti gambar</button>
                        </div>
                        <div class="media-error"></div>
                    </div>
                </div>

                <div class="ios-group-title">Penempatan</div>
                <div class="ios-group">
                    <div class="ios-item">
                        <label for="bnPriority">Prioritas</label>
                        <input type="number" id="bnPriority" class="form-control" min="1" max="9999"
                            value="1">
                        <span class="ios-hint" id="bnPriorityHint">Banner lain akan digeser mengikuti posisi ini.</span>
                    </div>
                    <div class="ios-row">
                        <span class="label">Status</span>
                        <label class="ios-switch m-0">
                            <input type="checkbox" id="bnIsActive" checked>
                            <span></span>
                        </label>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-ios-cancel" data-bs-dismiss="modal">Batal</button>
                <button type="button" class="btn btn-ios-confirm" id="btnSaveBanner">
                    <i class="fa-solid fa-floppy-disk me-1"></i> Simpan
                </button>
            </div>

        </div>
    </div>
</div>

{{-- Pratinjau ukuran penuh --}}
<div class="modal fade modal-ios" id="bannerPreviewModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title" id="bnPreviewTitle">Pratinjau Banner</h6>
                <button type="button" class="btn-close-ios" data-bs-dismiss="modal" aria-label="Tutup">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>
            <div class="modal-body">
                <img id="bnPreviewImage" alt="Pratinjau banner" class="w-100"
                    style="border-radius:12px; background:#fff;">
            </div>
        </div>
    </div>
</div>
