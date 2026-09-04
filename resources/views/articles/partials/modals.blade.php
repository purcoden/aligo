{{-- Modal Tambah / Ubah Artikel --}}
<div class="modal fade modal-ios" id="articleModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg" style="max-width:780px;">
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
                        <span class="ios-hint">Tampil di kartu beranda &amp; halaman daftar. Maksimal 300
                            karakter.</span>
                    </div>

                    {{-- CKEditor Input --}}
                    <div class="ios-item">
                        <label for="atBody">Isi Lengkap</label>
                        <div class="ckeditor-wrapper">
                            <textarea id="atBody" class="form-control" placeholder="Tulis isi artikel lengkap..."></textarea>
                        </div>
                        <span class="ios-hint">
                            Dirender langsung sebagai HTML di halaman detail.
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
                            Wajib berukuran tepat <strong>{{ $spec['width'] ?? 1200 }}px ×
                                {{ $spec['height'] ?? 630 }}px</strong>
                            ({{ strtoupper(implode('/', $mimes ?? ['jpg', 'png', 'webp'])) }}, maks
                            {{ round(($spec['max_kb'] ?? 2048) / 1024, 1) }} MB).
                            Dipakai di kartu artikel dan header halaman detail.
                        </div>
                        <div class="media-field" id="articleMedia">
                            <input type="file" id="atImage" accept="image/png,image/jpeg,image/webp">
                            <img class="media-preview" id="atImagePreview" alt="Pratinjau gambar utama"
                                style="aspect-ratio:{{ $spec['width'] ?? 1200 }}/{{ $spec['height'] ?? 630 }}; display:none;">
                            <div class="media-placeholder" id="atImagePlaceholder">
                                <i class="fa-solid fa-cloud-arrow-up"></i>
                                Klik atau seret berkas ke sini
                                <div class="mt-1">{{ $spec['width'] ?? 1200 }} × {{ $spec['height'] ?? 630 }} px</div>
                            </div>
                        </div>
                        <div class="media-meta" id="atImageMeta" style="display:none;">
                            <span>{{ $spec['width'] ?? 1200 }} × {{ $spec['height'] ?? 630 }} px</span>
                            <button type="button" class="btn btn-link" id="btnClearAtImage">Ganti gambar</button>
                        </div>
                        <div class="media-error text-danger small mt-1" id="atImageError"></div>
                    </div>
                </div>

                <div class="ios-group-title">SEO &amp; Bagikan ke Media Sosial</div>
                <div class="ios-group">
                    <div class="ios-item">
                        <label for="atMetaTitle">Meta Title</label>
                        <input type="text" id="atMetaTitle" class="form-control" maxlength="70"
                            placeholder="Kosongkan untuk memakai Judul di atas">
                        <span class="ios-hint">Tampil sebagai judul di hasil pencarian Google. Maksimal 70
                            karakter.</span>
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
                            Opsional. Rasio <strong>{{ $ogSpec['width'] ?? 1200 }}px ×
                                {{ $ogSpec['height'] ?? 630 }}px</strong> — gambar
                            yang muncul saat artikel ini dibagikan ke media sosial.
                        </div>
                        <div class="media-field" id="articleOgMedia">
                            <input type="file" id="atOgImage" accept="image/png,image/jpeg,image/webp">
                            <img class="media-preview" id="atOgImagePreview" alt="Pratinjau gambar OG"
                                style="aspect-ratio:{{ $ogSpec['width'] ?? 1200 }}/{{ $ogSpec['height'] ?? 630 }}; display:none;">
                            <div class="media-placeholder" id="atOgImagePlaceholder">
                                <i class="fa-solid fa-share-nodes"></i>
                                Klik atau seret berkas ke sini (opsional)
                                <div class="mt-1">{{ $ogSpec['width'] ?? 1200 }} × {{ $ogSpec['height'] ?? 630 }}
                                    px</div>
                            </div>
                        </div>
                        <div class="media-meta" id="atOgImageMeta" style="display:none;">
                            <span>{{ $ogSpec['width'] ?? 1200 }} × {{ $ogSpec['height'] ?? 630 }} px</span>
                            <button type="button" class="btn btn-link" id="btnClearAtOgImage">Ganti gambar</button>
                        </div>
                        <div class="media-error text-danger small mt-1" id="atOgImageError"></div>
                    </div>
                </div>

                <div class="ios-group-title">Penempatan</div>
                <div class="ios-group">
                    <div class="ios-item">
                        <label for="atPriority">Prioritas</label>
                        <input type="number" id="atPriority" class="form-control" min="1" max="9999"
                            value="1">
                        <span class="ios-hint" id="atPriorityHint">Artikel lain akan digeser mengikuti posisi
                            ini.</span>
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

{{-- Pratinjau Ukuran Penuh --}}
<div class="modal fade modal-ios" id="articlePreviewModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title" id="atPreviewTitle">Pratinjau Gambar</h6>
                <button type="button" class="btn-close-ios" data-bs-dismiss="modal" aria-label="Tutup">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>
            <div class="modal-body p-2">
                <img id="atPreviewImage" alt="Pratinjau artikel" class="w-100"
                    style="border-radius:12px; background:#fff;">
            </div>
        </div>
    </div>
</div>

@push('styles')
    <style>
        .ck-editor__editable_inline {
            min-height: 260px;
            max-height: 420px;
            border-bottom-left-radius: 10px !important;
            border-bottom-right-radius: 10px !important;
        }

        .ck-toolbar {
            border-top-left-radius: 10px !important;
            border-top-right-radius: 10px !important;
            background: #f8f9fa !important;
        }

        .ck-body-wrapper {
            z-index: 1060 !important;
        }
    </style>
@endpush

@push('js')
    {{-- CDN CKEditor 5 Superbuild --}}
    <script src="https://cdn.ckeditor.com/ckeditor5/41.2.0/superbuild/ckeditor.js"></script>

    <script>
        let atBodyEditor = null;
        let editingArticleId = null;

        if (typeof showLoading !== 'function') {
            window.showLoading = function(title = 'Memproses...') {
                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        ...(typeof iosConfig !== 'undefined' ? iosConfig : {}),
                        title: title,
                        allowOutsideClick: false,
                        allowEscapeKey: false,
                        showConfirmButton: false,
                        didOpen: () => {
                            Swal.showLoading();
                        }
                    });
                }
            };
        }

        if (typeof hideLoading !== 'function') {
            window.hideLoading = function() {
                if (typeof Swal !== 'undefined' && Swal.isVisible()) {
                    Swal.close();
                }
            };
        }

        // Inisialisasi CKEditor 5 Superbuild
        function initArticleEditor() {
            if (atBodyEditor || !document.querySelector('#atBody') || typeof CKEDITOR === 'undefined') return;

            CKEDITOR.ClassicEditor.create(document.querySelector('#atBody'), {
                toolbar: {
                    items: [
                        'sourceEditing', 'findAndReplace', '|',
                        'heading', '|',
                        'bold', 'italic', 'strikethrough', 'underline', 'code', 'subscript', 'superscript',
                        'removeFormat', '|',
                        'bulletedList', 'numberedList', 'todoList', '|',
                        'outdent', 'indent', '|',
                        'undo', 'redo', '|',
                        'fontSize', 'fontFamily', 'fontColor', 'fontBackgroundColor', 'highlight', '|',
                        'alignment', '|',
                        'link', 'insertTable', 'blockQuote', 'mediaEmbed', 'horizontalLine',
                        'specialCharacters', '|',
                        'selectAll'
                    ],
                    shouldNotGroupWhenFull: true
                },
                placeholder: 'Tulis isi artikel lengkap di sini...',
                removePlugins: [
                    'ExportPdf', 'ExportWord', 'AIAssistant', 'CKBox', 'CKFinder',
                    'EasyImage', 'RealTimeDeviceAddressing', 'MultiLevelList', 'Comments',
                    'TrackChanges', 'RevisionHistory', 'Pagination', 'WProofreader', 'MathType'
                ]
            }).then(editor => {
                atBodyEditor = editor;
            }).catch(err => {
                console.error('CKEditor Error:', err);
            });
        }

        function resetImageField(prefix) {
            $(`#${prefix}`).val('');
            $(`#${prefix}Preview`).hide().attr('src', '');
            $(`#${prefix}Placeholder`).show();
            $(`#${prefix}Meta`).hide();
            $(`#${prefix}Error`).text('');
        }

        function setupImagePreview(inputId, previewId, placeholderId, metaId) {
            $(`#${inputId}`).on('change', function() {
                const file = this.files[0];
                if (file) {
                    const reader = new FileReader();
                    reader.onload = function(e) {
                        $(`#${previewId}`).attr('src', e.target.result).show();
                        $(`#${placeholderId}`).hide();
                        $(`#${metaId}`).show();
                    };
                    reader.readAsDataURL(file);
                }
            });
        }

        window.openAccountFormArticle = function() {
            editingArticleId = null;
            $('#articleModalTitle').text('Tambah Artikel');
            $('#atTitle').val('');
            $('#atCategory').val('');
            $('#atExcerpt').val('');
            $('#atMetaTitle').val('');
            $('#atMetaDescription').val('');
            $('#atPublishedAt').val('');
            $('#atPriority').val(1);
            $('#atIsActive').prop('checked', true);

            if (atBodyEditor) {
                atBodyEditor.setData('');
            }

            resetImageField('atImage');
            resetImageField('atOgImage');

            $('#articleModal').modal('show');
        };

        window.openEditArticleForm = function(data) {
            editingArticleId = data.id;
            $('#articleModalTitle').text('Ubah Artikel');
            $('#atTitle').val(data.title || '');
            $('#atCategory').val(data.category || '');
            $('#atExcerpt').val(data.excerpt || '');
            $('#atMetaTitle').val(data.meta_title || '');
            $('#atMetaDescription').val(data.meta_description || '');
            $('#atPublishedAt').val(data.published_at || '');
            $('#atPriority').val(data.priority || 1);
            $('#atIsActive').prop('checked', !!data.is_active);

            if (atBodyEditor) {
                atBodyEditor.setData(data.body || '');
            } else {
                $('#atBody').val(data.body || '');
            }

            resetImageField('atImage');
            resetImageField('atOgImage');

            if (data.image_url) {
                $('#atImagePreview').attr('src', data.image_url).show();
                $('#atImagePlaceholder').hide();
                $('#atImageMeta').show();
            }

            if (data.og_image_url) {
                $('#atOgImagePreview').attr('src', data.og_image_url).show();
                $('#atOgImagePlaceholder').hide();
                $('#atOgImageMeta').show();
            }

            $('#articleModal').modal('show');
        };

        function saveArticle() {
            const bodyContent = atBodyEditor ? atBodyEditor.getData() : $('#atBody').val();

            const formData = new FormData();
            formData.append('_token', typeof csrfToken !== 'undefined' ? csrfToken : '');
            formData.append('title', $('#atTitle').val().trim());
            formData.append('category', $('#atCategory').val().trim());
            formData.append('excerpt', $('#atExcerpt').val().trim());
            formData.append('body', bodyContent);
            formData.append('meta_title', $('#atMetaTitle').val().trim());
            formData.append('meta_description', $('#atMetaDescription').val().trim());
            formData.append('published_at', $('#atPublishedAt').val());
            formData.append('priority', $('#atPriority').val() || 1);
            formData.append('is_active', $('#atIsActive').is(':checked') ? 1 : 0);

            const imgFile = $('#atImage')[0]?.files[0];
            if (imgFile) formData.append('image', imgFile);

            const ogImgFile = $('#atOgImage')[0]?.files[0];
            if (ogImgFile) formData.append('og_image', ogImgFile);

            let targetUrl = typeof routes !== 'undefined' && routes.store ? routes.store : '';
            if (editingArticleId) {
                formData.append('_method', 'PUT');
                targetUrl = typeof routes !== 'undefined' && routes.item ? `${routes.item}/${editingArticleId}` : '';
            }

            const btn = $('#btnSaveArticle').prop('disabled', true);
            showLoading('Menyimpan artikel...');

            $.ajax({
                url: targetUrl,
                type: 'POST',
                data: formData,
                processData: false,
                contentType: false,
                success: function(res) {
                    $('#articleModal').modal('hide');
                    if (typeof toastSuccess === 'function') toastSuccess(res.message);
                    if (typeof reloadTable === 'function') reloadTable(!!editingArticleId);
                },
                error: function(xhr) {
                    if (typeof swalError === 'function') {
                        swalError(xhr);
                    } else {
                        const msg = xhr.responseJSON?.message || 'Terjadi kesalahan.';
                        Swal.fire({
                            ...(typeof iosConfig !== 'undefined' ? iosConfig : {}),
                            icon: 'error',
                            title: 'Gagal',
                            text: msg
                        });
                    }
                },
                complete: function() {
                    btn.prop('disabled', false);
                    hideLoading();
                }
            });
        }

        $(document).ready(function() {
            initArticleEditor();

            if ($.fn.modal && $.fn.modal.Constructor) {
                $.fn.modal.Constructor.prototype._enforceFocus = function() {};
            }

            setupImagePreview('atImage', 'atImagePreview', 'atImagePlaceholder', 'atImageMeta');
            setupImagePreview('atOgImage', 'atOgImagePreview', 'atOgImagePlaceholder', 'atOgImageMeta');

            $('#btnClearAtImage').on('click', () => resetImageField('atImage'));
            $('#btnClearAtOgImage').on('click', () => resetImageField('atOgImage'));

            $('#btnSaveArticle').on('click', saveArticle);

            $(document).on('hidden.bs.modal', '.modal-ios', function() {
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
