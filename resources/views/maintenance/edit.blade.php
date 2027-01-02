@section('title', 'Website & Maintenance Settings')
<x-app-layout>

    @include('vipayment.partials.table-styles')

    <div class="container-fluid">
        {{-- ================= HEADER ================= --}}
        <div class="header-box d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
            <div>
                <h5 class="mb-1 fw-bold">Website &amp; Maintenance Settings</h5>
                <span class="text-muted small">
                    Kelola status checkout, pengumuman popup maintenance, dan Full Maintenance Mode tanpa menyentuh kode maupun terminal
                </span>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="badge {{ $setting->checkout_enabled ? 'bg-success' : 'bg-danger' }} px-3 py-2" style="border-radius:8px;">
                    Checkout: {{ $setting->checkout_enabled ? 'ON' : 'OFF' }}
                </span>
                <span class="badge {{ $setting->isPopupActiveNow() ? 'bg-warning text-dark' : 'bg-secondary' }} px-3 py-2" style="border-radius:8px;">
                    Popup: {{ $setting->popup_enabled ? ($setting->isPopupActiveNow() ? 'AKTIF' : 'TERJADWAL') : 'OFF' }}
                </span>
                <span class="badge {{ $setting->full_maintenance_enabled ? 'bg-danger' : 'bg-success' }} px-3 py-2" style="border-radius:8px;">
                    Full Maintenance: {{ $setting->full_maintenance_enabled ? 'ON' : 'OFF' }}
                </span>
            </div>
        </div>

        @if (session('status'))
            <div class="alert alert-success shadow-sm mb-4" style="border-radius:12px;">
                <i class="fa-solid fa-circle-check me-2"></i>{{ session('status') }}
            </div>
        @endif

        @if ($errors->any())
            <div class="alert alert-danger shadow-sm mb-4" style="border-radius:12px;">
                <i class="fa-solid fa-triangle-exclamation me-2"></i>{{ $errors->first() }}
            </div>
        @endif

        <form method="POST" action="{{ route('maintenance-settings.update') }}" id="aligoMaintenanceForm" enctype="multipart/form-data">
            @csrf
            @method('PUT')

            {{-- ================= A. CHECKOUT CONTROL ================= --}}
            <div class="card border-0 shadow-sm mb-4" style="border-radius:12px;">
                <div class="card-body p-4">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
                        <div>
                            <h6 class="mb-1 fw-bold">A. Checkout Control</h6>
                            <p class="text-muted small mb-0">
                                Saat <strong>OFF</strong>, pengunjung tetap dapat membuka beranda, katalog, detail produk, login, dan riwayat transaksi, tetapi seluruh jalur checkout &amp; pembuatan transaksi baru ditolak di backend (HTTP 503).
                            </p>
                        </div>
                        <div class="form-check form-switch m-0">
                            <input class="form-check-input" type="checkbox" role="switch"
                                   id="checkout_enabled" name="checkout_enabled" value="1"
                                   @checked(old('checkout_enabled', $setting->checkout_enabled))>
                            <label class="form-check-label fw-semibold" for="checkout_enabled">
                                Izinkan Checkout Baru
                            </label>
                        </div>
                    </div>

                    <div class="mb-0">
                        <label for="checkout_disabled_message" class="form-label small fw-semibold">Pesan Saat Checkout Dinonaktifkan</label>
                        <input type="text" id="checkout_disabled_message" name="checkout_disabled_message"
                               class="form-control @error('checkout_disabled_message') is-invalid @enderror"
                               maxlength="255" required
                               value="{{ old('checkout_disabled_message', $setting->checkout_disabled_message) }}">
                        @error('checkout_disabled_message') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                </div>
            </div>

            {{-- ================= B. MAINTENANCE ANNOUNCEMENT POPUP ================= --}}
            <div class="card border-0 shadow-sm mb-4" style="border-radius:12px;">
                <div class="card-body p-4">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
                        <div>
                            <h6 class="mb-1 fw-bold">B. Maintenance Announcement Popup</h6>
                            <p class="text-muted small mb-0">
                                Muncul sekali saat pengunjung pertama kali membuka website. Setelah ditutup, tidak akan muncul ulang untuk versi pengumuman yang sama (Versi aktif: <code>{{ $setting->popup_version }}</code>).
                            </p>
                        </div>
                        <div class="d-flex align-items-center gap-3">
                            <button type="button" class="btn btn-outline-secondary btn-sm px-3" id="btnPreviewPopup" style="border-radius:8px;">
                                <i class="fa-solid fa-eye me-1"></i> Preview Popup
                            </button>
                            <div class="form-check form-switch m-0">
                                <input class="form-check-input" type="checkbox" role="switch"
                                       id="popup_enabled" name="popup_enabled" value="1"
                                       @checked(old('popup_enabled', $setting->popup_enabled))>
                                <label class="form-check-label fw-semibold" for="popup_enabled">
                                    Aktifkan Popup
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="row g-3">
                        <div class="col-12">
                            <label for="popup_title" class="form-label small fw-semibold">Judul Pengumuman</label>
                            <input type="text" id="popup_title" name="popup_title"
                                   class="form-control @error('popup_title') is-invalid @enderror"
                                   maxlength="120" placeholder="Contoh: Pemeliharaan Terjadwal Sistem Top Up"
                                   value="{{ old('popup_title', $setting->popup_title) }}">
                            @error('popup_title') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-12">
                            <label for="popup_message" class="form-label small fw-semibold">Isi Pesan Pengumuman</label>
                            <textarea id="popup_message" name="popup_message" rows="3"
                                      class="form-control @error('popup_message') is-invalid @enderror"
                                      maxlength="2000"
                                      placeholder="Tulis informasi maintenance atau pemberitahuan penting untuk pengunjung...">{{ old('popup_message', $setting->popup_message) }}</textarea>
                            @error('popup_message') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-6">
                            <label for="popup_starts_at" class="form-label small fw-semibold">Jadwal Mulai (Opsional)</label>
                            <input type="datetime-local" id="popup_starts_at" name="popup_starts_at"
                                   class="form-control @error('popup_starts_at') is-invalid @enderror"
                                   value="{{ old('popup_starts_at', $setting->popup_starts_at?->format('Y-m-d\TH:i')) }}">
                            @error('popup_starts_at') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-6">
                            <label for="popup_ends_at" class="form-label small fw-semibold">Jadwal Berakhir (Opsional)</label>
                            <input type="datetime-local" id="popup_ends_at" name="popup_ends_at"
                                   class="form-control @error('popup_ends_at') is-invalid @enderror"
                                   value="{{ old('popup_ends_at', $setting->popup_ends_at?->format('Y-m-d\TH:i')) }}">
                            @error('popup_ends_at') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-12">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="popup_bump_version" name="popup_bump_version" value="1">
                                <label class="form-check-label small text-muted" for="popup_bump_version">
                                    Terbitkan versi baru agar popup tampil kembali bagi pengunjung yang sudah menutup pengumuman sebelumnya (otomatis dibuat jika judul/isi diubah).
                                </label>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- ================= C. FULL MAINTENANCE MODE ================= --}}
            <div class="card border-0 shadow-sm mb-4" style="border-radius:12px; border-left: 4px solid #dc3545 !important;">
                <div class="card-body p-4">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
                        <div>
                            <h6 class="mb-1 fw-bold text-danger">C. Full Maintenance Mode</h6>
                            <p class="text-muted small mb-0">
                                Menampilkan halaman maintenance (HTTP 503) untuk seluruh pengunjung publik. Admin yang login tetap dapat mengakses panel admin, dan endpoint sistem (<code>/up</code>, <code>/webhooks/*</code> Duitku &amp; Digiflazz) tetap berjalan agar transaksi yang sudah dibayar tidak terganggu.
                            </p>
                        </div>
                        <div class="form-check form-switch m-0">
                            <input class="form-check-input" type="checkbox" role="switch"
                                   id="full_maintenance_enabled" name="full_maintenance_enabled" value="1"
                                   data-initial="{{ $setting->full_maintenance_enabled ? '1' : '0' }}"
                                   @checked(old('full_maintenance_enabled', $setting->full_maintenance_enabled))>
                            <label class="form-check-label fw-bold text-danger" for="full_maintenance_enabled">
                                Aktifkan Full Maintenance
                            </label>
                        </div>
                    </div>

                    <div class="row g-3">
                        <div class="col-12">
                            <label for="full_maintenance_title" class="form-label small fw-semibold">Judul Halaman Maintenance</label>
                            <input type="text" id="full_maintenance_title" name="full_maintenance_title"
                                   class="form-control @error('full_maintenance_title') is-invalid @enderror"
                                   maxlength="120" required
                                   value="{{ old('full_maintenance_title', $setting->full_maintenance_title) }}">
                            @error('full_maintenance_title') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-12">
                            <label for="full_maintenance_message" class="form-label small fw-semibold">Pesan Halaman Maintenance</label>
                            <textarea id="full_maintenance_message" name="full_maintenance_message" rows="3"
                                      class="form-control @error('full_maintenance_message') is-invalid @enderror"
                                      maxlength="2000"
                                      placeholder="Opsional — kosongkan jika tidak ingin menampilkan pesan tambahan.">{{ old('full_maintenance_message', $setting->full_maintenance_message) }}</textarea>
                            @error('full_maintenance_message') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-12">
                            @php
                                $currentMaintImageUrl = $setting->fullMaintenanceImageUrl();
                                $defaultMaintImageUrl = is_file(public_path(\App\Models\SiteMaintenanceSetting::DEFAULT_MAINTENANCE_IMAGE))
                                    ? asset(\App\Models\SiteMaintenanceSetting::DEFAULT_MAINTENANCE_IMAGE)
                                    : '';
                            @endphp
                            <label for="full_maintenance_image" class="form-label small fw-semibold">Ilustrasi Halaman Full Maintenance (Opsional)</label>
                            <div class="d-flex flex-column flex-md-row align-items-start gap-3">
                                <div class="d-flex align-items-center justify-content-center flex-shrink-0 text-center"
                                     style="width:140px; height:104px; background:#FDFDFD; border-radius:12px; border:1px solid rgba(26,52,95,0.14); padding:10px;">
                                    <img id="fullMaintImagePreview"
                                         src="{{ $currentMaintImageUrl ?? '' }}"
                                         data-default-src="{{ $defaultMaintImageUrl }}"
                                         alt="Preview Ilustrasi Full Maintenance"
                                         class="{{ $currentMaintImageUrl ? '' : 'd-none' }}"
                                         style="max-width:100%; max-height:100%; object-fit:contain;">
                                    <span id="fullMaintImageEmpty" class="small text-secondary {{ $currentMaintImageUrl ? 'd-none' : '' }}" style="font-size:11px; line-height:1.4;">
                                        Belum ada ilustrasi
                                    </span>
                                </div>
                                <div class="flex-grow-1 w-100">
                                    <div class="mb-2">
                                        <span class="badge {{ $setting->hasCustomMaintenanceImage() ? 'bg-primary' : ($currentMaintImageUrl ? 'bg-secondary' : 'bg-dark') }}" id="fullMaintImageBadge">
                                            {{ $setting->hasCustomMaintenanceImage() ? 'Ilustrasi Custom Admin' : ($currentMaintImageUrl ? 'Ilustrasi Bawaan Sistem' : 'Belum Ada Ilustrasi') }}
                                        </span>
                                    </div>
                                    <input type="file" id="full_maintenance_image" name="full_maintenance_image"
                                           class="form-control @error('full_maintenance_image') is-invalid @enderror"
                                           accept="image/png,image/jpeg,image/webp">
                                    @error('full_maintenance_image') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                    <div class="form-text">
                                        Format: PNG, WebP, atau JPG (maks. 2 MB). Disarankan gambar berlatar transparan agar menyatu dengan background gelap ALIGO.
                                    </div>
                                    @if ($setting->hasCustomMaintenanceImage())
                                        <div class="form-check mt-2">
                                            <input class="form-check-input" type="checkbox" id="remove_full_maintenance_image" name="remove_full_maintenance_image" value="1">
                                            <label class="form-check-label small text-danger" for="remove_full_maintenance_image">
                                                Hapus ilustrasi custom
                                            </label>
                                        </div>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span class="small text-muted">
                    @if ($setting->updated_at)
                        Terakhir diperbarui: {{ $setting->updated_at->format('d/m/Y H:i') }}
                        @if ($setting->updatedBy) oleh <strong>{{ $setting->updatedBy->name }}</strong> @endif
                    @endif
                </span>
                <button type="submit" class="btn btn-ios-pink-shadow shadow-sm px-4" style="border-radius:10px;">
                    <i class="fa-solid fa-floppy-disk me-2"></i> Simpan Pengaturan Maintenance
                </button>
            </div>
        </form>
    </div>

    {{-- Modal Preview Maintenance Popup (wajib tutup lewat tombol Mengerti) --}}
    <div class="modal fade" id="popupPreviewModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false" aria-labelledby="popupPreviewTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0" style="background:#121721; color:#F1F5F9; border-radius:18px; border:1px solid rgba(198,198,42,0.35) !important;">
                <div class="modal-body p-4">
                    <span class="d-inline-block px-3 py-1 mb-2 fw-bold text-uppercase"
                          style="font-size:11px; border-radius:999px; background:rgba(198,198,42,0.14); color:#E8E85A; border:1px solid rgba(198,198,42,0.35);">
                        Preview Pengumuman ALIGO
                    </span>
                    <h5 id="popupPreviewTitle" class="fw-bold text-white mb-2"></h5>
                    <p id="popupPreviewMessage" class="mb-4" style="color:#CBD5E1; font-size:14px; line-height:1.65; white-space:pre-line;"></p>
                    <div class="d-flex justify-content-end">
                        <button type="button" class="btn fw-bold px-4" data-bs-dismiss="modal"
                                style="background:#C6C62A; color:#10242C; border-radius:10px;">
                            Mengerti
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @push('js')
        <script nonce="{{ request()->attributes->get('csp_nonce') }}">
            (function () {
                const previewBtn = document.getElementById('btnPreviewPopup');
                if (previewBtn) {
                    previewBtn.addEventListener('click', function () {
                        const title = document.getElementById('popup_title').value.trim() || '(Judul pengumuman belum diisi)';
                        const msg = document.getElementById('popup_message').value.trim() || '(Isi pesan pengumuman belum diisi)';
                        document.getElementById('popupPreviewTitle').textContent = title;
                        document.getElementById('popupPreviewMessage').textContent = msg;
                        bootstrap.Modal.getOrCreateInstance(document.getElementById('popupPreviewModal'), {
                            backdrop: 'static',
                            keyboard: false,
                        }).show();
                    });
                }

                const form = document.getElementById('aligoMaintenanceForm');
                const imgInput = document.getElementById('full_maintenance_image');
                const imgPreview = document.getElementById('fullMaintImagePreview');
                const imgEmpty = document.getElementById('fullMaintImageEmpty');
                const removeImgCheck = document.getElementById('remove_full_maintenance_image');
                if (imgInput && imgPreview) {
                    const initialSrc = imgPreview.getAttribute('src') || '';
                    const syncPreview = function (src) {
                        if (src) {
                            imgPreview.src = src;
                            imgPreview.classList.remove('d-none');
                            if (imgEmpty) imgEmpty.classList.add('d-none');
                        } else {
                            imgPreview.removeAttribute('src');
                            imgPreview.classList.add('d-none');
                            if (imgEmpty) imgEmpty.classList.remove('d-none');
                        }
                    };
                    imgInput.addEventListener('change', function () {
                        const file = imgInput.files && imgInput.files[0];
                        if (!file) {
                            syncPreview(initialSrc);
                            return;
                        }
                        if (removeImgCheck) {
                            removeImgCheck.checked = false;
                        }
                        const reader = new FileReader();
                        reader.onload = function (ev) {
                            if (ev.target && typeof ev.target.result === 'string') {
                                syncPreview(ev.target.result);
                            }
                        };
                        reader.readAsDataURL(file);
                    });
                    if (removeImgCheck) {
                        removeImgCheck.addEventListener('change', function () {
                            if (removeImgCheck.checked) {
                                imgInput.value = '';
                                syncPreview(imgPreview.getAttribute('data-default-src') || '');
                            } else {
                                syncPreview(initialSrc);
                            }
                        });
                    }
                }
                const fullToggle = document.getElementById('full_maintenance_enabled');
                if (form && fullToggle) {
                    form.addEventListener('submit', function (e) {
                        const wasOff = fullToggle.getAttribute('data-initial') === '0';
                        if (wasOff && fullToggle.checked && !form.dataset.confirmedFull) {
                            e.preventDefault();
                            if (typeof Swal !== 'undefined') {
                                Swal.fire({
                                    icon: 'warning',
                                    title: 'Aktifkan Full Maintenance Mode?',
                                    text: 'Pengunjung publik akan melihat halaman maintenance (HTTP 503). Panel Admin dan webhook pembayaran tetap berjalan normal.',
                                    showCancelButton: true,
                                    confirmButtonText: 'Ya, Aktifkan',
                                    cancelButtonText: 'Batal',
                                    confirmButtonColor: '#dc3545',
                                }).then(function (result) {
                                    if (result.isConfirmed) {
                                        form.dataset.confirmedFull = '1';
                                        form.submit();
                                    }
                                });
                            } else if (window.confirm('Aktifkan Full Maintenance Mode untuk seluruh pengunjung publik?')) {
                                form.dataset.confirmedFull = '1';
                                form.submit();
                            }
                        }
                    });
                }
            })();
        </script>
    @endpush
</x-app-layout>
