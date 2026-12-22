{{-- Modal tambah/ubah artikel. Mengikuti bahasa visual modal Banner Promotion. --}}
<div class="modal fade modal-ios" id="articleModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg" style="max-width:680px;">
        <div class="modal-content">

            <div class="modal-header">
                <h6 class="modal-title" id="articleModalTitle">Tambah Artikel</h6>
                <span class="modal-subtitle">Informasi &amp; Berita storefront</span>
                <button type="button" class="btn-close-ios" data-bs-dismiss="modal" aria-label="Tutup">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <div class="modal-body">
                <div class="ios-group-title">Isi Artikel</div>
                <div class="ios-group">
                    <div class="ios-item">
                        <label for="atTitle">Judul</label>
                        <input type="text" id="atTitle" class="form-control" maxlength="180"
                            placeholder="Promo Akhir Tahun Sudah Dimulai!">
                        <span class="ios-hint">URL halaman detail dibuat otomatis dari judul ini.</span>
                    </div>
                    <div class="ios-item">
                        <label for="atCategory">Kategori</label>
                        <input type="text" id="atCategory" class="form-control" maxlength="60"
                            placeholder="Promo, Pembayaran, Layanan, Pemeliharaan, ...">
                    </div>
                    <div class="ios-item">
                        <label for="atExcerpt">Ringkasan</label>
                        <textarea id="atExcerpt" class="form-control" rows="2" maxlength="300"
                            placeholder="Satu-dua kalimat yang tampil di kartu artikel."></textarea>
                        <span class="ios-hint">Tampil di kartu beranda &amp; halaman daftar. Maksimal 300 karakter.</span>
                    </div>
                    <div class="ios-item">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label for="atBody" class="mb-0">Isi Lengkap</label>
                            <small id="atBodyWordCount" class="text-muted fw-semibold">0 / 2.000 kata</small>
                        </div>
                        <textarea id="atBody" class="form-control" rows="10"
                            placeholder="Isi lengkap artikel. Boleh memakai tag HTML dasar: <p>, <h2>, <h3>, <ul>, <li>, <strong>, <a>, <blockquote>, <img>."></textarea>
                        <span class="ios-hint">
                            Maksimal <strong>2.000 kata</strong>. Sertakan paragraf penutup berisi ajakan top up di <strong>https://aligo.id</strong> yang natural sesuai topik artikel.
                        </span>
                    </div>
                    <div class="ios-item">
                        <label for="atPublishedAt">Tanggal Terbit</label>
                        <input type="date" id="atPublishedAt" class="form-control">
                        <span class="ios-hint">Boleh diisi tanggal di masa depan untuk menjadwalkan publikasi.</span>
                    </div>
                </div>

                <div class="ios-group-title">Gambar Utama</div>
                <div class="ios-group">
                    <div class="ios-item">
                        <div class="ios-note">
                            <i class="fa-solid fa-circle-info me-1"></i>
                            Wajib berukuran tepat <strong>{{ $spec['width'] }}px × {{ $spec['height'] }}px</strong>
                            ({{ strtoupper(implode('/', $mimes)) }}, maks {{ round($spec['max_kb'] / 1024, 1) }} MB).
                            Dipakai di kartu artikel dan header halaman detail.
                        </div>
                        <div class="media-field" id="articleMedia">
                            <input type="file" id="atImage" accept="image/png,image/jpeg,image/webp">
                            <img class="media-preview" alt="Pratinjau gambar utama"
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

                <div class="ios-group-title">SEO &amp; Bagikan ke Media Sosial</div>
                <div class="ios-group">
                    <div class="ios-item">
                        <label for="atMetaTitle">Meta Title</label>
                        <input type="text" id="atMetaTitle" class="form-control" maxlength="70"
                            placeholder="Kosongkan untuk memakai Judul di atas">
                        <span class="ios-hint">Tampil sebagai judul di hasil pencarian Google. Maksimal 70 karakter — lebih dari itu akan dipotong browser pencarian.</span>
                    </div>
                    <div class="ios-item">
                        <label for="atMetaDescription">Meta Description</label>
                        <textarea id="atMetaDescription" class="form-control" rows="2" maxlength="160"
                            placeholder="Kosongkan untuk memakai Ringkasan di atas"></textarea>
                        <span class="ios-hint">Tampil sebagai cuplikan di hasil pencarian. Maksimal 160 karakter.</span>
                    </div>
                    <div class="ios-item">
                        <div class="ios-note">
                            <i class="fa-solid fa-circle-info me-1"></i>
                            Opsional. Rasio <strong>{{ $ogSpec['width'] }}px × {{ $ogSpec['height'] }}px</strong> — gambar
                            yang muncul saat artikel ini dibagikan ke WhatsApp/Facebook/Twitter. Kosongkan untuk memakai
                            Gambar Utama di atas.
                        </div>
                        <div class="media-field" id="articleOgMedia">
                            <input type="file" id="atOgImage" accept="image/png,image/jpeg,image/webp">
                            <img class="media-preview" alt="Pratinjau gambar Open Graph"
                                style="aspect-ratio:{{ $ogSpec['width'] }}/{{ $ogSpec['height'] }};">
                            <div class="media-placeholder">
                                <i class="fa-solid fa-share-nodes"></i>
                                Klik atau seret berkas ke sini (opsional)
                                <div class="mt-1">{{ $ogSpec['width'] }} × {{ $ogSpec['height'] }} px</div>
                            </div>
                        </div>
                        <div class="media-meta" style="display:none;">
                            <span>{{ $ogSpec['width'] }} × {{ $ogSpec['height'] }} px</span>
                            <button type="button" class="btn btn-link" data-role="clear">Ganti gambar</button>
                        </div>
                        <div class="media-error"></div>
                    </div>
                </div>

                <div class="ios-group-title">Penempatan</div>
                <div class="ios-group">
                    <div class="ios-item">
                        <label for="atPriority">Prioritas</label>
                        <input type="number" id="atPriority" class="form-control" min="1" max="9999" value="1">
                        <span class="ios-hint" id="atPriorityHint">Artikel lain akan digeser mengikuti posisi ini.</span>
                    </div>
                    <div class="ios-row">
                        <span class="label">Status</span>
                        <label class="ios-switch m-0">
                            <input type="checkbox" id="atIsActive" checked>
                            <span></span>
                        </label>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-ios-cancel" data-bs-dismiss="modal">Batal</button>
                <button type="button" class="btn btn-ios-confirm" id="btnSaveArticle">
                    <i class="fa-solid fa-floppy-disk me-1"></i> Simpan
                </button>
            </div>

        </div>
    </div>
</div>

{{-- Pratinjau ukuran penuh --}}
<div class="modal fade modal-ios" id="articlePreviewModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title" id="atPreviewTitle">Pratinjau Artikel</h6>
                <button type="button" class="btn-close-ios" data-bs-dismiss="modal" aria-label="Tutup">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>
            <div class="modal-body">
                <img id="atPreviewImage" alt="Pratinjau artikel" class="w-100"
                    style="border-radius:12px; background:#fff;">
            </div>
        </div>
    </div>
</div>
