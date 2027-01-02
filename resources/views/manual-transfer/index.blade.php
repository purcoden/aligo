@section('title', 'Transfer Manual')
<x-app-layout>

    @include('vipayment.partials.table-styles')
    @include('vipayment.partials.modal-styles')

    @php
        $perms = DB::table('role_permissions')
            ->join('modules', 'role_permissions.module_id', '=', 'modules.id')
            ->where('role_id', auth()->user()->role_id)
            ->where('modules.slug', 'manual-transfer')
            ->first();

        $bankLabels = [
            'bca' => 'BCA', 'blu' => 'blu by BCA Digital', 'bni' => 'BNI', 'bri' => 'BRI', 'mandiri' => 'Mandiri',
            'permata' => 'Permata', 'cimb' => 'CIMB Niaga', 'bsi' => 'BSI',
            'danamon' => 'Danamon', 'btn' => 'BTN', 'ocbc' => 'OCBC',
            'seabank' => 'SeaBank', 'jago' => 'Bank Jago', 'other' => 'Lainnya',
        ];
    @endphp

    <div class="container-fluid">
        <div class="header-box d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4">
            <div>
                <h5 class="mb-0 fw-bold">Transfer Manual &amp; QRIS Manual</h5>
                <span class="text-muted small">
                    Kelola seluruh metode pembayaran manual: rekening transfer bank dan QRIS statis milik merchant
                </span>
            </div>
            <div class="d-flex flex-column flex-sm-row gap-2 mt-3 mt-md-0 btn-group-wrapper">
                @if ($perms->can_create ?? false)
                    <button type="button" class="btn btn-ios-pink-shadow shadow-sm px-3" style="border-radius:10px;"
                        data-action="open-account-form">
                        <i class="fa-solid fa-plus me-2"></i> Tambah Rekening
                    </button>
                @endif
                <button type="button" class="btn btn-ios-secondary shadow-sm px-3" style="border-radius:10px;"
                    data-action="reload-table">
                    <i class="fa-solid fa-rotate me-2"></i> Muat Ulang
                </button>
            </div>
        </div>

        {{-- ================= DESKTOP TABLE ================= --}}
        <div class="card border-0 shadow-sm d-none d-md-block" style="border-radius:12px;">
            <div class="card-body p-0">
                <div class="app-datatable-default overflow-auto p-3">
                    <table id="accountTable" class="display app-data-table default-data-table service-table w-100">
                        <thead>
                            <tr>
                                <th class="text-center" style="width:4%;">No</th>
                                <th>Bank</th>
                                <th>No. Rekening</th>
                                <th>Atas Nama</th>
                                <th class="text-center">Prioritas</th>
                                <th class="text-center">Status</th>
                                <th class="text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- ================= MOBILE CARDS ================= --}}
        <div class="d-md-none">
            <div id="cardListContainer" class="row g-2"></div>
            <div id="mobilePager" class="d-flex justify-content-between align-items-center mt-3"></div>
        </div>

        {{-- ================= QRIS MANUAL (QR STATIS MERCHANT) ================= --}}
        @if (session('status'))
            <div class="alert alert-success shadow-sm mt-4" style="border-radius:12px;">
                <i class="fa-solid fa-circle-check me-2"></i>{{ session('status') }}
            </div>
        @endif

        <form method="POST" action="{{ route('manual-transfer.qris.update') }}" enctype="multipart/form-data" class="mt-4">
            @csrf
            @method('PUT')
            <div class="card border-0 shadow-sm" style="border-radius:12px;">
                <div class="card-body p-4">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                        <div>
                            <h6 class="mb-1 fw-bold">QRIS Manual (QR Milik Sendiri)</h6>
                            <p class="text-muted small mb-0">
                                Dana masuk langsung ke rekening merchant tanpa payment gateway. Pelanggan mengunggah bukti bayar dan pesanan diverifikasi manual oleh admin di menu <strong>Transaksi</strong>.
                            </p>
                        </div>
                        <div class="form-check form-switch m-0">
                            <input class="form-check-input" type="checkbox" role="switch" name="qris_manual_active" id="qris_manual_active" value="1"
                                {{ old('qris_manual_active', $setting->qris_manual_active) ? 'checked' : '' }}
                                @disabled(!($perms->can_edit ?? false))>
                            <label class="form-check-label small text-muted" for="qris_manual_active">Aktif di frontend</label>
                        </div>
                    </div>

                    @error('qris_manual_image')
                        <div class="alert alert-danger py-2 px-3 small" style="border-radius:10px;">
                            <i class="fa-solid fa-triangle-exclamation me-1"></i>{{ $message }}
                        </div>
                    @enderror

                    <div class="row g-4 align-items-start">
                        <div class="col-md-4 col-lg-3">
                            <label class="form-label small fw-semibold text-muted">Preview QRIS</label>
                            <div class="border rounded-3 d-flex align-items-center justify-content-center p-2 bg-light" style="width:168px; height:168px;">
                                <img alt="QRIS merchant" id="qrisManualPreviewImg"
                                     class="img-fluid rounded" style="max-height:152px; object-fit:contain;"
                                     @if ($setting->qris_manual_image_url) src="{{ $setting->qris_manual_image_url }}" @else hidden @endif>
                                <span id="qrisManualPreviewEmpty" class="small text-muted text-center"
                                      @if ($setting->qris_manual_image_url) hidden @endif>
                                    Belum ada<br>gambar QRIS
                                </span>
                            </div>
                        </div>

                        <div class="col-md-8 col-lg-9">
                            <div class="row g-3">
                                <div class="col-12">
                                    <label for="qris_manual_image" class="form-label small fw-semibold">Upload Gambar QRIS</label>
                                    <input type="file" name="qris_manual_image" id="qris_manual_image"
                                           accept="image/jpeg,image/png,image/webp"
                                           class="form-control @error('qris_manual_image') is-invalid @enderror"
                                           @disabled(!($perms->can_edit ?? false))>
                                    <div class="form-text">JPG/PNG/WebP, maks 4 MB. Gunakan berkas QR asli agar mudah dipindai pelanggan.</div>
                                    @if ($setting->qris_manual_image_url)
                                        <div class="form-check mt-2">
                                            <input class="form-check-input" type="checkbox" value="1"
                                                   name="qris_manual_image_remove" id="qris_manual_image_remove"
                                                   @disabled(!($perms->can_edit ?? false))>
                                            <label class="form-check-label small text-muted" for="qris_manual_image_remove">
                                                Hapus gambar QRIS (kanal otomatis dinonaktifkan)
                                            </label>
                                        </div>
                                    @endif
                                </div>

                                <div class="col-md-6">
                                    <label for="qris_manual_merchant_name" class="form-label small fw-semibold">Nama Merchant / Penerima</label>
                                    <input type="text" name="qris_manual_merchant_name" id="qris_manual_merchant_name"
                                           class="form-control @error('qris_manual_merchant_name') is-invalid @enderror"
                                           maxlength="120" placeholder="mis. ALIGO DIGITAL"
                                           value="{{ old('qris_manual_merchant_name', $setting->qris_manual_merchant_name) }}"
                                           @disabled(!($perms->can_edit ?? false))>
                                    @error('qris_manual_merchant_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-md-6">
                                    <label for="qris_manual_nmid" class="form-label small fw-semibold">NMID (opsional)</label>
                                    <input type="text" name="qris_manual_nmid" id="qris_manual_nmid"
                                           class="form-control @error('qris_manual_nmid') is-invalid @enderror"
                                           maxlength="40" placeholder="mis. ID1025456914668"
                                           value="{{ old('qris_manual_nmid', $setting->qris_manual_nmid) }}"
                                           @disabled(!($perms->can_edit ?? false))>
                                    @error('qris_manual_nmid') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-12">
                                    <label for="qris_manual_note" class="form-label small fw-semibold">Catatan untuk Pelanggan (opsional)</label>
                                    <input type="text" name="qris_manual_note" id="qris_manual_note"
                                           class="form-control @error('qris_manual_note') is-invalid @enderror"
                                           maxlength="190" placeholder="mis. Pastikan nama merchant sesuai sebelum membayar."
                                           value="{{ old('qris_manual_note', $setting->qris_manual_note) }}"
                                           @disabled(!($perms->can_edit ?? false))>
                                    @error('qris_manual_note') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-md-4">
                                    <label for="qris_manual_fee_type" class="form-label small fw-semibold">Tipe Biaya</label>
                                    <select name="qris_manual_fee_type" id="qris_manual_fee_type"
                                            class="form-select @error('qris_manual_fee_type') is-invalid @enderror"
                                            @disabled(!($perms->can_edit ?? false))>
                                        <option value="flat" {{ old('qris_manual_fee_type', $setting->qris_manual_fee_type) === 'flat' ? 'selected' : '' }}>Flat (Rp)</option>
                                        <option value="percent" {{ old('qris_manual_fee_type', $setting->qris_manual_fee_type) === 'percent' ? 'selected' : '' }}>Persentase (%)</option>
                                    </select>
                                    @error('qris_manual_fee_type') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-md-4">
                                    <label for="qris_manual_fee_value" class="form-label small fw-semibold">Nilai Biaya</label>
                                    <input type="text" inputmode="decimal" name="qris_manual_fee_value" id="qris_manual_fee_value"
                                           class="form-control @error('qris_manual_fee_value') is-invalid @enderror"
                                           value="{{ old('qris_manual_fee_value', $setting->qris_manual_fee_value) }}"
                                           @disabled(!($perms->can_edit ?? false))>
                                    @error('qris_manual_fee_value') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-md-4">
                                    <label for="qris_manual_min_amount" class="form-label small fw-semibold">Minimal Transaksi (Rp)</label>
                                    <input type="text" inputmode="numeric" name="qris_manual_min_amount" id="qris_manual_min_amount"
                                           class="form-control @error('qris_manual_min_amount') is-invalid @enderror"
                                           value="{{ old('qris_manual_min_amount', $setting->qris_manual_min_amount) }}"
                                           @disabled(!($perms->can_edit ?? false))>
                                    @error('qris_manual_min_amount') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>
                            </div>

                            @if ($perms->can_edit ?? false)
                                <div class="d-flex justify-content-end mt-4">
                                    <button type="submit" class="btn btn-ios-pink-shadow shadow-sm px-4" style="border-radius:10px;">
                                        <i class="fa-solid fa-floppy-disk me-2"></i> Simpan QRIS Manual
                                    </button>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>

    @include('manual-transfer.partials.modals')

    @push('js')
        <script nonce="{{ request()->attributes->get('csp_nonce') }}">
            const csrfToken = "{{ csrf_token() }}";
            const routes = {
                index: "{{ route('manual-transfer.index') }}",
                store: "{{ route('manual-transfer.store') }}",
                item: "{{ url('/admin/manual-transfer') }}",
            };
            const bankLabels = @json($bankLabels);
            const canEdit = {{ $perms->can_edit ?? false ? 'true' : 'false' }};
            const canDelete = {{ $perms->can_delete ?? false ? 'true' : 'false' }};

            let accountTable;
            let editingId = null;
            let rowCount = 0;

            function esc(v) {
                if (v === null || v === undefined) return '';
                return String(v).replace(/[&<>"']/g, m => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[m]));
            }

            function statusPill(active) {
                return active ? '<span class="stage-pill available">Active</span>' : '<span class="stage-pill empty">Inactive</span>';
            }

            function swalError(xhr) {
                hideLoading();
                const errors = xhr.responseJSON?.errors;
                const firstError = errors ? Object.values(errors)[0]?.[0] : null;
                Swal.fire({ ...iosConfig, icon: 'error', title: 'Gagal', text: firstError || xhr.responseJSON?.message || 'Terjadi kesalahan.' });
            }

            function reloadTable(keepPage = true) {
                accountTable.ajax.reload(null, !keepPage);
            }

            function orderHtml(row) {
                const disabled = canEdit ? '' : 'disabled';
                return `<div class="order-control">
                        <button type="button" class="btn-order" title="Naikkan" ${disabled} data-action="move-account" data-id="${row.id}" data-dir="up"><i class="fa-solid fa-chevron-up"></i></button>
                        <span class="order-value">${row.priority}</span>
                        <button type="button" class="btn-order" title="Turunkan" ${disabled} data-action="move-account" data-id="${row.id}" data-dir="down"><i class="fa-solid fa-chevron-down"></i></button>
                    </div>`;
            }

            function toggleHtml(row) {
                const disabled = canEdit ? '' : 'disabled';
                return `<div class="form-check form-switch d-flex justify-content-center m-0">
                        <input class="form-check-input" type="checkbox" ${row.is_active ? 'checked' : ''} ${disabled} data-change-action="toggle-active" data-id="${row.id}">
                    </div>`;
            }

            function actionsHtml(row) {
                const edit = canEdit ? `<button type="button" class="icon-action text-primary" title="Ubah" data-action="open-account-form" data-id="${row.id}"><i class="fa-solid fa-pen"></i></button>` : '';
                const remove = canDelete ? `<button type="button" class="icon-action text-danger" title="Hapus" data-action="delete-account" data-id="${row.id}"><i class="fa-solid fa-trash"></i></button>` : '';
                return `${edit}${remove}`;
            }

            function initTable() {
                accountTable = $('#accountTable').DataTable({
                    serverSide: true,
                    processing: true,
                    searching: false,
                    ordering: false,
                    dom: 'lrtip',
                    pageLength: 25,
                    ajax: {
                        url: routes.index,
                        type: 'GET',
                        headers: { 'Accept': 'application/json' },
                        dataSrc: function (json) {
                            rowCount = json.recordsTotal;
                            return json.data;
                        },
                        error: function () {
                            Swal.fire({ ...iosConfig, icon: 'error', title: 'Gagal', text: 'Gagal memuat daftar rekening.' });
                        }
                    },
                    columns: [
                        { data: null, className: 'text-center', render: (d, t, r, m) => (m.settings._iDisplayStart || 0) + m.row + 1 },
                        { data: 'bank_name', render: (d, t, row) => `<img src="${esc(row.logo)}" alt="" style="width:28px;height:28px;object-fit:contain;border-radius:6px;background:#fff;padding:2px;margin-right:8px;vertical-align:middle;"> ${esc(d)}` },
                        { data: 'account_number', render: (d) => `<span class="font-monospace">${esc(d)}</span>` },
                        { data: 'account_holder', render: (d) => esc(d) },
                        { data: null, className: 'text-center', render: (d, t, row) => orderHtml(row) },
                        { data: 'is_active', className: 'text-center', render: (d, t, row) => toggleHtml(row) },
                        { data: null, className: 'text-center', render: (d, t, row) => actionsHtml(row) },
                    ],
                    language: {
                        processing: '<i class="fa-solid fa-circle-notch fa-spin text-pink-brand"></i>',
                        emptyTable: 'Belum ada rekening transfer manual.',
                        zeroRecords: 'Rekening tidak ditemukan',
                        info: 'Menampilkan _START_-_END_ dari _TOTAL_ rekening',
                        infoEmpty: 'Menampilkan 0 rekening',
                        lengthMenu: 'Tampilkan _MENU_ per halaman',
                        paginate: {
                            previous: '<i class="fa-solid fa-chevron-left"></i>',
                            next: '<i class="fa-solid fa-chevron-right"></i>'
                        }
                    },
                    drawCallback: function () { renderMobileCards(this.api()); }
                });
            }

            function renderMobileCards(api) {
                const container = $('#cardListContainer').empty();
                const data = api.rows({ page: 'current' }).data();

                if (data.length === 0) {
                    container.append('<div class="col-12 text-center py-5 text-muted">Rekening tidak ditemukan</div>');
                    $('#mobilePager').empty();
                    return;
                }

                data.each(function (r) {
                    container.append(`
                    <div class="col-12">
                        <div class="card mobile-task-card">
                            <div class="card-body p-3">
                                <div class="d-flex align-items-center justify-content-between mb-2 pb-2 border-bottom">
                                    <span class="fw-semibold" style="font-size:13px;">${esc(r.bank_name)}</span>
                                    ${statusPill(r.is_active)}
                                </div>
                                <div class="mtc-row"><span class="mtc-key">No. Rekening</span><span class="mtc-val font-monospace">${esc(r.account_number)}</span></div>
                                <div class="mtc-row"><span class="mtc-key">Atas Nama</span><span class="mtc-val">${esc(r.account_holder)}</span></div>
                                <div class="mtc-row align-items-center"><span class="mtc-key">Prioritas</span><span>${orderHtml(r)}</span></div>
                                <div class="mtc-row align-items-center"><span class="mtc-key">Status</span><span>${toggleHtml(r)}</span></div>
                                <div class="mtc-actions">
                                    ${canEdit ? `<button type="button" class="btn btn-ios-pink-shadow" data-action="open-account-form" data-id="${r.id}"><i class="fa-solid fa-pen me-1"></i> Ubah</button>` : ''}
                                </div>
                            </div>
                        </div>
                    </div>`);
                });

                const info = api.page.info();
                $('#mobilePager').html(`
                <button type="button" class="btn btn-ios-secondary px-3" ${info.page === 0 ? 'disabled' : ''} data-action="account-page" data-page="previous"><i class="fa-solid fa-chevron-left"></i></button>
                <span class="text-muted small">Halaman ${info.page + 1} dari ${Math.max(info.pages, 1)}</span>
                <button type="button" class="btn btn-ios-secondary px-3" ${info.page + 1 >= info.pages ? 'disabled' : ''} data-action="account-page" data-page="next"><i class="fa-solid fa-chevron-right"></i></button>`);
            }

            $(document).on('click', '[data-action="open-account-form"]', function() {
                openAccountForm(this.dataset.id ? Number(this.dataset.id) : undefined);
            });
            $(document).on('click', '[data-action="reload-table"]', () => reloadTable());
            $(document).on('click', '[data-action="move-account"]', function() {
                moveAccount(Number(this.dataset.id), this.dataset.dir);
            });
            $(document).on('click', '[data-action="delete-account"]', function() {
                deleteAccount(Number(this.dataset.id));
            });
            $(document).on('click', '[data-action="account-page"]', function() {
                if (accountTable) accountTable.page(this.dataset.page).draw('page');
            });
            $(document).on('change', '[data-change-action="toggle-active"]', function() {
                toggleActive(Number(this.dataset.id), this);
            });

            function rowById(id) {
                return accountTable.rows().data().toArray().find(r => r.id === id);
            }

            function toggleActive(id, el) {
                const checkbox = $(el).prop('disabled', true);
                showLoading('');
                $.ajax({
                    url: `${routes.item}/${id}/toggle`,
                    type: 'PATCH',
                    data: { _token: csrfToken },
                    success: function (res) {
                        checkbox.prop('disabled', false).prop('checked', res.is_active);
                        if (typeof toastSuccess === 'function') toastSuccess(res.message);
                        reloadTable();
                    },
                    error: function (xhr) {
                        checkbox.prop('disabled', false).prop('checked', !checkbox.prop('checked'));
                        swalError(xhr);
                    },
                    complete: function () { hideLoading(); }
                });
            }

            function moveAccount(id, direction) {
                showLoading('');
                $.ajax({
                    url: `${routes.item}/${id}/move`,
                    type: 'PATCH',
                    data: { _token: csrfToken, direction },
                    success: function (res) {
                        if (typeof toastSuccess === 'function') toastSuccess(res.message);
                        reloadTable();
                    },
                    error: swalError,
                    complete: function () { hideLoading(); }
                });
            }

            function deleteAccount(id) {
                const row = rowById(id);
                confirmAction({
                    title: 'Hapus Rekening?',
                    text: `Rekening "${row ? row.bank_name : ''}" akan dihapus. Transaksi lama yang pernah memakainya tetap tersimpan riwayatnya.`,
                    confirmText: 'Ya, Hapus'
                }, () => {
                    showLoading('');
                    $.ajax({
                        url: `${routes.item}/${id}`,
                        type: 'DELETE',
                        data: { _token: csrfToken },
                        success: function (res) {
                            if (typeof toastSuccess === 'function') toastSuccess(res.message);
                            reloadTable();
                        },
                        error: swalError,
                        complete: function () { hideLoading(); }
                    });
                });
            }

            function openAccountForm(id = null) {
                editingId = id;
                const row = id ? rowById(id) : null;

                $('#accountModalTitle').text(id ? 'Ubah Rekening' : 'Tambah Rekening');
                $('#maBankCode').val(row ? row.bank_code : 'bca');
                $('#maBankName').val(row ? row.bank_name : '');
                $('#maAccountNumber').val(row ? row.account_number : '');
                $('#maAccountHolder').val(row ? row.account_holder : '');
                $('#maNote').val(row ? row.note : '');
                $('#maPriority').val(row ? row.priority : rowCount + 1);
                $('#maIsActive').prop('checked', row ? row.is_active : true);
                $('#accountModal').modal('show');
            }

            function saveAccount() {
                const payload = {
                    _token: csrfToken,
                    bank_code: $('#maBankCode').val(),
                    bank_name: $('#maBankName').val().trim(),
                    account_number: $('#maAccountNumber').val().trim(),
                    account_holder: $('#maAccountHolder').val().trim(),
                    note: $('#maNote').val().trim(),
                    priority: $('#maPriority').val() || '',
                    is_active: $('#maIsActive').is(':checked') ? 1 : 0,
                };

                if (editingId) payload._method = 'PUT';

                const btn = $('#btnSaveAccount').prop('disabled', true);
                showLoading('');

                $.ajax({
                    url: editingId ? `${routes.item}/${editingId}` : routes.store,
                    type: 'POST',
                    data: payload,
                    success: function (res) {
                        $('#accountModal').modal('hide');
                        if (typeof toastSuccess === 'function') toastSuccess(res.message);
                        reloadTable(!!editingId);
                    },
                    error: swalError,
                    complete: function () {
                        btn.prop('disabled', false);
                        hideLoading();
                    }
                });
            }

            $(document).ready(function () {
                initTable();
                $('#btnSaveAccount').on('click', saveAccount);

                $(document).on('hidden.bs.modal', '.modal-ios', function () {
                    if ($('.modal.show').length === 0) {
                        $('body').removeClass('modal-open').css({ 'overflow': '', 'padding-right': '' });
                        $('.modal-backdrop').remove();
                    }
                });
            });
        </script>
    @endpush

</x-app-layout>
