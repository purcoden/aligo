@extends('store.dashboard.layout')

@section('title', 'Program Affiliate — ALIGO')

@section('dashboard')
<div class="container-fluid">
    @if ($errors->any())
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            {{ $errors->first() }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    @endif

    @if (! $affiliate)
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0">Program Affiliate ALIGO</h5>
            </div>
            <div class="card-body">
                <p class="text-muted mb-4">
                    Bagikan link referral Anda dan dapatkan komisi
                    <strong>{{ rtrim(rtrim(number_format($settings->commission_percent, 2, ',', '.'), '0'), ',') }}%</strong>
                    dari margin bersih setiap transaksi sukses.
                </p>

                <div class="row g-3 mb-4">
                    <div class="col-12 col-md-6">
                        <div class="p-3 rounded border bg-light h-100">
                            <strong class="d-block mb-1">Komisi {{ rtrim(rtrim(number_format($settings->commission_percent, 2, ',', '.'), '0'), ',') }}% dari Margin Bersih</strong>
                            <small class="text-muted">Berlaku untuk seluruh produk dengan minimum margin Rp{{ number_format($settings->min_margin_rupiah, 0, ',', '.') }} setelah diskon.</small>
                        </div>
                    </div>
                    <div class="col-12 col-md-6">
                        <div class="p-3 rounded border bg-light h-100">
                            <strong class="d-block mb-1">Atribusi {{ $settings->attribution_days }} Hari &amp; Terkunci Permanen</strong>
                            <small class="text-muted">Last-click cookie berlaku {{ $settings->attribution_days }} hari sebelum registrasi dan terkunci setelah akun dibuat.</small>
                        </div>
                    </div>
                    <div class="col-12 col-md-6">
                        <div class="p-3 rounded border bg-light h-100">
                            <strong class="d-block mb-1">Masa Tunggu (Pending) {{ $settings->clearance_hours }} Jam</strong>
                            <small class="text-muted">Komisi baru masuk ke Saldo Pending selama {{ $settings->clearance_hours }} jam. Setelah masa tunggu berakhir dan transaksi memenuhi syarat, saldo berpindah otomatis ke Saldo Tersedia. Hanya Saldo Tersedia yang dapat dicairkan.</small>
                        </div>
                    </div>
                    <div class="col-12 col-md-6">
                        <div class="p-3 rounded border bg-light h-100">
                            <strong class="d-block mb-1">Penarikan Mulai Rp{{ number_format($settings->min_withdrawal_rupiah, 0, ',', '.') }}</strong>
                            <small class="text-muted">Cairkan langsung ke rekening bank atau e-wallet Anda (BCA, BRI, BNI, Mandiri, DANA, OVO, GoPay).</small>
                        </div>
                    </div>
                </div>

                @if (! $customer->hasVerifiedEmail())
                    <div class="alert alert-warning mb-0">
                        Verifikasi email akun Anda terlebih dahulu di halaman
                        <a href="{{ route('storefront.dashboard.profile') }}" class="alert-link">Profil Saya</a>
                        sebelum bergabung ke Program Affiliate.
                    </div>
                @elseif (! $settings->is_enabled)
                    <div class="alert alert-warning mb-0">
                        Pendaftaran Program Affiliate sedang ditutup sementara oleh admin.
                    </div>
                @else
                    <form method="POST" action="{{ route('storefront.dashboard.affiliate.join') }}">
                        @csrf
                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" id="accept-terms" name="accept_terms" value="1" required>
                            <label class="form-check-label small" for="accept-terms">
                                Saya menyetujui Syarat &amp; Ketentuan Program Affiliate ALIGO, termasuk larangan self-referral, ketentuan clearance {{ $settings->clearance_hours }} jam, dan pembatalan komisi apabila transaksi di-refund.
                            </label>
                        </div>
                        <button type="submit" class="btn aligo-btn-primary">Gabung &amp; Aktifkan Sekarang</button>
                    </form>
                @endif
            </div>
        </div>
    @else
        {{-- Status & Link Referral --}}
        <div class="card mb-4">
            <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                <h5 class="mb-0">Program Affiliate</h5>
                <div class="d-flex align-items-center gap-2">
                    <span class="badge {{ $affiliate->isActive() ? 'bg-light-green text-green' : 'bg-light-pink text-pink' }}">
                        {{ strtoupper($affiliate->status) }}
                    </span>
                    @if ($affiliate->isPayoutHeld())
                        <span class="badge bg-warning text-dark">PENARIKAN DITAHAN</span>
                    @endif
                    <span class="badge bg-light-blue text-blue">Kode: {{ $affiliate->referral_code }}</span>
                </div>
            </div>
            <div class="card-body">
                @if (! $affiliate->isActive())
                    <div class="alert alert-danger mb-3" role="alert">
                        <strong>Status akun affiliate: {{ strtoupper($affiliate->status) }}.</strong>
                        Link referral sementara tidak menerima komisi baru.
                        @if ($affiliate->disabled_reason)
                            <div class="mt-1"><strong>Alasan:</strong> {{ $affiliate->disabled_reason }}</div>
                        @endif
                    </div>
                @endif

                @if ($affiliate->isPayoutHeld())
                    <div class="alert alert-warning mb-3" role="alert">
                        <strong>Penarikan Komisi Sedang Ditahan (Hold &amp; Review).</strong>
                        <div class="mt-1">{{ $affiliate->payout_hold_reason ?: 'Akun Anda sedang dalam pemeriksaan admin akibat penyesuaian/reversal komisi.' }}</div>
                        @if ($affiliate->payout_held_at)
                            <small class="d-block text-muted mt-1">Ditahan sejak: {{ $affiliate->payout_held_at->format('d/m/Y H:i') }}</small>
                        @endif
                        <small class="d-block mt-1">Komisi baru tetap berjalan dan secara otomatis menutup sisa defisit terlebih dahulu. Penarikan akan dibuka kembali setelah admin menyelesaikan tinjauan.</small>
                    </div>
                @endif

                <label for="ag-ref-link" class="form-label fw-semibold">Link Referral Anda</label>
                <div class="input-group">
                    <input type="text" id="ag-ref-link" readonly value="{{ $affiliate->referralUrl() }}"
                           class="form-control" aria-label="Link referral Anda" @disabled(! $affiliate->isActive())>
                    <button type="button" class="btn aligo-btn-primary" id="ag-copy-ref" @disabled(! $affiliate->isActive())>Salin Link</button>
                    @if ($affiliate->isActive())
                        <a href="https://wa.me/?text={{ urlencode('Top up game & produk digital cepat di ALIGO: ' . $affiliate->referralUrl()) }}"
                           target="_blank" rel="noopener noreferrer" class="btn btn-outline-secondary">Bagikan WA</a>
                    @endif
                </div>
            </div>
        </div>

        {{-- KPI Statistik & Pemisahan Saldo Pending / Tersedia --}}
        <div class="row g-3 mb-3">
            <div class="col-6 col-xl-3">
                <div class="card h-100"><div class="card-body">
                    <small class="text-muted d-block">Saldo Pending ({{ $settings->clearance_hours }} Jam)</small>
                    <h4 class="mb-1 fw-bold text-warning">Rp{{ number_format($balances['pending_clearance'], 0, ',', '.') }}</h4>
                    @if (($balances['pending_clearance'] ?? 0) > 0 && isset($nextAvailableAt) && $nextAvailableAt)
                        <small class="text-muted d-block">Perkiraan tersedia: {{ $nextAvailableAt->format('d/m/Y H:i') }}</small>
                    @else
                        <small class="text-muted d-block">Menunggu masa tunggu {{ $settings->clearance_hours }} jam</small>
                    @endif
                </div></div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="card h-100"><div class="card-body">
                    <small class="text-muted d-block">Saldo Tersedia</small>
                    <h4 class="mb-1 fw-bold text-success">Rp{{ number_format($balances['available_balance'], 0, ',', '.') }}</h4>
                    <small class="text-muted d-block">Siap dicairkan (min. Rp{{ number_format($settings->min_withdrawal_rupiah, 0, ',', '.') }})</small>
                </div></div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="card h-100"><div class="card-body">
                    <small class="text-muted d-block">Total Komisi</small>
                    <h4 class="mb-1 fw-bold text-primary">Rp{{ number_format($balances['total_earned'], 0, ',', '.') }}</h4>
                    <small class="text-muted d-block">Dicairkan: Rp{{ number_format($balances['withdrawn_total'], 0, ',', '.') }}</small>
                </div></div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="card h-100"><div class="card-body">
                    <small class="text-muted d-block">Klik / Referral Mendaftar</small>
                    <h4 class="mb-1 fw-bold">{{ number_format($stats['clicks'], 0, ',', '.') }} <span class="fs-6 fw-normal text-muted">/ {{ number_format($stats['registered_count'], 0, ',', '.') }}</span></h4>
                    <small class="text-muted d-block">Bertransaksi: {{ number_format($stats['transacting_count'], 0, ',', '.') }}</small>
                </div></div>
            </div>
        </div>

        {{-- Transparansi Defisit & Auto-Offset (jika pernah ada reversal pasca-payout) --}}
        @if (($balances['deficit_recorded_total'] ?? 0) > 0 || $affiliate->isPayoutHeld())
            <div class="card border-warning mb-4">
                <div class="card-header bg-warning-subtle d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <h6 class="mb-0 fw-bold">Penyesuaian Defisit &amp; Auto-Offset Komisi</h6>
                    <span class="badge {{ ($balances['deficit_remaining'] ?? 0) > 0 ? 'bg-warning text-dark' : 'bg-success' }}">
                        {{ ($balances['deficit_remaining'] ?? 0) > 0 ? 'Menunggu Pelunasan Auto-Offset' : 'Defisit Tertutup' }}
                    </span>
                </div>
                <div class="card-body">
                    <div class="row g-3 mb-3">
                        <div class="col-12 col-md-4">
                            <small class="text-muted d-block">Total Defisit Tercatat</small>
                            <strong class="fs-6">Rp{{ number_format($balances['deficit_recorded_total'] ?? 0, 0, ',', '.') }}</strong>
                        </div>
                        <div class="col-12 col-md-4">
                            <small class="text-muted d-block">Saldo Digunakan untuk Menutup Defisit (Auto-Offset)</small>
                            <strong class="fs-6 text-primary">Rp{{ number_format($balances['deficit_offset_total'] ?? 0, 0, ',', '.') }}</strong>
                        </div>
                        <div class="col-12 col-md-4">
                            <small class="text-muted d-block">Sisa Defisit</small>
                            <strong class="fs-6 {{ ($balances['deficit_remaining'] ?? 0) > 0 ? 'text-danger' : 'text-success' }}">
                                Rp{{ number_format($balances['deficit_remaining'] ?? 0, 0, ',', '.') }}
                            </strong>
                        </div>
                    </div>
                    <p class="small text-muted mb-2">
                        Apabila transaksi referral di-refund setelah komisi dicairkan, komisi berikutnya yang sudah melewati masa tunggu {{ $settings->clearance_hours }} jam otomatis digunakan menutup defisit terlebih dahulu sebelum masuk ke Saldo Tersedia. Pembukaan kembali penarikan memerlukan penyelesaian tinjauan oleh admin.
                    </p>
                    @if (isset($deficitAdjustments) && $deficitAdjustments->isNotEmpty())
                        <div class="table-responsive">
                            <table class="table table-sm mb-0">
                                <thead>
                                    <tr class="small text-muted">
                                        <th>Waktu</th>
                                        <th>Transaksi Sumber</th>
                                        <th class="text-end">Nominal Defisit</th>
                                        <th>Alasan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($deficitAdjustments as $adj)
                                        <tr class="small">
                                            <td>{{ $adj->created_at?->format('d/m/Y H:i') }}</td>
                                            <td class="font-monospace">{{ $adj->transaction?->reference ?? '-' }}</td>
                                            <td class="text-end fw-semibold text-danger">Rp{{ number_format($adj->deficit_amount, 0, ',', '.') }}</td>
                                            <td>{{ $adj->reason }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
        @endif

        {{-- Penjelasan Alur Masa Tunggu 24 Jam --}}
        <div class="alert alert-light border mb-4 small" role="note">
            <strong class="d-block mb-1">Alur Komisi &amp; Masa Tunggu {{ $settings->clearance_hours }} Jam</strong>
            <ul class="mb-0 ps-3 text-muted">
                <li>Komisi baru dari transaksi sukses masuk ke <strong>Saldo Pending</strong>.</li>
                <li>Komisi menunggu masa tunggu selama <strong>{{ $settings->clearance_hours }} jam</strong> untuk validasi transaksi.</li>
                <li>Setelah masa tunggu berakhir dan transaksi memenuhi syarat (tidak dibatalkan atau di-refund), saldo berpindah otomatis ke <strong>Saldo Tersedia</strong>.</li>
                <li>Hanya <strong>Saldo Tersedia</strong> yang dapat dicairkan (minimal Rp{{ number_format($settings->min_withdrawal_rupiah, 0, ',', '.') }}).</li>
            </ul>
        </div>

        {{-- Rekening & Penarikan --}}
        <div class="row g-4 mb-4">
            <div class="col-12 col-lg-6">
                <div class="card h-100">
                    <div class="card-header"><h5 class="mb-0">Rekening / E-Wallet Pencairan</h5></div>
                    <div class="card-body">
                        <form id="ag-payout-info-form" method="POST" action="{{ route('storefront.dashboard.affiliate.payout-info') }}">
                            @csrf
                            @method('PUT')
                            <div class="mb-3">
                                <label for="payout_channel" class="form-label">Bank / E-Wallet</label>
                                <input type="text" id="payout_channel" name="payout_channel" class="form-control" required
                                       placeholder="Contoh: BCA, BRI, DANA, OVO, GoPay"
                                       value="{{ old('payout_channel', $affiliate->payout_channel) }}"
                                       @disabled(! $affiliate->isActive())>
                            </div>
                            <div class="mb-3">
                                <label for="payout_account_number" class="form-label">Nomor Rekening / HP</label>
                                <input type="text" id="payout_account_number" name="payout_account_number" class="form-control" required
                                       value="{{ old('payout_account_number', $affiliate->payout_account_number) }}"
                                       @disabled(! $affiliate->isActive())>
                            </div>
                            <div class="mb-3">
                                <label for="payout_account_name" class="form-label">Nama Pemilik Rekening</label>
                                <input type="text" id="payout_account_name" name="payout_account_name" class="form-control" required
                                       value="{{ old('payout_account_name', $affiliate->payout_account_name) }}"
                                       @disabled(! $affiliate->isActive())>
                            </div>
                            <button type="submit" class="btn btn-outline-secondary w-100" @disabled(! $affiliate->isActive())>Simpan Rekening</button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-12 col-lg-6">
                <div class="card h-100">
                    <div class="card-header"><h5 class="mb-0">Ajukan Penarikan Komisi</h5></div>
                    <div class="card-body">
                        <div class="row g-2 p-3 rounded border bg-light mb-3">
                            <div class="col-6">
                                <small class="text-muted d-block">Saldo Tersedia</small>
                                <strong class="fs-5 text-success">Rp{{ number_format($balances['available_balance'], 0, ',', '.') }}</strong>
                            </div>
                            <div class="col-6 text-end">
                                <small class="text-muted d-block">Saldo Pending ({{ $settings->clearance_hours }} Jam)</small>
                                <strong class="fs-6 text-warning">Rp{{ number_format($balances['pending_clearance'], 0, ',', '.') }}</strong>
                                @if (($balances['pending_clearance'] ?? 0) > 0 && isset($nextAvailableAt) && $nextAvailableAt)
                                    <small class="text-muted d-block">Tersedia ~{{ $nextAvailableAt->format('d/m H:i') }}</small>
                                @endif
                            </div>
                            <div class="col-12 border-top pt-2 mt-1 d-flex justify-content-between small text-muted">
                                <span>Hanya Saldo Tersedia yang dapat dicairkan</span>
                                <span>Min. <strong class="text-body">Rp{{ number_format($settings->min_withdrawal_rupiah, 0, ',', '.') }}</strong></span>
                            </div>
                            @if (($balances['pending_payouts'] ?? 0) > 0)
                                <div class="col-12 small text-muted">
                                    Penarikan sedang diproses: <strong class="text-body">Rp{{ number_format($balances['pending_payouts'], 0, ',', '.') }}</strong>
                                </div>
                            @endif
                        </div>

                        <form id="ag-withdraw-form" method="POST" action="{{ route('storefront.dashboard.affiliate.payout') }}">
                            @csrf
                            <div class="mb-3">
                                <label for="withdraw_amount" class="form-label">Nominal Penarikan (Rp)</label>
                                <input type="number" id="withdraw_amount" name="amount" class="form-control" required
                                       min="{{ $settings->min_withdrawal_rupiah }}"
                                       max="{{ max($settings->min_withdrawal_rupiah, $balances['available_balance']) }}"
                                       value="{{ old('amount', $balances['available_balance'] >= $settings->min_withdrawal_rupiah ? $balances['available_balance'] : $settings->min_withdrawal_rupiah) }}">
                            </div>
                            <button type="submit" class="btn aligo-btn-primary w-100"
                                    @disabled(! $affiliate->isActive() || $affiliate->isPayoutHeld() || ! $affiliate->hasPayoutAccount() || $balances['available_balance'] < $settings->min_withdrawal_rupiah)>
                                {{ $affiliate->isPayoutHeld() ? 'Pencairan Ditahan (Menunggu Tinjauan Admin)' : 'Ajukan Pencairan' }}
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        {{-- Riwayat Komisi --}}
        <div class="card mb-4">
            <div class="card-header"><h5 class="mb-0">Riwayat Komisi &amp; Transaksi Referral</h5></div>
            <div class="card-body p-0">
                @if ($commissions->isEmpty())
                    <div class="p-4 text-center text-muted">Belum ada komisi tercatat.</div>
                @else
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Tanggal</th>
                                    <th>Referensi</th>
                                    <th>Produk</th>
                                    <th class="text-end">Margin</th>
                                    <th class="text-end">Komisi</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($commissions as $c)
                                    <tr>
                                        <td>{{ $c->created_at?->format('d/m/Y H:i') }}</td>
                                        <td>{{ $c->transaction?->reference ?? '-' }}</td>
                                        <td>{{ $c->transaction?->service_name ?? '-' }}</td>
                                        <td class="text-end">Rp{{ number_format($c->margin_snapshot, 0, ',', '.') }}</td>
                                        <td class="text-end fw-bold {{ $c->amount >= 0 ? 'text-success' : 'text-danger' }}">
                                            {{ $c->amount >= 0 ? '+' : '' }}Rp{{ number_format($c->amount, 0, ',', '.') }}
                                        </td>
                                        <td>
                                            @if ($c->entry_type === 'reversal')
                                                <span class="badge bg-light-pink text-pink">Reversal</span>
                                            @elseif ($c->status === \App\Models\AffiliateCommission::STATUS_PENDING_CLEARANCE)
                                                <span class="badge bg-warning-subtle text-warning-emphasis">Pending</span>
                                                @if ($c->available_at)
                                                    <small class="d-block text-muted">Tersedia {{ $c->available_at->format('d/m/Y H:i') }}</small>
                                                @endif
                                            @elseif ($c->status === \App\Models\AffiliateCommission::STATUS_AVAILABLE)
                                                <span class="badge bg-light-green text-green">Tersedia</span>
                                            @elseif ($c->status === \App\Models\AffiliateCommission::STATUS_CANCELED)
                                                <span class="badge bg-light text-muted border">Dibatalkan</span>
                                            @else
                                                <span class="badge bg-light text-dark border">{{ str_replace('_', ' ', ucfirst($c->status)) }}</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>

        {{-- Riwayat Pencairan --}}
        <div class="card">
            <div class="card-header"><h5 class="mb-0">Riwayat Pencairan</h5></div>
            <div class="card-body p-0">
                @if ($payouts->isEmpty())
                    <div class="p-4 text-center text-muted">Belum ada pengajuan pencairan.</div>
                @else
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Referensi</th>
                                    <th>Rekening Tujuan</th>
                                    <th class="text-end">Nominal</th>
                                    <th>Status</th>
                                    <th>Catatan</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($payouts as $p)
                                    <tr>
                                        <td>{{ $p->reference }}</td>
                                        <td>{{ $p->payout_channel }} — {{ $p->payout_account_number }} ({{ $p->payout_account_name }})</td>
                                        <td class="text-end fw-bold">Rp{{ number_format($p->amount, 0, ',', '.') }}</td>
                                        <td>{{ ucfirst($p->status) }}</td>
                                        <td>{{ $p->payment_reference ?: ($p->admin_note ?: '-') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    @endif
</div>
@endsection

@push('scripts')
<script nonce="{{ request()->attributes->get('csp_nonce') }}">
(function () {
    var btn = document.getElementById('ag-copy-ref');
    var input = document.getElementById('ag-ref-link');
    if (!btn || !input) return;
    btn.addEventListener('click', function () {
        input.select();
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(input.value);
        } else {
            document.execCommand('copy');
        }
        var old = btn.textContent;
        btn.textContent = 'Tersalin!';
        setTimeout(function () { btn.textContent = old; }, 1600);
    });
})();
</script>
@endpush
