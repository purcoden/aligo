{{-- Modal tambah/ubah kategori layanan. Mengikuti modal modul Layanan. --}}
<div class="modal fade modal-ios" id="categoryModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width:460px;">
        <div class="modal-content">

            <div class="modal-header">
                <h6 class="modal-title" id="catModalTitle">Tambah Kategori</h6>
                <span class="modal-subtitle">{{ $meta['label'] }}</span>
                <button type="button" class="btn-close-ios" data-bs-dismiss="modal" aria-label="Tutup">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <div class="modal-body">
                <div class="ios-note">
                    <i class="fa-solid fa-circle-info me-1"></i>
                    <span id="catNote">
                        Nama kategori harus sama persis dengan kolom
                        <strong>{{ $meta['category_label'] }}</strong> pada katalog layanan agar layanan otomatis
                        tertaut.
                    </span>
                </div>

                <div class="ios-group-title">Identitas</div>
                <div class="ios-group">
                    <div class="ios-item" id="catNameItem">
                        <label for="catName">Nama Kategori (Provider)</label>
                        <input type="text" id="catName" class="form-control" maxlength="120"
                            placeholder="Mobile Legends">
                        <span class="ios-hint">Dipakai sebagai kunci pencocokan dengan layanan.</span>
                    </div>
                    <div class="ios-row d-none" id="catNameRow">
                        <span class="label">Nama Provider</span>
                        <span class="value service-code text-pink-brand" id="catNameValue">-</span>
                    </div>
                    <div class="ios-item">
                        <label for="catLabel">Nama Tampil</label>
                        <input type="text" id="catLabel" class="form-control" maxlength="120"
                            placeholder="Mobile Legends: Bang Bang">
                        <span class="ios-hint">Kosongkan untuk mengikuti nama provider.</span>
                    </div>
                    <div class="ios-row d-none" id="catCountRow">
                        <span class="label">Layanan Tertaut</span>
                        <span class="value" id="catCountValue">0</span>
                    </div>
                </div>

                <div class="ios-group-title">Gambar Kategori <span class="text-lowercase">(opsional)</span></div>
                <div class="ios-group">
                    <div class="ios-item">
                        {{-- aspect-ratio pratinjau default 1:1 (rekomendasi) — JS menyesuaikan
                             ke rasio berkas yang benar-benar dipilih (1:1 atau 2:3) begitu
                             gambar dipilih, lihat media-field-script.blade.php. --}}
                        <div class="media-field" id="categoryMedia" style="max-width:220px; margin:0 auto;">
                            <input type="file" id="catImage" accept="image/png,image/jpeg,image/webp">
                            <img class="media-preview" alt="Pratinjau kategori" style="width:128px; aspect-ratio:1/1;">
                            <div class="media-placeholder">
                                <i class="fa-solid fa-cloud-arrow-up"></i>
                                Klik atau seret berkas
                                <div class="mt-1">Rasio 1:1 atau 2:3</div>
                            </div>
                        </div>
                        <div class="media-meta" style="display:none;">
                            <span data-role="dimensions"></span>
                            <button type="button" class="btn btn-link" data-role="clear">Hapus gambar</button>
                        </div>
                        <div class="media-error"></div>
                        <span class="ios-hint">
                            Rasio 1:1 (disarankan {{ $spec['recommended_width'] }}×{{ $spec['recommended_height'] }}px)
                            atau 2:3 bila diisi — gambar tidak di-crop saat unggah, kartu katalog otomatis
                            memotong tampilannya ke 2:3. Boleh dikosongkan.
                        </span>
                    </div>
                </div>

                <div class="ios-group-title">Tampilan</div>
                <div class="ios-group">
                    <div class="ios-item">
                        <label for="catSortOrder">Urutan</label>
                        <input type="number" id="catSortOrder" class="form-control" min="0" max="9999"
                            value="0">
                        <span class="ios-hint">Angka kecil tampil lebih dulu di etalase.</span>
                    </div>
                    <div class="ios-item">
                        <label for="catCatalogFilter">Filter Katalog</label>
                        <select id="catCatalogFilter" class="form-select">
                            <option value="">LAINNYA</option>
                            @foreach ($catalogFilters as $filter)
                                <option value="{{ $filter->id }}">
                                    {{ $filter->label }}{{ $filter->is_active ? '' : ' (nonaktif)' }}
                                </option>
                            @endforeach
                        </select>
                        <span class="ios-hint">Menentukan tab kategori ini tampil di beranda storefront.</span>
                    </div>
                    <div class="ios-row">
                        <span class="label">Status</span>
                        <label class="ios-switch m-0">
                            <input type="checkbox" id="catIsActive" checked>
                            <span></span>
                        </label>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-ios-cancel" data-bs-dismiss="modal">Batal</button>
                <button type="button" class="btn btn-ios-confirm" id="btnSaveCategory">
                    <i class="fa-solid fa-floppy-disk me-1"></i> Simpan
                </button>
            </div>

        </div>
    </div>
</div>
