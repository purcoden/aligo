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

        {{-- Status koneksi Tripay: hanya baca. Biaya di tabel ini adalah
             potongan Tripay ke merchant — acuan untuk mengisi biaya layanan
             di bawah, bukan nilai yang ditagihkan ke pelanggan. --}}
        <div class="card border-0 shadow-sm mb-4" style="border-radius:12px;">
            <div class="card-body p-4">
                <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
                    <div>
                        <div class="ios-group-title mb-1">Payment Gateway: Tripay</div>
                        @if (!$tripay['configured'])
                            <span class="badge bg-danger">Belum dikonfigurasi</span>
                            <span class="small text-muted ms-1">Isi TRIPAY_API_KEY, TRIPAY_PRIVATE_KEY, TRIPAY_MERCHANT_CODE di .env</span>
                        @else
                            <span class="badge {{ $tripay['is_production'] ? 'bg-success' : 'bg-warning text-dark' }}">
                                {{ $tripay['is_production'] ? 'Production' : 'Sandbox' }}
                            </span>
                            <span class="small text-muted ms-1">Merchant {{ $tripay['merchant_code'] }}</span>
                        @endif
                    </div>
                    @if ($tripay['configured'])
                        <a href="{{ route('payment-settings.edit', ['refresh_channels' => 1]) }}" class="btn btn-sm btn-outline-secondary" style="border-radius:8px;">
                            <i class="fa-solid fa-rotate me-1"></i> Muat Ulang Channel
                        </a>
                    @endif
                </div>

                @if ($tripay['configured'] && $tripay['channels'] === null)
                    <div class="ios-note mt-3" style="background:#f8d7da;color:#842029;">
                        <i class="fa-solid fa-triangle-exclamation me-1"></i>
                        Gagal mengambil daftar channel dari Tripay. Periksa API key, mode sandbox/production, dan whitelist IP server.
                        Storefront tetap menampilkan semua channel sampai daftar ini berhasil diambil.
                    </div>
                @elseif ($tripay['configured'])
                    <div class="table-responsive mt-3">
                        <table class="table table-sm align-middle mb-0 small">
                            <thead>
                                <tr class="text-muted">
                                    <th>Kode</th>
                                    <th>Channel</th>
                                    <th>Grup</th>
                                    <th class="text-end">Biaya Tripay (merchant)</th>
                                    <th class="text-end">Min – Maks</th>
                                    <th class="text-center">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($tripay['channels'] as $channel)
                                    @php
                                        $flat    = (int) data_get($channel, 'fee_merchant.flat', 0);
                                        $percent = (float) data_get($channel, 'fee_merchant.percent', 0);
                                        $isMapped = in_array(data_get($channel, 'code'), $tripay['mapped'], true);
                                    @endphp
                                    <tr>
                                        <td class="font-monospace">{{ data_get($channel, 'code') }}</td>
                                        <td>{{ data_get($channel, 'name') }}</td>
                                        <td class="text-muted">{{ data_get($channel, 'group') }}</td>
                                        <td class="text-end">
                                            {{ $flat ? 'Rp ' . number_format($flat, 0, ',', '.') : '' }}{{ $flat && $percent ? ' + ' : '' }}{{ $percent ? rtrim(rtrim(number_format($percent, 2, ',', '.'), '0'), ',') . '%' : '' }}{{ !$flat && !$percent ? '-' : '' }}
                                        </td>
                                        <td class="text-end text-muted">
                                            Rp {{ number_format((int) data_get($channel, 'minimum_amount', 0), 0, ',', '.') }}
                                            – Rp {{ number_format((int) data_get($channel, 'maximum_amount', 0), 0, ',', '.') }}
                                        </td>
                                        <td class="text-center">
                                            @if (!data_get($channel, 'active'))
                                                <span class="badge bg-secondary">Nonaktif</span>
                                            @elseif ($isMapped)
                                                <span class="badge bg-success">Tampil</span>
                                            @else
                                                <span class="badge bg-light text-dark" title="Aktif di Tripay tapi belum ada di config/payment_channels.php">Tidak dipakai</span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="text-muted">Belum ada channel. Aktifkan di dashboard Tripay → Channel Pembayaran.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div class="small text-muted mt-2">
                        Biaya di atas dipotong Tripay dari dana yang Anda terima. Atur biaya layanan pelanggan di bawah minimal setara biaya ini agar margin tidak tergerus.
                    </div>
                @endif
            </div>
        </div>

        {{-- enctype multipart: kartu QRIS Manual di bawah mengunggah berkas QR,
             satu form yang sama dengan seluruh pengaturan biaya layanan. --}}
        <form method="POST" action="{{ route('payment-settings.update') }}" enctype="multipart/form-data"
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
                        Biaya layanan diatur sendiri-sendiri per bank/gerai di dua kartu berikutnya (audit 2026-09-30:
                        Tripay membebankan fee merchant yang berbeda per bank, mis. BCA VA lebih mahal dari bank lain).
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
                            'bca_fee'      => ['BCA Virtual Account', 'bca_enabled'],
                            'bni_fee'      => ['BNI Virtual Account', 'bni_enabled'],
                            'bri_fee'      => ['BRI Virtual Account', 'bri_enabled'],
                            'mandiri_fee'  => ['Mandiri Virtual Account', 'mandiri_enabled'],
                            'permata_fee'  => ['Permata Virtual Account', 'permata_enabled'],
                            'cimb_fee'     => ['CIMB Niaga Virtual Account', 'cimb_enabled'],
                            'muamalat_fee' => ['Muamalat Virtual Account', 'muamalat_enabled'],
                            'bsi_fee'      => ['BSI Virtual Account', 'bsi_enabled'],
                            'ocbc_fee'     => ['OCBC NISP Virtual Account', 'ocbc_enabled'],
                            'danamon_fee'  => ['Danamon Virtual Account', 'danamon_enabled'],
                            'otherbank_fee' => ['Other Bank Virtual Account', 'otherbank_enabled'],
                        ];
                        $cstoreFees = [
                            'alfamart_fee'  => ['Alfamart', 'alfamart_enabled'],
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

            {{-- ==================== QRIS OTOMATIS (TRIPAY) ==================== --}}
            <div class="card border-0 shadow-sm mb-4" style="border-radius:12px;">
                <div class="card-body p-4">
                    <div class="d-flex justify-content-between align-items-start">
                        <div class="ios-group-title">QRIS Otomatis (Tripay)</div>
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
                            Biaya = flat + persen dari harga produk (mis. Rp 750 + 0,7% mengikuti tarif Tripay). Minimal transaksi QRIS Tripay Rp 1.000.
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
                            <div class="col-md-8 ios-item">
                                <label for="ewallet_fee_type">
                                    Biaya Dasar (fallback)
                                    <i class="fa-solid fa-circle-question text-muted" data-bs-toggle="tooltip"
                                       title="Dipakai hanya bila suatu saat ada channel e-wallet baru yang belum diberi biaya sendiri di bawah."></i>
                                </label>
                                <div class="row g-2">
                                    <div class="col-6">
                                        <select name="ewallet_fee_type" id="ewallet_fee_type" data-fee-type-for="ewallet_fee_value"
                                                class="form-select @error('ewallet_fee_type') is-invalid @enderror">
                                            <option value="percent" {{ old('ewallet_fee_type', $setting->ewallet_fee_type) === 'percent' ? 'selected' : '' }}>Persentase (%)</option>
                                            <option value="flat" {{ old('ewallet_fee_type', $setting->ewallet_fee_type) === 'flat' ? 'selected' : '' }}>Flat (Rp)</option>
                                        </select>
                                        @error('ewallet_fee_type') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                    </div>
                                    <div class="col-6">
                                        <input type="text" inputmode="decimal" data-money data-fee-type="ewallet_fee_type" name="ewallet_fee_value" id="ewallet_fee_value"
                                            class="form-control @error('ewallet_fee_value') is-invalid @enderror"
                                            value="{{ old('ewallet_fee_value', $setting->ewallet_fee_value) }}">
                                        @error('ewallet_fee_value') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    @php
                        $ewalletChannels = [
                            'ovo'       => 'OVO',
                            'dana'      => 'DANA',
                            'shopeepay' => 'ShopeePay',
                        ];
                    @endphp
                    <div class="ios-group">
                        <div class="row g-3">
                            @foreach ($ewalletChannels as $code => $label)
                                @php $typeField = "{$code}_fee_type"; $valueField = "{$code}_fee_value"; $enabledField = "{$code}_enabled"; @endphp
                                <div class="col-md-4 ios-item">
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <label for="{{ $valueField }}" class="mb-0">{{ $label }}</label>
                                        <div class="form-check form-switch m-0">
                                            <input class="form-check-input" type="checkbox" role="switch"
                                                name="{{ $enabledField }}" id="{{ $enabledField }}" value="1"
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
                                </div>
                            @endforeach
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
                        Kanal terpisah dari QRIS Tripay di atas: dana masuk <strong>langsung ke rekening merchant</strong>,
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
