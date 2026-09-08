@section('title', 'Pengaturan Pembayaran')
<x-app-layout>

    @include('vipayment.partials.modal-styles')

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

        <form method="POST" action="{{ route('payment-settings.update') }}">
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
                                <input type="number" min="0" step="1000" name="va_cstore_min_amount" id="va_cstore_min_amount"
                                    class="form-control @error('va_cstore_min_amount') is-invalid @enderror"
                                    value="{{ old('va_cstore_min_amount', $setting->va_cstore_min_amount) }}">
                                @error('va_cstore_min_amount') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-6 ios-item">
                                <label for="va_cstore_fee">Biaya Layanan Flat (Rp / transaksi)</label>
                                <input type="number" min="0" step="500" name="va_cstore_fee" id="va_cstore_fee"
                                    class="form-control @error('va_cstore_fee') is-invalid @enderror"
                                    value="{{ old('va_cstore_fee', $setting->va_cstore_fee) }}">
                                @error('va_cstore_fee') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                        </div>
                    </div>

                    <div class="d-flex justify-content-between align-items-start mt-4">
                        <div class="ios-group-title mb-0">QRIS</div>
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
                                <select name="qris_fee_type" id="qris_fee_type" class="form-select @error('qris_fee_type') is-invalid @enderror">
                                    <option value="percent" {{ old('qris_fee_type', $setting->qris_fee_type) === 'percent' ? 'selected' : '' }}>Persentase (%)</option>
                                    <option value="flat" {{ old('qris_fee_type', $setting->qris_fee_type) === 'flat' ? 'selected' : '' }}>Flat (Rp)</option>
                                </select>
                                @error('qris_fee_type') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-4 ios-item">
                                <label for="qris_fee_value">Nilai Biaya</label>
                                <input type="number" min="0" step="0.1" name="qris_fee_value" id="qris_fee_value"
                                    class="form-control @error('qris_fee_value') is-invalid @enderror"
                                    value="{{ old('qris_fee_value', $setting->qris_fee_value) }}">
                                @error('qris_fee_value') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-4 ios-item">
                                <label for="qris_min_amount">Minimal Transaksi (Rp)</label>
                                <input type="number" min="0" step="1000" name="qris_min_amount" id="qris_min_amount"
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
                                <select name="ewallet_fee_type" id="ewallet_fee_type" class="form-select @error('ewallet_fee_type') is-invalid @enderror">
                                    <option value="percent" {{ old('ewallet_fee_type', $setting->ewallet_fee_type) === 'percent' ? 'selected' : '' }}>Persentase (%)</option>
                                    <option value="flat" {{ old('ewallet_fee_type', $setting->ewallet_fee_type) === 'flat' ? 'selected' : '' }}>Flat (Rp)</option>
                                </select>
                                @error('ewallet_fee_type') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-4 ios-item">
                                <label for="ewallet_fee_value">Nilai Biaya</label>
                                <input type="number" min="0" step="0.1" name="ewallet_fee_value" id="ewallet_fee_value"
                                    class="form-control @error('ewallet_fee_value') is-invalid @enderror"
                                    value="{{ old('ewallet_fee_value', $setting->ewallet_fee_value) }}">
                                @error('ewallet_fee_value') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-4 ios-item">
                                <label for="ewallet_min_amount">Minimal Transaksi (Rp)</label>
                                <input type="number" min="0" step="1000" name="ewallet_min_amount" id="ewallet_min_amount"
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
                                <select name="cc_fee_type" id="cc_fee_type" class="form-select @error('cc_fee_type') is-invalid @enderror">
                                    <option value="percent" {{ old('cc_fee_type', $setting->cc_fee_type) === 'percent' ? 'selected' : '' }}>Persentase (%)</option>
                                    <option value="flat" {{ old('cc_fee_type', $setting->cc_fee_type) === 'flat' ? 'selected' : '' }}>Flat (Rp)</option>
                                </select>
                                @error('cc_fee_type') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-4 ios-item">
                                <label for="cc_fee_value">Nilai Biaya</label>
                                <input type="number" min="0" step="0.1" name="cc_fee_value" id="cc_fee_value"
                                    class="form-control @error('cc_fee_value') is-invalid @enderror"
                                    value="{{ old('cc_fee_value', $setting->cc_fee_value) }}">
                                @error('cc_fee_value') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-4 ios-item">
                                <label for="cc_min_amount">Minimal Transaksi (Rp)</label>
                                <input type="number" min="0" step="1000" name="cc_min_amount" id="cc_min_amount"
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

</x-app-layout>
