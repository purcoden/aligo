@section('title', 'Pengaturan Pembayaran')
<x-app-layout>

    @include('vipayment.partials.modal-styles')

    <style>
        .qris-preview {
            display: flex;
            gap: 16px;
            align-items: flex-start;
            flex-wrap: wrap;
        }

        .qris-preview__frame {
            width: 150px;
            min-height: 150px;
            border-radius: 12px;
            border: 1px dashed #d1d1d6;
            background: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            flex: none;
        }

        .qris-preview__frame img {
            width: 100%;
            height: auto;
            display: block;
        }

        .qris-preview__empty {
            font-size: 12px;
            color: #8e8e93;
            text-align: center;
            padding: 12px;
            line-height: 1.4;
        }

        .qris-preview__side {
            flex: 1 1 260px;
            min-width: 240px;
        }
    </style>

    <div class="container-fluid">
        <div class="header-box d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4">
            <div>
                <h5 class="mb-0 fw-bold">Pengaturan Pembayaran</h5>
                <span class="text-muted small">
                    Minimal transaksi &amp; biaya layanan per grup kanal — dibebankan ke pelanggan, ditambahkan ke total yang ditagihkan
                </span>
            </div>
        </div>

        @if (session('status'))
            <div class="alert alert-success shadow-sm" style="border-radius:12px;">
                <i class="fa-solid fa-circle-check me-2"></i>{{ session('status') }}
            </div>
        @endif

        {{-- enctype multipart: kartu QRIS Manual di bawah mengunggah berkas QR,
             satu form yang sama dengan seluruh pengaturan biaya layanan. --}}
        <form method="POST" action="{{ route('payment-settings.update') }}" enctype="multipart/form-data"
              data-role="payment-settings-form">
            @csrf
            @method('PUT')

            <div class="card border-0 shadow-sm mb-4" style="border-radius:12px;">
                <div class="card-body p-4">
                    <div class="d-flex justify-content-between align-items-start">
                        <div class="ios-group-title">Virtual Account &amp; Gerai Retail (Alfamart/Indomaret)</div>
                        <div class="form-check form-switch m-0">
                            <input class="form-check-input" type="checkbox" role="switch" name="va_cstore_active" id="va_cstore_active" value="1"
                                {{ old('va_cstore_active', $setting->va_cstore_active) ? 'checked' : '' }}>
                            <label class="form-check-label small text-muted" for="va_cstore_active">Tampilkan di frontend</label>
                        </div>
                    </div>
                    <div class="ios-note">
                        <i class="fa-solid fa-circle-info me-1"></i>
                        Berlaku sama untuk kedua kanal ini — sesuai permintaan bisnis: minimal transaksi + biaya flat per transaksi.
                    </div>
                    <div class="ios-group">
                        <div class="row g-3">
                            <div class="col-md-6 ios-item">
                                <label for="va_cstore_min_amount">Minimal Transaksi (Rp)</label>
                                <input type="text" inputmode="numeric" data-money name="va_cstore_min_amount" id="va_cstore_min_amount"
                                    class="form-control @error('va_cstore_min_amount') is-invalid @enderror"
                                    value="{{ old('va_cstore_min_amount', $setting->va_cstore_min_amount) }}">
                                @error('va_cstore_min_amount') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-6 ios-item">
                                <label for="va_cstore_fee">Biaya Layanan Flat (Rp / transaksi)</label>
                                <input type="text" inputmode="numeric" data-money name="va_cstore_fee" id="va_cstore_fee"
                                    class="form-control @error('va_cstore_fee') is-invalid @enderror"
                                    value="{{ old('va_cstore_fee', $setting->va_cstore_fee) }}">
                                @error('va_cstore_fee') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                        </div>
                    </div>

                    <div class="d-flex justify-content-between align-items-start mt-4">
                        <div class="ios-group-title mb-0">QRIS (Midtrans)</div>
                        <div class="form-check form-switch m-0">
                            <input class="form-check-input" type="checkbox" role="switch" name="qris_active" id="qris_active" value="1"
                                {{ old('qris_active', $setting->qris_active) ? 'checked' : '' }}>
                            <label class="form-check-label small text-muted" for="qris_active">Tampilkan di frontend</label>
                        </div>
                    </div>
                    <div class="ios-group">
                        <div class="row g-3">
                            <div class="col-md-4 ios-item">
                                <label for="qris_fee_type">Tipe Biaya</label>
                                <select name="qris_fee_type" id="qris_fee_type" data-fee-type-for="qris_fee_value"
                                        class="form-select @error('qris_fee_type') is-invalid @enderror">
                                    <option value="percent" {{ old('qris_fee_type', $setting->qris_fee_type) === 'percent' ? 'selected' : '' }}>Persentase (%)</option>
                                    <option value="flat" {{ old('qris_fee_type', $setting->qris_fee_type) === 'flat' ? 'selected' : '' }}>Flat (Rp)</option>
                                </select>
                                @error('qris_fee_type') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-4 ios-item">
                                <label for="qris_fee_value">Nilai Biaya</label>
                                <input type="text" inputmode="decimal" data-money data-fee-type="qris_fee_type" name="qris_fee_value" id="qris_fee_value"
                                    class="form-control @error('qris_fee_value') is-invalid @enderror"
                                    value="{{ old('qris_fee_value', $setting->qris_fee_value) }}">
                                @error('qris_fee_value') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-4 ios-item">
                                <label for="qris_min_amount">Minimal Transaksi (Rp)</label>
                                <input type="text" inputmode="numeric" data-money name="qris_min_amount" id="qris_min_amount"
                                    class="form-control @error('qris_min_amount') is-invalid @enderror"
                                    value="{{ old('qris_min_amount', $setting->qris_min_amount) }}">
                                @error('qris_min_amount') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                        </div>
                    </div>

                    <div class="d-flex justify-content-between align-items-start mt-4">
                        <div class="ios-group-title mb-0">E-Wallet (GoPay, ShopeePay)</div>
                        <div class="form-check form-switch m-0">
                            <input class="form-check-input" type="checkbox" role="switch" name="ewallet_active" id="ewallet_active" value="1"
                                {{ old('ewallet_active', $setting->ewallet_active) ? 'checked' : '' }}>
                            <label class="form-check-label small text-muted" for="ewallet_active">Tampilkan di frontend</label>
                        </div>
                    </div>
                    <div class="ios-group">
                        <div class="row g-3">
                            <div class="col-md-4 ios-item">
                                <label for="ewallet_fee_type">Tipe Biaya</label>
                                <select name="ewallet_fee_type" id="ewallet_fee_type" data-fee-type-for="ewallet_fee_value"
                                        class="form-select @error('ewallet_fee_type') is-invalid @enderror">
                                    <option value="percent" {{ old('ewallet_fee_type', $setting->ewallet_fee_type) === 'percent' ? 'selected' : '' }}>Persentase (%)</option>
                                    <option value="flat" {{ old('ewallet_fee_type', $setting->ewallet_fee_type) === 'flat' ? 'selected' : '' }}>Flat (Rp)</option>
                                </select>
                                @error('ewallet_fee_type') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-4 ios-item">
                                <label for="ewallet_fee_value">Nilai Biaya</label>
                                <input type="text" inputmode="decimal" data-money data-fee-type="ewallet_fee_type" name="ewallet_fee_value" id="ewallet_fee_value"
                                    class="form-control @error('ewallet_fee_value') is-invalid @enderror"
                                    value="{{ old('ewallet_fee_value', $setting->ewallet_fee_value) }}">
                                @error('ewallet_fee_value') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-4 ios-item">
                                <label for="ewallet_min_amount">Minimal Transaksi (Rp)</label>
                                <input type="text" inputmode="numeric" data-money name="ewallet_min_amount" id="ewallet_min_amount"
                                    class="form-control @error('ewallet_min_amount') is-invalid @enderror"
                                    value="{{ old('ewallet_min_amount', $setting->ewallet_min_amount) }}">
                                @error('ewallet_min_amount') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                        </div>
                    </div>

                    <div class="ios-note mt-4">
                        <i class="fa-solid fa-circle-info me-1"></i>
                        Transfer Manual tidak ada di sini — kanal ini selalu gratis (tanpa biaya layanan) dan rekening
                        tujuannya dikelola dari menu <strong>Transfer Manual</strong>.
                    </div>
                </div>
            </div>

            {{-- ==================== QRIS MANUAL (QR statis merchant) ==================== --}}
            <div class="card border-0 shadow-sm mb-4" style="border-radius:12px;">
                <div class="card-body p-4">
                    <div class="d-flex justify-content-between align-items-start">
                        <div class="ios-group-title">QRIS Manual (QR Milik Sendiri)</div>
                        <div class="form-check form-switch m-0">
                            <input class="form-check-input" type="checkbox" role="switch" name="qris_manual_active" id="qris_manual_active" value="1"
                                {{ old('qris_manual_active', $setting->qris_manual_active) ? 'checked' : '' }}>
                            <label class="form-check-label small text-muted" for="qris_manual_active">Tampilkan di frontend</label>
                        </div>
                    </div>

                    <div class="ios-note">
                        <i class="fa-solid fa-circle-info me-1"></i>
                        Kanal terpisah dari QRIS Midtrans di atas: dana masuk <strong>langsung ke rekening merchant</strong>,
                        tanpa gateway. Karena tidak ada notifikasi otomatis, pelanggan mengunggah bukti bayar dan pesanan
                        baru diproses setelah Anda menyetujuinya di menu <strong>Transaksi</strong> — alurnya sama persis
                        dengan Transfer Manual.
                    </div>

                    @error('qris_manual_image')
                        <div class="alert alert-danger py-2 px-3 small" style="border-radius:10px;">
                            <i class="fa-solid fa-triangle-exclamation me-1"></i>{{ $message }}
                        </div>
                    @enderror

                    <div class="ios-group">
                        <div class="ios-item">
                            <label for="qris_manual_image">Gambar QRIS</label>
                            <div class="qris-preview">
                                <div class="qris-preview__frame">
                                    {{-- src kosong tetap dianggap URL oleh browser dan memicu request
                                         ke halaman ini sendiri, jadi atribut src hanya ditulis bila
                                         berkasnya memang ada. --}}
                                    <img alt="QRIS merchant" data-role="qris-preview-img"
                                         @if ($setting->qris_manual_image_url) src="{{ $setting->qris_manual_image_url }}" @else hidden @endif>
                                    <span class="qris-preview__empty" data-role="qris-preview-empty"
                                          @if ($setting->qris_manual_image_url) hidden @endif>
                                        Belum ada<br>gambar QRIS
                                    </span>
                                </div>

                                <div class="qris-preview__side">
                                    <input type="file" name="qris_manual_image" id="qris_manual_image"
                                           accept="image/jpeg,image/png,image/webp"
                                           data-role="qris-file"
                                           class="form-control @error('qris_manual_image') is-invalid @enderror">
                                    <div class="form-text">
                                        JPG/PNG/WebP, maks 4 MB. Gunakan berkas QR asli dari penyedia (bukan foto layar
                                        yang buram) — pelanggan memindainya langsung dari halaman pembayaran.
                                    </div>

                                    @if ($setting->qris_manual_image_url)
                                        <div class="form-check mt-2">
                                            <input class="form-check-input" type="checkbox" value="1"
                                                   name="qris_manual_image_remove" id="qris_manual_image_remove">
                                            <label class="form-check-label small text-muted" for="qris_manual_image_remove">
                                                Hapus gambar QRIS (kanal otomatis dinonaktifkan)
                                            </label>
                                        </div>
                                    @endif
                                </div>
                            </div>
                        </div>

                        <div class="row g-3">
                            <div class="col-md-6 ios-item">
                                <label for="qris_manual_merchant_name">Nama Merchant (opsional)</label>
                                <input type="text" name="qris_manual_merchant_name" id="qris_manual_merchant_name"
                                    class="form-control @error('qris_manual_merchant_name') is-invalid @enderror"
                                    maxlength="120" placeholder="mis. ALIGO.ID, DIGITAL &amp; KREATIF"
                                    value="{{ old('qris_manual_merchant_name', $setting->qris_manual_merchant_name) }}">
                                @error('qris_manual_merchant_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-6 ios-item">
                                <label for="qris_manual_nmid">NMID (opsional)</label>
                                <input type="text" name="qris_manual_nmid" id="qris_manual_nmid"
                                    class="form-control @error('qris_manual_nmid') is-invalid @enderror"
                                    maxlength="40" placeholder="mis. ID1025456914668"
                                    value="{{ old('qris_manual_nmid', $setting->qris_manual_nmid) }}">
                                @error('qris_manual_nmid') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-12 ios-item">
                                <label for="qris_manual_note">Catatan untuk Pelanggan (opsional)</label>
                                <input type="text" name="qris_manual_note" id="qris_manual_note"
                                    class="form-control @error('qris_manual_note') is-invalid @enderror"
                                    maxlength="190" placeholder="mis. Pastikan nama merchant sesuai sebelum membayar."
                                    value="{{ old('qris_manual_note', $setting->qris_manual_note) }}">
                                @error('qris_manual_note') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                        </div>
                    </div>

                    <div class="ios-group">
                        <div class="row g-3">
                            <div class="col-md-4 ios-item">
                                <label for="qris_manual_fee_type">Tipe Biaya</label>
                                <select name="qris_manual_fee_type" id="qris_manual_fee_type" data-fee-type-for="qris_manual_fee_value"
                                        class="form-select @error('qris_manual_fee_type') is-invalid @enderror">
                                    <option value="flat" {{ old('qris_manual_fee_type', $setting->qris_manual_fee_type) === 'flat' ? 'selected' : '' }}>Flat (Rp)</option>
                                    <option value="percent" {{ old('qris_manual_fee_type', $setting->qris_manual_fee_type) === 'percent' ? 'selected' : '' }}>Persentase (%)</option>
                                </select>
                                @error('qris_manual_fee_type') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-4 ios-item">
                                <label for="qris_manual_fee_value">Nilai Biaya</label>
                                <input type="text" inputmode="decimal" data-money data-fee-type="qris_manual_fee_type"
                                    name="qris_manual_fee_value" id="qris_manual_fee_value"
                                    class="form-control @error('qris_manual_fee_value') is-invalid @enderror"
                                    value="{{ old('qris_manual_fee_value', $setting->qris_manual_fee_value) }}">
                                @error('qris_manual_fee_value') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-4 ios-item">
                                <label for="qris_manual_min_amount">Minimal Transaksi (Rp)</label>
                                <input type="text" inputmode="numeric" data-money name="qris_manual_min_amount" id="qris_manual_min_amount"
                                    class="form-control @error('qris_manual_min_amount') is-invalid @enderror"
                                    value="{{ old('qris_manual_min_amount', $setting->qris_manual_min_amount) }}">
                                @error('qris_manual_min_amount') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card border-0 shadow-sm mb-4" style="border-radius:12px;">
                <div class="card-body p-4">
                    <div class="d-flex justify-content-between align-items-start">
                        <div class="ios-group-title">Kartu Kredit/Debit</div>
                        <div class="form-check form-switch m-0">
                            <input class="form-check-input" type="checkbox" role="switch" name="cc_active" id="cc_active" value="1"
                                {{ old('cc_active', $setting->cc_active) ? 'checked' : '' }}>
                            <label class="form-check-label small text-muted" for="cc_active">Tampilkan di frontend</label>
                        </div>
                    </div>
                    <div class="ios-note" style="background:#fff3cd;color:#664d03;">
                        <i class="fa-solid fa-triangle-exclamation me-1"></i>
                        Nilai default (3%) hanya titik awal — <strong>sesuaikan dengan Merchant Discount Rate (MDR)
                        di perjanjian Midtrans Anda</strong> sebelum dipakai transaksi sungguhan, supaya biaya yang
                        dibebankan ke pelanggan menutup potongan yang sebenarnya dari acquiring bank.
                    </div>
                    <div class="ios-group">
                        <div class="row g-3">
                            <div class="col-md-4 ios-item">
                                <label for="cc_fee_type">Tipe Biaya</label>
                                <select name="cc_fee_type" id="cc_fee_type" data-fee-type-for="cc_fee_value"
                                        class="form-select @error('cc_fee_type') is-invalid @enderror">
                                    <option value="percent" {{ old('cc_fee_type', $setting->cc_fee_type) === 'percent' ? 'selected' : '' }}>Persentase (%)</option>
                                    <option value="flat" {{ old('cc_fee_type', $setting->cc_fee_type) === 'flat' ? 'selected' : '' }}>Flat (Rp)</option>
                                </select>
                                @error('cc_fee_type') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-4 ios-item">
                                <label for="cc_fee_value">Nilai Biaya</label>
                                <input type="text" inputmode="decimal" data-money data-fee-type="cc_fee_type" name="cc_fee_value" id="cc_fee_value"
                                    class="form-control @error('cc_fee_value') is-invalid @enderror"
                                    value="{{ old('cc_fee_value', $setting->cc_fee_value) }}">
                                @error('cc_fee_value') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-4 ios-item">
                                <label for="cc_min_amount">Minimal Transaksi (Rp)</label>
                                <input type="text" inputmode="numeric" data-money name="cc_min_amount" id="cc_min_amount"
                                    class="form-control @error('cc_min_amount') is-invalid @enderror"
                                    value="{{ old('cc_min_amount', $setting->cc_min_amount) }}">
                                @error('cc_min_amount') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="d-flex justify-content-end">
                <button type="submit" class="btn btn-ios-pink-shadow shadow-sm px-4" style="border-radius:10px;">
                    <i class="fa-solid fa-floppy-disk me-2"></i> Simpan Pengaturan
                </button>
            </div>
        </form>
    </div>

    <script>
        /*
         * Pemisah ribuan gaya Indonesia untuk kolom nominal ("200.000") dan
         * desimal berkoma untuk biaya persentase ("0,7"). Nilai dikembalikan ke
         * angka mentah tepat sebelum submit — server tetap punya normalisasinya
         * sendiri (PaymentSettingController::normalizeNumericInput) supaya form
         * yang disubmit tanpa JS tidak ikut ditolak validasi.
         */
        (function () {
            var form = document.querySelector('[data-role="payment-settings-form"]');
            if (!form) return;

            function digits(value) {
                return String(value).replace(/\D+/g, '');
            }

            function grouped(value) {
                return value ? Number(value).toLocaleString('id-ID') : '';
            }

            function isPercent(input) {
                var select = input.dataset.feeType ? form.querySelector('#' + input.dataset.feeType) : null;
                return Boolean(select) && select.value === 'percent';
            }

            function display(input) {
                if (isPercent(input)) {
                    // Desimal berkoma, maksimal dua angka di belakang koma. Titik
                    // diperlakukan sama dengan koma supaya nilai bawaan dari server
                    // ("0.7") langsung tampil benar tanpa konversi terpisah.
                    var parts = input.value.replace(/[^\d.,]/g, '').replace(/\./g, ',').split(',');
                    var head = digits(parts.shift());
                    input.value = parts.length ? head + ',' + digits(parts.join('')).slice(0, 2) : head;
                    return;
                }

                input.value = grouped(digits(input.value));
            }

            function raw(input) {
                return isPercent(input)
                    ? input.value.replace(/\./g, '').replace(',', '.')
                    : digits(input.value);
            }

            var fields = Array.prototype.slice.call(form.querySelectorAll('[data-money]'));

            fields.forEach(function (input) {
                display(input);
                input.addEventListener('input', function () { display(input); });
            });

            // Ganti tipe biaya -> format kolom nilainya ikut berubah (Rp
            // berpemisah ribuan vs persen berdesimal), bukan menyisakan tampilan
            // format lama yang menyesatkan.
            form.querySelectorAll('[data-fee-type-for]').forEach(function (select) {
                select.addEventListener('change', function () {
                    var input = form.querySelector('#' + select.dataset.feeTypeFor);
                    if (input) display(input);
                });
            });

            form.addEventListener('submit', function () {
                fields.forEach(function (input) { input.value = raw(input); });
            });

            /* --------------------------------------- pratinjau QRIS manual */

            var fileInput = form.querySelector('[data-role="qris-file"]');
            var previewImg = form.querySelector('[data-role="qris-preview-img"]');
            var previewEmpty = form.querySelector('[data-role="qris-preview-empty"]');

            if (fileInput && previewImg) {
                fileInput.addEventListener('change', function () {
                    var file = fileInput.files && fileInput.files[0];
                    if (!file) return;

                    if (previewImg.dataset.objectUrl) URL.revokeObjectURL(previewImg.dataset.objectUrl);

                    var url = URL.createObjectURL(file);
                    previewImg.dataset.objectUrl = url;
                    previewImg.src = url;
                    previewImg.hidden = false;
                    if (previewEmpty) previewEmpty.hidden = true;
                });
            }
        })();
    </script>

</x-app-layout>
