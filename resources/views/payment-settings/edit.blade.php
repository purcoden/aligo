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

        {{-- Status koneksi Duitku: hanya baca. Biaya di tabel ini adalah
             estimasi potongan Duitku — acuan untuk mengisi biaya layanan
             pelanggan di bawah. API key tidak pernah ditampilkan di UI. --}}
        <div class="card border-0 shadow-sm mb-4" style="border-radius:12px;">
            <div class="card-body p-4">
                <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
                    <div>
                        <div class="ios-group-title mb-1">Payment Gateway: Duitku</div>
                        @if (!$duitku['configured'])
                            <span class="badge bg-danger">Belum dikonfigurasi</span>
                            <span class="small text-muted ms-1">Lengkapi DUITKU_MERCHANT_CODE dan DUITKU_API_KEY di .env</span>
                        @else
                            <span class="badge {{ $duitku['is_production'] ? 'bg-success' : 'bg-warning text-dark' }}">
                                {{ $duitku['is_production'] ? 'Production' : 'Sandbox' }}
                            </span>
                            <span class="small text-muted ms-1">Merchant {{ $duitku['merchant_code'] }} · Signature HMAC-SHA256 v{{ $duitku['signature_version'] }}</span>
                        @endif
                    </div>
                    @if ($duitku['configured'])
                        <a href="{{ route('payment-settings.edit', ['refresh_channels' => 1]) }}" class="btn btn-sm btn-outline-secondary" style="border-radius:8px;">
                            <i class="fa-solid fa-rotate me-1"></i> Muat Ulang Channel
                        </a>
                    @endif
                </div>

                @if ($duitku['configured'] && $duitku['channels'] === null)
                    <div class="ios-note mt-3" style="background:#f8d7da;color:#842029;">
                        <i class="fa-solid fa-triangle-exclamation me-1"></i>
                        Gagal mengambil daftar channel dari Duitku. Periksa kredensial merchant, mode sandbox/production, dan koneksi server.
                        Storefront tetap menggunakan daftar channel tersimpan sampai sinkronisasi berhasil.
                    </div>
                @elseif ($duitku['configured'])
                    <div class="table-responsive mt-3">
                        <table class="table table-sm align-middle mb-0 small">
                            <thead>
                                <tr class="text-muted">
                                    <th>Kode</th>
                                    <th>Channel</th>
                                    <th class="text-end">Estimasi Fee Duitku</th>
                                    <th class="text-center">Status Mapping</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($duitku['channels'] as $channel)
                                    @php
                                        $code = strtoupper((string) data_get($channel, 'paymentMethod', ''));
                                        $fee = (int) data_get($channel, 'totalFee', 0);
                                        $isMapped = in_array($code, $duitku['mapped'], true);
                                    @endphp
                                    <tr>
                                        <td class="font-monospace">{{ $code }}</td>
                                        <td>{{ data_get($channel, 'paymentName', $code) }}</td>
                                        <td class="text-end">
                                            {{ $fee > 0 ? 'Rp ' . number_format($fee, 0, ',', '.') : '-' }}
                                        </td>
                                        <td class="text-center">
                                            @if ($isMapped)
                                                <span class="badge bg-success">Tampil</span>
                                            @else
                                                <span class="badge bg-light text-dark" title="Aktif di Duitku tapi belum dipetakan di config/payment_channels.php">Belum dipetakan</span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="text-muted">Belum ada channel aktif di akun merchant Duitku.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div class="small text-muted mt-2">
                        Biaya di atas adalah referensi fee gateway Duitku (uji nominal Rp 10.000). Atur biaya layanan pelanggan di bawah agar margin ALIGO tetap terlindungi.
                    </div>
                @endif
            </div>
        </div>

        <form method="POST" action="{{ route('payment-settings.update') }}"
              data-role="payment-settings-form">
            @csrf
            @method('PUT')

            {{-- ==================== VIRTUAL ACCOUNT & GERAI RETAIL — PENGATURAN UMUM ====================
                 va_cstore_active & va_cstore_min_amount dipakai BERSAMA oleh dua section di bawah
                 (Bank VA + Gerai Retail) — satu kartu kecil di sini supaya field itu tidak
                 dobel-tercantum/dobel-nama di dua kartu section, tetap satu sumber kebenaran. --}}
            <div class="card border-0 shadow-sm mb-4" style="border-radius:12px;">
                <div class="card-body p-4">
                    <div class="d-flex justify-content-between align-items-start">
                        <div class="ios-group-title">Virtual Account &amp; Gerai Retail — Pengaturan Umum</div>
                        <div class="form-check form-switch m-0">
                            <input class="form-check-input" type="checkbox" role="switch" name="va_cstore_active" id="va_cstore_active" value="1"
                                {{ old('va_cstore_active', $setting->va_cstore_active) ? 'checked' : '' }}>
                            <label class="form-check-label small text-muted" for="va_cstore_active">Tampilkan di frontend</label>
                        </div>
                    </div>
                    <div class="ios-note">
                        <i class="fa-solid fa-circle-info me-1"></i>
                        Minimal transaksi &amp; toggle di atas berlaku untuk seluruh VA dan gerai retail sekaligus.
                        Biaya layanan diatur sendiri-sendiri per bank/gerai di dua kartu berikutnya sesuai tarif Duitku.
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
                        </div>
                    </div>
                    {{-- "Biaya Dasar VA" (va_cstore_fee) sengaja TIDAK ada input di sini lagi
                         (2026-09-30): semua 11 bank VA aktif sudah punya field biaya sendiri
                         di kartu "Bank VA" berikutnya, jadi kolom ini sudah tidak pernah dipakai
                         untuk bank manapun yang benar-benar tersedia (lihat PaymentSetting::
                         feeRuleFor() — hanya fallback untuk kode bank yang BELUM dipetakan sama
                         sekali). Kolom & nilainya di database TIDAK dihapus/disentuh — form ini
                         murni tidak lagi mengirim/menimpanya (lihat validasi 'sometimes' di
                         PaymentSettingController::update()), jadi nilai lama tetap tersimpan
                         apa adanya untuk kompatibilitas mundur. --}}
                </div>
            </div>

            {{-- ==================== BANK VA — BIAYA & TAMPIL DI FRONTEND ==================== --}}
            <div class="card border-0 shadow-sm mb-4" style="border-radius:12px;">
                <div class="card-body p-4">
                    <div class="ios-group-title mb-2">Bank VA — Biaya &amp; Tampil di Frontend</div>

                    @php
                        // field fee => [label, field toggle enabled] — urutan sama dengan
                        // config('payment_channels.groups.virtual_account.methods') supaya admin
                        // mudah mencocokkan dengan tabel channel Tripay di atas. Toggle di sini
                        // MENYALA/MEMATIKAN CHANNEL ITU SENDIRI di frontend (beda dari toggle
                        // "Tampilkan di frontend" di atas yang levelnya seluruh grup VA).
                        $vaBankFees = [
                            'bca_fee'         => ['BCA Virtual Account', 'bca_enabled'],
                            'bni_fee'         => ['BNI Virtual Account', 'bni_enabled'],
                            'bri_fee'         => ['BRI Virtual Account', 'bri_enabled'],
                            'mandiri_fee'     => ['Mandiri Virtual Account', 'mandiri_enabled'],
                            'permata_fee'     => ['Permata Virtual Account', 'permata_enabled'],
                            'cimb_fee'        => ['CIMB Niaga Virtual Account', 'cimb_enabled'],
                            'maybank_fee'     => ['Maybank Virtual Account', 'maybank_enabled'],
                            'muamalat_fee'    => ['Muamalat Virtual Account', 'muamalat_enabled'],
                            'bsi_fee'         => ['BSI Virtual Account', 'bsi_enabled'],
                            'ocbc_fee'        => ['OCBC NISP Virtual Account', 'ocbc_enabled'],
                            'danamon_fee'     => ['Danamon Virtual Account', 'danamon_enabled'],
                            'otherbank_fee'   => ['Other Bank Virtual Account', 'otherbank_enabled'],
                            'artha_graha_fee' => ['Bank Artha Graha Virtual Account', 'artha_graha_enabled'],
                            'sampoerna_fee'   => ['Bank Sahabat Sampoerna Virtual Account', 'sampoerna_enabled'],
                            'bnc_fee'         => ['Bank Neo Commerce (BNC) Virtual Account', 'bnc_enabled'],
                            'atm_bersama_fee' => ['ATM Bersama Virtual Account', 'atm_bersama_enabled'],
                        ];
                        $cstoreFees = $duitku['configured']
                            ? [
                                'alfamart_fee' => ['Retail (Alfamart / Pegadaian / Pos Indonesia — FT)', 'alfamart_enabled'],
                            ]
                            : [
                                'alfamart_fee'  => ['Alfamart / Pegadaian / Pos Indonesia', 'alfamart_enabled'],
                                'indomaret_fee' => ['Indomaret', 'indomaret_enabled'],
                                'alfamidi_fee'  => ['Alfamidi', 'alfamidi_enabled'],
                            ];
                    @endphp
                    <div class="ios-group">
                        <div class="row g-3">
                            @foreach ($vaBankFees as $field => [$label, $enabledField])
                                <div class="col-md-4 ios-item">
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <label for="{{ $field }}" class="mb-0">{{ $label }}</label>
                                        <div class="form-check form-switch m-0">
                                            <input class="form-check-input" type="checkbox" role="switch"
                                                name="{{ $enabledField }}" id="{{ $enabledField }}" value="1"
                                                aria-label="Aktifkan {{ $label }}"
                                                {{ old($enabledField, $setting->{$enabledField}) ? 'checked' : '' }}>
                                        </div>
                                    </div>
                                    <input type="text" inputmode="numeric" data-money name="{{ $field }}" id="{{ $field }}"
                                        class="form-control @error($field) is-invalid @enderror"
                                        value="{{ old($field, $setting->{$field}) }}">
                                    @error($field) <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>

            {{-- ==================== GERAI RETAIL — BIAYA & TAMPIL DI FRONTEND ==================== --}}
            <div class="card border-0 shadow-sm mb-4" style="border-radius:12px;">
                <div class="card-body p-4">
                    <div class="ios-group-title mb-2">Gerai Retail — Biaya &amp; Tampil di Frontend</div>
                    <div class="ios-group">
                        <div class="row g-3">
                            @foreach ($cstoreFees as $field => [$label, $enabledField])
                                <div class="col-md-4 ios-item">
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <label for="{{ $field }}" class="mb-0">{{ $label }}</label>
                                        <div class="form-check form-switch m-0">
                                            <input class="form-check-input" type="checkbox" role="switch"
                                                name="{{ $enabledField }}" id="{{ $enabledField }}" value="1"
                                                aria-label="Aktifkan {{ $label }}"
                                                {{ old($enabledField, $setting->{$enabledField}) ? 'checked' : '' }}>
                                        </div>
                                    </div>
                                    <input type="text" inputmode="numeric" data-money name="{{ $field }}" id="{{ $field }}"
                                        class="form-control @error($field) is-invalid @enderror"
                                        value="{{ old($field, $setting->{$field}) }}">
                                    @error($field) <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>
                            @endforeach
                        </div>
                    </div>
                    @if ($duitku['configured'])
                        <input type="hidden" name="indomaret_fee" value="{{ $setting->indomaret_fee }}">
                        <input type="hidden" name="indomaret_enabled" value="{{ $setting->indomaret_enabled ? 1 : 0 }}">
                        <input type="hidden" name="alfamidi_fee" value="{{ $setting->alfamidi_fee }}">
                        <input type="hidden" name="alfamidi_enabled" value="{{ $setting->alfamidi_enabled ? 1 : 0 }}">
                        <div class="small text-muted mt-2">
                            Duitku Merchant {{ $duitku['merchant_code'] }} mengaktifkan 1 channel Retail (<code>FT</code>) untuk pembayaran melalui Alfamart, Pegadaian, dan Pos Indonesia dengan 1 kode bayar Finpay/Duitku.
                        </div>
                    @endif
                </div>
            </div>

            {{-- ==================== QRIS OTOMATIS (DUITKU) ==================== --}}
            <div class="card border-0 shadow-sm mb-4" style="border-radius:12px;">
                <div class="card-body p-4">
                    <div class="d-flex justify-content-between align-items-start">
                        <div class="ios-group-title">QRIS Otomatis (Duitku)</div>
                        <div class="form-check form-switch m-0">
                            <input class="form-check-input" type="checkbox" role="switch" name="qris_active" id="qris_active" value="1"
                                {{ old('qris_active', $setting->qris_active) ? 'checked' : '' }}>
                            <label class="form-check-label small text-muted" for="qris_active">Tampilkan di frontend</label>
                        </div>
                    </div>
                    <div class="ios-group">
                        <div class="row g-3">
                            <div class="col-md-4 ios-item">
                                <label for="qris_fee_flat">Biaya Flat (Rp)</label>
                                <input type="text" inputmode="numeric" data-money name="qris_fee_flat" id="qris_fee_flat"
                                    class="form-control @error('qris_fee_flat') is-invalid @enderror"
                                    value="{{ old('qris_fee_flat', $setting->qris_fee_flat) }}">
                                @error('qris_fee_flat') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-4 ios-item">
                                <label for="qris_fee_percent">+ Biaya Persentase (%)</label>
                                <input type="text" inputmode="decimal" data-money data-percent name="qris_fee_percent" id="qris_fee_percent"
                                    class="form-control @error('qris_fee_percent') is-invalid @enderror"
                                    value="{{ old('qris_fee_percent', $setting->qris_fee_percent) }}">
                                @error('qris_fee_percent') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-4 ios-item">
                                <label for="qris_min_amount">Minimal Transaksi (Rp)</label>
                                <input type="text" inputmode="numeric" data-money name="qris_min_amount" id="qris_min_amount"
                                    class="form-control @error('qris_min_amount') is-invalid @enderror"
                                    value="{{ old('qris_min_amount', $setting->qris_min_amount) }}">
                                @error('qris_min_amount') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                        </div>
                        <div class="small text-muted mt-2">
                            Biaya = flat + persen dari harga produk (mengikuti tarif QRIS Duitku). Minimal transaksi QRIS otomatis Rp 1.000.
                        </div>
                    </div>
                </div>
            </div>

            {{-- ==================== E-WALLET — BIAYA & TAMPIL DI FRONTEND ==================== --}}
            <div class="card border-0 shadow-sm mb-4" style="border-radius:12px;">
                <div class="card-body p-4">
                    <div class="d-flex justify-content-between align-items-start">
                        <div class="ios-group-title">E-Wallet — Biaya &amp; Tampil di Frontend</div>
                        <div class="form-check form-switch m-0">
                            <input class="form-check-input" type="checkbox" role="switch" name="ewallet_active" id="ewallet_active" value="1"
                                {{ old('ewallet_active', $setting->ewallet_active) ? 'checked' : '' }}>
                            <label class="form-check-label small text-muted" for="ewallet_active">Tampilkan di frontend</label>
                        </div>
                    </div>
                    <div class="ios-note">
                        <i class="fa-solid fa-circle-info me-1"></i>
                        Minimal transaksi &amp; toggle berlaku untuk seluruh e-wallet. Biaya layanan diatur sendiri-sendiri
                        per channel (audit 2026-09-30, mengikuti pola yang sama dengan VA).
                    </div>
                    <div class="ios-group">
                        <div class="row g-3">
                            <div class="col-md-4 ios-item">
                                <label for="ewallet_min_amount">Minimal Transaksi (Rp)</label>
                                <input type="text" inputmode="numeric" data-money name="ewallet_min_amount" id="ewallet_min_amount"
                                    class="form-control @error('ewallet_min_amount') is-invalid @enderror"
                                    value="{{ old('ewallet_min_amount', $setting->ewallet_min_amount) }}">
                                @error('ewallet_min_amount') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                        </div>
                    </div>

                    @php
                        $ewalletChannels = [
                            'ovo'       => 'OVO',
                            'dana'      => 'DANA',
                            'shopeepay' => 'ShopeePay',
                            'linkaja'   => 'LinkAja',
                        ];
                    @endphp
                    <div class="ios-group">
                        <div class="row g-3">
                            @foreach ($ewalletChannels as $code => $label)
                                @php $typeField = "{$code}_fee_type"; $valueField = "{$code}_fee_value"; $enabledField = "{$code}_enabled"; @endphp
                                <div class="col-md-3 ios-item">
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <label for="{{ $valueField }}" class="mb-0">{{ $label }}</label>
                                        <div class="form-check form-switch m-0">
                                            <input class="form-check-input" type="checkbox" role="switch"
                                                name="{{ $enabledField }}" id="{{ $enabledField }}" value="1"
                                                aria-label="Aktifkan {{ $label }}"
                                                {{ old($enabledField, $setting->{$enabledField}) ? 'checked' : '' }}>
                                        </div>
                                    </div>
                                    <div class="row g-2">
                                        <div class="col-5">
                                            <select name="{{ $typeField }}" id="{{ $typeField }}" data-fee-type-for="{{ $valueField }}"
                                                    class="form-select @error($typeField) is-invalid @enderror">
                                                <option value="percent" {{ old($typeField, $setting->{$typeField}) === 'percent' ? 'selected' : '' }}>%</option>
                                                <option value="flat" {{ old($typeField, $setting->{$typeField}) === 'flat' ? 'selected' : '' }}>Rp</option>
                                            </select>
                                            @error($typeField) <div class="invalid-feedback">{{ $message }}</div> @enderror
                                        </div>
                                        <div class="col-7">
                                            <input type="text" inputmode="decimal" data-money data-fee-type="{{ $typeField }}" name="{{ $valueField }}" id="{{ $valueField }}"
                                                class="form-control @error($valueField) is-invalid @enderror"
                                                value="{{ old($valueField, $setting->{$valueField}) }}">
                                            @error($valueField) <div class="invalid-feedback">{{ $message }}</div> @enderror
                                        </div>
                                    </div>
                                    @if ($code === 'linkaja')
                                        <div class="mt-2">
                                            <label for="linkaja_fee_flat" class="small text-muted mb-1">+ Biaya Flat Tambahan (Rp)</label>
                                            <input type="text" inputmode="numeric" data-money name="linkaja_fee_flat" id="linkaja_fee_flat"
                                                class="form-control form-control-sm @error('linkaja_fee_flat') is-invalid @enderror"
                                                value="{{ old('linkaja_fee_flat', $setting->linkaja_fee_flat) }}">
                                            @error('linkaja_fee_flat') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <div class="ios-note mt-4">
                        <i class="fa-solid fa-circle-info me-1"></i>
                        <strong>Transfer Manual &amp; QRIS Manual</strong> dikelola terpisah di menu
                        <a href="{{ route('manual-transfer.index') }}" class="fw-semibold text-decoration-underline">Transfer Manual</a>
                        agar pengaturan pembayaran otomatis (Duitku) dan pembayaran manual tidak bercampur.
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

    <script nonce="{{ request()->attributes->get('csp_nonce') }}">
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
                if (input.hasAttribute('data-percent')) return true;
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
            var qrisActiveSwitch = form.querySelector('#qris_manual_active');
            var qrisRemoveCheck = form.querySelector('#qris_manual_image_remove');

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
                    if (qrisRemoveCheck) qrisRemoveCheck.checked = false;
                    // Otomatis nyalakan toggle "Tampilkan di frontend" saat admin mengunggah gambar QRIS baru
                    // agar QRIS tidak diam-diam tetap tersembunyi setelah disimpan.
                    if (qrisActiveSwitch) qrisActiveSwitch.checked = true;
                });
            }
        })();
    </script>

</x-app-layout>
