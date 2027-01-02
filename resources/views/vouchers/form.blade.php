@section('title', $voucher->exists ? 'Ubah Voucher' : 'Tambah Voucher')
<x-app-layout>
    <div class="container-fluid">
        <div class="header-box mb-4">
            <a href="{{ route('vouchers.index') }}" class="small text-muted"><i class="fa-solid fa-arrow-left me-1"></i> Daftar Voucher</a>
            <h5 class="mb-0 fw-bold mt-1">{{ $voucher->exists ? 'Ubah Voucher ' . $voucher->code : 'Tambah Voucher' }}</h5>
        </div>

        <form method="POST" class="card border-0 shadow-sm mb-4" style="border-radius:12px;"
              action="{{ $voucher->exists ? route('vouchers.update', $voucher) : route('vouchers.store') }}" data-role="voucher-form">
            @csrf
            @if ($voucher->exists) @method('PUT') @endif
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Kode voucher</label>
                        <input type="text" name="code" class="form-control text-uppercase" maxlength="40" autocomplete="off"
                               placeholder="Kosongkan = dibuat otomatis" value="{{ old('code', $voucher->code) }}">
                        <div class="form-text">Huruf besar, angka, - dan _. Unik (termasuk voucher yang sudah dihapus).</div>
                    </div>
                    <div class="col-md-8">
                        <label class="form-label fw-semibold">Nama / keterangan (internal)</label>
                        <input type="text" name="name" class="form-control" maxlength="120" value="{{ old('name', $voucher->name) }}">
                    </div>

                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Jenis diskon</label>
                        <select name="type" class="form-select" data-role="type">
                            <option value="percent" @selected(old('type', $voucher->type) === 'percent')>Persentase (%)</option>
                            <option value="fixed" @selected(old('type', $voucher->type) === 'fixed')>Nominal (Rp)</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold" data-role="value-label">Nilai diskon</label>
                        <input type="number" name="value" class="form-control" min="1" required value="{{ old('value', $voucher->value) }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Minimum pembelian (Rp)</label>
                        <input type="number" name="min_purchase" class="form-control" min="0" value="{{ old('min_purchase', $voucher->min_purchase ?? 0) }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Maksimal potongan (Rp)</label>
                        <input type="number" name="max_discount" class="form-control" min="1" placeholder="Tanpa batas" value="{{ old('max_discount', $voucher->max_discount) }}">
                    </div>

                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Kuota pemakaian</label>
                        <input type="number" name="quota" class="form-control" min="1" placeholder="Tanpa batas" value="{{ old('quota', $voucher->quota) }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Mulai berlaku</label>
                        <input type="datetime-local" name="starts_at" class="form-control" value="{{ old('starts_at', optional($voucher->starts_at)->format('Y-m-d\TH:i')) }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Kedaluwarsa</label>
                        <input type="datetime-local" name="expires_at" class="form-control" value="{{ old('expires_at', optional($voucher->expires_at)->format('Y-m-d\TH:i')) }}">
                    </div>
                    <div class="col-md-3 d-flex align-items-end">
                        <input type="hidden" name="is_active" value="0">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="is_active" value="1" id="voucherActive" @checked(old('is_active', $voucher->is_active))>
                            <label class="form-check-label" for="voucherActive">Aktif</label>
                        </div>
                    </div>
                </div>
                <div class="alert alert-light border mt-3 mb-0 small">
                    Aturan tetap: satu voucher hanya boleh dipakai <strong>satu kali per email</strong> dan <strong>satu kali per IP</strong>;
                    potongan tidak pernah membuat harga di bawah harga modal. Zona waktu {{ config('app.timezone') }}.
                </div>
            </div>
            <div class="card-footer bg-transparent border-0 pb-3 d-flex justify-content-end">
                <button class="btn btn-ios-pink-shadow px-4" style="border-radius:10px;">{{ $voucher->exists ? 'Simpan Perubahan' : 'Buat Voucher' }}</button>
            </div>
        </form>
    </div>

    @push('js')
        <script nonce="{{ request()->attributes->get('csp_nonce') }}">
            (function () {
                var type = document.querySelector('[data-role="type"]');
                var label = document.querySelector('[data-role="value-label"]');
                function sync() { label.textContent = type.value === 'percent' ? 'Nilai diskon (%) 1-100' : 'Nilai diskon (Rp)'; }
                type.addEventListener('change', sync); sync();
            })();
        </script>
    @endpush
</x-app-layout>
